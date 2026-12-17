<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Inventory\ProductBrand;
use App\Models\Pricing\Competitor;
use App\Models\Pricing\MarketCell;
use App\Models\Pricing\MarketCellComment;
use App\Models\Product;
use App\Services\Pricing\MarketBoardService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tablero de mercado: matriz de precios con etiquetas y comentarios por celda. */
class MarketBoardController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Competitor::ready() && MarketCell::ready(), 503,
            'Falta aplicar el SQL del Tablero de mercado (20261206_market_board.sql).');
        \App\Services\Pricing\PriceRetention::maybeRun(auth()->user()->getCurrentCompany());   // limpieza diaria

        $axes = array_keys(MarketCell::AXES);
        $rowAxis = in_array($request->rows, $axes, true) ? $request->rows : 'product';
        $colAxis = in_array($request->cols, $axes, true) ? $request->cols : 'competitor';
        if ($rowAxis === $colAxis) {
            $colAxis = $rowAxis === 'competitor' ? 'product' : 'competitor';
        }
        $days = in_array((int) $request->days, [30, 90, 180, 365], true) ? (int) $request->days
            : ($request->days === 'all' ? null : 90);

        $board = MarketBoardService::forCurrentCompany()->matrix($rowAxis, $colAxis, [
            'days'      => $days,
            'q'         => (string) $request->q,
            'cq'        => (string) $request->cq,
            'only_data' => ! $request->boolean('all'),
            'page'      => (int) $request->page,
        ]);

        $u = auth()->user();
        $co = $u->getCurrentCompany();

        return view('inventory.price-intel.board', $board + [
            'rowAxis'     => $rowAxis,
            'colAxis'     => $colAxis,
            'days'        => $days,
            'axes'        => MarketCell::AXES,
            'flags'       => MarketCell::FLAGS,
            'canCapture'  => $u->is_super_admin || $u->hasPermissionInCompany('price-intel.capture', $co),
            'competitors' => Competitor::where('active', true)->orderBy('name')->get(['id', 'name']),
            'brands'      => ProductBrand::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** JSON: detalle de una celda (?dims[product]=12&dims[competitor]=3). */
    public function cell(Request $request)
    {
        return response()->json(MarketBoardService::forCurrentCompany()->cell($this->dims($request)));
    }

    /** JSON: buscador de productos para registrar un precio desde una celda. */
    public function products(Request $request)
    {
        $q = trim((string) $request->q);

        return response()->json(Product::where('active', true)
            ->when($request->brand_id, fn ($b) => $b->where('brand_id', $request->brand_id))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'price', 'brand_id']));
    }

    public function flag(Request $request)
    {
        $dims = $this->dims($request);
        $data = $request->validate(['flag' => ['nullable', Rule::in(array_keys(MarketCell::FLAGS))]]);

        MarketBoardService::forCurrentCompany()->touchCell($dims)
            ->update(['flag' => $data['flag'] ?? null, 'updated_by' => auth()->id()]);

        return response()->json(MarketBoardService::forCurrentCompany()->cell($dims));
    }

    public function comment(Request $request)
    {
        $dims = $this->dims($request);
        $data = $request->validate([
            'body'    => 'required|string|max:2000',
            'is_task' => 'nullable|boolean',
        ]);

        $cell = MarketBoardService::forCurrentCompany()->touchCell($dims);
        $cell->comments()->create([
            'company_id' => $cell->company_id,
            'user_id'    => auth()->id(),
            'body'       => trim($data['body']),
            'is_task'    => $request->boolean('is_task'),
        ]);
        $cell->touch();

        return response()->json(MarketBoardService::forCurrentCompany()->cell($dims), 201);
    }

    /** Marca o desmarca una tarea como hecha. */
    public function toggle(MarketCellComment $comment)
    {
        abort_unless($comment->is_task, 422, 'Solo las tareas se pueden marcar.');
        $comment->update($comment->done_at
            ? ['done_at' => null, 'done_by' => null]
            : ['done_at' => now(), 'done_by' => auth()->id()]);

        return response()->json(MarketBoardService::forCurrentCompany()->cell($this->dimsOf($comment->cell)));
    }

    public function destroyComment(MarketCellComment $comment)
    {
        $u = auth()->user();
        abort_unless($comment->user_id === $u->id || $u->is_super_admin
            || $u->hasPermissionInCompany('price-intel.apply', $u->getCurrentCompany()), 403,
            'Solo quien escribió el comentario puede borrarlo.');
        $cell = $comment->cell;
        $comment->delete();

        return response()->json(MarketBoardService::forCurrentCompany()->cell($this->dimsOf($cell)));
    }

    // ── internos ────────────────────────────────────────────────

    /** Valida dims[eje]=id: exactamente dos ejes distintos, de esta empresa. */
    private function dims(Request $request): array
    {
        $cid = auth()->user()->getCurrentCompany()->id;
        $dims = array_intersect_key((array) $request->input('dims', []), MarketCell::AXES);
        abort_unless(count($dims) === 2, 422, 'Celda inválida.');

        $tables = ['product' => 'products', 'competitor' => 'competitors', 'brand' => 'product_brands'];
        $rules = [];
        foreach (array_keys($dims) as $axis) {
            $rules["dims.$axis"] = ['required', 'integer', Rule::exists($tables[$axis], 'id')->where('company_id', $cid)];
        }
        $request->validate($rules);

        return array_map('intval', $dims);
    }

    private function dimsOf(MarketCell $cell): array
    {
        return array_filter([
            'product'    => $cell->product_id,
            'competitor' => $cell->competitor_id,
            'brand'      => $cell->brand_id,
        ]);
    }
}
