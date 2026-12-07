<?php

namespace App\Services\Pricing;

use App\Models\Company;
use App\Models\Inventory\ProductPriceChange;
use App\Models\Pricing\PriceObservation;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Análisis de precios: dónde está tu precio frente a la competencia y a qué
 * costo te venden tus proveedores (compras reales + cotizaciones).
 *
 *  - Competencia: último precio de cada tienda en los últimos COMPETITION_DAYS.
 *  - Proveedores: último costo por proveedor, de compras y de cotizaciones.
 *  - Sugerido: promedio de la competencia, nunca bajo costo × (1 + margen
 *    mínimo), redondeado al paso del POS. Sin competencia pero con margen
 *    apretado: el piso.
 */
class PriceIntelService
{
    public const COMPETITION_DAYS = 90;
    public const QUOTE_DAYS = 180;
    public const DEFAULT_MIN_MARGIN = 15.0;
    /** "Estás caro": más de este % sobre el promedio de la competencia. */
    public const EXPENSIVE_PCT = 10.0;

    public const FLAGS = [
        'expensive' => ['label' => 'Estás caro',              'color' => 'danger',  'icon' => 'arrow-up-circle'],
        'cheap'     => ['label' => 'Podrías subir',           'color' => 'info',    'icon' => 'arrow-down-circle'],
        'margin'    => ['label' => 'Margen apretado',         'color' => 'warning', 'icon' => 'exclamation-triangle'],
        'supplier'  => ['label' => 'Proveedor más barato',    'color' => 'success', 'icon' => 'truck'],
    ];

    public function minMargin(?Company $company = null): float
    {
        $company ??= auth()->user()?->getCurrentCompany();
        $v = $company?->min_margin_pct;

        return $v === null ? self::DEFAULT_MIN_MARGIN : (float) $v;
    }

    /**
     * Una fila por producto que tiene competencia o proveedores con datos.
     * Si $onlyIds se pasa, solo esos productos.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function overview(?array $onlyIds = null): Collection
    {
        $competition = $this->competitionMap($onlyIds);
        $suppliers   = $this->supplierMap($onlyIds);
        $ids = array_values(array_unique(array_merge(array_keys($competition), array_keys($suppliers))));
        if (! $ids) {
            return collect();
        }

        $company = auth()->user()?->getCurrentCompany();
        $min     = $this->minMargin($company);
        $step    = $company?->posRoundingStep() ?? 0.5;

        return Product::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'code', 'sku', 'price', 'cost', 'unit'])
            ->map(fn (Product $p) => $this->row($p, $competition[$p->id] ?? null, $suppliers[$p->id] ?? [], $min, $step))
            ->values();
    }

    /** Resumen completo de un producto (ficha web y app). */
    public function forProduct(Product $product): array
    {
        $row = $this->overview([$product->id])->first()
            ?? $this->row($product, null, [], $this->minMargin(), auth()->user()?->getCurrentCompany()?->posRoundingStep() ?? 0.5);

        $row['observations'] = PriceObservation::with(['competitor', 'supplier', 'user'])
            ->where('product_id', $product->id)
            ->latest('observed_at')->latest('id')->limit(30)->get()
            ->map(fn (PriceObservation $o) => [
                'id'          => $o->id,
                'type'        => $o->source_type,
                'source'      => $o->source_name,
                'price'       => (float) $o->price,
                'observed_at' => $o->observed_at->toDateString(),
                'photo_url'   => $o->photo_url,
                'notes'       => $o->notes,
                'user'        => $o->user?->name,
            ])->all();

        return $row;
    }

    /** Solo las filas con alguna alerta, las más graves primero. */
    public function alerts(): Collection
    {
        $weight = ['expensive' => 0, 'margin' => 1, 'supplier' => 2, 'cheap' => 3];

        return $this->overview()
            ->filter(fn ($r) => $r['flags'])
            ->sortBy(fn ($r) => [min(array_map(fn ($f) => $weight[$f], $r['flags'])), -abs($r['position_pct'] ?? 0)])
            ->values();
    }

    /** Aplica un precio (el sugerido) y lo deja en el historial como "Análisis de precios". */
    public function applyPrice(Product $product, float $price): Product
    {
        ProductPriceChange::withSource('analisis', fn () => $product->update(['price' => round($price, 2)]));

        return $product->refresh();
    }

    // ── Cálculo ────────────────────────────────────────────────────

    private function row(Product $p, ?array $comp, array $sups, float $minMargin, float $step): array
    {
        $price = (float) $p->price;

        // Proveedores: el último comprado y el más barato (compra o cotización).
        $last = collect($sups)->where('origin', 'purchase')->sortByDesc('date')->first();
        $cheapest = collect($sups)->sortBy('cost')->first();
        $cost = $last['cost'] ?? (float) $p->cost;
        $savings = ($last && $cheapest && $cheapest['cost'] < $last['cost'] - 0.005 && $cheapest['key'] !== $last['key'])
            ? round($last['cost'] - $cheapest['cost'], 2) : 0.0;

        $floor = $cost > 0 ? $cost * (1 + $minMargin / 100) : 0.0;
        $position = ($comp && $comp['avg'] > 0) ? round(($price - $comp['avg']) / $comp['avg'] * 100, 1) : null;

        $flags = [];
        if ($position !== null && $position > self::EXPENSIVE_PCT) {
            $flags[] = 'expensive';
        }
        if ($cost > 0 && $price < $floor - 0.005) {
            $flags[] = 'margin';
        }
        if ($savings > 0) {
            $flags[] = 'supplier';
        }

        // Sugerido: promedio de la competencia sin bajar del piso; sin
        // competencia, el piso si el margen está apretado.
        $suggested = null;
        if ($comp) {
            $suggested = $this->roundTo(max($comp['avg'], $floor), $step, $floor);
        } elseif (in_array('margin', $flags, true)) {
            $suggested = $this->roundTo($floor, $step, $floor);
        }
        if ($comp && $price < $comp['min'] - 0.005 && $suggested !== null && $suggested > $price + 0.005) {
            $flags[] = 'cheap';
        }
        if ($suggested !== null && abs($suggested - $price) < 0.005) {
            $suggested = null;   // ya está en el sugerido
        }

        // La competencia vende por debajo de tu piso: bajar el precio no es la
        // salida, hay que bajar el costo. Se explica con el costo que haría falta.
        $note = null;
        if ($comp && $floor > $comp['avg'] + 0.005) {
            $targetCost = round($comp['avg'] / (1 + $minMargin / 100), 2);
            $note = 'Para igualar el promedio de la competencia con tu margen mínimo necesitas un costo de hasta '
                . number_format($targetCost, 2) . '.'
                . ($savings > 0 ? ' ' . $cheapest['name'] . ' te lo ofrece a ' . number_format($cheapest['cost'], 2) . '.' : '');
        }

        return [
            'id'           => $p->id,
            'name'         => $p->name,
            'code'         => $p->code ?: $p->sku,
            'unit'         => $p->unit,
            'price'        => round($price, 2),
            'cost'         => round($cost, 2),
            'margin_pct'   => $cost > 0 ? round(($price - $cost) / $cost * 100, 1) : null,
            'min_margin'   => $minMargin,
            'competition'  => $comp,
            'position_pct' => $position,
            'suppliers'    => array_values(collect($sups)->sortBy('cost')->map(fn ($s) => array_diff_key($s, ['key' => 1]))->all()),
            'last_supplier'=> $last ? array_diff_key($last, ['key' => 1]) : null,
            'cheapest'     => $cheapest ? array_diff_key($cheapest, ['key' => 1]) : null,
            'savings'      => $savings,
            'suggested'    => $suggested,
            'suggested_margin_pct' => ($suggested !== null && $cost > 0) ? round(($suggested - $cost) / $cost * 100, 1) : null,
            'flags'        => $flags,
            'note'         => $note,
        ];
    }

    /** Redondea al paso del POS; si queda bajo el piso, hacia arriba. */
    private function roundTo(float $v, float $step, float $floor): float
    {
        if ($step <= 0) {
            return round($v, 2);
        }
        $r = round($v / $step) * $step;
        if ($r < $floor - 0.005) {
            $r = ceil($floor / $step) * $step;
        }

        return round($r, 2);
    }

    /**
     * product_id => [min, avg, max, count, last_date, stores: [{name, price, date}]]
     * con el último precio de cada tienda en el período.
     */
    private function competitionMap(?array $onlyIds): array
    {
        $rows = PriceObservation::with('competitor:id,name')
            ->where('source_type', 'competitor')
            ->whereDate('observed_at', '>=', now()->subDays(self::COMPETITION_DAYS))
            ->when($onlyIds, fn ($q) => $q->whereIn('product_id', $onlyIds))
            ->orderByDesc('observed_at')->orderByDesc('id')
            ->get(['id', 'product_id', 'competitor_id', 'price', 'observed_at']);

        $out = [];
        foreach ($rows->groupBy('product_id') as $pid => $obs) {
            $latest = $obs->unique('competitor_id');   // ya viene del más nuevo al más viejo
            $prices = $latest->pluck('price')->map(fn ($v) => (float) $v);
            $out[$pid] = [
                'min'       => round($prices->min(), 2),
                'avg'       => round($prices->avg(), 2),
                'max'       => round($prices->max(), 2),
                'count'     => $prices->count(),
                'last_date' => $obs->first()->observed_at->toDateString(),
                'stores'    => $latest->map(fn ($o) => [
                    'name'  => $o->competitor?->name ?? 'Competencia',
                    'price' => (float) $o->price,
                    'date'  => $o->observed_at->toDateString(),
                ])->sortBy('price')->values()->all(),
            ];
        }

        return $out;
    }

    /**
     * product_id => [ {key, supplier_id, name, cost, date, origin: purchase|quote} ]
     * con el dato más nuevo de cada proveedor (compra o cotización).
     */
    private function supplierMap(?array $onlyIds): array
    {
        $companyId = auth()->user()?->getCurrentCompany()?->id;

        $purchases = DB::table('purchase_items as pi')
            ->join('purchases as pu', 'pu.id', '=', 'pi.purchase_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->whereNull('pu.deleted_at')
            ->whereNotNull('pu.supplier_id')
            ->when($companyId, fn ($q) => $q->where('pu.company_id', $companyId))
            ->when($onlyIds, fn ($q) => $q->whereIn('pi.product_id', $onlyIds))
            ->orderByDesc('pu.purchase_date')->orderByDesc('pi.id')
            ->get(['pi.product_id', 'pu.supplier_id', 's.name', 'pi.unit_cost', 'pu.purchase_date'])
            ->map(fn ($r) => [
                'product_id' => $r->product_id, 'key' => 's' . $r->supplier_id, 'supplier_id' => $r->supplier_id,
                'name' => $r->name ?? 'Proveedor', 'cost' => (float) $r->unit_cost,
                'date' => substr((string) $r->purchase_date, 0, 10), 'origin' => 'purchase',
            ]);

        $quotes = PriceObservation::with('supplier:id,name')
            ->where('source_type', 'supplier_quote')
            ->whereDate('observed_at', '>=', now()->subDays(self::QUOTE_DAYS))
            ->when($onlyIds, fn ($q) => $q->whereIn('product_id', $onlyIds))
            ->get(['id', 'product_id', 'supplier_id', 'price', 'observed_at'])
            ->map(fn ($o) => [
                'product_id' => $o->product_id, 'key' => 's' . $o->supplier_id, 'supplier_id' => $o->supplier_id,
                'name' => $o->supplier?->name ?? 'Proveedor', 'cost' => (float) $o->price,
                'date' => $o->observed_at->toDateString(), 'origin' => 'quote',
            ]);

        $out = [];
        foreach ($purchases->concat($quotes)->groupBy('product_id') as $pid => $items) {
            // Por proveedor, el dato más nuevo; la última COMPRA se guarda aparte
            // (sirve para saber a quién se le compra hoy).
            $bySupplier = $items->sortByDesc('date')->unique('key');
            $lastPurchase = $items->where('origin', 'purchase')->sortByDesc('date')->first();
            $list = $bySupplier->values()->all();
            if ($lastPurchase && ! $bySupplier->contains(fn ($s) => $s['key'] === $lastPurchase['key'] && $s['origin'] === 'purchase')) {
                // El proveedor actual tiene una cotización más nueva: igual cuenta su última compra.
                $list[] = $lastPurchase;
            }
            $out[$pid] = array_map(fn ($s) => array_diff_key($s, ['product_id' => 1]), $list);
        }

        return $out;
    }
}
