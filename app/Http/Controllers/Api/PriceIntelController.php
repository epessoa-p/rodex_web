<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pricing\Competitor;
use App\Models\Pricing\PriceObservation;
use App\Models\Product;
use App\Models\Purchases\Supplier;
use App\Services\Pricing\PriceIntelService;
use App\Support\PricePermission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Análisis de precios desde la app: captura rápida y resumen por producto. */
class PriceIntelController extends Controller
{
    public function __construct(private PriceIntelService $intel)
    {
    }

    /** Tiendas y proveedores para el formulario; los últimos usados primero. */
    public function sources(Request $request)
    {
        $cid = $request->attributes->get('tenant_company')->id;
        $recent = PriceObservation::where('user_id', auth()->id())
            ->latest('id')->limit(50)->get(['competitor_id', 'supplier_id']);
        $rank = fn ($ids) => array_flip(array_values(array_unique(array_filter($ids))));
        $cRank = $rank($recent->pluck('competitor_id')->all());
        $sRank = $rank($recent->pluck('supplier_id')->all());

        return response()->json([
            'competitors' => Competitor::where('company_id', $cid)->where('active', true)->orderBy('name')->get(['id', 'name', 'location'])
                ->sortBy(fn ($c) => [$cRank[$c->id] ?? 999, $c->name])->values(),
            'suppliers'   => Supplier::where('company_id', $cid)->orderBy('name')->get(['id', 'name'])
                ->sortBy(fn ($s) => [$sRank[$s->id] ?? 999, $s->name])->values(),
            // Marca que ofrece la tienda (opcional). Vacía si falta el SQL del tablero.
            'brands'      => \App\Models\Pricing\MarketCell::ready()
                ? \App\Models\Inventory\ProductBrand::where('company_id', $cid)->where('active', true)->orderBy('name')->get(['id', 'name'])
                : [],
        ]);
    }

    public function storeCompetitor(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:150',
            'location' => 'nullable|string|max:255',
        ]);
        $c = Competitor::create($data + [
            'company_id' => $request->attributes->get('tenant_company')->id,
            'active'     => true,
        ]);

        return response()->json(['data' => ['id' => $c->id, 'name' => $c->name, 'location' => $c->location]], 201);
    }

    /** Registra un precio (multipart con foto opcional). Devuelve el resumen del producto. */
    public function storeObservation(Request $request)
    {
        $cid = $request->attributes->get('tenant_company')->id;
        $data = $request->validate([
            'product_id'    => ['required', Rule::exists('products', 'id')->where('company_id', $cid)],
            'source_type'   => ['required', Rule::in(array_keys(PriceObservation::TYPES))],
            'competitor_id' => ['nullable', 'required_if:source_type,competitor', Rule::exists('competitors', 'id')->where('company_id', $cid)],
            'supplier_id'   => ['nullable', 'required_if:source_type,supplier_quote', Rule::exists('suppliers', 'id')->where('company_id', $cid)],
            'brand_id'      => ['nullable', Rule::exists('product_brands', 'id')->where('company_id', $cid)],
            'price'         => ['required', 'numeric', 'min:0.01'],
            'observed_at'   => ['nullable', 'date', 'before_or_equal:today'],
            'notes'         => ['nullable', 'string', 'max:500'],
            'photo'         => ['nullable', 'image', 'max:5120'],
        ], [
            'competitor_id.required_if' => 'Elige la tienda de la competencia.',
            'supplier_id.required_if'   => 'Elige el proveedor.',
        ]);

        PriceObservation::create([
            'company_id'    => $cid,
            'product_id'    => $data['product_id'],
            'source_type'   => $data['source_type'],
            'competitor_id' => $data['source_type'] === 'competitor' ? $data['competitor_id'] : null,
            'supplier_id'   => $data['source_type'] === 'supplier_quote' ? $data['supplier_id'] : null,
            'brand_id'      => $data['brand_id'] ?? null,
            'price'       => $data['price'],
            'observed_at'   => $data['observed_at'] ?? today()->toDateString(),
            'notes'         => $data['notes'] ?? null,
            'photo_path'    => $request->hasFile('photo')
                ? $request->file('photo')->store("company/{$cid}/price-intel", 'public') : null,
            'user_id'       => auth()->id(),
        ]);

        return response()->json(['data' => $this->summary(Product::findOrFail($data['product_id']))], 201);
    }

    public function product(Product $product)
    {
        return response()->json(['data' => $this->summary($product)]);
    }

    public function alerts()
    {
        return response()->json([
            'data'      => $this->intel->alerts()->take(100)->values(),
            'can_apply' => $this->canApply(),
        ]);
    }

    public function apply(Request $request, Product $product)
    {
        if (! $this->canApply()) {
            return response()->json(['message' => PricePermission::DENIED, 'code' => 'permission_denied'], 403);
        }
        $data = $request->validate(['price' => 'required|numeric|min:0.01']);
        $this->intel->applyPrice($product, (float) $data['price']);

        return response()->json(['data' => $this->summary($product->refresh())]);
    }

    private function summary(Product $product): array
    {
        return $this->intel->forProduct($product) + ['can_apply' => $this->canApply()];
    }

    private function canApply(): bool
    {
        $u = auth()->user();
        $co = request()->attributes->get('tenant_company');

        return ($u->is_super_admin || $u->hasPermissionInCompany('price-intel.apply', $co))
            && PricePermission::allowed($u, $co);
    }
}
