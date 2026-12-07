<?php

namespace App\Services\Pricing;

use App\Models\Inventory\ProductBrand;
use App\Models\Pricing\Competitor;
use App\Models\Pricing\MarketCell;
use App\Models\Pricing\PriceObservation;
use App\Models\Product;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tablero de mercado: matriz de precios de la competencia con ejes a elegir
 * (productos, competidores, marcas). Cada celda resume el último precio que
 * cada tienda tiene por producto y marca, más su etiqueta y comentarios.
 *
 * La marca de un precio es la que eligió quien lo registró; si no eligió,
 * se usa la marca del producto.
 */
class MarketBoardService
{
    public const MAX_COLS = 25;

    public function __construct(private int $companyId)
    {
    }

    public static function forCurrentCompany(): self
    {
        return new self(auth()->user()->getCurrentCompany()->id);
    }

    /**
     * @param  array{days?:?int,q?:string,only_data?:bool,page?:int,per_page?:int,cq?:string}  $opt
     */
    public function matrix(string $rowAxis, string $colAxis, array $opt = []): array
    {
        $triples = $this->latestTriples($opt['days'] ?? 90);

        // Celdas con precio
        $cells = [];
        foreach ($triples as $t) {
            $r = $t->{$rowAxis . '_id'};
            $c = $t->{$colAxis . '_id'};
            if (! $r || ! $c) {
                continue;
            }
            $cells[$r . '|' . $c][] = $t;
        }
        $cells = array_map(fn ($list) => $this->summarize($list), $cells);

        $onlyData = $opt['only_data'] ?? true;

        // Filas (paginadas) y columnas (las que más datos tienen, tope MAX_COLS)
        $rowIds = $onlyData ? $triples->pluck($rowAxis . '_id')->filter()->unique()->all() : null;
        $rows = $this->entities($rowAxis, $rowIds, $opt['q'] ?? '');
        $perPage = $opt['per_page'] ?? 30;
        $page = max(1, (int) ($opt['page'] ?? 1));
        $rowsPage = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $colCounts = $triples->pluck($colAxis . '_id')->filter()->countBy();
        $colIds = $onlyData ? $colCounts->keys()->all() : null;
        $cols = $this->entities($colAxis, $colIds, $opt['cq'] ?? '');
        $colsTotal = $cols->count();
        $cols = $cols->sortByDesc(fn ($e) => $colCounts[$e['id']] ?? 0)->take(self::MAX_COLS)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        // Etiquetas y comentarios de las celdas visibles
        $keys = [];
        foreach ($rowsPage->items() as $r) {
            foreach ($cols as $c) {
                $keys[$r['id'] . '|' . $c['id']] = MarketCell::keyFor([$rowAxis => $r['id'], $colAxis => $c['id']]);
            }
        }
        $notes = $this->cellNotes(array_values($keys));

        $grid = [];
        foreach ($keys as $pos => $key) {
            $price = $cells[$pos] ?? null;
            $note  = $notes[$key] ?? null;
            if ($price || $note) {
                $grid[$pos] = ($price ?? ['n' => 0]) + ['flag' => $note['flag'] ?? null,
                    'comments' => $note['comments'] ?? 0, 'open_tasks' => $note['open_tasks'] ?? 0];
            }
        }

        return [
            'rows'       => $rowsPage,
            'cols'       => $cols,
            'cols_total' => $colsTotal,
            'grid'       => $grid,
            'stats'      => [
                'prices'      => $triples->count(),
                'competitors' => $triples->pluck('competitor_id')->unique()->count(),
                'products'    => $triples->pluck('product_id')->unique()->count(),
                'open_tasks'  => $this->openTasks(),
            ],
        ];
    }

    /** Detalle de una celda: precios (historial), etiqueta y comentarios. */
    public function cell(array $dims): array
    {
        $obs = $this->observationsQuery(null)
            ->when(isset($dims['product']), fn ($q) => $q->where('o.product_id', $dims['product']))
            ->when(isset($dims['competitor']), fn ($q) => $q->where('o.competitor_id', $dims['competitor']))
            ->when(isset($dims['brand']), fn ($q) => $q->whereRaw('COALESCE(o.brand_id, pr.brand_id) = ?', [$dims['brand']]))
            ->limit(60)->get();

        $latest = $obs->unique(fn ($t) => $t->product_id . '|' . $t->competitor_id . '|' . $t->brand_id)->values();

        $names = [
            'product'    => Product::withTrashed()->whereIn('id', $obs->pluck('product_id')->push($dims['product'] ?? 0))->pluck('name', 'id'),
            'competitor' => Competitor::withTrashed()->whereIn('id', $obs->pluck('competitor_id')->push($dims['competitor'] ?? 0))->pluck('name', 'id'),
            'brand'      => ProductBrand::withTrashed()->whereIn('id', $obs->pluck('brand_id')->filter()->push($dims['brand'] ?? 0))->pluck('name', 'id'),
        ];
        $users = \App\Models\User::whereIn('id', $obs->pluck('user_id')->filter())->pluck('name', 'id');

        $cell = MarketCell::where('cell_key', MarketCell::keyFor($dims))->with('comments.user')->first();
        $me = auth()->user();

        $product = isset($dims['product']) ? Product::withTrashed()->find($dims['product']) : null;

        return [
            'key'     => MarketCell::keyFor($dims),
            'dims'    => collect($dims)->map(fn ($id, $axis) => ['id' => (int) $id, 'name' => $names[$axis][$id] ?? '—'])->all(),
            'product' => $product ? [
                'id' => $product->id, 'name' => $product->name, 'price' => (float) $product->price,
                'cost' => (float) $product->cost, 'brand_id' => $product->brand_id,
            ] : null,
            'summary' => $latest->isEmpty() ? null : $this->summarize($latest->all()),
            'latest'  => $latest->map(fn ($t) => $this->row($t, $names, $users))->all(),
            'history' => $obs->map(fn ($t) => $this->row($t, $names, $users))->all(),
            'flag'    => $cell?->flag,
            'comments' => $cell ? $cell->comments->map(fn ($c) => [
                'id'      => $c->id,
                'body'    => $c->body,
                'is_task' => $c->is_task,
                'done'    => $c->done_at !== null,
                'user'    => $c->user?->name ?? '—',
                'initials' => $this->initials($c->user?->name),
                'at'      => $c->created_at?->toIso8601String(),
                'ago'     => $c->created_at?->diffForHumans(),
                'mine'    => $c->user_id === $me->id,
            ])->values()->all() : [],
        ];
    }

    /** Crea la celda si no existe (al etiquetar o comentar). */
    public function touchCell(array $dims): MarketCell
    {
        return MarketCell::firstOrCreate(
            ['company_id' => $this->companyId, 'cell_key' => MarketCell::keyFor($dims)],
            [
                'product_id'    => $dims['product'] ?? null,
                'competitor_id' => $dims['competitor'] ?? null,
                'brand_id'      => $dims['brand'] ?? null,
            ]
        );
    }

    public function openTasks(): int
    {
        return \App\Models\Pricing\MarketCellComment::where('is_task', true)->whereNull('done_at')->count();
    }

    // ── internos ────────────────────────────────────────────────

    private function observationsQuery(?int $days)
    {
        return DB::table('price_observations as o')
            ->join('products as pr', 'pr.id', '=', 'o.product_id')
            ->join('competitors as cp', 'cp.id', '=', 'o.competitor_id')
            ->where('o.company_id', $this->companyId)
            ->where('o.source_type', 'competitor')
            ->whereNull('pr.deleted_at')
            ->whereNull('cp.deleted_at')
            ->when($days, fn ($q) => $q->where('o.observed_at', '>=', today()->subDays($days)->toDateString()))
            ->orderByDesc('o.observed_at')->orderByDesc('o.id')
            ->select([
                'o.id', 'o.product_id', 'o.competitor_id', 'o.price', 'o.observed_at', 'o.photo_path', 'o.notes', 'o.user_id',
                DB::raw('COALESCE(o.brand_id, pr.brand_id) as brand_id'),
                'pr.price as own_price',
            ]);
    }

    /** Último precio por (producto, tienda, marca). */
    private function latestTriples(?int $days): Collection
    {
        return $this->observationsQuery($days)->get()
            ->unique(fn ($t) => $t->product_id . '|' . $t->competitor_id . '|' . $t->brand_id)
            ->values();
    }

    /** Resumen de una celda: mín/máx, cuántos precios y tu posición. */
    private function summarize(array $list): array
    {
        $prices = array_map(fn ($t) => (float) $t->price, $list);
        $diffs = [];
        foreach ($list as $t) {
            if ((float) $t->own_price > 0 && (float) $t->price > 0) {
                // + = tú estás más caro que la tienda
                $diffs[] = ((float) $t->own_price - (float) $t->price) / (float) $t->price * 100;
            }
        }
        $last = collect($list)->sortByDesc('observed_at')->first();

        return [
            'n'        => count($list),
            'min'      => min($prices),
            'max'      => max($prices),
            'diff_pct' => $diffs ? round(array_sum($diffs) / count($diffs), 1) : null,
            'last_at'  => (string) $last->observed_at,
            'photo'    => collect($list)->contains(fn ($t) => $t->photo_path !== null),
        ];
    }

    /** Ids => ['id','name','sub','price'] de un eje (filtrado por búsqueda). */
    private function entities(string $axis, ?array $ids, string $q): Collection
    {
        $q = trim($q);
        $base = match ($axis) {
            'product'    => Product::query()->with('brand:id,name')->select(['id', 'name', 'code', 'sku', 'price', 'brand_id']),
            'competitor' => Competitor::query()->select(['id', 'name', 'location']),
            'brand'      => ProductBrand::query()->select(['id', 'name']),
        };
        if ($ids !== null) {
            $base->whereIn('id', $ids ?: [0]);
        } else {
            $base->where('active', true);
        }
        if ($q !== '') {
            $base->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                ->when($axis === 'product', fn ($p) => $p->orWhere('code', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")));
        }

        return $base->orderBy('name')->get()->map(fn ($e) => [
            'id'    => $e->id,
            'name'  => $e->name,
            'sub'   => match ($axis) {
                'product'    => trim(($e->code ?: $e->sku) . ($e->brand ? ' · ' . $e->brand->name : ''), ' ·'),
                'competitor' => $e->location,
                default      => null,
            },
            'price' => $axis === 'product' ? (float) $e->price : null,
        ])->values();
    }

    private function cellNotes(array $keys): array
    {
        if (! $keys || ! MarketCell::ready()) {
            return [];
        }

        return MarketCell::whereIn('cell_key', $keys)
            ->withCount(['comments', 'comments as open_tasks_count' => fn ($q) => $q->where('is_task', true)->whereNull('done_at')])
            ->get()
            ->mapWithKeys(fn ($c) => [$c->cell_key => [
                'flag' => $c->flag, 'comments' => $c->comments_count, 'open_tasks' => $c->open_tasks_count,
            ]])->all();
    }

    private function row(object $t, array $names, Collection $users): array
    {
        return [
            'id'         => $t->id,
            'product'    => $names['product'][$t->product_id] ?? '—',
            'product_id' => $t->product_id,
            'competitor' => $names['competitor'][$t->competitor_id] ?? '—',
            'brand'      => $t->brand_id ? ($names['brand'][$t->brand_id] ?? '—') : null,
            'price'      => (float) $t->price,
            'own_price'  => (float) $t->own_price,
            'date'       => (string) $t->observed_at,
            'photo_url'  => $t->photo_path ? asset('storage/' . $t->photo_path) : null,
            'notes'      => $t->notes,
            'user'       => $users[$t->user_id] ?? null,
        ];
    }

    private function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($p) => mb_substr($p, 0, 1), array_slice(array_filter($parts), 0, 2)))) ?: '?';
    }
}
