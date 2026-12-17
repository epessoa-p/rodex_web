<?php

use App\Http\Controllers\Catalog\PublicCatalogController;
use App\Http\Controllers\Inventory\CatalogController;
use App\Http\Controllers\Inventory\MarketBoardController;
use App\Http\Controllers\Inventory\PriceIntelController;
use App\Http\Controllers\Inventory\ProductController;
use App\Http\Controllers\Inventory\ProductBrandController;
use App\Http\Controllers\Inventory\ProductCategoryController;
use App\Http\Controllers\Inventory\ProductOriginController;
use App\Http\Controllers\Inventory\ProductUnitController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\WarehouseController;
use Illuminate\Support\Facades\Route;

// ── Catálogo público por sucursal (SIN autenticación) ──────────────
Route::get('/catalogo/sucursal/{token}',     [PublicCatalogController::class, 'show'])->name('catalog.public')->middleware('throttle:60,1');
Route::get('/catalogo/sucursal/{token}/pdf', [PublicCatalogController::class, 'pdf'])->name('catalog.public.pdf')->middleware('throttle:20,1');
Route::get('/catalogo/sucursal/{token}/count', [PublicCatalogController::class, 'count'])->name('catalog.public.count')->middleware('throttle:120,1');

Route::middleware(['auth', 'plan:inventory'])->group(function () {

    // Administración del catálogo (QR y enlaces por sucursal)
    Route::get('inventory/catalog', [CatalogController::class, 'index'])
        ->name('catalog.index')->middleware('check-permission:products.view');
    Route::get('inventory/catalog/count', [CatalogController::class, 'count'])
        ->name('catalog.count')->middleware('check-permission:products.view');

    // ── Análisis de precios (competencia y proveedores) ───────────────────────
    Route::prefix('inventory/price-intel')->name('price-intel.')->group(function () {
        Route::get('/',                         [PriceIntelController::class, 'index'])->name('index')->middleware('check-permission:price-intel.view');
        Route::post('/products/{product}/apply', [PriceIntelController::class, 'apply'])->name('apply')->middleware('check-permission:price-intel.apply');
        Route::post('/settings',                 [PriceIntelController::class, 'settings'])->name('settings')->middleware('check-permission:price-intel.apply');
        // Mercado → Configuración (margen mínimo + limpieza de precios antiguos)
        Route::get('/config',                    [PriceIntelController::class, 'config'])->name('config')->middleware('check-permission:price-intel.apply');
        Route::put('/config',                    [PriceIntelController::class, 'configUpdate'])->name('config.update')->middleware('check-permission:price-intel.apply');
        Route::post('/config/purge',             [PriceIntelController::class, 'purgeNow'])->name('config.purge')->middleware('check-permission:price-intel.apply');
        Route::post('/observations',             [PriceIntelController::class, 'storeObservation'])->name('observations.store')->middleware('check-permission:price-intel.capture');
        Route::delete('/observations/{observation}', [PriceIntelController::class, 'destroyObservation'])->name('observations.destroy')->middleware('check-permission:price-intel.capture');
        Route::post('/competitors',              [PriceIntelController::class, 'storeCompetitor'])->name('competitors.store')->middleware('check-permission:price-intel.capture');
        Route::put('/competitors/{competitor}',  [PriceIntelController::class, 'updateCompetitor'])->name('competitors.update')->middleware('check-permission:price-intel.capture');

        // Tablero de mercado (matriz con comentarios por celda)
        Route::get('/board',                     [MarketBoardController::class, 'index'])->name('board')->middleware('check-permission:price-intel.view');
        Route::get('/board/cell',                [MarketBoardController::class, 'cell'])->name('board.cell')->middleware('check-permission:price-intel.view');
        Route::get('/board/products',            [MarketBoardController::class, 'products'])->name('board.products')->middleware('check-permission:price-intel.capture');
        Route::post('/board/cell/flag',          [MarketBoardController::class, 'flag'])->name('board.flag')->middleware('check-permission:price-intel.capture');
        Route::post('/board/cell/comments',      [MarketBoardController::class, 'comment'])->name('board.comments.store')->middleware('check-permission:price-intel.capture');
        Route::patch('/board/comments/{comment}', [MarketBoardController::class, 'toggle'])->name('board.comments.toggle')->middleware('check-permission:price-intel.capture');
        Route::delete('/board/comments/{comment}', [MarketBoardController::class, 'destroyComment'])->name('board.comments.destroy')->middleware('check-permission:price-intel.capture');
    });

    // ── Inventario (listado editable + migración) ─────────────────────────────
    Route::prefix('inventory/stock')->name('inventory.stock')->group(function () {
        Route::get('/',                   [StockController::class, 'index'])->middleware('check-permission:products.view');
        Route::get('/template',           [StockController::class, 'template'])->name('.template')->middleware('check-permission:products.view');
        Route::get('/export/excel',       [StockController::class, 'exportExcel'])->name('.export.excel')->middleware('check-permission:products.view');
        Route::get('/export/pdf',         [StockController::class, 'exportPdf'])->name('.export.pdf')->middleware('check-permission:products.view');
        Route::get('/import',             [StockController::class, 'import'])->name('.import')->middleware('check-permission:products.create');
        // Carga en tabla: la plantilla dentro del sistema (sin Excel). Guarda por import/confirm.
        Route::get('/import/table',       [StockController::class, 'importTable'])->name('.import.table')->middleware('check-permission:products.create');
        Route::post('/import',            [StockController::class, 'processImport'])->name('.import.process')->middleware('check-permission:products.create');
        Route::post('/import/preview',    [StockController::class, 'previewImport'])->name('.import.preview')->middleware('check-permission:products.create');
        Route::post('/import/confirm',    [StockController::class, 'confirmImport'])->name('.import.confirm')->middleware('check-permission:products.create');
        // Foto de una fila (se sube al tomarla; se pasa al producto al confirmar).
        Route::post('/import/photo',      [StockController::class, 'uploadImportPhoto'])->name('.import.photo')->middleware('check-permission:products.create');
        Route::post('/{product}/field',   [StockController::class, 'updateField'])->name('.field')->middleware('check-permission:products.edit');
        // Ajuste masivo de precios (inflación): vista previa y aplicación.
        Route::post('/bulk-price/preview', [StockController::class, 'bulkPricePreview'])->name('.bulk-price.preview')->middleware('check-permission:products.prices');
        Route::post('/bulk-price',         [StockController::class, 'bulkPriceApply'])->name('.bulk-price')->middleware('check-permission:products.prices');
        Route::post('/{product}/quantity',[StockController::class, 'setQuantity'])->name('.quantity')->middleware('check-permission:products.edit');
        // Ubicación del producto en un almacén (PA5-VI2).
        Route::post('/{product}/location',[StockController::class, 'setLocation'])->name('.location')->middleware('check-permission:products.edit');
    });

    // ── Categorías ────────────────────────────────────────────────────────────
    Route::prefix('inventory/categories')->name('product-categories.')->group(function () {
        Route::get('/',               [ProductCategoryController::class, 'index'])->name('index')->middleware('check-permission:product-categories.view');
        Route::get('/create',         [ProductCategoryController::class, 'create'])->name('create')->middleware('check-permission:product-categories.create');
        Route::post('/',              [ProductCategoryController::class, 'store'])->name('store')->middleware('check-permission:product-categories.create');
        Route::get('/{category}/edit',[ProductCategoryController::class, 'edit'])->name('edit')->middleware('check-permission:product-categories.edit');
        Route::put('/{category}',     [ProductCategoryController::class, 'update'])->name('update')->middleware('check-permission:product-categories.edit');
        Route::delete('/{category}',  [ProductCategoryController::class, 'destroy'])->name('destroy')->middleware('check-permission:product-categories.delete');
    });

    // ── Marcas ────────────────────────────────────────────────────────────────
    Route::prefix('inventory/brands')->name('product-brands.')->group(function () {
        Route::get('/',           [ProductBrandController::class, 'index'])->name('index')->middleware('check-permission:product-brands.view');
        Route::get('/create',     [ProductBrandController::class, 'create'])->name('create')->middleware('check-permission:product-brands.create');
        Route::post('/',          [ProductBrandController::class, 'store'])->name('store')->middleware('check-permission:product-brands.create');
        Route::get('/{brand}/edit',[ProductBrandController::class, 'edit'])->name('edit')->middleware('check-permission:product-brands.edit');
        Route::put('/{brand}',    [ProductBrandController::class, 'update'])->name('update')->middleware('check-permission:product-brands.edit');
        Route::delete('/{brand}', [ProductBrandController::class, 'destroy'])->name('destroy')->middleware('check-permission:product-brands.delete');
    });

    // ── Unidades de medida (catálogo por empresa) ─────────────────────────────
    Route::prefix('inventory/units')->name('product-units.')->group(function () {
        Route::get('/',            [ProductUnitController::class, 'index'])->name('index')->middleware('check-permission:product-units.view');
        Route::get('/create',      [ProductUnitController::class, 'create'])->name('create')->middleware('check-permission:product-units.create');
        Route::post('/',           [ProductUnitController::class, 'store'])->name('store')->middleware('check-permission:product-units.create');
        Route::get('/{unit}/edit', [ProductUnitController::class, 'edit'])->name('edit')->middleware('check-permission:product-units.edit');
        Route::put('/{unit}',      [ProductUnitController::class, 'update'])->name('update')->middleware('check-permission:product-units.edit');
        Route::delete('/{unit}',   [ProductUnitController::class, 'destroy'])->name('destroy')->middleware('check-permission:product-units.delete');
    });

    // ── Orígenes (países) — alta/edición por modal + AJAX ──────────────────────
    Route::prefix('inventory/origins')->name('product-origins.')->group(function () {
        Route::get('/',             [ProductOriginController::class, 'index'])->name('index')->middleware('check-permission:product-origins.view');
        Route::post('/',            [ProductOriginController::class, 'store'])->name('store')->middleware('check-permission:product-origins.create');
        Route::put('/{origin}',     [ProductOriginController::class, 'update'])->name('update')->middleware('check-permission:product-origins.edit');
        Route::delete('/{origin}',  [ProductOriginController::class, 'destroy'])->name('destroy')->middleware('check-permission:product-origins.delete');
    });

    // ── Kardex general ────────────────────────────────────────────────────────
    Route::get('inventory/kardex', [ProductController::class, 'kardexGeneral'])
        ->name('inventory.kardex')
        ->middleware('check-permission:inventory.kardex');

    Route::get('inventory/products/{product}/kardex', [ProductController::class, 'kardex'])
        ->name('products.kardex.view')
        ->middleware('check-permission:inventory.kardex');

    // ── Productos ─────────────────────────────────────────────────────────────
    Route::prefix('inventory/products')->name('products.')->group(function () {
        Route::get('/',                  [ProductController::class, 'index'])->name('index')->middleware('check-permission:products.view');
        Route::get('/create',            [ProductController::class, 'create'])->name('create')->middleware('check-permission:products.create');
        Route::post('/',                 [ProductController::class, 'store'])->name('store')->middleware('check-permission:products.create');
        Route::get('/import',            [ProductController::class, 'import'])->name('import')->middleware('check-permission:products.create');
        Route::post('/import',           [ProductController::class, 'processImport'])->name('import.process')->middleware('check-permission:products.create');
        // Debe ir ANTES de /{product} para que no lo capture como parámetro.
        Route::get('/labels',            [ProductController::class, 'labels'])->name('labels')->middleware('check-permission:products.view');
        Route::delete('/photos/{photo}', [ProductController::class, 'destroyPhoto'])->name('photos.destroy')->middleware('check-permission:products.edit');
        Route::get('/{product}',         [ProductController::class, 'show'])->name('show')->middleware('check-permission:products.view');
        Route::get('/{product}/kardex',  [ProductController::class, 'kardex'])->name('kardex')->middleware('check-permission:products.view');
        Route::get('/{product}/edit',    [ProductController::class, 'edit'])->name('edit')->middleware('check-permission:products.edit');
        Route::put('/{product}',         [ProductController::class, 'update'])->name('update')->middleware('check-permission:products.edit');
        Route::delete('/{product}',      [ProductController::class, 'destroy'])->name('destroy')->middleware('check-permission:products.delete');
    });

    // ── Almacenes ─────────────────────────────────────────────────────────────
    Route::prefix('inventory/warehouses')->name('warehouses.')->group(function () {
        Route::get('/',                       [WarehouseController::class, 'index'])->name('index')->middleware('check-permission:warehouses.view');
        Route::get('/create',                 [WarehouseController::class, 'create'])->name('create')->middleware('check-permission:warehouses.create');
        Route::post('/',                      [WarehouseController::class, 'store'])->name('store')->middleware('check-permission:warehouses.create');
        // Alta rápida (JSON) desde modal en otros formularios (p. ej. crear sucursal).
        Route::post('/quick',                 [WarehouseController::class, 'quickStore'])->name('quick-store')->middleware('check-permission:warehouses.create');
        Route::get('/{warehouse}',            [WarehouseController::class, 'show'])->name('show')->middleware('check-permission:warehouses.view');
        Route::get('/{warehouse}/edit',       [WarehouseController::class, 'edit'])->name('edit')->middleware('check-permission:warehouses.edit');
        Route::put('/{warehouse}',            [WarehouseController::class, 'update'])->name('update')->middleware('check-permission:warehouses.edit');
        Route::delete('/{warehouse}',         [WarehouseController::class, 'destroy'])->name('destroy')->middleware('check-permission:warehouses.delete');
        Route::post('/{warehouse}/movements', [WarehouseController::class, 'storeMovement'])->name('movements.store')->middleware('check-permission:warehouses.edit');
    });
});
