<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CashRegisterController;
use App\Http\Controllers\Api\CashSessionController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MechanicController;
use App\Http\Controllers\Api\MechanicPaymentController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\TreasuryController;
use App\Http\Controllers\Api\WorkOrderController;
use App\Http\Controllers\Api\WorkshopMetaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API (app móvil) — autenticación por token (Sanctum), sin sesión.
|--------------------------------------------------------------------------
| Prefijo /api. El tenant se resuelve por el header X-Company-Id (api.tenant).
*/

// Público
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1');

// Autenticado (token), sin empresa aún: cerrar sesión y cuenta propia.
// api.fresh: usuario activo + ventana de inactividad del token (EnsureTokenFresh).
Route::middleware(['auth:sanctum', 'api.fresh'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::post('change-password', [AuthController::class, 'changePassword']);

    // Todo lo que opera sobre una empresa: token + tenant (header) + suscripción.
    Route::middleware(['api.tenant', 'api.subscription'])->group(function () {

        Route::get('me', [AuthController::class, 'me']);

        // Campanita: avisos (según permisos y plan) + novedades de Rodex.
        Route::get('notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
        Route::post('notifications/updates/seen', [\App\Http\Controllers\Api\NotificationController::class, 'seen']);

        // ── Gastos y pago a personal (Pagos → Gastos / Personal) (plan: cash) ──
        Route::middleware('api.plan:cash')->group(function () {
            Route::get('expenses/overview', [\App\Http\Controllers\Api\ExpenseController::class, 'overview'])
                ->middleware('api.permission:cash.operate,expense-services.view');
            Route::post('expenses', [\App\Http\Controllers\Api\ExpenseController::class, 'store'])
                ->middleware('api.permission:cash.operate');
            Route::post('expense-services', [\App\Http\Controllers\Api\ExpenseController::class, 'storeService'])
                ->middleware('api.permission:expense-services.manage');
        });

        // ── Dashboard operativo (cruza módulos: cada sección se gatea adentro
        //    por plan + permiso; la ruta exige tener ALGÚN dashboard) ──────
        Route::get('dashboard/overview', [DashboardController::class, 'overview'])
            ->middleware('api.permission:sales-dashboard.view,workshop-dashboard.view,purchases-dashboard.view');
        // Análisis → Top: ingresos por origen + rankings por período (misma gate)
        Route::get('dashboard/top', [DashboardController::class, 'top'])
            ->middleware('api.permission:sales-dashboard.view,workshop-dashboard.view,purchases-dashboard.view');

        // ── Estado de resultados (administrativo, sin plan) ────────
        Route::get('income-statement', [\App\Http\Controllers\Api\IncomeStatementController::class, 'index'])
            ->middleware('api.permission:income-statement.view');

        // ── Mi empresa (administrativo, sin plan) ──────────────────
        Route::get('company-profile', [\App\Http\Controllers\Api\CompanyProfileController::class, 'show'])
            ->middleware('api.permission:company-profile.view');
        Route::post('company-profile', [\App\Http\Controllers\Api\CompanyProfileController::class, 'update'])
            ->middleware('api.permission:company-profile.edit');

        // ── Sucursales (administrativo, sin plan). Solo listar y editar
        //    nombre/dirección/teléfono; el alta y baja quedan en la web.
        Route::get('branches', [\App\Http\Controllers\Api\BranchController::class, 'index'])
            ->middleware('api.permission:branches.view');
        Route::put('branches/{branch}', [\App\Http\Controllers\Api\BranchController::class, 'update'])
            ->middleware('api.permission:branches.edit');

        // ── Reportes del móvil: Finanzas (caja) e Inventario ────────
        Route::middleware('api.plan:cash')->group(function () {
            Route::get('reports/cash', [\App\Http\Controllers\Api\ReportsController::class, 'cash'])
                ->middleware('api.permission:cash-registers.view');
        });
        // Cuentas por cobrar (ventas crédito + OTs con saldo) y por pagar (compras).
        Route::get('reports/receivables', [\App\Http\Controllers\Api\ReportsController::class, 'receivables'])
            ->middleware('api.permission:cash-registers.view,sales.view,workshop.view');
        Route::get('reports/payables', [\App\Http\Controllers\Api\ReportsController::class, 'payables'])
            ->middleware('api.permission:accounts-payable.view,purchases.view,cash-registers.view');
        // Ganancias (precio − costo) de ventas y taller.
        Route::get('reports/profit', [\App\Http\Controllers\Api\ReportsController::class, 'profit'])
            ->middleware('api.permission:income-statement.view');
        Route::middleware('api.plan:inventory')->group(function () {
            Route::get('reports/inventory', [\App\Http\Controllers\Api\ReportsController::class, 'inventory'])
                ->middleware('api.permission:products.view');
            // Catálogo público por sucursal: enlace, QR y PDF.
            Route::get('catalog/branches', [\App\Http\Controllers\Api\CatalogLinkController::class, 'index'])
                ->middleware('api.permission:products.view');
            Route::get('catalog/branches/{branch}/count', [\App\Http\Controllers\Api\CatalogLinkController::class, 'count'])
                ->middleware('api.permission:products.view');
        });

        // ── Módulo Ventas / POS (plan: sales) ──────────────────────
        Route::middleware('api.plan:sales')->group(function () {

            Route::get('dashboard/sales', [DashboardController::class, 'sales'])
                ->middleware('api.permission:sales-dashboard.view');

            Route::get('products', [ProductController::class, 'index'])
                ->middleware('api.permission:products.view,pos.access,sales.view');
            Route::get('products/{product}', [ProductController::class, 'show'])
                ->middleware('api.permission:products.view,pos.access,sales.view');

            Route::get('clients', [ClientController::class, 'index'])
                ->middleware('api.permission:clients.view,pos.access,sales.view');
            Route::post('clients', [ClientController::class, 'store'])
                ->middleware('api.permission:clients.create');
            // Ficha del cliente (datos + actividad por tabs) y edición.
            Route::get('clients/{client}', [ClientController::class, 'show'])
                ->middleware('api.permission:clients.view,pos.access,sales.view');
            Route::put('clients/{client}', [ClientController::class, 'update'])
                ->middleware('api.permission:clients.edit');

            // Caja
            Route::get('cash/current-session', [CashSessionController::class, 'current'])
                ->middleware('api.permission:cash.operate,pos.access');
            Route::get('cash/registers', [CashSessionController::class, 'registers'])
                ->middleware('api.permission:cash.operate,pos.access');
            Route::post('cash/open', [CashSessionController::class, 'open'])
                ->middleware('api.permission:cash.operate');
            Route::post('cash/close', [CashSessionController::class, 'close'])
                ->middleware('api.permission:cash.operate');
            Route::get('cash/movements', [CashSessionController::class, 'movements'])
                ->middleware('api.permission:cash.operate,pos.access');
            Route::post('cash/expense', [CashSessionController::class, 'storeExpense'])
                ->middleware('api.permission:cash.operate');

            // Ventas
            Route::get('sales', [SaleController::class, 'index'])
                ->middleware('api.permission:sales.view,pos.access');
            Route::get('sales/summary', [SaleController::class, 'summary'])
                ->middleware('api.permission:sales.view,pos.access');
            Route::get('sales/{sale}', [SaleController::class, 'show'])
                ->middleware('api.permission:sales.view,pos.access');
            Route::post('sales', [SaleController::class, 'store'])
                ->middleware('api.permission:pos.access,sales.create');

            // Préstamos de repuestos (a mecánicos o clientes)
            Route::get('loans', [\App\Http\Controllers\Api\ProductLoanController::class, 'index'])
                ->middleware('api.permission:loans.view');
            Route::get('loans/borrowers', [\App\Http\Controllers\Api\ProductLoanController::class, 'borrowers'])
                ->middleware('api.permission:loans.create');
            Route::get('loans/products', [\App\Http\Controllers\Api\ProductLoanController::class, 'products'])
                ->middleware('api.permission:loans.create');
            Route::post('loans', [\App\Http\Controllers\Api\ProductLoanController::class, 'store'])
                ->middleware('api.permission:loans.create');
            Route::get('loans/{loan}', [\App\Http\Controllers\Api\ProductLoanController::class, 'show'])
                ->middleware('api.permission:loans.view');
            Route::post('loans/{loan}/return', [\App\Http\Controllers\Api\ProductLoanController::class, 'settleReturn'])
                ->middleware('api.permission:loans.settle');
            Route::post('loans/{loan}/sell', [\App\Http\Controllers\Api\ProductLoanController::class, 'settleSale'])
                ->middleware('api.permission:loans.settle');
        });

        // ── Módulo Taller (plan: workshop) ─────────────────────────
        Route::middleware('api.plan:workshop')->group(function () {
            Route::get('dashboard/workshop', [DashboardController::class, 'workshop'])
                ->middleware('api.permission:workshop-dashboard.view');
            // Catálogos de apoyo
            Route::get('mechanics', [WorkshopMetaController::class, 'mechanics'])
                ->middleware('api.permission:workshop.view,mechanics.view');
            // Catálogo de servicios: listado/gestión (tab Servicios) y alta rápida (desde la cita)
            Route::get('services', [\App\Http\Controllers\Api\ServiceController::class, 'index'])
                ->middleware('api.permission:services.view,services.create,services.edit');
            Route::post('services', [\App\Http\Controllers\Api\ServiceController::class, 'store'])
                ->middleware('api.permission:services.create');
            Route::put('services/{service}', [\App\Http\Controllers\Api\ServiceController::class, 'update'])
                ->middleware('api.permission:services.edit');
            // Gestión de mecánicos (listado completo + alta/edición)
            Route::get('mechanics/all', [MechanicController::class, 'index'])
                ->middleware('api.permission:mechanics.view');
            Route::post('mechanics', [MechanicController::class, 'store'])
                ->middleware('api.permission:mechanics.create');
            Route::put('mechanics/{mechanic}', [MechanicController::class, 'update'])
                ->middleware('api.permission:mechanics.edit');
            Route::get('vehicles', [WorkshopMetaController::class, 'vehicles'])
                ->middleware('api.permission:workshop.view,vehicles.view');

            Route::get('work-orders/summary', [WorkOrderController::class, 'todaySummary'])
                ->middleware('api.permission:workshop.view');
            Route::get('work-orders', [WorkOrderController::class, 'index'])
                ->middleware('api.permission:workshop.view');
            Route::get('work-orders/{order}', [WorkOrderController::class, 'show'])
                ->middleware('api.permission:workshop.view');
            Route::post('work-orders', [WorkOrderController::class, 'store'])
                ->middleware('api.permission:workshop.create');
            // Servicio rápido: OT creada + entregada + cobrada en un paso.
            Route::post('work-orders/quick', [WorkOrderController::class, 'quick'])
                ->middleware('api.permission:workshop.create');

            // Editar datos de una OT en curso y reabrir una entregada (caja abierta).
            Route::put('work-orders/{order}', [WorkOrderController::class, 'update'])
                ->middleware('api.permission:workshop.edit');
            Route::post('work-orders/{order}/reopen', [WorkOrderController::class, 'reopen'])
                ->middleware('api.permission:workshop.edit');
            Route::post('work-orders/{order}/services', [WorkOrderController::class, 'addService'])
                ->middleware('api.permission:workshop.edit');
            Route::delete('work-orders/{order}/services/{service}', [WorkOrderController::class, 'removeService'])
                ->middleware('api.permission:workshop.edit');
            Route::post('work-orders/{order}/parts', [WorkOrderController::class, 'addPart'])
                ->middleware('api.permission:workshop.edit');
            Route::delete('work-orders/{order}/parts/{part}', [WorkOrderController::class, 'removePart'])
                ->middleware('api.permission:workshop.edit');
            Route::post('work-orders/{order}/diagnosis', [WorkOrderController::class, 'diagnosis'])
                ->middleware('api.permission:workshop.edit');
            Route::post('work-orders/{order}/mechanic', [WorkOrderController::class, 'assignMechanic'])
                ->middleware('api.permission:workshop.edit');
            Route::post('work-orders/{order}/status', [WorkOrderController::class, 'changeStatus'])
                ->middleware('api.permission:workshop.edit');
            Route::post('work-orders/{order}/deliver', [WorkOrderController::class, 'deliver'])
                ->middleware('api.permission:workshop.deliver');

            // Enlace público de seguimiento
            Route::get('work-orders/{order}/share', [WorkOrderController::class, 'share'])
                ->middleware('api.permission:workshop.view');

            // Fotos de la OT
            Route::get('work-orders/{order}/photos', [WorkOrderController::class, 'photos'])
                ->middleware('api.permission:workshop.view');
            Route::post('work-orders/{order}/photos', [WorkOrderController::class, 'addPhotos'])
                ->middleware('api.permission:workshop.edit');
            Route::put('work-orders/{order}/photos/{photo}', [WorkOrderController::class, 'updatePhoto'])
                ->middleware('api.permission:workshop.edit');
            Route::delete('work-orders/{order}/photos/{photo}', [WorkOrderController::class, 'deletePhoto'])
                ->middleware('api.permission:workshop.edit');

            // Pago a mecánicos
            Route::get('mechanic-payments', [MechanicPaymentController::class, 'summary'])
                ->middleware('api.permission:mechanic-payments.view');
            Route::get('mechanic-payments/{mechanic}', [MechanicPaymentController::class, 'show'])
                ->middleware('api.permission:mechanic-payments.view');
            Route::post('mechanic-payments', [MechanicPaymentController::class, 'store'])
                ->middleware('api.permission:mechanic-payments.pay');

            // Agenda / Citas
            Route::get('appointments/meta', [AppointmentController::class, 'meta'])
                ->middleware('api.permission:appointments.view');
            Route::get('appointments/range', [AppointmentController::class, 'range'])
                ->middleware('api.permission:appointments.view');
            Route::get('appointments/client-by-phone', [AppointmentController::class, 'clientByPhone'])
                ->middleware('api.permission:appointments.create,appointments.edit');
            Route::get('appointments', [AppointmentController::class, 'index'])
                ->middleware('api.permission:appointments.view');
            Route::post('appointments', [AppointmentController::class, 'store'])
                ->middleware('api.permission:appointments.create');
            Route::put('appointments/{appointment}', [AppointmentController::class, 'update'])
                ->middleware('api.permission:appointments.edit');
            Route::post('appointments/{appointment}/status', [AppointmentController::class, 'changeStatus'])
                ->middleware('api.permission:appointments.edit');
            Route::post('appointments/{appointment}/convert', [AppointmentController::class, 'convertToWorkOrder'])
                ->middleware('api.permission:workshop.create');
            Route::delete('appointments/{appointment}', [AppointmentController::class, 'destroy'])
                ->middleware('api.permission:appointments.delete');
        });

        // ── Cajas: gestión y asignación a personal (plan: cash) ────
        Route::middleware('api.plan:cash')->group(function () {
            Route::get('cash-registers', [CashRegisterController::class, 'index'])
                ->middleware('api.permission:cash-registers.view');
            Route::get('cash-registers/form-data', [CashRegisterController::class, 'formData'])
                ->middleware('api.permission:cash-registers.create,cash-registers.edit');
            Route::post('cash-registers', [CashRegisterController::class, 'store'])
                ->middleware('api.permission:cash-registers.create');
            Route::put('cash-registers/{cashRegister}', [CashRegisterController::class, 'update'])
                ->middleware('api.permission:cash-registers.edit');
        });

        // ── Módulo Inventario (plan: inventory) ────────────────────
        Route::middleware('api.plan:inventory')->group(function () {
            // Análisis de precios (competencia y proveedores)
            Route::get('price-intel/sources', [\App\Http\Controllers\Api\PriceIntelController::class, 'sources'])
                ->middleware('api.permission:price-intel.capture');
            Route::post('price-intel/competitors', [\App\Http\Controllers\Api\PriceIntelController::class, 'storeCompetitor'])
                ->middleware('api.permission:price-intel.capture');
            Route::post('price-intel/observations', [\App\Http\Controllers\Api\PriceIntelController::class, 'storeObservation'])
                ->middleware('api.permission:price-intel.capture');
            Route::get('price-intel/products/{product}', [\App\Http\Controllers\Api\PriceIntelController::class, 'product'])
                ->middleware('api.permission:price-intel.view');
            Route::get('price-intel/alerts', [\App\Http\Controllers\Api\PriceIntelController::class, 'alerts'])
                ->middleware('api.permission:price-intel.view');
            Route::post('price-intel/products/{product}/apply', [\App\Http\Controllers\Api\PriceIntelController::class, 'apply'])
                ->middleware('api.permission:price-intel.apply');

            Route::post('products/{product}/stock-adjust', [ProductController::class, 'adjustStock'])
                ->middleware('api.permission:products.edit');
            Route::get('product-form-data', [ProductController::class, 'formData'])
                ->middleware('api.permission:products.create,products.edit');
            Route::post('products', [ProductController::class, 'store'])
                ->middleware('api.permission:products.create');
            Route::put('products/{product}', [ProductController::class, 'update'])
                ->middleware('api.permission:products.edit');
            // Foto principal del producto (multipart): se actualiza de un toque
            // desde el listado o desde la hoja de edición.
            Route::post('products/{product}/photo', [ProductController::class, 'updatePhoto'])
                ->middleware('api.permission:products.edit');
            Route::delete('products/{product}/photo', [ProductController::class, 'destroyPhoto'])
                ->middleware('api.permission:products.edit');

            // Catálogos del hub Inventario (categorías, marcas, orígenes, marcas y
            // modelos de moto). Una ruta por tipo para gatear con SU permiso; el
            // alta también se permite a quien crea/edita productos (selector
            // "escribir y crear" del formulario de producto).
            foreach (\App\Http\Controllers\Api\CatalogController::TYPES as $type => [, $module]) {
                Route::get("catalogs/{$type}", [\App\Http\Controllers\Api\CatalogController::class, 'index'])
                    ->defaults('type', $type)
                    ->middleware("api.permission:{$module}.view,{$module}.create,{$module}.edit,products.create,products.edit");
                Route::post("catalogs/{$type}", [\App\Http\Controllers\Api\CatalogController::class, 'store'])
                    ->defaults('type', $type)
                    ->middleware("api.permission:{$module}.create,products.create,products.edit");
                Route::put("catalogs/{$type}/{id}", [\App\Http\Controllers\Api\CatalogController::class, 'update'])
                    ->defaults('type', $type)
                    ->middleware("api.permission:{$module}.edit")
                    ->whereNumber('id');
            }
        });

        // ── Módulo Compras (plan: purchases) ───────────────────────
        Route::middleware('api.plan:purchases')->group(function () {
            Route::get('dashboard/purchases', [DashboardController::class, 'purchases'])
                ->middleware('api.permission:purchases-dashboard.view');
            Route::get('suppliers', [SupplierController::class, 'index'])
                ->middleware('api.permission:suppliers.view,purchase-orders.view');
            Route::post('suppliers', [SupplierController::class, 'store'])
                ->middleware('api.permission:suppliers.create');

            Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])
                ->middleware('api.permission:purchase-orders.view,goods-receipts.view');
            Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])
                ->middleware('api.permission:purchase-orders.create');
            Route::post('purchases/direct', [PurchaseOrderController::class, 'directPurchase'])
                ->middleware('api.permission:purchases.create');
            Route::get('purchases', [PurchaseOrderController::class, 'directPurchases'])
                ->middleware('api.permission:purchases.view,accounts-payable.view');
            Route::get('purchases/{purchase}', [PurchaseOrderController::class, 'purchaseDetail'])
                ->middleware('api.permission:purchases.view');
            // Pago (parcial o total) de una compra: caja abierta o cuenta de tesorería.
            Route::post('purchases/{purchase}/pay', [PurchaseOrderController::class, 'payPurchase'])
                ->middleware('api.permission:accounts-payable.pay');
            Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])
                ->middleware('api.permission:purchase-orders.view,goods-receipts.view');
            Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])
                ->middleware('api.permission:purchase-orders.edit');
            Route::post('purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])
                ->middleware('api.permission:goods-receipts.create');

            // Tesorería (Finanzas): cuentas + ingresos/gastos
            Route::get('treasury/accounts', [TreasuryController::class, 'index'])
                ->middleware('api.permission:treasury.view');
            Route::post('treasury/accounts', [TreasuryController::class, 'storeAccount'])
                ->middleware('api.permission:treasury.manage');
            Route::get('treasury/accounts/{account}', [TreasuryController::class, 'show'])
                ->middleware('api.permission:treasury.view');
            Route::post('treasury/accounts/{account}/movements', [TreasuryController::class, 'storeMovement'])
                ->middleware('api.permission:treasury.manage');
        });
    });
});
