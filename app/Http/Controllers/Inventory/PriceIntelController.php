<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Pricing\Competitor;
use App\Models\Pricing\PriceObservation;
use App\Models\Product;
use App\Models\Purchases\Supplier;
use App\Services\Pricing\PriceIntelService;
use App\Services\Pricing\PriceRetention;
use App\Support\PricePermission;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Análisis de precios: competencia y proveedores (ver PriceIntelService). */
class PriceIntelController extends Controller
{
    public function __construct(private PriceIntelService $intel)
    {
    }

    public function index(Request $request)
    {
        abort_unless(Competitor::ready(), 503, 'Falta aplicar el SQL de Análisis de precios (20261205_price_intel.sql).');
        PriceRetention::maybeRun(auth()->user()->getCurrentCompany());   // limpieza diaria de precios antiguos

        $tab = in_array($request->tab, ['alerts', 'products', 'suppliers', 'observations', 'competitors'], true) ? $request->tab : 'alerts';
        $q   = trim((string) $request->q);

        $rows = $this->intel->overview();
        $kpis = [
            'with_competition' => $rows->whereNotNull('competition')->count(),
            'expensive'        => $rows->filter(fn ($r) => in_array('expensive', $r['flags'], true))->count(),
            'cheap'            => $rows->filter(fn ($r) => in_array('cheap', $r['flags'], true))->count(),
            'margin'           => $rows->filter(fn ($r) => in_array('margin', $r['flags'], true))->count(),
            'savings'          => $rows->sum('savings'),
        ];

        $list = match ($tab) {
            'alerts'    => $this->intel->alerts(),
            'products'  => $rows->whereNotNull('competition')->values(),
            'suppliers' => $rows->filter(fn ($r) => count($r['suppliers']) > 0)->values(),
            default     => collect(),
        };
        if ($q !== '') {
            $list = $list->filter(fn ($r) => str_contains(mb_strtolower($r['name'] . ' ' . $r['code']), mb_strtolower($q)))->values();
        }

        $observations = $tab === 'observations'
            ? PriceObservation::with(['product', 'competitor', 'supplier', 'user'])
                ->when($request->competitor_id, fn ($b) => $b->where('competitor_id', $request->competitor_id))
                ->when($q !== '', fn ($b) => $b->whereHas('product', fn ($p) => $p->where('name', 'like', "%{$q}%")))
                ->latest('observed_at')->latest('id')->paginate(30)->withQueryString()
            : null;

        $u = auth()->user();
        $co = $u->getCurrentCompany();

        return view('inventory.price-intel.index', [
            'tab'          => $tab,
            'q'            => $q,
            'kpis'         => $kpis,
            'list'         => $list,
            'observations' => $observations,
            'competitors'  => Competitor::withCount('observations')->orderBy('name')->get(),
            'suppliers'    => Supplier::orderBy('name')->get(['id', 'name']),
            'minMargin'    => $this->intel->minMargin($co),
            'canCapture'   => $u->is_super_admin || $u->hasPermissionInCompany('price-intel.capture', $co),
            'canApply'     => $this->canApply(),
        ]);
    }

    /** Aplica el precio (sugerido o el que ajustó el usuario). */
    public function apply(Request $request, Product $product)
    {
        abort_unless($this->canApply(), 403, PricePermission::DENIED);
        $data = $request->validate(['price' => 'required|numeric|min:0.01']);

        $old = (float) $product->price;
        $this->intel->applyPrice($product, (float) $data['price']);

        return back()->with('success', "Precio de «{$product->name}» actualizado: "
            . money($old) . ' → ' . money($product->price) . '.');
    }

    /** Registrar un precio desde la web (la captura principal es la app). */
    public function storeObservation(Request $request)
    {
        $data = $this->validateObservation($request);
        unset($data['photo']);
        $data['observed_at'] ??= today()->toDateString();
        $data['photo_path'] = $request->hasFile('photo')
            ? $request->file('photo')->store('company/' . auth()->user()->getCurrentCompany()->id . '/price-intel', 'public')
            : null;
        if (($data['brand_id'] ?? null) !== null && ! \App\Models\Pricing\MarketCell::ready()) {
            unset($data['brand_id']); // SQL del tablero aún sin correr
        }
        $obs = PriceObservation::create($data + [
            'company_id' => auth()->user()->getCurrentCompany()->id,
            'user_id'    => auth()->id(),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['id' => $obs->id], 201);
        }

        return back()->with('success', 'Precio registrado.');
    }

    public function destroyObservation(PriceObservation $observation)
    {
        if ($observation->photo_path) {
            Storage::disk('public')->delete($observation->photo_path);
        }
        $observation->delete();

        return back()->with('success', 'Registro eliminado.');
    }

    public function storeCompetitor(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:150',
            'location' => 'nullable|string|max:255',
            'notes'    => 'nullable|string|max:500',
        ]);
        Competitor::create($data + ['company_id' => auth()->user()->getCurrentCompany()->id, 'active' => true]);

        return back()->with('success', 'Competidor agregado.');
    }

    public function updateCompetitor(Request $request, Competitor $competitor)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:150',
            'location' => 'nullable|string|max:255',
            'notes'    => 'nullable|string|max:500',
            'active'   => 'nullable|boolean',
        ]);
        $competitor->update($data + ['active' => $request->boolean('active')]);

        return back()->with('success', 'Competidor actualizado.');
    }

    /** Margen mínimo (%) para el precio sugerido. */
    public function settings(Request $request)
    {
        abort_unless($this->canApply(), 403, PricePermission::DENIED);
        $data = $request->validate(['min_margin_pct' => 'required|numeric|min:0|max:500']);
        auth()->user()->getCurrentCompany()->update(['min_margin_pct' => $data['min_margin_pct']]);

        return back()->with('success', 'Margen mínimo actualizado a ' . rtrim(rtrim(number_format($data['min_margin_pct'], 2), '0'), '.') . ' %.');
    }

    /** Mercado → Configuración: margen mínimo y limpieza de precios antiguos. */
    public function config()
    {
        abort_unless(Competitor::ready(), 503, 'Falta aplicar el SQL de Análisis de precios (20261205_price_intel.sql).');
        abort_unless($this->canApply(), 403, PricePermission::DENIED);
        abort_unless(PriceRetention::ready(), 503, 'Falta aplicar el SQL de configuración de Mercado (20261217_price_retention.sql).');

        $co = auth()->user()->getCurrentCompany();

        return view('inventory.price-intel.config', [
            'minMargin' => $this->intel->minMargin($co),
            'retention' => PriceRetention::months($co),
            'options'   => PriceRetention::OPTIONS,
            'previews'  => PriceRetention::previewAll($co),
            'current'   => PriceRetention::preview($co),
            'total'     => \Illuminate\Support\Facades\DB::table('price_observations')->where('company_id', $co->id)->count(),
            'oldest'    => \Illuminate\Support\Facades\DB::table('price_observations')->where('company_id', $co->id)->min('observed_at'),
        ]);
    }

    public function configUpdate(Request $request)
    {
        abort_unless($this->canApply() && PriceRetention::ready(), 403, PricePermission::DENIED);
        $data = $request->validate([
            'min_margin_pct'         => 'required|numeric|min:0|max:500',
            'price_retention_months' => ['nullable', Rule::in(array_filter(array_keys(PriceRetention::OPTIONS)))],
        ], [
            'price_retention_months.in' => 'Elige una de las opciones de la lista.',
        ]);

        $co = auth()->user()->getCurrentCompany();
        $co->update([
            'min_margin_pct'         => $data['min_margin_pct'],
            'price_retention_months' => ($data['price_retention_months'] ?? null) ?: null,
        ]);

        $msg = 'Configuración guardada.';
        $p = PriceRetention::preview($co);
        if ($p['total'] > 0) {
            $msg .= ' Hay ' . number_format($p['total'], 0, ',', '.') . ' registros anteriores al '
                . Carbon::parse($p['cutoff'])->format('d/m/Y') . ': se borrarán en la limpieza automática de hoy, o puedes usar «Limpiar ahora».';
        }

        return redirect()->route('price-intel.config')->with('success', $msg);
    }

    public function purgeNow()
    {
        abort_unless($this->canApply() && PriceRetention::ready(), 403, PricePermission::DENIED);
        $co = auth()->user()->getCurrentCompany();
        if (! PriceRetention::months($co)) {
            return back()->with('error', 'Primero elige y guarda cuánto tiempo guardar los registros.');
        }
        $n = PriceRetention::purge($co);

        return redirect()->route('price-intel.config')->with('success', $n > 0
            ? 'Se borraron ' . number_format($n, 0, ',', '.') . ' registros antiguos.'
            : 'No había registros antiguos para borrar.');
    }

    private function validateObservation(Request $request): array
    {
        $cid = auth()->user()->getCurrentCompany()->id;

        return $request->validate([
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
    }

    private function canApply(): bool
    {
        $u = auth()->user();

        return ($u->is_super_admin || $u->hasPermissionInCompany('price-intel.apply', $u->getCurrentCompany()))
            && PricePermission::allowed($u);
    }
}
