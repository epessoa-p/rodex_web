<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/cash-registers.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/inventory.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/purchases.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/sales.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/workshop.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/motos.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/rentals.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/statistics.php'));
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/loyalty.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // IP real detrás de Cloudflare/balanceador: TRUSTED_PROXIES=* en .env.
        // Vacío = no se confía en cabeceras de proxy (la IP es la de la conexión).
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Seguridad: IPs bloqueadas fuera antes que nada; cabeceras del navegador.
        // (append: corre después de TrustProxies, así ve la IP real del visitante)
        $middleware->append(\App\Http\Middleware\BlockBlockedIp::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // 1) SetTenant fija la empresa activa (aísla los datos por global scope).
        // 2) EnsureSubscriptionActive corta el acceso si la suscripción venció.
        $middleware->web(append: [
            // 0) Un usuario desactivado pierde la sesión en su siguiente petición.
            \App\Http\Middleware\EnsureUserActive::class,
            \App\Http\Middleware\SetTenant::class,
            \App\Http\Middleware\EnsureSubscriptionActive::class,
        ]);

        // Tope general de la API: ver el limitador 'api' en AppServiceProvider.
        $middleware->throttleApi();

        $middleware->alias([
            'check-role' => \App\Http\Middleware\CheckRole::class,
            'check-company' => \App\Http\Middleware\CheckCompany::class,
            'check-permission' => \App\Http\Middleware\CheckPermission::class,
            'set-tenant' => \App\Http\Middleware\SetTenant::class,
            'subscription' => \App\Http\Middleware\EnsureSubscriptionActive::class,
            'plan' => \App\Http\Middleware\CheckPlanModule::class,

            // ── API (tokens, sin sesión) ──────────────────────────
            'api.fresh' => \App\Http\Middleware\Api\EnsureTokenFresh::class,
            'api.tenant' => \App\Http\Middleware\Api\SetTenantFromApi::class,
            'api.subscription' => \App\Http\Middleware\Api\EnsureSubscriptionActiveApi::class,
            'api.plan' => \App\Http\Middleware\Api\CheckPlanModuleApi::class,
            'api.permission' => \App\Http\Middleware\Api\CheckPermissionApi::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
