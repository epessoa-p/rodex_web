<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sales\ProductLoan;
use App\Models\Sales\ProductLoanItem;
use App\Models\Warehouse;
use App\Services\Sales\ProductLoanService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Préstamos de repuestos desde la app (misma lógica que el web:
 * ProductLoanService). Scoped por empresa con el global scope.
 */
class ProductLoanController extends Controller
{
    public function __construct(private ProductLoanService $loans)
    {
    }

    /** ?status=pending|overdue|closed (por defecto pending) & q= */
    public function index(Request $request)
    {
        if (! ProductLoan::ready()) {
            return response()->json(['data' => [], 'counts' => ['pending' => 0, 'overdue' => 0]]);
        }

        $status = in_array($request->status, ['pending', 'overdue', 'closed'], true) ? $request->status : 'pending';
        $q      = trim((string) $request->q);

        $loans = ProductLoan::with('items.product')
            ->when($status === 'pending', fn ($b) => $b->pending())
            ->when($status === 'overdue', fn ($b) => $b->overdue())
            ->when($status === 'closed', fn ($b) => $b->where('status', 'closed'))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('borrower_name', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%")
                ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', "%{$q}%"))))
            ->orderByRaw($status === 'closed' ? 'closed_at DESC' : 'due_date IS NULL, due_date ASC, loan_date ASC')
            ->limit(100)->get();

        return response()->json([
            'data'   => $loans->map(fn ($l) => $this->payload($l))->values(),
            'counts' => [
                'pending' => ProductLoan::pending()->count(),
                'overdue' => ProductLoan::overdue()->count(),
            ],
        ]);
    }

    public function show(ProductLoan $loan)
    {
        $loan->load(['items.product', 'items.settlements.sale', 'warehouse']);

        return response()->json(['data' => $this->payload($loan, true)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'warehouse_id'       => 'nullable|integer',
            'borrower_type'      => 'required|in:client,mechanic',
            'borrower_id'        => 'required|integer',
            'due_date'           => 'nullable|date|after_or_equal:today',
            'notes'              => 'nullable|string|max:1000',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity'   => 'required|integer|min:1',
        ]);

        return $this->attempt(function () use ($request, $data) {
            $loan = $this->loans->create([
                'company_id'   => $request->attributes->get('tenant_company')->id,
                'warehouse_id' => $data['warehouse_id'] ?? $this->loans->defaultWarehouseId(),
                'client_id'    => $data['borrower_type'] === 'client' ? $data['borrower_id'] : null,
                'mechanic_id'  => $data['borrower_type'] === 'mechanic' ? $data['borrower_id'] : null,
                'due_date'     => $data['due_date'] ?? null,
                'notes'        => $data['notes'] ?? null,
                'items'        => $data['items'],
            ]);

            return response()->json(['data' => $this->payload($loan->load('warehouse'), true)], 201);
        });
    }

    /** items: [{item_id, quantity}] */
    public function settleReturn(Request $request, ProductLoan $loan)
    {
        $data = $request->validate([
            'items'            => 'required|array|min:1',
            'items.*.item_id'  => 'required|integer',
            'items.*.quantity' => 'required|integer|min:0',
        ]);

        return $this->attempt(function () use ($loan, $data) {
            $lines = collect($data['items'])->mapWithKeys(fn ($i) => [$i['item_id'] => $i['quantity']])->all();
            $this->loans->settleReturn($loan, $lines);

            return $this->show($loan->fresh());
        });
    }

    /** items: [{item_id, quantity, unit_price?}], client_id, sale_type, method, due_date */
    public function settleSale(Request $request, ProductLoan $loan)
    {
        $data = $request->validate([
            'items'              => 'required|array|min:1',
            'items.*.item_id'    => 'required|integer',
            'items.*.quantity'   => 'required|integer|min:0',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'client_id'          => 'nullable|integer',
            'sale_type'          => 'required|in:cash,credit',
            'method'             => 'nullable|string|max:20',
            'due_date'           => 'nullable|date|after_or_equal:today',
        ]);

        return $this->attempt(function () use ($loan, $data) {
            $lines = collect($data['items'])->mapWithKeys(fn ($i) => [$i['item_id'] => [
                'quantity' => $i['quantity'], 'unit_price' => $i['unit_price'] ?? null,
            ]])->all();

            $sale = $this->loans->settleSale($loan, $lines, [
                'client_id' => $data['client_id'] ?? null,
                'sale_type' => $data['sale_type'],
                'method'    => $data['method'] ?? null,
                'due_date'  => $data['due_date'] ?? null,
            ]);

            $loan = $loan->fresh(['items.product', 'items.settlements.sale', 'warehouse']);

            return response()->json(['data' => $this->payload($loan, true), 'sale' => [
                'id' => $sale->id, 'code' => $sale->code, 'total' => (float) $sale->total,
            ]]);
        });
    }

    /** Mecánicos y clientes para "¿Quién se lo lleva?". */
    public function borrowers(Request $request)
    {
        return response()->json(['data' => $this->loans->borrowers((string) $request->q)]);
    }

    /** Repuestos con stock y ubicación en el almacén del préstamo. */
    public function products(Request $request)
    {
        $wid = (int) ($request->warehouse_id ?: $this->loans->defaultWarehouseId());
        if (! $wid || ! Warehouse::whereKey($wid)->exists()) {
            return response()->json(['message' => 'Elige el almacén.', 'data' => []], 422);
        }

        return response()->json(['data' => $this->loans->products((string) $request->q, $wid), 'warehouse_id' => $wid]);
    }

    /** Errores de negocio → 422 con mensaje legible (y code para la caja cerrada). */
    private function attempt(callable $fn)
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            $errors = $e->errors();

            return response()->json(array_filter([
                'message' => collect($errors)->flatten()->first() ?? 'Datos inválidos.',
                'errors'  => $errors,
                'code'    => isset($errors[ProductLoanService::CASH_SESSION_KEY]) ? 'cash_session_required' : null,
            ]), 422);
        }
    }

    private function payload(ProductLoan $l, bool $full = false): array
    {
        $data = [
            'id'             => $l->id,
            'code'           => $l->code,
            'borrower_type'  => $l->mechanic_id ? 'mechanic' : 'client',
            'borrower_label' => $l->borrower_type,
            'borrower_name'  => $l->borrower_name,
            'borrower_phone' => $l->borrower_phone,
            'whatsapp_phone' => $l->whatsapp_phone,
            'client_id'      => $l->client_id,
            'status'         => $l->status,
            'status_label'   => $l->status_label,
            'overdue'        => $l->isOverdue(),
            'loan_date'      => $l->loan_date?->toIso8601String(),
            'due_date'       => $l->due_date?->toDateString(),
            'closed_at'      => $l->closed_at?->toIso8601String(),
            'days_out'       => $l->days_out,
            'pending_qty'    => $l->pending_qty,
            'pending_value'  => round($l->pending_value, 2),
            'notes'          => $l->notes,
            'items'          => $l->items->map(fn (ProductLoanItem $i) => [
                'id'           => $i->id,
                'product_id'   => $i->product_id,
                'name'         => $i->product?->name,
                'code'         => $i->product?->code ?: $i->product?->sku,
                'quantity'     => $i->quantity,
                'returned_qty' => $i->returned_qty,
                'sold_qty'     => $i->sold_qty,
                'pending_qty'  => $i->pending_qty,
                'unit_price'   => (float) $i->unit_price,
            ])->values(),
        ];

        if ($full) {
            $data['warehouse'] = $l->warehouse?->name;
            $data['settlements'] = $l->items->flatMap(fn (ProductLoanItem $i) => $i->settlements->map(fn ($s) => [
                'type'       => $s->type,
                'quantity'   => $s->quantity,
                'product'    => $i->product?->name,
                'sale_id'    => $s->sale_id,
                'sale_code'  => $s->sale?->code,
                'created_at' => $s->created_at?->toIso8601String(),
            ]))->sortByDesc('created_at')->values();
        }

        return $data;
    }
}
