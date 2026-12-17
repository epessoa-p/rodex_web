<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\ParsesProductImport;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Inventory\ProductBrand;
use App\Models\Inventory\ProductCategory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\BulkPriceUpdateService;
use App\Services\Inventory\ImportPhotoStore;
use App\Services\Inventory\StockValuationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StockController extends Controller
{
    use ParsesProductImport;

    /** Listado editable de inventario (tabs de almacén + filtro categorías) */
    public function index(Request $request)
    {
        $user = auth()->user();
        $cid  = $user->is_super_admin ? null : $user->getCurrentCompany()?->id;

        $warehouses = Warehouse::when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)->orderBy('name')->get();

        // Tab activo: "all" (consolidado, por defecto) o un id de almacén
        $activeWarehouse = $request->get('warehouse', 'all');
        $isAll = $activeWarehouse === 'all' || !$warehouses->firstWhere('id', (int) $activeWarehouse);
        $whId  = $isAll ? null : (int) $activeWarehouse;

        $products = Product::with(array_merge(['category', 'brand', 'origin', 'photos'], Product::locationsReady() ? ['locations'] : []))
            ->when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)
            ->orderBy('name')
            ->get();

        // Mapa de stock por almacén (1 sola consulta) o total
        $stockMap = $whId ? $this->warehouseStockMap($cid, $whId) : null;

        $categories = ProductCategory::when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)->orderBy('name')->get(['id', 'name', 'code']);

        $brands = ProductBrand::when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)->orderBy('name')->get(['id', 'name']);

        // ── KPIs de valor de stock (según almacén seleccionado): mismo cálculo
        //    que el reporte de inventario del móvil (StockValuationService).
        $valuation       = app(StockValuationService::class)->build($cid, $whId);
        $productCount    = $valuation['product_count'];
        $totalUnits      = $valuation['total_units'];
        $valueCost       = $valuation['value_cost'];
        $valuePrice      = $valuation['value_price'];
        $potentialProfit = $valuation['potential_profit'];

        return view('inventory.stock.index', compact(
            'products', 'warehouses', 'categories', 'brands', 'activeWarehouse', 'isAll', 'whId', 'stockMap',
            'productCount', 'totalUnits', 'valueCost', 'valuePrice', 'potentialProfit'
        ));
    }

    /** Actualiza costo, precio u origen (AJAX) */
    /**
     * Ajuste masivo de precios (inflación): vista previa y aplicación sobre
     * los productos que el usuario tiene filtrados en la lista.
     */
    public function bulkPricePreview(Request $request, BulkPriceUpdateService $service)
    {
        [$cid, $ids, $data] = $this->bulkPriceInput($request);

        $preview = $service->preview($cid, $ids, (float) $data['value'], $data['mode'], (bool) ($data['with_cost'] ?? false), $data['rounding'] ?? 'none', $data['type']);

        return response()->json([
            'ok'    => true,
            'count'   => $preview['count'],
            'skipped' => $preview['skipped'],   // al bajar un monto: precios que quedarían en 0 o menos
            // Solo una muestra: la tabla del modal enseña las primeras filas.
            'rows'  => array_slice($preview['rows'], 0, 8),
        ]);
    }

    public function bulkPriceApply(Request $request, BulkPriceUpdateService $service)
    {
        [$cid, $ids, $data] = $this->bulkPriceInput($request);

        $result = $service->apply($cid, $ids, (float) $data['value'], $data['mode'], (bool) ($data['with_cost'] ?? false), $data['rounding'] ?? 'none', $data['type']);

        Log::info('Ajuste masivo de precios', [
            'company' => $cid,
            'user'    => auth()->id(),
            'mode'    => $data['mode'],
            'type'    => $data['type'],
            'value'   => $data['value'],
            'updated' => $result['updated'],
        ]);

        return response()->json(['ok' => true] + $result);
    }

    /** Validación común del ajuste masivo (empresa + ids + parámetros). */
    private function bulkPriceInput(Request $request): array
    {
        $user = auth()->user();
        $cid  = $user->is_super_admin ? $request->input('company_id') : $user->getCurrentCompany()?->id;
        abort_unless($cid, 422, 'No hay una empresa activa.');

        $data = $request->validate([
            'ids'       => ['required', 'array', 'min:1'],
            'ids.*'     => ['integer'],
            // type: percent (value = %) | amount (value = monto fijo en la moneda de la empresa).
            // 'percent' sigue aceptándose solo (clientes viejos = porcentaje).
            'type'      => ['nullable', 'in:percent,amount'],
            'value'     => ['required_without:percent', 'nullable', 'numeric', 'min:0.01', $request->input('type') === 'amount' ? 'max:1000000' : 'max:100'],
            'percent'   => ['required_without:value', 'nullable', 'numeric', 'min:0.01', 'max:100'],
            'mode'      => ['required', 'in:increase,decrease'],
            'with_cost' => ['nullable', 'boolean'],
            'rounding'  => ['nullable', 'in:none,0.50,1,5'],
        ]);

        $data['type']  = $data['type'] ?? 'percent';
        $data['value'] = $data['value'] ?? $data['percent'];

        return [(int) $cid, $data['ids'], $data];
    }
    /** Guarda la ubicación del producto en un almacén (vacío = la quita). */
    public function setLocation(Product $product, Request $request)
    {
        $this->authorizeProduct($product);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'location'     => ['nullable', 'string', 'max:40'],
        ]);
        abort_unless(Warehouse::where('company_id', $product->company_id)->whereKey($data['warehouse_id'])->exists(), 422);

        $product->setLocation((int) $data['warehouse_id'], $data['location'] ?? null);

        return response()->json(['ok' => true, 'location' => $product->locationIn((int) $data['warehouse_id'])]);
    }

    public function updateField(Product $product, Request $request)
    {
        $this->authorizeProduct($product);

        $field = $request->input('field');

        // Origen: la unidad seleccionada (id) o vacío (sin origen).
        if ($field === 'origin_id') {
            $request->validate([
                'value' => ['nullable', 'exists:product_origins,id'],
            ]);
            $originId = $request->input('value') ?: null;

            // Coherencia: el origen debe ser de la misma empresa.
            if ($originId) {
                $ok = \App\Models\Inventory\ProductOrigin::withoutGlobalScopes()
                    ->whereKey($originId)->where('company_id', $product->company_id)->exists();
                if (! $ok) {
                    return response()->json(['ok' => false, 'message' => 'Origen inválido.'], 422);
                }
            }

            $product->update(['origin_id' => $originId]);

            return response()->json(['ok' => true, 'origin_id' => $originId]);
        }

        $validated = $request->validate([
            'field' => 'required|in:cost,price',
            'value' => 'required|numeric|min:0',
        ]);

        if (! \App\Support\PricePermission::allowed()) {
            return response()->json(['ok' => false, 'message' => \App\Support\PricePermission::DENIED], 403);
        }

        $product->update([$validated['field'] => $validated['value']]);

        $cost  = (float) $product->cost;
        $price = (float) $product->price;
        $margin = $cost > 0 ? round((($price - $cost) / $cost) * 100) : 0;

        return response()->json([
            'ok'     => true,
            'cost'   => $cost,
            'price'  => $price,
            'margin' => $margin,
        ]);
    }

    /** Fija el stock de un almacén (AJAX) creando el movimiento de ajuste */
    public function setQuantity(Product $product, Request $request)
    {
        $this->authorizeProduct($product);

        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'quantity'     => 'required|integer|min:0',
        ]);

        try {
            DB::transaction(function () use ($product, $validated) {
                $this->setWarehouseStock($product, (int) $validated['warehouse_id'], (float) $validated['quantity']);
            });

            $product->refresh();
            return response()->json([
                'ok'              => true,
                'warehouse_stock' => $product->stockInWarehouse((int) $validated['warehouse_id']),
                'current_stock'   => (float) $product->current_stock,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al ajustar stock', ['product' => $product->id, 'msg' => $e->getMessage()]);
            return response()->json(['ok' => false, 'message' => 'Error al ajustar el stock.'], 500);
        }
    }

    /** Descarga la plantilla Excel de inventario */
    public function template()
    {
        // Plantilla genérica: se lee por NOMBRE de encabezado (el orden no importa).
        // Solo "Nombre" es obligatorio; el resto es opcional. Ejemplo (repuestos de moto).
        $headers = $this->importHeaders();
        $example = ['Pastillas de freno', 'Frenos', 'Bosch', 'China', '120', '90', '15', 'Unidad', '', 'CG 150, Pulsar 200', 'Juego x2', 'PA5-VI2'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Productos');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($example, null, 'A2');

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = 'plantilla_productos.xlsx';
        $tmp = storage_path('app/' . $fileName);
        (new Xlsx($spreadsheet))->save($tmp);

        return response()->download($tmp, $fileName)->deleteFileAfterSend(true);
    }

    /**
     * Reúne las filas del inventario para exportar (respeta el almacén activo).
     * Columnas: producto, código, precio, costo, cantidad disponible.
     */
    private function stockExportData(Request $request): array
    {
        $user = auth()->user();
        $cid  = $user->is_super_admin ? null : $user->getCurrentCompany()?->id;

        $warehouses = Warehouse::when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)->orderBy('name')->get();

        $activeWarehouse = $request->get('warehouse', 'all');
        $isAll = $activeWarehouse === 'all' || !$warehouses->firstWhere('id', (int) $activeWarehouse);
        $whId  = $isAll ? null : (int) $activeWarehouse;

        $products = Product::with(['category', 'brand'])
            ->when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)
            ->orderBy('name')
            ->get();

        $stockMap = $whId ? $this->warehouseStockMap($cid, $whId) : null;

        $rows = $products->map(function ($p) use ($isAll, $stockMap) {
            return [
                'name'  => $p->name,
                'code'  => $p->code ?: $p->sku,
                'price' => (float) $p->price,
                'cost'  => (float) $p->cost,
                'stock' => $isAll ? (float) $p->current_stock : (float) ($stockMap[$p->id] ?? 0),
            ];
        })->all();

        $company = $user->getCurrentCompany();

        return [
            'rows'           => $rows,
            'warehouseLabel' => $isAll ? 'Todos los almacenes' : ($warehouses->firstWhere('id', $whId)?->name ?? '—'),
            'companyName'    => $company?->name ?? config('brand.name'),
            // Logo de la empresa (o el de la plataforma si no subió ninguno).
            'companyLogo'    => $company?->logo_file ?? (is_file(public_path(config('brand.logo'))) ? public_path(config('brand.logo')) : null),
        ];
    }

    /** Exporta el inventario a Excel (.xlsx) con logo. */
    public function exportExcel(Request $request)
    {
        $data = $this->stockExportData($request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inventario');

        // Logo de la empresa
        $logoPath = $data['companyLogo'];
        if ($logoPath && is_file($logoPath)) {
            $drawing = new Drawing();
            $drawing->setName($data['companyName']);
            $drawing->setPath($logoPath);
            $drawing->setHeight(55);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(4);
            $drawing->setOffsetY(4);
            $drawing->setWorksheet($sheet);
            $sheet->getRowDimension(1)->setRowHeight(48);
        }

        // Encabezado del documento (merge para no afectar el ancho de columnas)
        $sheet->setCellValue('B1', $data['companyName'] . ' — Inventario');
        $sheet->mergeCells('B1:E1');
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('B2', 'Almacén: ' . $data['warehouseLabel']);
        $sheet->mergeCells('B2:E2');
        $sheet->setCellValue('B3', 'Generado: ' . now()->format('d/m/Y H:i'));
        $sheet->mergeCells('B3:E3');
        $sheet->getStyle('B2:B3')->getFont()->setSize(10)->getColor()->setRGB('666666');

        // Cabecera de la tabla
        $headerRow = 5;
        $sheet->fromArray(['Producto', 'Código', 'Precio', 'Costo', 'Cantidad disponible'], null, 'A' . $headerRow);
        $sheet->getStyle("A{$headerRow}:E{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A{$headerRow}:E{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0A0A0A');

        // Datos
        $r = $headerRow + 1;
        foreach ($data['rows'] as $row) {
            $sheet->setCellValue("A{$r}", $row['name']);
            $sheet->setCellValueExplicit("B{$r}", (string) $row['code'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue("C{$r}", $row['price']);
            $sheet->setCellValue("D{$r}", $row['cost']);
            $sheet->setCellValue("E{$r}", $row['stock']);
            $r++;
        }
        $lastRow = $r - 1;

        if ($lastRow >= $headerRow + 1) {
            $sheet->getStyle("C" . ($headerRow + 1) . ":D{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("E" . ($headerRow + 1) . ":E{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("C{$headerRow}:E{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // Anchos
        $sheet->getColumnDimension('A')->setWidth(42);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(12);
        $sheet->getColumnDimension('D')->setWidth(12);
        $sheet->getColumnDimension('E')->setWidth(20);

        $fileName = 'inventario_' . now()->format('Ymd_His') . '.xlsx';
        $tmp = storage_path('app/' . $fileName);
        (new Xlsx($spreadsheet))->save($tmp);

        return response()->download($tmp, $fileName)->deleteFileAfterSend(true);
    }

    /** Vista imprimible del inventario para guardar como PDF (con logo). */
    public function exportPdf(Request $request)
    {
        $data = array_merge($this->stockExportData($request), [
            'generatedAt' => now()->format('d/m/Y H:i'),
        ]);

        $pdf = Pdf::loadView('inventory.stock.export-pdf', $data)
            ->setPaper('a4', 'portrait')
            ->setOption(['isRemoteEnabled' => true]);

        return $pdf->download('inventario_' . now()->format('YmdHis') . '.pdf');
    }

    /** Vista de migración de inventario */
    public function import()
    {
        $user = auth()->user();
        $cid  = $user->getCurrentCompany()?->id;
        $warehouses = Warehouse::when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)->orderBy('name')->get();

        // Orígenes de la empresa para autocompletar en el paso de verificación.
        $origins = \App\Models\Inventory\ProductOrigin::when($cid, fn ($q) => $q->where('company_id', $cid))
            ->where('active', true)->orderBy('name')->pluck('name');

        return view('inventory.stock.import', compact('warehouses', 'origins'));
    }

    /**
     * Carga en tabla: la plantilla de importación dentro del sistema (sin Excel).
     * Guarda por el mismo confirmImport() que el asistente de Excel.
     */
    public function importTable()
    {
        $cid = auth()->user()->getCurrentCompany()?->id;
        $by  = fn ($q) => $q->when($cid, fn ($w) => $w->where('company_id', $cid));
        $names = fn ($model) => $by($model::query())->where('active', true)->orderBy('name')->pluck('name');

        $warehouses = $by(Warehouse::query())->where('active', true)->orderBy('name')->get(['id', 'name']);

        return view('inventory.stock.import-table', [
            'warehouses' => $warehouses,
            'categories' => $names(ProductCategory::class),
            'brands'     => $names(ProductBrand::class),
            'origins'    => $names(\App\Models\Inventory\ProductOrigin::class),
            'units'      => $names(\App\Models\Inventory\ProductUnit::class),
            'models'     => $names(\App\Models\Motos\MotoModel::class),
            // Para marcar "Ya existe: se actualizará" mientras escriben.
            'existing'   => $by(Product::query())->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->unique()->values(),
        ]);
    }

    /** Resuelve company + warehouse validando pertenencia (helper común). */
    private function resolveCompanyWarehouse(Request $request): array
    {
        $user      = auth()->user();
        $companyId = $user->is_super_admin ? $request->company_id : $user->getCurrentCompany()?->id;
        if (!$companyId) {
            abort(response()->json(['ok' => false, 'message' => 'No hay una empresa activa.'], 422));
        }
        $warehouse = Warehouse::findOrFail($request->warehouse_id);
        if (!$user->is_super_admin && $warehouse->company_id !== $companyId) {
            abort(403);
        }
        return [$companyId, $warehouse];
    }

    /** Paso 1→2: parsea el Excel y devuelve las filas (sin persistir) para revisar/editar. */
    public function previewImport(Request $request)
    {
        $request->validate([
            'file'         => 'required|file|mimes:xlsx,xls|max:5120',
            'warehouse_id' => 'required|exists:warehouses,id',
        ]);

        [$companyId, $warehouse] = $this->resolveCompanyWarehouse($request);

        try {
            $path     = $request->file('file')->store('imports', 'local');
            $fullPath = Storage::disk('local')->path($path);
            $rows     = $this->parseImportRows($fullPath);
            Storage::disk('local')->delete($path);

            // Enriquecer con estado (nuevo/actualiza) y valores actuales
            $existing = Product::where('company_id', $companyId)->get(['name', 'cost', 'price'])
                ->keyBy(fn ($p) => mb_strtolower($p->name));

            foreach ($rows as &$r) {
                $ex = $existing->get(mb_strtolower($r['name']));
                $r['status']        = $ex ? 'update' : 'new';
                $r['current_cost']  = $ex ? (float) $ex->cost : null;
                $r['current_price'] = $ex ? (float) $ex->price : null;
            }
            unset($r);

            return response()->json([
                'ok'        => true,
                'rows'      => array_values($rows),
                'warehouse' => $warehouse->name,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al previsualizar importación', ['msg' => $e->getMessage()]);
            return response()->json(['ok' => false, 'message' => 'No se pudo leer el archivo: ' . $e->getMessage()], 422);
        }
    }

    /**
     * Foto de una fila de la importación: se sube apenas se toma (ya reducida
     * en el navegador) y la fila guarda el token. Se pasa al producto al confirmar.
     */
    public function uploadImportPhoto(Request $request, ImportPhotoStore $photos)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'photo.image' => 'El archivo debe ser una imagen.',
            'photo.max'   => 'La foto no puede pesar más de 5 MB.',
        ]);

        $user      = auth()->user();
        $companyId = $user->is_super_admin ? $request->company_id : $user->getCurrentCompany()?->id;
        if (! $companyId) {
            return response()->json(['ok' => false, 'message' => 'No hay una empresa activa.'], 422);
        }

        return response()->json(['ok' => true, 'token' => $photos->stash($request->file('photo'), (int) $companyId)]);
    }

    /** Paso 3: confirma la importación a partir de las filas revisadas/editadas. */
    public function confirmImport(Request $request, ImportPhotoStore $photos)
    {
        $request->validate([
            'warehouse_id'   => 'required|exists:warehouses,id',
            'rows'           => 'required|array|min:1',
            'rows.*.name'    => 'nullable|string',
            'rows.*.photo'   => ['nullable', 'string', 'regex:' . ImportPhotoStore::TOKEN_REGEX],
            // 'table' = carga en tabla: en existentes solo se cambia lo escrito.
            'mode'           => 'nullable|in:table',
        ]);

        [$companyId, $warehouse] = $this->resolveCompanyWarehouse($request);

        $counters = ['created' => 0, 'updated' => 0];
        $errors   = [];
        $partial  = $request->input('mode') === 'table';
        $pending  = [];   // [fila, nombre, producto, token]: las fotos se mueven tras el commit

        try {
            DB::transaction(function () use ($request, $companyId, $warehouse, $partial, &$counters, &$errors, &$pending) {
                foreach ($request->input('rows', []) as $i => $d) {
                    $name = trim((string) ($d['name'] ?? ''));
                    if ($name === '') continue;
                    $d['_partial'] = $partial;
                    try {
                        $product = $this->persistRow($d, $companyId, $warehouse, $counters);
                        if ($product && ! empty($d['photo'])) {
                            $pending[] = [$i, $name, $product, $d['photo']];
                        }
                    } catch (\Throwable $e) {
                        $errors[] = "Fila " . ($i + 1) . " ({$name}): " . $e->getMessage();
                    }
                }
            });

            // Fuera de la transacción: si algo fallara arriba no quedan archivos
            // sueltos, y una foto que no se pudo pasar no deshace el producto.
            $photosSaved = 0;
            foreach ($pending as [$i, $name, $product, $token]) {
                try {
                    $warning = $photos->attach($product, $token);
                } catch (\Throwable $e) {
                    Log::warning('No se pudo guardar la foto de la importación', ['product' => $product->id, 'error' => $e->getMessage()]);
                    $warning = 'no se pudo guardar la foto';
                }
                $warning === null
                    ? $photosSaved++
                    : $errors[] = "Fila " . ($i + 1) . " ({$name}): se guardó el producto, pero {$warning}.";
            }

            return response()->json([
                'ok'      => true,
                'created' => $counters['created'],
                'updated' => $counters['updated'],
                'photos'  => $photosSaved,
                'errors'  => $errors,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al confirmar importación', ['msg' => $e->getMessage()]);
            return response()->json(['ok' => false, 'message' => 'No se pudo importar: ' . $e->getMessage()], 422);
        }
    }

    /** Procesa la migración directa desde Excel (fallback sin JS). */
    public function processImport(Request $request)
    {
        $request->validate([
            'file'         => 'required|file|mimes:xlsx,xls|max:5120',
            'warehouse_id' => 'required|exists:warehouses,id',
        ]);

        $user      = auth()->user();
        $companyId = $user->is_super_admin ? $request->company_id : $user->getCurrentCompany()?->id;
        if (!$companyId) {
            return back()->withErrors(['error' => 'No hay una empresa activa.']);
        }
        $warehouse = Warehouse::findOrFail($request->warehouse_id);
        if (!$user->is_super_admin && $warehouse->company_id !== $companyId) {
            abort(403);
        }

        try {
            $path     = $request->file('file')->store('imports', 'local');
            $fullPath = Storage::disk('local')->path($path);
            $rows     = $this->parseImportRows($fullPath);
            Storage::disk('local')->delete($path);

            $counters = ['created' => 0, 'updated' => 0];
            $errors   = [];

            DB::transaction(function () use ($rows, $companyId, $warehouse, &$counters, &$errors) {
                foreach ($rows as $i => $d) {
                    try {
                        $this->persistRow($d, $companyId, $warehouse, $counters);
                    } catch (\Throwable $e) {
                        $errors[] = "Fila " . ($i + 1) . " ({$d['name']}): " . $e->getMessage();
                    }
                }
            });

            return back()->with('import_result', [
                'created' => $counters['created'],
                'updated' => $counters['updated'],
                'errors'  => $errors,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al migrar inventario', ['msg' => $e->getMessage()]);
            return back()->withErrors(['error' => 'No se pudo procesar el archivo: ' . $e->getMessage()]);
        }
    }

    // ── Helpers ───────────────────────────────────────────────

    /** Parsea el Excel a un arreglo de filas normalizadas (sin persistir). */
    /**
     * Crea/actualiza un producto (vía el trait genérico) y fija su stock en el
     * almacén. La lógica de parseo/upsert vive en ParsesProductImport.
     */
    private function persistRow(array $d, int $companyId, Warehouse $warehouse, array &$counters): ?Product
    {
        if (trim((string) ($d['name'] ?? '')) === '') {
            return null;
        }

        $product = $this->upsertProduct($d, $companyId, $counters);

        // Ubicación en el almacén de la importación. Excel sin la columna (null)
        // o celda vacía en la carga en tabla: no se toca.
        if (array_key_exists('location', $d) && $d['location'] !== null) {
            $loc = trim((string) $d['location']);
            if ($loc !== '' || empty($d['_partial'])) {
                $product->setLocation($warehouse->id, $loc);
            }
        }

        // Carga en tabla: si no escribieron cantidad para un producto que ya
        // existía, su stock se deja como está (el Excel siempre fija el stock).
        $noQty = ! isset($d['qty']) || trim((string) $d['qty']) === '';
        if (! empty($d['_partial']) && $noQty && ! $product->wasRecentlyCreated) {
            return $product;
        }

        $this->setWarehouseStock($product, $warehouse->id, (float) ($d['qty'] ?? 0), $warehouse->company_id);

        return $product;
    }

    /** Fija el stock de un almacén a $target creando un movimiento por la diferencia. */
    private function setWarehouseStock(Product $product, int $warehouseId, float $target, ?int $companyId = null): void
    {
        $companyId = $companyId ?? $product->company_id;
        $current   = (float) $product->stockInWarehouse($warehouseId);
        $delta     = $target - $current;

        if (abs($delta) < 0.0001) {
            return;
        }

        InventoryMovement::create([
            'company_id'    => $companyId,
            'warehouse_id'  => $warehouseId,
            'product_id'    => $product->id,
            'user_id'       => auth()->id(),
            'type'          => $delta > 0 ? 'in' : 'out',
            'quantity'      => abs($delta),
            'unit_cost'     => $product->cost,
            'reference'     => 'AJUSTE-INV',
            'notes'         => 'Ajuste de inventario (lista)',
            'adjustment_reason' => 'Ajuste de stock a ' . $target,
            'movement_date' => now(),
        ]);

        Product::where('id', $product->id)->increment('current_stock', $delta);
        $product->refresh();
    }

    /** Stock neto por almacén [product_id => qty]: delegado al servicio compartido con la API. */
    private function warehouseStockMap(?int $companyId, int $warehouseId): array
    {
        return app(StockValuationService::class)->warehouseStockMap($companyId, $warehouseId);
    }

    private function authorizeProduct(Product $product): void
    {
        if (!auth()->user()->is_super_admin && $product->company_id !== auth()->user()->getCurrentCompany()?->id) {
            abort(403);
        }
    }
}
