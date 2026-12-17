<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\SystemResetController;
use App\Http\Controllers\Admin\CargoController;
use App\Http\Controllers\Admin\PersonalController;
use App\Http\Controllers\Clients\ClientController;
use App\Http\Controllers\DocumentTemplates\DocumentTemplateController;
use Illuminate\Support\Facades\Route;

// Guest routes
Route::middleware('guest')->group(function () {
    Route::get('/login',  [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.store')->middleware('throttle:20,1');
});

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/select-company',             [LoginController::class, 'selectCompany'])->name('select-company');
    Route::post('/set-company/{companyId}',   [LoginController::class, 'setCompany'])->name('set-company');

    // Pantalla de suscripción vencida/suspendida (accesible aunque esté bloqueada).
    Route::get('/suscripcion', [SubscriptionController::class, 'blocked'])->name('subscription.blocked');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ── Manual de usuario (capítulos según módulos/permisos del usuario) ──
    Route::get('/manual',              [\App\Http\Controllers\ManualController::class, 'index'])->name('manual.index');
    Route::get('/manual/pdf/{slug?}',  [\App\Http\Controllers\ManualController::class, 'pdf'])->name('manual.pdf');
    Route::get('/manual/{slug}',       [\App\Http\Controllers\ManualController::class, 'show'])->name('manual.show');

    // ── Finanzas → Pagos: entrada del hub (abre el primer tab visible) ──
    Route::get('/finanzas/pagos', [\App\Http\Controllers\Finance\PaymentsController::class, 'index'])->name('payments.index');

    // ── Estado de resultados ──────────────────────────────────────
    Route::get('/estado-resultados', [\App\Http\Controllers\Reports\IncomeStatementController::class, 'index'])->name('income-statement.index')->middleware('check-permission:income-statement.view');
    // Ganancias (precio − costo) de ventas y taller.
    Route::get('/ganancias', [\App\Http\Controllers\Reports\ProfitReportController::class, 'index'])->name('profit-report.index')->middleware('check-permission:income-statement.view');
    // Cambios de precio y costo (auditoría del dueño).
    Route::get('/cambios-de-precio', [\App\Http\Controllers\Reports\PriceHistoryController::class, 'index'])->name('price-history.index')->middleware('check-permission:income-statement.view');

    // ── Mi empresa (la empresa activa edita sus datos) ────────────
    Route::get('/mi-empresa', [\App\Http\Controllers\CompanyProfileController::class, 'edit'])->name('company-profile.edit')->middleware('check-permission:company-profile.view');
    Route::put('/mi-empresa', [\App\Http\Controllers\CompanyProfileController::class, 'update'])->name('company-profile.update')->middleware('check-permission:company-profile.edit');

    // ── Empresas (solo super_admin) ───────────────────────────────
    Route::middleware('check-role:super_admin')->prefix('admin/companies')->name('companies.')->group(function () {
        Route::get('/',               [CompanyController::class, 'index'])->name('index');
        Route::get('/create',         [CompanyController::class, 'create'])->name('create');
        Route::post('/',              [CompanyController::class, 'store'])->name('store');
        Route::get('/{company}',      [CompanyController::class, 'show'])->name('show');
        Route::get('/{company}/edit', [CompanyController::class, 'edit'])->name('edit');
        Route::put('/{company}',      [CompanyController::class, 'update'])->name('update');
        Route::patch('/{company}/toggle-active', [CompanyController::class, 'toggleActive'])->name('toggle-active');
        Route::delete('/{company}',   [CompanyController::class, 'destroy'])->name('destroy');
        // Datos de prueba (pantalla propia): Mercado + Ventas / Taller / Compras
        Route::get('/{company}/demo',           [\App\Http\Controllers\Admin\CompanyDemoController::class, 'show'])->name('demo');
        Route::post('/{company}/demo/market',   [\App\Http\Controllers\Admin\CompanyDemoController::class, 'loadMarket'])->name('demo.market.load');
        Route::delete('/{company}/demo/market', [\App\Http\Controllers\Admin\CompanyDemoController::class, 'clearMarket'])->name('demo.market.clear');
        Route::post('/{company}/demo/{module}', [\App\Http\Controllers\Admin\CompanyDemoController::class, 'load'])
            ->whereIn('module', ['sales', 'workshop', 'appointments', 'purchases', 'all'])->name('demo.load');
        Route::delete('/{company}/demo/{module}', [\App\Http\Controllers\Admin\CompanyDemoController::class, 'clear'])
            ->whereIn('module', ['sales', 'workshop', 'appointments', 'purchases', 'all'])->name('demo.clear');
    });

    // ── Suscripciones SaaS: panel del operador (solo super_admin) ──
    Route::middleware('check-role:super_admin')->prefix('admin/subscriptions')->name('subscriptions.')->group(function () {
        Route::get('/',                       [AdminSubscriptionController::class, 'index'])->name('index');
        Route::get('/{company}/edit',         [AdminSubscriptionController::class, 'edit'])->name('edit');
        Route::put('/{company}',              [AdminSubscriptionController::class, 'update'])->name('update');
        Route::post('/{company}/renew',       [AdminSubscriptionController::class, 'renew'])->name('renew');
        Route::post('/{company}/suspend',     [AdminSubscriptionController::class, 'suspend'])->name('suspend');
        Route::post('/{company}/cancel',      [AdminSubscriptionController::class, 'cancel'])->name('cancel');
    });

    // ── Planes: configuración de la plataforma (solo super_admin) ──
    Route::middleware('check-role:super_admin')->group(function () {
        Route::resource('admin/plans', PlanController::class)->names('plans')->except('show');
        // Subir/bajar un plan una posición en el listado.
        Route::post('admin/plans/{plan}/move/{direction}', [PlanController::class, 'move'])
            ->whereIn('direction', ['up', 'down'])
            ->name('plans.move');
    });

    // ── Roles (solo super_admin) ──────────────────────────────────
    Route::middleware('check-role:super_admin')->prefix('admin/roles')->name('roles.')->group(function () {
        Route::get('/',           [RoleController::class, 'index'])->name('index');
        Route::get('/create',     [RoleController::class, 'create'])->name('create');
        Route::post('/',          [RoleController::class, 'store'])->name('store');
        Route::get('/{role}',     [RoleController::class, 'show'])->name('show');
        Route::get('/{role}/edit',[RoleController::class, 'edit'])->name('edit');
        Route::put('/{role}',     [RoleController::class, 'update'])->name('update');
        Route::delete('/{role}',  [RoleController::class, 'destroy'])->name('destroy');
    });

    // ── Reinicio del sistema (solo super_admin) ───────────────────
    Route::middleware('check-role:super_admin')->group(function () {
        Route::get('admin/system/reset',  [SystemResetController::class, 'index'])->name('system.reset');
        Route::post('admin/system/reset', [SystemResetController::class, 'run'])->name('system.reset.run');
    });

    // ── Usuarios ──────────────────────────────────────────────────
    // IMPORTANTE: /create debe registrarse ANTES de /{user} (wildcard)
    // Disponibilidad de nombre de usuario: la usa el formulario de Personal (cualquier empresa).
    Route::get('admin/users/check-username', [UserController::class, 'checkUsername'])->name('users.check-username');
    // Solo PLATAFORMA (super_admin): las empresas crean sus usuarios desde Personal.
    Route::middleware('check-role:super_admin')->prefix('admin/users')->name('users.')->group(function () {
        Route::get('/',               [UserController::class, 'index'])->name('index')->middleware('check-permission:users.view');
        Route::get('/create',         [UserController::class, 'create'])->name('create')->middleware('check-permission:users.create');
        Route::post('/',              [UserController::class, 'store'])->name('store')->middleware('check-permission:users.create');
        Route::get('/{user}',         [UserController::class, 'show'])->name('show')->middleware('check-permission:users.view');
        Route::get('/{user}/edit',                           [UserController::class, 'edit'])->name('edit')->middleware('check-permission:users.edit');
        Route::put('/{user}',                                [UserController::class, 'update'])->name('update')->middleware('check-permission:users.edit');
        Route::post('/{user}/assign-role/{company}/{role}',  [UserController::class, 'assignRole'])->name('assign-role')->middleware('check-permission:users.edit');
        Route::delete('/{user}',                             [UserController::class, 'destroy'])->name('destroy')->middleware('check-permission:users.delete');
    });

    // Campanita: avisos + novedades (cualquier usuario con sesión).
    Route::get('/notifications',               [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/updates/seen', [\App\Http\Controllers\NotificationController::class, 'seen'])->name('notifications.seen');
    Route::get('/novedades',                   [\App\Http\Controllers\NotificationController::class, 'updates'])->name('notifications.updates');

    // Novedades de Rodex (solo PLATAFORMA): lo que aparece en la campanita.
    Route::middleware('check-role:super_admin')->prefix('admin/system-updates')->name('system-updates.')->group(function () {
        Route::get('/',                        [\App\Http\Controllers\Admin\SystemUpdateController::class, 'index'])->name('index');
        Route::get('/create',                  [\App\Http\Controllers\Admin\SystemUpdateController::class, 'create'])->name('create');
        Route::post('/',                       [\App\Http\Controllers\Admin\SystemUpdateController::class, 'store'])->name('store');
        Route::get('/{systemUpdate}/edit',     [\App\Http\Controllers\Admin\SystemUpdateController::class, 'edit'])->name('edit');
        Route::put('/{systemUpdate}',          [\App\Http\Controllers\Admin\SystemUpdateController::class, 'update'])->name('update');
        Route::patch('/{systemUpdate}/toggle', [\App\Http\Controllers\Admin\SystemUpdateController::class, 'toggle'])->name('toggle');
        Route::delete('/{systemUpdate}',       [\App\Http\Controllers\Admin\SystemUpdateController::class, 'destroy'])->name('destroy');
    });

    // Seguridad (solo PLATAFORMA): intentos de login, IPs bloqueadas y de confianza.
    Route::middleware('check-role:super_admin')->prefix('admin/security')->name('security.')->group(function () {
        Route::get('/',                       [\App\Http\Controllers\Admin\SecurityController::class, 'index'])->name('index');
        Route::post('/block',                 [\App\Http\Controllers\Admin\SecurityController::class, 'block'])->name('block');
        Route::delete('/blocked/{blockedIp}', [\App\Http\Controllers\Admin\SecurityController::class, 'unblock'])->name('unblock');
        Route::post('/trusted',               [\App\Http\Controllers\Admin\SecurityController::class, 'trust'])->name('trust');
        Route::delete('/trusted/{trustedIp}', [\App\Http\Controllers\Admin\SecurityController::class, 'untrust'])->name('untrust');
    });

    // ── Sucursales ────────────────────────────────────────────────
    Route::prefix('admin/branches')->name('branches.')->group(function () {
        Route::get('/',          [BranchController::class, 'index'])->name('index')->middleware('check-permission:branches.view');
        Route::get('/create',    [BranchController::class, 'create'])->name('create')->middleware('check-permission:branches.create');
        Route::post('/',         [BranchController::class, 'store'])->name('store')->middleware('check-permission:branches.create');
        Route::get('/{branch}',  [BranchController::class, 'show'])->name('show')->middleware('check-permission:branches.view');
        Route::get('/{branch}/edit', [BranchController::class, 'edit'])->name('edit')->middleware('check-permission:branches.edit');
        Route::put('/{branch}',      [BranchController::class, 'update'])->name('update')->middleware('check-permission:branches.edit');
        Route::delete('/{branch}',   [BranchController::class, 'destroy'])->name('destroy')->middleware('check-permission:branches.delete');
    });

    // ── Cargos ────────────────────────────────────────────────────
    Route::prefix('admin/cargos')->name('cargos.')->group(function () {
        Route::get('/',                        [CargoController::class, 'index'])->name('index')->middleware('check-permission:cargos.view');
        Route::get('/create',                  [CargoController::class, 'create'])->name('create')->middleware('check-permission:cargos.create');
        Route::post('/',                       [CargoController::class, 'store'])->name('store')->middleware('check-permission:cargos.create');
        Route::get('/role-permissions/{role}', [CargoController::class, 'rolePermissions'])->name('role-permissions')->middleware('check-permission:cargos.view');
        Route::get('/plan-features',           [CargoController::class, 'planFeatures'])->name('plan-features')->middleware('check-permission:cargos.create,cargos.edit');
        Route::get('/{cargo}/edit',            [CargoController::class, 'edit'])->name('edit')->middleware('check-permission:cargos.edit');
        Route::put('/{cargo}',                 [CargoController::class, 'update'])->name('update')->middleware('check-permission:cargos.edit');
        Route::delete('/{cargo}',              [CargoController::class, 'destroy'])->name('destroy')->middleware('check-permission:cargos.delete');
    });

    // ── Personal ──────────────────────────────────────────────────
    Route::prefix('admin/personal')->name('personal.')->group(function () {
        Route::get('/',               [PersonalController::class, 'index'])->name('index')->middleware('check-permission:personal.view');
        Route::get('/create',         [PersonalController::class, 'create'])->name('create')->middleware('check-permission:personal.create');
        Route::post('/',              [PersonalController::class, 'store'])->name('store')->middleware('check-permission:personal.create');
        // Cargos de una empresa (JSON) para poblar el select según la empresa elegida.
        Route::get('/cargos',         [PersonalController::class, 'cargosByCompany'])->name('cargos')->middleware('check-permission:personal.create,personal.edit');
        // Sucursales de una empresa (JSON) para el select de sucursal según la empresa.
        Route::get('/branches',       [PersonalController::class, 'branchesByCompany'])->name('branches')->middleware('check-permission:personal.create,personal.edit');
        Route::get('/{personal}/edit',[PersonalController::class, 'edit'])->name('edit')->middleware('check-permission:personal.edit');
        Route::put('/{personal}',     [PersonalController::class, 'update'])->name('update')->middleware('check-permission:personal.edit');
        Route::delete('/{personal}',  [PersonalController::class, 'destroy'])->name('destroy')->middleware('check-permission:personal.delete');
    });

    // ── Plantillas de documento ───────────────────────────────────
    // Solo PLATAFORMA (super_admin).
    Route::middleware('check-role:super_admin')->prefix('document-templates')->name('document-templates.')->group(function () {
        Route::get('/',       [DocumentTemplateController::class, 'index'])->name('index')->middleware('check-permission:document-templates.view');
        Route::get('/create', [DocumentTemplateController::class, 'create'])->name('create')->middleware('check-permission:document-templates.create');
        Route::post('/',      [DocumentTemplateController::class, 'store'])->name('store')->middleware('check-permission:document-templates.create');
        Route::get('/{documentTemplate}/download/word', [DocumentTemplateController::class, 'downloadWord'])->name('download.word')->middleware('check-permission:document-templates.view');
        Route::get('/{documentTemplate}/export/pdf',    [DocumentTemplateController::class, 'exportPdf'])->name('export.pdf')->middleware('check-permission:document-templates.view');
        Route::get('/{documentTemplate}',               [DocumentTemplateController::class, 'show'])->name('show')->middleware('check-permission:document-templates.view');
        Route::get('/{documentTemplate}/edit',          [DocumentTemplateController::class, 'edit'])->name('edit')->middleware('check-permission:document-templates.edit');
        Route::put('/{documentTemplate}',               [DocumentTemplateController::class, 'update'])->name('update')->middleware('check-permission:document-templates.edit');
        Route::delete('/{documentTemplate}',            [DocumentTemplateController::class, 'destroy'])->name('destroy')->middleware('check-permission:document-templates.delete');
    });

    // ── Clientes (dentro del grupo auth: antes quedaba fuera y solo lo
    //    protegía check-permission; una ruta nueva sin permiso habría sido pública) ──────────────────────────────────────────────────
    Route::prefix('admin/clients')->name('clients.')->group(function () {
        Route::get('/',               [ClientController::class, 'index'])->name('index')->middleware('check-permission:clients.view');
        Route::get('/create',         [ClientController::class, 'create'])->name('create')->middleware('check-permission:clients.create');
        Route::post('/quick',         [ClientController::class, 'quickStore'])->name('quick-store')->middleware('check-permission:clients.create');
        Route::post('/',              [ClientController::class, 'store'])->name('store')->middleware('check-permission:clients.create');
        Route::get('/{client}',       [ClientController::class, 'show'])->name('show')->middleware('check-permission:clients.view');
        Route::get('/{client}/edit',  [ClientController::class, 'edit'])->name('edit')->middleware('check-permission:clients.edit');
        Route::put('/{client}',       [ClientController::class, 'update'])->name('update')->middleware('check-permission:clients.edit');
        Route::delete('/{client}',    [ClientController::class, 'destroy'])->name('destroy')->middleware('check-permission:clients.delete');
        // Descarga autorizada: los documentos viven en disco privado, fuera de public/.
        Route::get('/documents/{document}/download', [ClientController::class, 'downloadDocument'])->name('documents.download')->middleware('check-permission:clients.view');
        Route::delete('/documents/{document}', [ClientController::class, 'destroyDocument'])->name('documents.destroy')->middleware('check-permission:clients.edit');
    });
});


// Fallback
Route::redirect('/', '/dashboard');
