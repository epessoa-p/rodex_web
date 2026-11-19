<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Sales\ProductLoan;
use App\Models\Warehouse;
use App\Services\Sales\ProductLoanService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Préstamos de repuestos a mecánicos o clientes (ver ProductLoanService). */
class ProductLoanController extends Controller
{
    public function __construct(private ProductLoanService $loans)
    {
    }

    public function index(Request $request)
    {
        abort_unless(ProductLoan::ready(), 503, 'Falta aplicar el SQL de préstamos (20261118_product_loans.sql).');

        $tab = in_array($request->tab, ['pending', 'overdue', 'closed'], true) ? $request->tab : 'pending';
        $q   = trim((string) $request->q);

        $loans = ProductLoan::with('items.product')
            ->when($tab === 'pending', fn ($b) => $b->pending())
            ->when($tab === 'overdue', fn ($b) => $b->overdue())
            ->when($tab === 'closed', fn ($b) => $b->where('status', 'closed'))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('borrower_name', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%")
                ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', "%{$q}%"))))
            ->orderByRaw($tab === 'closed' ? 'closed_at DESC' : 'due_date IS NULL, due_date ASC, loan_date ASC')
            ->paginate(25)->withQueryString();

        $counts = [
            'pending' => ProductLoan::pending()->count(),
            'overdue' => ProductLoan::overdue()->count(),
        ];
        $pendingValue = ProductLoan::pending()->with('items')->get()->sum('pending_value');

        return view('sales.loans.index', compact('loans', 'tab', 'q', 'counts', 'pendingValue'));
    }

    public function create()
    {
        abort_unless(ProductLoan::ready(), 503, 'Falta aplicar el SQL de préstamos (20261118_product_loans.sql).');

        $warehouseId = (int) old('warehouse_id', $this->loans->defaultWarehouseId());

        // Si volvió con error (p. ej. stock insuficiente), se restaura lo elegido.
        $oldBorrower = null;
        if (old('borrower_type') === 'client' && ($c = Client::find(old('borrower_id')))) {
            $oldBorrower = ['type' => 'client', 'id' => $c->id, 'name' => $c->full_name, 'phone' => $c->phone, 'detail' => 'Cliente'];
        } elseif (old('borrower_type') === 'mechanic' && ($m = \App\Models\Workshop\Mechanic::find(old('borrower_id')))) {
            $oldBorrower = ['type' => 'mechanic', 'id' => $m->id, 'name' => $m->name, 'phone' => $m->phone, 'detail' => 'Mecánico'];
        }
        $oldLines = [];
        foreach ((array) old('items', []) as $it) {
            $p = \App\Models\Product::with(\App\Models\Product::locationsReady() ? ['locations'] : [])->find($it['product_id'] ?? 0);
            if ($p) {
                $oldLines[] = ['id' => $p->id, 'name' => $p->name, 'code' => $p->code ?: $p->sku,
                    'stock' => $warehouseId ? (float) $p->stockInWarehouse($warehouseId) : 0,
                    'location' => $p->locationIn($warehouseId ?: null), 'qty' => (int) ($it['quantity'] ?? 1)];
            }
        }

        return view('sales.loans.create', [
            'warehouses'       => Warehouse::where('active', true)->orderBy('name')->get(['id', 'name']),
            'defaultWarehouse' => $warehouseId,
            'oldBorrower'      => $oldBorrower,
            'oldLines'         => $oldLines,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'warehouse_id'       => 'required|integer',
            'borrower_type'      => 'required|in:client,mechanic',
            'borrower_id'        => 'required|integer',
            'due_date'           => 'nullable|date|after_or_equal:today',
            'notes'              => 'nullable|string|max:1000',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity'   => 'required|integer|min:1',
        ], [
            'items.required'          => 'Agrega al menos un repuesto.',
            'borrower_id.required'    => 'Elige quién se lleva el repuesto.',
            'due_date.after_or_equal' => 'La fecha de devolución no puede ser anterior a hoy.',
        ]);

        try {
            $loan = $this->loans->create([
                'company_id'   => auth()->user()->getCurrentCompany()?->id,
                'warehouse_id' => $data['warehouse_id'],
                'client_id'    => $data['borrower_type'] === 'client' ? $data['borrower_id'] : null,
                'mechanic_id'  => $data['borrower_type'] === 'mechanic' ? $data['borrower_id'] : null,
                'due_date'     => $data['due_date'] ?? null,
                'notes'        => $data['notes'] ?? null,
                'items'        => $data['items'],
            ]);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('loans.show', $loan)->with('success', "Préstamo {$loan->code} registrado.");
    }

    public function show(ProductLoan $loan)
    {
        $loan->load(['items.product', 'items.settlements.sale', 'items.settlements.user', 'client', 'mechanic', 'warehouse', 'user']);

        $company = auth()->user()->getCurrentCompany();

        return view('sales.loans.show', [
            'loan'         => $loan,
            'canCredit'    => (bool) $company?->allowsCreditSales(),
            'methods'      => $company ? $company->paymentMethods() : ['efectivo'],
            'cashOpen'     => (bool) $this->loans->hasOpenCash(),
        ]);
    }

    /** Devolvió: items[item_id] = cantidad. */
    public function settleReturn(Request $request, ProductLoan $loan)
    {
        $data = $request->validate(['items' => 'required|array']);

        try {
            $this->loans->settleReturn($loan, $data['items']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Devolución registrada: el repuesto volvió al stock.');
    }

    /** Lo usó: items[item_id][quantity|unit_price] → venta. */
    public function settleSale(Request $request, ProductLoan $loan)
    {
        $data = $request->validate([
            'items'              => 'required|array',
            'items.*.quantity'   => 'nullable|integer|min:0',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'client_id'          => 'nullable|integer',
            'sale_type'          => 'required|in:cash,credit',
            'method'             => 'nullable|string|max:20',
            'due_date'           => 'nullable|date|after_or_equal:today',
        ]);

        try {
            $sale = $this->loans->settleSale($loan, $data['items'], [
                'client_id' => $data['client_id'] ?? null,
                'sale_type' => $data['sale_type'],
                'method'    => $data['method'] ?? null,
                'due_date'  => $data['due_date'] ?? null,
            ]);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return back()->with('success', "Venta {$sale->code} registrada con lo que usó.")
            ->with('loan_sale_id', $sale->id);
    }

    /** JSON: mecánicos y clientes para el selector "¿Quién se lo lleva?". */
    public function borrowers(Request $request)
    {
        return response()->json(['data' => $this->loans->borrowers((string) $request->q)]);
    }

    /** JSON: repuestos con stock en el almacén elegido. */
    public function products(Request $request)
    {
        $wid = (int) $request->warehouse_id;
        abort_unless(Warehouse::whereKey($wid)->exists(), 422);

        return response()->json(['data' => $this->loans->products((string) $request->q, $wid)]);
    }

    /** JSON: clientes (para elegir a quién se vende cuando lo usó un mecánico). */
    public function clients(Request $request)
    {
        $q = trim((string) $request->q);

        return response()->json(['data' => Client::where('active', true)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('full_name', 'like', "%{$q}%")->orWhere('id_number', 'like', "%{$q}%")))
            ->orderBy('full_name')->limit(15)->get(['id', 'full_name', 'id_number', 'phone'])]);
    }
}
