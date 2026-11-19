<?php

namespace App\Services\Sales;

use App\Http\Controllers\Sales\Concerns\HandlesSaleCreation;
use App\Models\Branch;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Personal;
use App\Models\Product;
use App\Models\Sales\ProductLoan;
use App\Models\Sales\ProductLoanItem;
use App\Models\Sales\ProductLoanSettlement;
use App\Models\Sales\Sale;
use App\Models\Warehouse;
use App\Models\Workshop\Mechanic;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Préstamos de repuestos (web y API usan este mismo servicio).
 *
 *  - Prestar:  sale del stock del almacén (movimiento OUT "PRES-xxxxx").
 *  - Devolvió: vuelve al mismo almacén (movimiento IN).
 *  - Lo usó:   venta normal (contado o crédito) con `skip_stock`, porque el
 *              repuesto ya salió al prestarlo; si luego se anula la venta, el
 *              flujo de anulación devuelve el stock como siempre.
 */
class ProductLoanService
{
    use HandlesSaleCreation;

    /** Clave del error "abre tu caja" (la API lo traduce a cash_session_required). */
    public const CASH_SESSION_KEY = 'cash_session';

    /** ¿El usuario tiene su caja abierta? (para avisar antes de cobrar). */
    public function hasOpenCash(): bool
    {
        return (bool) $this->currentOpenSession()?->cashRegister?->branch_id;
    }

    /**
     * Almacén por defecto del usuario: el de su caja abierta, el de su sucursal
     * o, si la empresa tiene uno solo, ese.
     */
    public function defaultWarehouseId(): ?int
    {
        $wid = $this->currentOpenSession()?->cashRegister?->branch?->warehouse_id;
        if (! $wid) {
            $wid = Personal::where('user_id', auth()->id())->with('branch')->first()?->branch?->warehouse_id;
        }
        if (! $wid) {
            $ids = Warehouse::query()->limit(2)->pluck('id');
            $wid = $ids->count() === 1 ? $ids->first() : null;
        }

        return $wid ? (int) $wid : null;
    }

    /**
     * Registra el préstamo y saca el stock.
     *
     * $data: company_id, warehouse_id, client_id|mechanic_id, due_date, notes,
     *        items: [['product_id', 'quantity', 'unit_price'?], ...]
     */
    public function create(array $data): ProductLoan
    {
        $companyId = (int) $data['company_id'];

        [$clientId, $mechanicId, $name, $phone] = $this->resolveBorrower($companyId, $data);

        $warehouse = Warehouse::where('company_id', $companyId)->find($data['warehouse_id'] ?? null);
        if (! $warehouse) {
            throw ValidationException::withMessages(['warehouse_id' => 'Elige el almacén de donde sale el repuesto.']);
        }

        // Un producto repetido en el formulario se suma en una sola línea.
        $lines = [];
        foreach ($data['items'] ?? [] as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            $qty = (int) ($it['quantity'] ?? 0);
            if ($pid <= 0 || $qty <= 0) {
                continue;
            }
            $lines[$pid]['quantity'] = ($lines[$pid]['quantity'] ?? 0) + $qty;
            if (isset($it['unit_price']) && $it['unit_price'] !== '') {
                $lines[$pid]['unit_price'] = (float) $it['unit_price'];
            }
        }
        if (! $lines) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos un repuesto.']);
        }

        return DB::transaction(function () use ($companyId, $warehouse, $lines, $clientId, $mechanicId, $name, $phone, $data) {
            $loan = ProductLoan::create([
                'company_id'     => $companyId,
                'branch_id'      => Branch::where('warehouse_id', $warehouse->id)->value('id'),
                'warehouse_id'   => $warehouse->id,
                'code'           => $this->nextLoanCode($companyId),
                'client_id'      => $clientId,
                'mechanic_id'    => $mechanicId,
                'borrower_name'  => $name,
                'borrower_phone' => $phone,
                'loan_date'      => now(),
                'due_date'       => $data['due_date'] ?? today()->addDay()->toDateString(),
                'status'         => 'open',
                'notes'          => $data['notes'] ?? null,
                'user_id'        => auth()->id(),
            ]);

            foreach ($lines as $pid => $line) {
                $product = Product::where('company_id', $companyId)->lockForUpdate()->find($pid);
                if (! $product) {
                    throw ValidationException::withMessages(['items' => 'Producto no encontrado.']);
                }
                $available = (float) $product->stockInWarehouse($warehouse->id);
                if ($available < $line['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => "Stock insuficiente de «{$product->name}» en {$warehouse->name} "
                            . "(disponible: " . (0 + $available) . ", a prestar: {$line['quantity']}).",
                    ]);
                }

                $loan->items()->create([
                    'product_id' => $product->id,
                    'quantity'   => $line['quantity'],
                    'unit_price' => $line['unit_price'] ?? $product->price,
                ]);

                $this->move($loan, $product, 'out', $line['quantity'], 'Préstamo a ' . $name);
            }

            return $loan->load('items.product');
        });
    }

    /**
     * Devolvió: $lines = [item_id => cantidad]. Vuelve al stock del almacén del préstamo.
     */
    public function settleReturn(ProductLoan $loan, array $lines): ProductLoan
    {
        return DB::transaction(function () use ($loan, $lines) {
            foreach ($this->pendingLines($loan, $lines) as [$item, $qty]) {
                $item->increment('returned_qty', $qty);
                $this->settlement($item, 'return', $qty);
                $this->move($loan, $item->product, 'in', $qty, 'Devolución de préstamo de ' . $loan->borrower_name);
            }

            return $this->refreshStatus($loan);
        });
    }

    /**
     * Lo usó: convierte lo indicado en una venta, sin volver a descontar stock.
     *
     * $lines: [item_id => ['quantity' => n, 'unit_price' => p?]]
     * $sale:  client_id (null = Cliente general), sale_type cash|credit, method,
     *         due_date (crédito: fecha de la única cuota; por defecto en 30 días)
     */
    public function settleSale(ProductLoan $loan, array $lines, array $sale): Sale
    {
        $companyId = (int) $loan->company_id;
        $saleType  = ($sale['sale_type'] ?? 'cash') === 'credit' ? 'credit' : 'cash';
        $clientId  = array_key_exists('client_id', $sale) ? ($sale['client_id'] ?: null) : $loan->client_id;

        if ($clientId && ! Client::where('company_id', $companyId)->whereKey($clientId)->exists()) {
            throw ValidationException::withMessages(['client_id' => 'Cliente no válido.']);
        }
        if ($saleType === 'credit' && ! $clientId) {
            throw ValidationException::withMessages([
                'client_id' => 'Para vender a crédito elige un cliente registrado (no "Cliente general").',
            ]);
        }
        $this->ensureCreditAllowed($companyId, $saleType);
        $method = $this->resolvePaymentMethod($companyId, $sale['method'] ?? null);

        // El cobro entra a la caja abierta del usuario; a crédito sin caja se usa
        // la sucursal del préstamo.
        $session  = $this->currentOpenSession();
        $branchId = $session?->cashRegister?->branch_id;
        if ($saleType === 'cash' && (! $session || ! $branchId)) {
            throw ValidationException::withMessages([
                self::CASH_SESSION_KEY => 'Abre tu caja para cobrar la venta de lo prestado.',
            ]);
        }
        $branchId = $branchId ?: $loan->branch_id;

        return DB::transaction(function () use ($loan, $lines, $sale, $saleType, $clientId, $method, $session, $branchId, $companyId) {
            $pending = [];
            foreach ($lines as $itemId => $line) {
                $pending[$itemId] = is_array($line) ? (int) ($line['quantity'] ?? 0) : (int) $line;
            }

            $items   = [];
            $settled = [];
            foreach ($this->pendingLines($loan, $pending) as [$item, $qty]) {
                $line  = $lines[$item->id];
                $price = is_array($line) && isset($line['unit_price']) && $line['unit_price'] !== ''
                    ? (float) $line['unit_price'] : (float) $item->unit_price;

                $items[]   = ['product_id' => $item->product_id, 'quantity' => $qty, 'unit_price' => $price];
                $settled[] = [$item, $qty];
            }

            $total = collect($items)->sum(fn ($i) => $i['quantity'] * $i['unit_price']);

            $saleModel = $this->confirmSale([
                'company_id'   => $companyId,
                'branch_id'    => $branchId,
                'client_id'    => $clientId,
                'sale_type'    => $saleType,
                'sale_date'    => now()->toDateTimeString(),
                'discount'     => 0,
                'tax'          => 0,
                'interest'     => 0,
                'notes'        => 'Préstamo ' . $loan->code . ' — ' . $loan->borrower_name,
                'items'        => $items,
                'installments' => $saleType === 'credit'
                    ? [['due_date' => $sale['due_date'] ?? today()->addDays(30)->toDateString(), 'amount' => $total]]
                    : [],
                'method'       => $method,
                'skip_stock'   => true,
            ], $session);

            foreach ($settled as [$item, $qty]) {
                $item->increment('sold_qty', $qty);
                $this->settlement($item, 'sale', $qty, $saleModel->id);
            }

            $this->refreshStatus($loan);

            return $saleModel;
        });
    }

    /** Recalcula el estado (abierto / parcial / cerrado). */
    public function refreshStatus(ProductLoan $loan): ProductLoan
    {
        $loan->load('items');
        $pending = $loan->items->sum(fn (ProductLoanItem $i) => $i->pending_qty);
        $closed  = $loan->items->sum(fn (ProductLoanItem $i) => $i->returned_qty + $i->sold_qty);

        $loan->update([
            'status'    => $pending <= 0 ? 'closed' : ($closed > 0 ? 'partial' : 'open'),
            'closed_at' => $pending <= 0 ? ($loan->closed_at ?? now()) : null,
        ]);

        return $loan->load('items.product');
    }

    // ── Búsquedas (formulario web y app) ───────────────────────

    /**
     * Quién puede llevarse un repuesto: mecánicos del taller y clientes.
     * @return array<int, array{type: string, id: int, name: string, phone: ?string, detail: ?string}>
     */
    public function borrowers(string $q, int $limit = 15): array
    {
        $q   = trim($q);
        $out = [];

        if (\Illuminate\Support\Facades\Schema::hasTable('mechanics')) {
            Mechanic::where('active', true)
                ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
                ->orderBy('name')->limit($limit)->get(['id', 'name', 'phone', 'specialty'])
                ->each(function (Mechanic $m) use (&$out) {
                    $out[] = ['type' => 'mechanic', 'id' => $m->id, 'name' => $m->name, 'phone' => $m->phone,
                              'detail' => 'Mecánico' . ($m->specialty ? ' · ' . $m->specialty : '')];
                });
        }

        Client::where('active', true)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('full_name', 'like', "%{$q}%")
                ->orWhere('id_number', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
            ->orderBy('full_name')->limit($limit)->get(['id', 'full_name', 'phone', 'id_number'])
            ->each(function (Client $c) use (&$out) {
                $out[] = ['type' => 'client', 'id' => $c->id, 'name' => $c->full_name, 'phone' => $c->phone,
                          'detail' => 'Cliente' . ($c->id_number ? ' · ' . $c->id_number : '')];
            });

        return $out;
    }

    /**
     * Repuestos con su stock y ubicación en el almacén del préstamo.
     * @return array<int, array<string, mixed>>
     */
    public function products(string $q, int $warehouseId, int $limit = 20): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }

        $products = Product::where('active', true)
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")
                  ->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', $q);
            })
            ->with(Product::locationsReady() ? ['locations'] : [])
            ->orderBy('name')->limit($limit)->get();

        $stock = app(\App\Services\Inventory\StockValuationService::class)->warehouseStockMap(null, $warehouseId);

        return $products->map(fn (Product $p) => [
            'id'       => $p->id,
            'name'     => $p->name,
            'code'     => $p->code ?: $p->sku,
            'unit'     => $p->unit,
            'price'    => (float) $p->price,
            'stock'    => (float) ($stock[$p->id] ?? 0),
            'location' => $p->locationIn($warehouseId),
        ])->values()->all();
    }

    // ── Helpers ─────────────────────────────────────────────────

    /**
     * Quién se lo lleva: un cliente o un mecánico de la empresa.
     * @return array{0: ?int, 1: ?int, 2: string, 3: ?string}
     */
    private function resolveBorrower(int $companyId, array $data): array
    {
        if (! empty($data['mechanic_id'])) {
            $m = Mechanic::where('company_id', $companyId)->find($data['mechanic_id']);
            if (! $m) {
                throw ValidationException::withMessages(['borrower' => 'Mecánico no válido.']);
            }

            return [null, $m->id, $m->name, $m->phone];
        }
        if (! empty($data['client_id'])) {
            $c = Client::where('company_id', $companyId)->find($data['client_id']);
            if (! $c) {
                throw ValidationException::withMessages(['borrower' => 'Cliente no válido.']);
            }

            return [$c->id, null, $c->full_name, $c->phone];
        }

        throw ValidationException::withMessages(['borrower' => 'Elige quién se lleva el repuesto (mecánico o cliente).']);
    }

    /**
     * Líneas a cerrar que existen en el préstamo, con cantidad válida.
     * @return array<int, array{0: ProductLoanItem, 1: int}>
     */
    private function pendingLines(ProductLoan $loan, array $lines): array
    {
        $items = $loan->items()->with('product')->lockForUpdate()->get()->keyBy('id');
        $out   = [];
        foreach ($lines as $itemId => $qty) {
            $qty  = (int) $qty;
            $item = $items->get((int) $itemId);
            if (! $item || $qty <= 0) {
                continue;
            }
            if ($qty > $item->pending_qty) {
                throw ValidationException::withMessages([
                    'items' => "De «{$item->product?->name}» solo quedan {$item->pending_qty} pendientes.",
                ]);
            }
            $out[] = [$item, $qty];
        }
        if (! $out) {
            throw ValidationException::withMessages(['items' => 'Indica la cantidad de al menos un repuesto.']);
        }

        return $out;
    }

    private function settlement(ProductLoanItem $item, string $type, int $qty, ?int $saleId = null): void
    {
        ProductLoanSettlement::create([
            'product_loan_item_id' => $item->id,
            'type'                 => $type,
            'quantity'             => $qty,
            'sale_id'              => $saleId,
            'user_id'              => auth()->id(),
        ]);
    }

    /** Movimiento de inventario del préstamo + total de la empresa. */
    private function move(ProductLoan $loan, Product $product, string $type, int $qty, string $notes): void
    {
        InventoryMovement::create([
            'company_id'    => $loan->company_id,
            'warehouse_id'  => $loan->warehouse_id,
            'branch_id'     => $loan->branch_id,
            'product_id'    => $product->id,
            'user_id'       => auth()->id(),
            'type'          => $type,
            'quantity'      => $qty,
            'unit_cost'     => $product->cost,
            'reference'     => $loan->code,
            'notes'         => $notes,
            'movement_date' => now(),
        ]);

        $type === 'out'
            ? Product::whereKey($product->id)->decrement('current_stock', $qty)
            : Product::whereKey($product->id)->increment('current_stock', $qty);
    }

    private function nextLoanCode(int $companyId): string
    {
        $count = ProductLoan::withTrashed()->withoutGlobalScopes()->where('company_id', $companyId)->count() + 1;

        return 'PRES-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }
}
