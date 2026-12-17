@extends('layouts.base')

@section('content')
@php
    $currentCompany = auth()->user()->getCurrentCompany();
    $activeCompanies = auth()->user()->activeCompanies()->get();

    // ── Sección Reportes (la usan el sidebar y el menú offcanvas) ──
    // Estadísticas depende además del PLAN (su ruta va con plan:statistics), así
    // que se valida aquí para no ofrecer un enlace que terminaría en un 403.
    $canIncomeStatement = auth()->user()->is_super_admin
        || auth()->user()->hasPermissionInCompany('income-statement.view', $currentCompany);
    $canStatistics = auth()->user()->is_super_admin
        || (auth()->user()->hasPermissionInCompany('statistics.view', $currentCompany)
            && (bool) $currentCompany?->planAllows('statistics'));

    // ── Manual: capítulo de la pantalla actual para el botón "?" del topbar ──
    $manualHelp = \App\Support\UserManual::chapterForRoute(
        request()->route()?->getName(),
        \App\Support\UserManual::visibleFor(auth()->user(), $currentCompany)
    );
@endphp

<div class="app-shell d-flex">
    <aside class="app-sidebar">
        <div class="sidebar-brand">
            <button class="btn btn-link p-0 me-2 d-lg-none text-white" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebarMobile" aria-controls="appSidebarMobile">
                <i class="bi bi-list fs-4"></i>
            </button>
            @if(auth()->user()->is_super_admin)
                {{-- Modo global: marca de la plataforma (Rodex). --}}
                <div class="brand-global">
                    <img src="{{ asset(config('brand.logo')) }}" alt="{{ config('brand.name') }}">
                    <div class="brand-global-name">{{ config('brand.name') }}</div>
                    <small class="brand-subtitle d-block mt-2">Modo global</small>
                </div>
            @else
                <div class="brand-icon">
                    <img src="{{ $currentCompany?->logo_url ?? asset(config('brand.logo_sm')) }}"
                         alt="{{ $currentCompany?->name ?? config('brand.name') }}">
                </div>
                <div>
                    <div class="brand-title">{{ $currentCompany?->name ?? config('brand.name') }}</div>
                </div>
            @endif
        </div>

        <div class="sidebar-section-title" data-sec="general">General</div>
        <ul class="nav flex-column gap-1">
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('manual.*') ? 'active' : '' }}" href="{{ route('manual.index') }}">
                    <i class="bi bi-book"></i> Manual de usuario
                </a>
            </li>
            {{-- "Estadísticas" vive ahora en la sección Reportes. --}}
            @if(auth()->user()->is_super_admin){{-- Plantillas: solo plataforma --}}
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('document-templates.*') ? 'active' : '' }}" href="{{ route('document-templates.index') }}">
                    <i class="bi bi-file-earmark-ruled"></i> Plantillas
                </a>
            </li>
            @endif
        </ul>

        @if(auth()->user()->is_super_admin)
        <div class="sidebar-section-title mt-4" data-sec="sistema">Sistema</div>
        <ul class="nav flex-column gap-1">
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('companies.*') ? 'active' : '' }}" href="{{ route('companies.index') }}">
                    <i class="bi bi-building"></i> Empresas
                </a>
            </li>
            {{-- Usuarios: solo plataforma; las empresas los crean desde Personal --}}
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">
                    <i class="bi bi-person-gear"></i> Usuarios
                </a>
            </li>
            @if(\App\Services\Security\SecurityGuard::ready())
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('security.*') ? 'active' : '' }}" href="{{ route('security.index') }}">
                    <i class="bi bi-shield-check"></i> Seguridad
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin && \App\Models\SystemUpdate::ready())
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('system-updates.*') ? 'active' : '' }}" href="{{ route('system-updates.index') }}">
                    <i class="bi bi-megaphone"></i> Novedades
                </a>
            </li>
            @endif
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('roles.*') ? 'active' : '' }}" href="{{ route('roles.index') }}">
                    <i class="bi bi-shield-lock"></i> Roles
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('subscriptions.*') ? 'active' : '' }}" href="{{ route('subscriptions.index') }}">
                    <i class="bi bi-credit-card"></i> Suscripciones
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('plans.*') ? 'active' : '' }}" href="{{ route('plans.index') }}">
                    <i class="bi bi-box-seam"></i> Planes
                </a>
            </li>
            @if(config('app.system_reset_enabled') && !app()->environment('production'))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('system.reset') ? 'active' : '' }}" href="{{ route('system.reset') }}">
                    <i class="bi bi-exclamation-octagon"></i> Reiniciar sistema
                </a>
            </li>
            @endif
        </ul>
        @endif

        <div class="sidebar-section-title mt-4" data-sec="admin">Administración</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('company-profile.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('company-profile.*') ? 'active' : '' }}" href="{{ route('company-profile.edit') }}">
                    <i class="bi bi-building"></i> Mi empresa
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('branches.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}">
                    <i class="bi bi-diagram-2"></i> Sucursales
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('cargos.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('cargos.*') ? 'active' : '' }}" href="{{ route('cargos.index') }}">
                    <i class="bi bi-briefcase"></i> Cargos
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('personal.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('personal.*') ? 'active' : '' }}" href="{{ route('personal.index') }}">
                    <i class="bi bi-person-vcard"></i> Personal
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('cash-registers.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('cash-registers.*') ? 'active' : '' }}" href="{{ route('cash-registers.index') }}">
                    <i class="bi bi-safe2"></i> Cajas
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('cash.movements') ? 'active' : '' }}" href="{{ route('cash.movements') }}">
                    <i class="bi bi-arrow-left-right"></i> Movimientos
                </a>
            </li>
            @endif
            {{-- "Servicios de gasto" vive en Finanzas. --}}
        </ul>

        @module('inventory')
        <div class="sidebar-section-title mt-4" data-sec="inventario">Inventario</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('products.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('products.*') ? 'active' : '' }}" href="{{ route('products.index') }}">
                    <i class="bi bi-box-seam"></i> Productos
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('inventory.stock*') ? 'active' : '' }}" href="{{ route('inventory.stock') }}">
                    <i class="bi bi-clipboard-data"></i> Inventario
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('warehouses.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('warehouses.*') ? 'active' : '' }}" href="{{ route('warehouses.index') }}">
                    <i class="bi bi-building-add"></i> Almacenes
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-categories.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('product-categories.*') ? 'active' : '' }}" href="{{ route('product-categories.index') }}">
                    <i class="bi bi-tags"></i> Categorías
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-brands.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('product-brands.*') ? 'active' : '' }}" href="{{ route('product-brands.index') }}">
                    <i class="bi bi-award"></i> Marcas
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-units.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('product-units.*') ? 'active' : '' }}" href="{{ route('product-units.index') }}">
                    <i class="bi bi-rulers"></i> Unidades
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-origins.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('product-origins.*') ? 'active' : '' }}" href="{{ route('product-origins.index') }}">
                    <i class="bi bi-globe-americas"></i> Orígenes
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-brands.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('moto-brands.*') ? 'active' : '' }}" href="{{ route('moto-brands.index') }}">
                    <i class="bi bi-tag"></i> Marcas de vehículo
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-models.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('moto-models.*') ? 'active' : '' }}" href="{{ route('moto-models.index') }}">
                    <i class="bi bi-car-front"></i> Modelos de vehículo
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('inventory.kardex', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('inventory.kardex') ? 'active' : '' }}" href="{{ route('inventory.kardex') }}">
                    <i class="bi bi-journal-text"></i> Kardex
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('products.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('catalog.index') ? 'active' : '' }}" href="{{ route('catalog.index') }}">
                    <i class="bi bi-qr-code"></i> Catálogo
                </a>
            </li>
            @endif
        </ul>
        @endmodule

        @php
            $canSales = auth()->user()->is_super_admin
                || auth()->user()->hasPermissionInCompany('pos.access', $currentCompany)
                || auth()->user()->hasPermissionInCompany('sales.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('quotes.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('sale-returns.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('clients.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('vehicles.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('loans.view', $currentCompany);
            // Préstamos de repuestos: menú + contador de vencidos (si el SQL ya se aplicó).
            $canLoans = (auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loans.view', $currentCompany))
                && \App\Models\Sales\ProductLoan::ready();
            $loansOverdue = $canLoans ? \App\Models\Sales\ProductLoan::overdue()->count() : 0;
            $canCredit = auth()->user()->is_super_admin
                || auth()->user()->hasPermissionInCompany('credit.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('credit.collect', $currentCompany)
                || auth()->user()->hasPermissionInCompany('credit-applications.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('payment-plans.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('credit-reports.view', $currentCompany);
        @endphp
        @if($canSales)
        @module('sales')
        <div class="sidebar-section-title mt-4" data-sec="ventas">Ventas</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('sales-dashboard.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('sales.dashboard') ? 'active' : '' }}" href="{{ route('sales.dashboard') }}">
                    <i class="bi bi-graph-up-arrow"></i> Dashboard
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('clients.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('clients.*') ? 'active' : '' }}" href="{{ route('clients.index') }}">
                    <i class="bi bi-people"></i> Clientes
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('pos.access', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('pos.*') ? 'active' : '' }}" href="{{ route('pos.index') }}">
                    <i class="bi bi-bag-check"></i> Punto de Venta
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('sales.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('sales.index') || request()->routeIs('sales.create') || request()->routeIs('sales.show') ? 'active' : '' }}" href="{{ route('sales.index') }}">
                    <i class="bi bi-cart"></i> Ventas
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('quotes.create', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('quotes.pos') ? 'active' : '' }}" href="{{ route('quotes.pos') }}">
                    <i class="bi bi-calculator"></i> Punto de Cotización
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('quotes.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ (request()->routeIs('quotes.*') && !request()->routeIs('quotes.pos')) ? 'active' : '' }}" href="{{ route('quotes.index') }}">
                    <i class="bi bi-file-earmark-text"></i> Cotizaciones
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('sale-returns.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('sale-returns.*') ? 'active' : '' }}" href="{{ route('sale-returns.index') }}">
                    <i class="bi bi-arrow-return-left"></i> Devoluciones
                </a>
            </li>
            @endif
            @if($canLoans)
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('loans.*') ? 'active' : '' }}" href="{{ route('loans.index') }}">
                    <i class="bi bi-box-arrow-up-right"></i> Préstamos
                    @if($loansOverdue)<span class="badge rounded-pill bg-danger ms-auto" title="Préstamos vencidos">{{ $loansOverdue }}</span>@endif
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('vehicles.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('vehicles.*') ? 'active' : '' }}" href="{{ route('vehicles.index') }}">
                    <i class="bi bi-bicycle"></i> Vehículos
                </a>
            </li>
            @endif
        </ul>
        @endmodule
        @endif

        @if($canCredit)
        @module('sales')
        <div class="sidebar-section-title mt-4" data-sec="creditos">Créditos</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit-applications.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('credit-applications.*') ? 'active' : '' }}" href="{{ route('credit-applications.index') }}">
                    <i class="bi bi-file-earmark-medical"></i> Solicitudes
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('credit.sales') ? 'active' : '' }}" href="{{ route('credit.sales') }}">
                    <i class="bi bi-credit-card"></i> Ventas a Crédito
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('payment-plans.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('payment-plans.*') ? 'active' : '' }}" href="{{ route('payment-plans.index') }}">
                    <i class="bi bi-list-check"></i> Planes de Pago
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('credit.cuotas') ? 'active' : '' }}" href="{{ route('credit.cuotas') }}">
                    <i class="bi bi-calendar-check"></i> Cuotas
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.collect', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('credit.cobranza') ? 'active' : '' }}" href="{{ route('credit.cobranza') }}">
                    <i class="bi bi-cash-coin"></i> Cobranza
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('credit.morosos') ? 'active' : '' }}" href="{{ route('credit.morosos') }}">
                    <i class="bi bi-exclamation-octagon"></i> Morosos
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit-reports.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('credit.reports') ? 'active' : '' }}" href="{{ route('credit.reports') }}">
                    <i class="bi bi-graph-up"></i> Reportes
                </a>
            </li>
            @endif
        </ul>
        @endmodule
        @endif

        @php
            $canWorkshop = auth()->user()->is_super_admin
                || auth()->user()->hasPermissionInCompany('workshop.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('services.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('mechanics.view', $currentCompany);
        @endphp
        @if($canWorkshop)
        @module('workshop')
        <div class="sidebar-section-title mt-4" data-sec="taller">Taller</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('workshop-dashboard.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('workshop.dashboard') ? 'active' : '' }}" href="{{ route('workshop.dashboard') }}">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('appointments.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('workshop.agenda.*') ? 'active' : '' }}" href="{{ route('workshop.agenda.index') }}">
                    <i class="bi bi-calendar2-week"></i> Agenda
                </a>
            </li>
            @endif
            {{-- "Recepción" no va en el menú: se abre desde Órdenes de Trabajo (botón "Nueva recepción"). --}}
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('workshop.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('workshop.orders.*') || request()->routeIs('workshop.reception') ? 'active' : '' }}" href="{{ route('workshop.orders.index') }}">
                    <i class="bi bi-tools"></i> Órdenes de Trabajo
                </a>
            </li>
            @endif
            {{-- "Pago a mecánicos" vive en Finanzas → Pagos (tab Mecánicos). --}}
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('services.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('services.*') ? 'active' : '' }}" href="{{ route('services.index') }}">
                    <i class="bi bi-wrench-adjustable"></i> Servicios
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('mechanics.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('mechanics.*') ? 'active' : '' }}" href="{{ route('mechanics.index') }}">
                    <i class="bi bi-person-gear"></i> Mecánicos
                </a>
            </li>
            @endif
        </ul>
        @endmodule
        @endif

        @php
            $canMotos = auth()->user()->is_super_admin
                || auth()->user()->hasPermissionInCompany('moto-units.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('moto-sales.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('moto-deliveries.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('warranties.view', $currentCompany);
        @endphp
        @if($canMotos)
        @module('motos')
        <div class="sidebar-section-title mt-4" data-sec="motos">Motos</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-units.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('moto-units.*') ? 'active' : '' }}" href="{{ route('moto-units.index') }}">
                    <i class="bi bi-box-seam"></i> Inventario de Motos
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-sales.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('moto-sales.*') ? 'active' : '' }}" href="{{ route('moto-sales.index') }}">
                    <i class="bi bi-cart-check"></i> Ventas de Motos
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-deliveries.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('moto-deliveries.*') ? 'active' : '' }}" href="{{ route('moto-deliveries.index') }}">
                    <i class="bi bi-truck"></i> Entregas
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('warranties.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('warranties.*') ? 'active' : '' }}" href="{{ route('warranties.index') }}">
                    <i class="bi bi-shield-check"></i> Garantías
                </a>
            </li>
            @endif
        </ul>
        @endmodule
        @endif

        @php
            $canRentals = auth()->user()->is_super_admin
                || auth()->user()->hasPermissionInCompany('rentals.view', $currentCompany);
        @endphp
        @if($canRentals)
        @module('rentals')
        <div class="sidebar-section-title mt-4" data-sec="alquileres">Alquileres</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('rentals-dashboard.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.dashboard') ? 'active' : '' }}" href="{{ route('rentals.dashboard') }}">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
            </li>
            @endif
            {{-- Inventario de motos: dato maestro compartido con la venta de motos.
                 Solo se muestra aquí si el plan NO tiene 'motos' (si lo tiene, ya
                 aparece en la sección Motos) para no duplicarlo. --}}
            @unlessmodule('motos')
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-units.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('moto-units.*') ? 'active' : '' }}" href="{{ route('moto-units.index') }}">
                    <i class="bi bi-box-seam"></i> Inventario de Motos
                </a>
            </li>
            @endif
            @endmodule
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.calendar') ? 'active' : '' }}" href="{{ route('rentals.calendar') }}">
                    <i class="bi bi-calendar3"></i> Calendario
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.reservations') || request()->routeIs('rentals.create') ? 'active' : '' }}" href="{{ route('rentals.reservations') }}">
                    <i class="bi bi-bookmark-plus"></i> Reservas
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.contracts') ? 'active' : '' }}" href="{{ route('rentals.contracts') }}">
                    <i class="bi bi-file-earmark-text"></i> Contratos
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.deliveries') ? 'active' : '' }}" href="{{ route('rentals.deliveries') }}">
                    <i class="bi bi-box-arrow-up"></i> Entregas
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.active') ? 'active' : '' }}" href="{{ route('rentals.active') }}">
                    <i class="bi bi-bicycle"></i> En curso
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.returns') ? 'active' : '' }}" href="{{ route('rentals.returns') }}">
                    <i class="bi bi-box-arrow-in-down"></i> Devoluciones
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.collections') ? 'active' : '' }}" href="{{ route('rentals.collections') }}">
                    <i class="bi bi-cash-stack"></i> Cobros
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.payments') ? 'active' : '' }}" href="{{ route('rentals.payments') }}">
                    <i class="bi bi-cash-coin"></i> Pagos
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.penalties') ? 'active' : '' }}" href="{{ route('rentals.penalties') }}">
                    <i class="bi bi-exclamation-triangle"></i> Penalizaciones
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('rentals.history') ? 'active' : '' }}" href="{{ route('rentals.history') }}">
                    <i class="bi bi-clock-history"></i> Historial
                </a>
            </li>
        </ul>
        @endmodule
        @endif

        @php
            $canLoyalty = auth()->user()->is_super_admin
                || auth()->user()->hasPermissionInCompany('loyalty-dashboard.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('loyalty-rewards.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('loyalty-redemptions.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('loyalty-movements.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('loyalty-campaigns.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('loyalty-reports.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('loyalty-settings.view', $currentCompany);
        @endphp
        @if($canLoyalty)
        @module('loyalty')
        <div class="sidebar-section-title mt-4" data-sec="fidelizacion">Fidelización</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-dashboard.view', $currentCompany))
            <li class="nav-item"><a class="nav-link app-link {{ request()->routeIs('loyalty.dashboard') ? 'active' : '' }}" href="{{ route('loyalty.dashboard') }}"><i class="bi bi-award"></i> Dashboard</a></li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-settings.view', $currentCompany))
            <li class="nav-item"><a class="nav-link app-link {{ request()->routeIs('loyalty.settings.*') ? 'active' : '' }}" href="{{ route('loyalty.settings.edit') }}"><i class="bi bi-gear"></i> Configuración</a></li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-rewards.view', $currentCompany))
            <li class="nav-item"><a class="nav-link app-link {{ request()->routeIs('loyalty.rewards.*') ? 'active' : '' }}" href="{{ route('loyalty.rewards.index') }}"><i class="bi bi-gift"></i> Recompensas</a></li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-redemptions.view', $currentCompany))
            <li class="nav-item"><a class="nav-link app-link {{ request()->routeIs('loyalty.redemptions.*') ? 'active' : '' }}" href="{{ route('loyalty.redemptions.index') }}"><i class="bi bi-bag-check"></i> Canjes</a></li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-movements.view', $currentCompany))
            <li class="nav-item"><a class="nav-link app-link {{ request()->routeIs('loyalty.movements.*') ? 'active' : '' }}" href="{{ route('loyalty.movements.index') }}"><i class="bi bi-arrow-left-right"></i> Movimientos de Puntos</a></li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-campaigns.view', $currentCompany))
            <li class="nav-item"><a class="nav-link app-link {{ request()->routeIs('loyalty.campaigns.*') ? 'active' : '' }}" href="{{ route('loyalty.campaigns.index') }}"><i class="bi bi-megaphone"></i> Campañas</a></li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-reports.view', $currentCompany))
            <li class="nav-item"><a class="nav-link app-link {{ request()->routeIs('loyalty.reports.*') ? 'active' : '' }}" href="{{ route('loyalty.reports.index') }}"><i class="bi bi-bar-chart-line"></i> Reportes</a></li>
            @endif
        </ul>
        @endmodule
        @endif

        @php
            $canPurchases = auth()->user()->is_super_admin
                || auth()->user()->hasPermissionInCompany('purchases-dashboard.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('suppliers.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('purchase-orders.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('goods-receipts.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('purchases.view', $currentCompany)
                || auth()->user()->hasPermissionInCompany('accounts-payable.view', $currentCompany);
        @endphp
        @if($canPurchases)
        @module('purchases')
        <div class="sidebar-section-title mt-4" data-sec="compras">Compras</div>
        <ul class="nav flex-column gap-1">
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('purchases-dashboard.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('purchases-dashboard.*') ? 'active' : '' }}" href="{{ route('purchases-dashboard.index') }}">
                    <i class="bi bi-graph-up-arrow"></i> Dashboard
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('suppliers.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('suppliers.*') ? 'active' : '' }}" href="{{ route('suppliers.index') }}">
                    <i class="bi bi-truck"></i> Proveedores
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('purchase-orders.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('purchase-orders.*') ? 'active' : '' }}" href="{{ route('purchase-orders.index') }}">
                    <i class="bi bi-file-earmark-text"></i> Órdenes de Compra
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('goods-receipts.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('goods-receipts.*') ? 'active' : '' }}" href="{{ route('goods-receipts.index') }}">
                    <i class="bi bi-box-arrow-in-down"></i> Recepciones
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('purchases.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('purchases.*') ? 'active' : '' }}" href="{{ route('purchases.index') }}">
                    <i class="bi bi-receipt"></i> Compras
                </a>
            </li>
            @endif
            @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('accounts-payable.view', $currentCompany))
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('accounts-payable.*') ? 'active' : '' }}" href="{{ route('accounts-payable.index') }}">
                    <i class="bi bi-cash-stack"></i> Cuentas por Pagar
                </a>
            </li>
            @endif
        </ul>
        @endmodule
        @endif

        {{-- ── Mercado: análisis de precios (competencia y proveedores) ── --}}
        @php
            $canPriceIntel = (auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('price-intel.view', $currentCompany))
                && $currentCompany?->planAllows('inventory') && \App\Models\Pricing\Competitor::ready();
            $piTab = request()->routeIs('price-intel.board*') ? 'board'
                : (request()->routeIs('price-intel.config*') ? 'config'
                : (request()->routeIs('price-intel.*') ? (request('tab') ?: 'alerts') : null));
            $piItems = [
                'alerts'       => ['bi-bell',  'Alertas de precio'],
                'products'     => ['bi-shop',  'Competencia'],
                'suppliers'    => ['bi-truck', 'Mejor proveedor'],
                'observations' => ['bi-tags',  'Precios registrados'],
                'competitors'  => ['bi-people', 'Competidores'],
            ];
            // Tablero primero (si su SQL ya corrió); el resto son pestañas del análisis.
            $piItems = collect($piItems)->map(fn ($v, $k) => [...$v, route('price-intel.index', ['tab' => $k])])->all();
            if ($canPriceIntel && \App\Models\Pricing\MarketCell::ready()) {
                $piItems = ['board' => ['bi-grid-3x3-gap', 'Tablero', route('price-intel.board')]] + $piItems;
            }
            // Configuración (margen mínimo y limpieza de precios antiguos): quien puede aplicar precios.
            if ($canPriceIntel && \App\Services\Pricing\PriceRetention::ready()
                && (auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('price-intel.apply', $currentCompany))) {
                $piItems['config'] = ['bi-gear', 'Configuración', route('price-intel.config')];
            }
        @endphp
        @if($canPriceIntel)
        <div class="sidebar-section-title mt-4" data-sec="mercado">Mercado</div>
        <ul class="nav flex-column gap-1">
            @foreach($piItems as $piKey => [$piIcon, $piLabel, $piUrl])
            <li class="nav-item">
                <a class="nav-link app-link {{ $piTab === $piKey ? 'active' : '' }}" href="{{ $piUrl }}">
                    <i class="bi {{ $piIcon }}"></i> {{ $piLabel }}
                </a>
            </li>
            @endforeach
        </ul>
        @endif

        {{-- ── Finanzas: Pagos (hub: Mecánicos · Proveedores · Personal · Gastos) + Tesorería ── --}}
        @php
            $canPaymentsHub = \App\Support\PaymentsTabs::any(auth()->user());
            $canTreasury    = (auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('treasury.view', $currentCompany))
                && $currentCompany?->planAllows('purchases');
            $canExpenseServices = (auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('expense-services.view', $currentCompany))
                && $currentCompany?->planAllows('cash');
            $paymentsActive = request()->routeIs('payments.*') || request()->routeIs('workshop.mechanic-payments.*') || request()->routeIs('accounts-payable.*');
        @endphp
        @if($canPaymentsHub || $canTreasury || $canExpenseServices)
        <div class="sidebar-section-title mt-4" data-sec="finanzas">Finanzas</div>
        <ul class="nav flex-column gap-1">
            @if($canPaymentsHub)
            <li class="nav-item">
                <a class="nav-link app-link {{ $paymentsActive ? 'active' : '' }}" href="{{ route('payments.index') }}">
                    <i class="bi bi-cash-coin"></i> Pagos
                </a>
            </li>
            @endif
            @if($canTreasury)
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('treasury.*') ? 'active' : '' }}" href="{{ route('treasury.index') }}">
                    <i class="bi bi-bank"></i> Tesorería
                </a>
            </li>
            @endif
            @if($canExpenseServices)
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('expense-services.*') ? 'active' : '' }}" href="{{ route('expense-services.index') }}">
                    <i class="bi bi-receipt-cutoff"></i> Servicios de gasto
                </a>
            </li>
            @endif
        </ul>
        @endif

        {{-- ── Reportes ── --}}
        @if($canIncomeStatement || $canStatistics)
        <div class="sidebar-section-title mt-4" data-sec="reportes">Reportes</div>
        <ul class="nav flex-column gap-1">
            @if($canIncomeStatement)
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('income-statement.*') ? 'active' : '' }}" href="{{ route('income-statement.index') }}">
                    <i class="bi bi-clipboard-data"></i> Estado de resultados
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('profit-report.*') ? 'active' : '' }}" href="{{ route('profit-report.index') }}">
                    <i class="bi bi-graph-up-arrow"></i> Ganancias
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('price-history.*') ? 'active' : '' }}" href="{{ route('price-history.index') }}">
                    <i class="bi bi-clock-history"></i> Cambios de precio
                </a>
            </li>
            @endif
            @if($canStatistics)
            <li class="nav-item">
                <a class="nav-link app-link {{ request()->routeIs('statistics.*') ? 'active' : '' }}" href="{{ route('statistics.index') }}">
                    <i class="bi bi-bar-chart-line"></i> Estadísticas
                </a>
            </li>
            @endif
        </ul>
        @endif

    </aside>

    <main class="app-main">
        <nav class="navbar navbar-expand-lg app-topbar mb-2">
            <div class="container-fluid px-0">
                <div class="d-flex align-items-center gap-3">
                    {{-- Hamburguesa: escritorio (colapsa el sidebar) --}}
                    <button class="btn btn-icon d-none d-lg-inline-flex" type="button" id="sidebarToggle" title="Mostrar/ocultar menú" aria-label="Mostrar/ocultar menú">
                        <i class="bi bi-list" style="font-size:1.5rem;line-height:1;"></i>
                    </button>
                    {{-- Hamburguesa: móvil (abre el offcanvas) --}}
                    <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebarMobile" aria-controls="appSidebarMobile">
                        <i class="bi bi-list" style="font-size:1.5rem;line-height:1;"></i>
                    </button>

                    <span class="topbar-separator">|</span>
                    {{-- Quién está en sesión (la empresa ya se ve en el menú lateral). --}}
                    <span class="text-muted small text-truncate" style="max-width:40vw;">
                        <i class="bi bi-person me-1"></i>{{ auth()->user()->personal?->full_name ?: auth()->user()->name }}
                    </span>

                    @if(!auth()->user()->is_super_admin && $activeCompanies->count() > 1)
                        <div class="dropdown">
                            <button class="btn btn-outline-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-buildings"></i> Empresa
                            </button>
                            <ul class="dropdown-menu shadow border-0">
                                @foreach($activeCompanies as $company)
                                    <li>
                                        <form action="{{ route('set-company', $company->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="dropdown-item d-flex justify-content-between align-items-center">
                                                <span>{{ $company->name }}</span>
                                                @if($currentCompany && $currentCompany->id === $company->id)
                                                    <i class="bi bi-check-lg text-success"></i>
                                                @endif
                                            </button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                <div class="d-flex align-items-center gap-2">
                    @include('partials.notifications-bell')
                    <a class="btn btn-icon" href="{{ $manualHelp ? route('manual.show', $manualHelp['slug']) : route('manual.index') }}"
                       title="{{ $manualHelp ? 'Ayuda: ' . $manualHelp['title'] : 'Manual de usuario' }}" aria-label="Ayuda">
                        <i class="bi bi-question-circle"></i>
                    </a>
                    @include('partials.expense-btn')
                    @include('partials.cash-register-btn')
                    <div class="dropdown">
                        <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Mi cuenta" aria-label="Mi cuenta">
                            <i class="bi bi-person-circle"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li><span class="dropdown-item-text text-muted">{{ auth()->user()->name }}</span></li>
                            <li><span class="dropdown-item-text text-muted small">{{ auth()->user()->email }}</span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('logout') }}" method="POST" class="m-0">
                                    @csrf
                                    <button class="dropdown-item dropdown-item-logout" type="submit">
                                        <i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </nav>

        @if(isset($breadcrumbs))
            <nav aria-label="breadcrumb" class="mb-4">
                <ol class="breadcrumb">
                    @foreach($breadcrumbs as $label => $url)
                        @if($loop->last)
                            <li class="breadcrumb-item active">{{ $label }}</li>
                        @else
                            <li class="breadcrumb-item"><a href="{{ $url }}" class="text-decoration-none">{{ $label }}</a></li>
                        @endif
                    @endforeach
                </ol>
            </nav>
        @endif

        @if($message = session('success'))
            <div class="app-toast app-toast-success" id="appFlashToast" role="status" data-delay="4000">
                <i class="bi bi-check-circle-fill"></i>
                <span class="flex-grow-1">{{ $message }}</span>
                <button type="button" class="app-toast-close" aria-label="Cerrar">&times;</button>
            </div>
        @endif

        @if($message = session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-circle"></i> {{ $message }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @yield('page')
    </main>
</div>

<div class="offcanvas offcanvas-start" tabindex="-1" id="appSidebarMobile" aria-labelledby="appSidebarMobileLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title d-flex align-items-center gap-2" id="appSidebarMobileLabel">
            @if(auth()->user()->is_super_admin)
                <img src="{{ asset(config('brand.logo')) }}" alt="{{ config('brand.name') }}"
                     style="height:38px;width:auto;border-radius:8px;">
                <span class="d-flex flex-column lh-1">
                    <span style="font-family:'Chakra Petch','Inter',sans-serif;text-transform:uppercase;letter-spacing:.1em;font-weight:700;">{{ config('brand.name') }}</span>
                    <span class="small text-muted" style="font-size:.7rem;">Modo global</span>
                </span>
            @else
                <span class="brand-icon">
                    <img src="{{ $currentCompany?->logo_url ?? asset(config('brand.logo_sm')) }}"
                         alt="{{ $currentCompany?->name ?? config('brand.name') }}">
                </span>
                {{ $currentCompany?->name ?? config('brand.name') }}
            @endif
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0">
        <nav class="p-3">
            <div class="sidebar-section-title" data-sec="general">General</div>
            <ul class="nav flex-column gap-1 mb-3">
                <li><a class="nav-link app-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('manual.*') ? 'active' : '' }}" href="{{ route('manual.index') }}"><i class="bi bi-book me-2"></i>Manual de usuario</a></li>
                {{-- "Estadísticas" vive ahora en la sección Reportes. --}}
                @if(auth()->user()->is_super_admin){{-- Plantillas: solo plataforma --}}
                <li><a class="nav-link app-link {{ request()->routeIs('document-templates.*') ? 'active' : '' }}" href="{{ route('document-templates.index') }}"><i class="bi bi-file-earmark-ruled me-2"></i>Plantillas</a></li>
                @endif
            </ul>

            @if(auth()->user()->is_super_admin)
            <div class="sidebar-section-title" data-sec="sistema">Sistema</div>
            <ul class="nav flex-column gap-1 mb-3">
                <li><a class="nav-link app-link {{ request()->routeIs('companies.*') ? 'active' : '' }}" href="{{ route('companies.index') }}"><i class="bi bi-building me-2"></i>Empresas</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}"><i class="bi bi-person-gear me-2"></i>Usuarios</a></li>
                @if(\App\Services\Security\SecurityGuard::ready())
                <li><a class="nav-link app-link {{ request()->routeIs('security.*') ? 'active' : '' }}" href="{{ route('security.index') }}"><i class="bi bi-shield-check me-2"></i>Seguridad</a></li>
                @endif
                @if(\App\Models\SystemUpdate::ready())
                <li><a class="nav-link app-link {{ request()->routeIs('system-updates.*') ? 'active' : '' }}" href="{{ route('system-updates.index') }}"><i class="bi bi-megaphone me-2"></i>Novedades</a></li>
                @endif
                <li><a class="nav-link app-link {{ request()->routeIs('roles.*') ? 'active' : '' }}" href="{{ route('roles.index') }}"><i class="bi bi-shield-lock me-2"></i>Roles</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('subscriptions.*') ? 'active' : '' }}" href="{{ route('subscriptions.index') }}"><i class="bi bi-credit-card me-2"></i>Suscripciones</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('plans.*') ? 'active' : '' }}" href="{{ route('plans.index') }}"><i class="bi bi-box-seam me-2"></i>Planes</a></li>
                @if(config('app.system_reset_enabled') && !app()->environment('production'))
                <li><a class="nav-link app-link {{ request()->routeIs('system.reset') ? 'active' : '' }}" href="{{ route('system.reset') }}"><i class="bi bi-exclamation-octagon me-2"></i>Reiniciar sistema</a></li>
                @endif
            </ul>
            @endif

            <div class="sidebar-section-title" data-sec="admin">Administración</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('company-profile.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('company-profile.*') ? 'active' : '' }}" href="{{ route('company-profile.edit') }}"><i class="bi bi-building me-2"></i>Mi empresa</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('branches.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}"><i class="bi bi-diagram-2 me-2"></i>Sucursales</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('cargos.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('cargos.*') ? 'active' : '' }}" href="{{ route('cargos.index') }}"><i class="bi bi-briefcase me-2"></i>Cargos</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('personal.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('personal.*') ? 'active' : '' }}" href="{{ route('personal.index') }}"><i class="bi bi-person-vcard me-2"></i>Personal</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('cash-registers.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('cash-registers.*') ? 'active' : '' }}" href="{{ route('cash-registers.index') }}"><i class="bi bi-safe2 me-2"></i>Cajas</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('cash.movements') ? 'active' : '' }}" href="{{ route('cash.movements') }}"><i class="bi bi-arrow-left-right me-2"></i>Movimientos</a></li>
                @endif
            </ul>

            @module('inventory')
            <div class="sidebar-section-title" data-sec="inventario">Inventario</div>
            <ul class="nav flex-column gap-1">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('products.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('products.*') ? 'active' : '' }}" href="{{ route('products.index') }}"><i class="bi bi-box-seam me-2"></i>Productos</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('inventory.stock*') ? 'active' : '' }}" href="{{ route('inventory.stock') }}"><i class="bi bi-clipboard-data me-2"></i>Inventario</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('warehouses.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('warehouses.*') ? 'active' : '' }}" href="{{ route('warehouses.index') }}"><i class="bi bi-building-add me-2"></i>Almacenes</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-categories.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('product-categories.*') ? 'active' : '' }}" href="{{ route('product-categories.index') }}"><i class="bi bi-tags me-2"></i>Categorías</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-brands.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('product-brands.*') ? 'active' : '' }}" href="{{ route('product-brands.index') }}"><i class="bi bi-award me-2"></i>Marcas</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-units.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('product-units.*') ? 'active' : '' }}" href="{{ route('product-units.index') }}"><i class="bi bi-rulers me-2"></i>Unidades</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('product-origins.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('product-origins.*') ? 'active' : '' }}" href="{{ route('product-origins.index') }}"><i class="bi bi-globe-americas me-2"></i>Orígenes</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-brands.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('moto-brands.*') ? 'active' : '' }}" href="{{ route('moto-brands.index') }}"><i class="bi bi-tag me-2"></i>Marcas de vehículo</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-models.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('moto-models.*') ? 'active' : '' }}" href="{{ route('moto-models.index') }}"><i class="bi bi-car-front me-2"></i>Modelos de vehículo</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('inventory.kardex', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('inventory.kardex') ? 'active' : '' }}" href="{{ route('inventory.kardex') }}"><i class="bi bi-journal-text me-2"></i>Kardex</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('products.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('catalog.index') ? 'active' : '' }}" href="{{ route('catalog.index') }}"><i class="bi bi-qr-code me-2"></i>Catálogo</a></li>
                @endif
            </ul>
            @endmodule

            @if($canSales)
            @module('sales')
            <div class="sidebar-section-title" data-sec="ventas">Ventas</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('sales-dashboard.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('sales.dashboard') ? 'active' : '' }}" href="{{ route('sales.dashboard') }}"><i class="bi bi-graph-up-arrow me-2"></i>Dashboard</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('clients.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('clients.*') ? 'active' : '' }}" href="{{ route('clients.index') }}"><i class="bi bi-people me-2"></i>Clientes</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('pos.access', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('pos.*') ? 'active' : '' }}" href="{{ route('pos.index') }}"><i class="bi bi-bag-check me-2"></i>Punto de Venta</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('sales.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('sales.index') || request()->routeIs('sales.create') || request()->routeIs('sales.show') ? 'active' : '' }}" href="{{ route('sales.index') }}"><i class="bi bi-cart me-2"></i>Ventas</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('quotes.view', $currentCompany))
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('quotes.create', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('quotes.pos') ? 'active' : '' }}" href="{{ route('quotes.pos') }}"><i class="bi bi-calculator me-2"></i>Punto de Cotización</a></li>
                @endif
                <li><a class="nav-link app-link {{ (request()->routeIs('quotes.*') && !request()->routeIs('quotes.pos')) ? 'active' : '' }}" href="{{ route('quotes.index') }}"><i class="bi bi-file-earmark-text me-2"></i>Cotizaciones</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('sale-returns.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('sale-returns.*') ? 'active' : '' }}" href="{{ route('sale-returns.index') }}"><i class="bi bi-arrow-return-left me-2"></i>Devoluciones</a></li>
                @endif
                @if($canLoans)
                <li><a class="nav-link app-link {{ request()->routeIs('loans.*') ? 'active' : '' }}" href="{{ route('loans.index') }}"><i class="bi bi-box-arrow-up-right me-2"></i>Préstamos
                    @if($loansOverdue)<span class="badge rounded-pill bg-danger ms-1">{{ $loansOverdue }}</span>@endif</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('vehicles.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('vehicles.*') ? 'active' : '' }}" href="{{ route('vehicles.index') }}"><i class="bi bi-bicycle me-2"></i>Vehículos</a></li>
                @endif
            </ul>
            @endmodule
            @endif

            @if($canCredit)
            @module('sales')
            <div class="sidebar-section-title" data-sec="creditos">Créditos</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit-applications.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('credit-applications.*') ? 'active' : '' }}" href="{{ route('credit-applications.index') }}"><i class="bi bi-file-earmark-medical me-2"></i>Solicitudes</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('credit.sales') ? 'active' : '' }}" href="{{ route('credit.sales') }}"><i class="bi bi-credit-card me-2"></i>Ventas a Crédito</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('payment-plans.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('payment-plans.*') ? 'active' : '' }}" href="{{ route('payment-plans.index') }}"><i class="bi bi-list-check me-2"></i>Planes de Pago</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('credit.cuotas') ? 'active' : '' }}" href="{{ route('credit.cuotas') }}"><i class="bi bi-calendar-check me-2"></i>Cuotas</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.collect', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('credit.cobranza') ? 'active' : '' }}" href="{{ route('credit.cobranza') }}"><i class="bi bi-cash-coin me-2"></i>Cobranza</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('credit.morosos') ? 'active' : '' }}" href="{{ route('credit.morosos') }}"><i class="bi bi-exclamation-octagon me-2"></i>Morosos</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('credit-reports.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('credit.reports') ? 'active' : '' }}" href="{{ route('credit.reports') }}"><i class="bi bi-graph-up me-2"></i>Reportes</a></li>
                @endif
            </ul>
            @endmodule
            @endif

            @if($canWorkshop)
            @module('workshop')
            <div class="sidebar-section-title" data-sec="taller">Taller</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('workshop-dashboard.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('workshop.dashboard') ? 'active' : '' }}" href="{{ route('workshop.dashboard') }}"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('appointments.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('workshop.agenda.*') ? 'active' : '' }}" href="{{ route('workshop.agenda.index') }}"><i class="bi bi-calendar2-week me-2"></i>Agenda</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('workshop.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('workshop.orders.*') || request()->routeIs('workshop.reception') ? 'active' : '' }}" href="{{ route('workshop.orders.index') }}"><i class="bi bi-tools me-2"></i>Órdenes de Trabajo</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('services.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('services.*') ? 'active' : '' }}" href="{{ route('services.index') }}"><i class="bi bi-wrench-adjustable me-2"></i>Servicios</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('mechanics.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('mechanics.*') ? 'active' : '' }}" href="{{ route('mechanics.index') }}"><i class="bi bi-person-gear me-2"></i>Mecánicos</a></li>
                @endif
            </ul>
            @endmodule
            @endif

            @if($canMotos)
            @module('motos')
            <div class="sidebar-section-title" data-sec="motos">Motos</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-units.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('moto-units.*') ? 'active' : '' }}" href="{{ route('moto-units.index') }}"><i class="bi bi-box-seam me-2"></i>Inventario de Motos</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-sales.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('moto-sales.*') ? 'active' : '' }}" href="{{ route('moto-sales.index') }}"><i class="bi bi-cart-check me-2"></i>Ventas de Motos</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-deliveries.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('moto-deliveries.*') ? 'active' : '' }}" href="{{ route('moto-deliveries.index') }}"><i class="bi bi-truck me-2"></i>Entregas</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('warranties.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('warranties.*') ? 'active' : '' }}" href="{{ route('warranties.index') }}"><i class="bi bi-shield-check me-2"></i>Garantías</a></li>
                @endif
            </ul>
            @endmodule
            @endif

            @if($canRentals)
            @module('rentals')
            <div class="sidebar-section-title" data-sec="alquileres">Alquileres</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('rentals-dashboard.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.dashboard') ? 'active' : '' }}" href="{{ route('rentals.dashboard') }}"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                @endif
                {{-- Inventario compartido: solo aquí si el plan NO tiene 'motos' (evita duplicarlo). --}}
                @unlessmodule('motos')
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('moto-units.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('moto-units.*') ? 'active' : '' }}" href="{{ route('moto-units.index') }}"><i class="bi bi-box-seam me-2"></i>Inventario de Motos</a></li>
                @endif
                @endmodule
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.calendar') ? 'active' : '' }}" href="{{ route('rentals.calendar') }}"><i class="bi bi-calendar3 me-2"></i>Calendario</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.reservations') || request()->routeIs('rentals.create') ? 'active' : '' }}" href="{{ route('rentals.reservations') }}"><i class="bi bi-bookmark-plus me-2"></i>Reservas</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.contracts') ? 'active' : '' }}" href="{{ route('rentals.contracts') }}"><i class="bi bi-file-earmark-text me-2"></i>Contratos</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.deliveries') ? 'active' : '' }}" href="{{ route('rentals.deliveries') }}"><i class="bi bi-box-arrow-up me-2"></i>Entregas</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.active') ? 'active' : '' }}" href="{{ route('rentals.active') }}"><i class="bi bi-bicycle me-2"></i>En curso</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.returns') ? 'active' : '' }}" href="{{ route('rentals.returns') }}"><i class="bi bi-box-arrow-in-down me-2"></i>Devoluciones</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.collections') ? 'active' : '' }}" href="{{ route('rentals.collections') }}"><i class="bi bi-cash-stack me-2"></i>Cobros</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.payments') ? 'active' : '' }}" href="{{ route('rentals.payments') }}"><i class="bi bi-cash-coin me-2"></i>Pagos</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.penalties') ? 'active' : '' }}" href="{{ route('rentals.penalties') }}"><i class="bi bi-exclamation-triangle me-2"></i>Penalizaciones</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('rentals.history') ? 'active' : '' }}" href="{{ route('rentals.history') }}"><i class="bi bi-clock-history me-2"></i>Historial</a></li>
            </ul>
            @endmodule
            @endif

            @if($canLoyalty)
            @module('loyalty')
            <div class="sidebar-section-title" data-sec="fidelizacion">Fidelización</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-dashboard.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('loyalty.dashboard') ? 'active' : '' }}" href="{{ route('loyalty.dashboard') }}"><i class="bi bi-award me-2"></i>Dashboard</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-settings.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('loyalty.settings.*') ? 'active' : '' }}" href="{{ route('loyalty.settings.edit') }}"><i class="bi bi-gear me-2"></i>Configuración</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-rewards.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('loyalty.rewards.*') ? 'active' : '' }}" href="{{ route('loyalty.rewards.index') }}"><i class="bi bi-gift me-2"></i>Recompensas</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-redemptions.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('loyalty.redemptions.*') ? 'active' : '' }}" href="{{ route('loyalty.redemptions.index') }}"><i class="bi bi-bag-check me-2"></i>Canjes</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-movements.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('loyalty.movements.*') ? 'active' : '' }}" href="{{ route('loyalty.movements.index') }}"><i class="bi bi-arrow-left-right me-2"></i>Movimientos de Puntos</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-campaigns.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('loyalty.campaigns.*') ? 'active' : '' }}" href="{{ route('loyalty.campaigns.index') }}"><i class="bi bi-megaphone me-2"></i>Campañas</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loyalty-reports.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('loyalty.reports.*') ? 'active' : '' }}" href="{{ route('loyalty.reports.index') }}"><i class="bi bi-bar-chart-line me-2"></i>Reportes</a></li>
                @endif
            </ul>
            @endmodule
            @endif

            @if($canPurchases)
            @module('purchases')
            <div class="sidebar-section-title" data-sec="compras">Compras</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('purchases-dashboard.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('purchases-dashboard.*') ? 'active' : '' }}" href="{{ route('purchases-dashboard.index') }}"><i class="bi bi-graph-up-arrow me-2"></i>Dashboard</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('suppliers.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('suppliers.*') ? 'active' : '' }}" href="{{ route('suppliers.index') }}"><i class="bi bi-truck me-2"></i>Proveedores</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('purchase-orders.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('purchase-orders.*') ? 'active' : '' }}" href="{{ route('purchase-orders.index') }}"><i class="bi bi-file-earmark-text me-2"></i>Órdenes de Compra</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('goods-receipts.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('goods-receipts.*') ? 'active' : '' }}" href="{{ route('goods-receipts.index') }}"><i class="bi bi-box-arrow-in-down me-2"></i>Recepciones</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('purchases.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('purchases.*') ? 'active' : '' }}" href="{{ route('purchases.index') }}"><i class="bi bi-receipt me-2"></i>Compras</a></li>
                @endif
                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('accounts-payable.view', $currentCompany))
                <li><a class="nav-link app-link {{ request()->routeIs('accounts-payable.*') ? 'active' : '' }}" href="{{ route('accounts-payable.index') }}"><i class="bi bi-cash-stack me-2"></i>Cuentas por Pagar</a></li>
                @endif
            </ul>
            @endmodule
            @endif

            {{-- ── Mercado: análisis de precios ── --}}
            @if($canPriceIntel)
            <div class="sidebar-section-title" data-sec="mercado">Mercado</div>
            <ul class="nav flex-column gap-1 mb-3">
                @foreach($piItems as $piKey => [$piIcon, $piLabel, $piUrl])
                <li><a class="nav-link app-link {{ $piTab === $piKey ? 'active' : '' }}" href="{{ $piUrl }}"><i class="bi {{ $piIcon }} me-2"></i>{{ $piLabel }}</a></li>
                @endforeach
            </ul>
            @endif

            {{-- ── Finanzas: Pagos (hub) + Tesorería ── --}}
            @if($canPaymentsHub || $canTreasury || $canExpenseServices)
            <div class="sidebar-section-title" data-sec="finanzas">Finanzas</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if($canPaymentsHub)
                <li><a class="nav-link app-link {{ $paymentsActive ? 'active' : '' }}" href="{{ route('payments.index') }}"><i class="bi bi-cash-coin me-2"></i>Pagos</a></li>
                @endif
                @if($canTreasury)
                <li><a class="nav-link app-link {{ request()->routeIs('treasury.*') ? 'active' : '' }}" href="{{ route('treasury.index') }}"><i class="bi bi-bank me-2"></i>Tesorería</a></li>
                @endif
                @if($canExpenseServices)
                <li><a class="nav-link app-link {{ request()->routeIs('expense-services.*') ? 'active' : '' }}" href="{{ route('expense-services.index') }}"><i class="bi bi-receipt-cutoff me-2"></i>Servicios de gasto</a></li>
                @endif
            </ul>
            @endif

            {{-- ── Reportes ── --}}
            @if($canIncomeStatement || $canStatistics)
            <div class="sidebar-section-title" data-sec="reportes">Reportes</div>
            <ul class="nav flex-column gap-1 mb-3">
                @if($canIncomeStatement)
                <li><a class="nav-link app-link {{ request()->routeIs('income-statement.*') ? 'active' : '' }}" href="{{ route('income-statement.index') }}"><i class="bi bi-clipboard-data me-2"></i>Estado de resultados</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('profit-report.*') ? 'active' : '' }}" href="{{ route('profit-report.index') }}"><i class="bi bi-graph-up-arrow me-2"></i>Ganancias</a></li>
                <li><a class="nav-link app-link {{ request()->routeIs('price-history.*') ? 'active' : '' }}" href="{{ route('price-history.index') }}"><i class="bi bi-clock-history me-2"></i>Cambios de precio</a></li>
                @endif
                @if($canStatistics)
                <li><a class="nav-link app-link {{ request()->routeIs('statistics.*') ? 'active' : '' }}" href="{{ route('statistics.index') }}"><i class="bi bi-bar-chart-line me-2"></i>Estadísticas</a></li>
                @endif
            </ul>
            @endif

        </nav>
    </div>
</div>

@push('styles')
<style>
    /* ── Shell layout ───────────────────────────────────────────── */
    .app-shell {
        min-height: 100vh;
        background: var(--surface-bg);
    }

    .app-sidebar {
        width: 248px;
        background: var(--brand-black);
        color: #d8d8da;
        padding: 16px 12px;
        position: sticky;
        top: 0;
        height: 100vh;
        border-right: 1px solid #000;
        overflow-y: auto;
    }

    /* Acento rojo lateral sutil */
    .app-sidebar::before {
        content: '';
        position: fixed;
        top: 0; left: 0;
        width: 3px; height: 100vh;
        background: linear-gradient(180deg, var(--brand-red) 0%, transparent 100%);
        opacity: 0.7;
        z-index: 1;
    }

    /* ── Brand ──────────────────────────────────────────────────── */
    .sidebar-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 22px;
        padding: 6px 8px 16px;
        border-bottom: 1px solid rgba(255,255,255,0.06);
    }

    .brand-icon {
        width: 52px; height: 52px;
        border-radius: 12px;
        display: grid;
        place-items: center;
        color: #fff;
        background: #000;
        font-size: 1.15rem;
        box-shadow: 0 4px 12px rgba(0,0,0,.4), inset 0 1px 0 rgba(255,255,255,.08);
        border: 1px solid rgba(255,255,255,.06);
        overflow: hidden;
        flex-shrink: 0;
    }
    .brand-icon img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        padding: 3px;
    }

    .brand-title {
        font-weight: 800;
        font-size: 1rem;
        letter-spacing: 0.05em;
        line-height: 1.1;
        color: #fff;
    }

    .brand-accent {
        color: var(--brand-red);
        font-weight: 800;
    }

    .brand-subtitle {
        color: #7d7d83;
        font-size: 0.7rem;
        letter-spacing: 0.04em;
    }

    /* Firma de la plataforma en modo global (super_admin): logo completo */
    .brand-global { flex: 1; min-width: 0; text-align: center; }
    .brand-global img {
        width: 100%;
        max-width: 120px;
        height: auto;
        border-radius: 14px;
        box-shadow: 0 4px 14px rgba(0,0,0,.4);
        display: block;
        margin: 0 auto;
    }
    /* Nombre de la plataforma (RODEX) con tipografía técnica (Chakra Petch). */
    .brand-global-name {
        font-family: 'Chakra Petch', 'Inter', sans-serif;
        text-transform: uppercase;
        letter-spacing: 0.12em;
        font-weight: 700;
        font-size: 1.1rem;
        color: #fff;
        margin-top: 8px;
    }

    /* ── Section titles ─────────────────────────────────────────── */
    /* ── Sección como RECUADRO ──────────────────────────────────────
       Título y lista son elementos hermanos: se unen visualmente en una
       sola caja. El título forma la parte superior (bordes + esquinas
       redondeadas arriba) y la lista el cuerpo (bordes + esquinas abajo),
       sin separación entre ambos. Así cada sección se ve como un recuadro. */
    .sidebar-section-title {
        color: #8a8a92;
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.12em;
        padding: 9px 12px;
        margin: 14px 2px 0;                 /* separación entre recuadros; sin hueco abajo */
        background: rgba(255,255,255,0.04);
        border: 1px solid rgba(255,255,255,0.09);
        border-bottom: 0;                   /* se une con la lista de abajo */
        border-radius: 9px 9px 0 0;
    }
    .sidebar-section-title:first-of-type { margin-top: 4px; }

    /* Cuerpo del recuadro: la lista de items. */
    .app-sidebar .nav.flex-column,
    #appSidebarMobile .nav.flex-column {
        margin: 0 2px 2px;
        padding: 6px;
        background: rgba(255,255,255,0.015);
        border: 1px solid rgba(255,255,255,0.09);
        border-top: 0;
        border-radius: 0 0 9px 9px;
    }

    /* Sección colapsada (lista oculta): el título se vuelve una caja completa. */
    .sidebar-section-title:has(+ ul.nav-section-hidden) {
        border-bottom: 1px solid rgba(255,255,255,0.09);
        border-radius: 9px;
    }

    /* Recuadro de la sección ACTIVA: contorno rojo para ubicarte de un vistazo. */
    .sidebar-section-title:has(+ ul .app-link.active) {
        color: #fff;
        background: rgba(230,57,70,0.12);
        border-color: rgba(230,57,70,0.35);
    }
    .app-sidebar .nav.flex-column:has(.app-link.active),
    #appSidebarMobile .nav.flex-column:has(.app-link.active) {
        border-color: rgba(230,57,70,0.35);
    }

    /* ── Nav links ──────────────────────────────────────────────── */
    .app-link {
        display: flex;
        align-items: center;
        gap: 12px;
        border-radius: 8px;
        padding: 9px 12px;
        color: #c0c0c5;
        border: 1px solid transparent;
        font-size: 0.86rem;
        font-weight: 500;
        transition: all 0.18s ease;
        position: relative;
    }

    .app-link i {
        font-size: 1rem;
        width: 18px;
        text-align: center;
        color: #8d8d93;
        transition: color 0.18s ease;
    }

    .app-link:hover {
        background: rgba(255,255,255,0.04);
        color: #fff;
    }
    .app-link:hover i { color: var(--brand-red); }

    .app-link.active {
        background: linear-gradient(90deg, rgba(230,57,70,0.15) 0%, rgba(230,57,70,0.03) 100%);
        color: #fff;
        font-weight: 600;
        border-color: rgba(230,57,70,0.25);
        box-shadow: 0 1px 2px rgba(0,0,0,0.2);
    }
    .app-link.active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 50%;
        transform: translateY(-50%);
        width: 3px;
        height: 60%;
        background: var(--brand-red);
        border-radius: 3px;
    }
    .app-link.active i { color: var(--brand-red); }

    /* ── Main column ────────────────────────────────────────────── */
    .app-main {
        flex: 1;
        padding: 0 14px 24px;
        min-width: 0;
    }

    /* Sidebar colapsado (toggle hamburguesa en escritorio): no se oculta del
       todo, queda un riel angosto con solo los iconos (el nombre sale como
       tooltip). Solo escritorio: en móvil se usa el offcanvas. */
    .app-sidebar { transition: width .2s ease, padding .2s ease; }
    @media (min-width: 992px) {
        .app-shell.sidebar-collapsed .app-sidebar {
            width: 72px;
            padding: 14px 8px;
            overflow-x: hidden;
            scrollbar-width: none;
            /* El sidebar es sticky (crea su propio contexto de apilamiento):
               el z-index del menú flotante solo vale DENTRO de él. Por eso se
               eleva el sidebar entero por encima de cabeceras fijas, dropdowns
               y tarjetas de las vistas (Bootstrap: sticky 1020, fixed 1030),
               pero por debajo de modales (1055) y toasts (1090). */
            z-index: 1040;
        }
        .app-shell.sidebar-collapsed .app-sidebar::-webkit-scrollbar { display: none; }

        /* Marca: solo el logo, más chico */
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-brand {
            justify-content: center;
            padding: 2px 0 12px;
            margin-bottom: 10px;
            gap: 0;
        }
        .app-shell.sidebar-collapsed .app-sidebar .brand-title,
        .app-shell.sidebar-collapsed .app-sidebar .brand-global-name,
        .app-shell.sidebar-collapsed .app-sidebar .brand-subtitle { display: none !important; }
        .app-shell.sidebar-collapsed .app-sidebar .brand-icon { width: 42px; height: 42px; border-radius: 10px; }
        .app-shell.sidebar-collapsed .app-sidebar .brand-global img { max-width: 44px; border-radius: 10px; }

        /* Secciones: solo su icono. Al pasar el mouse se abre un menú
           flotante a la derecha con los módulos de esa sección. */
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title {
            font-size: 0;
            padding: 0;
            height: 44px;
            margin: 6px 0 0;
            justify-content: center !important;
            border: 1px solid transparent;
            border-radius: 10px !important;
            background: transparent;
            position: relative;
        }
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title:first-of-type { margin-top: 2px; }
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title .sec-chevron,
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title[data-sec]::before { display: none; }
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title .sec-icon {
            display: inline-block;
            font-size: 1.2rem;
            color: color-mix(in srgb, var(--sec, #b0b0b6) 85%, #fff);
        }
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title:hover,
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title.flyout-on {
            background: rgba(255,255,255,0.07);
            border-color: rgba(255,255,255,0.12);
        }
        /* Aviso pendiente dentro de la sección (ej. préstamos vencidos) */
        .app-shell.sidebar-collapsed .app-sidebar .sidebar-section-title:has(+ ul .badge)::after {
            content: '';
            position: absolute;
            top: 6px; right: 8px;
            width: 8px; height: 8px;
            border-radius: 50%;
            background: #dc3545;
            box-shadow: 0 0 0 2px var(--brand-black);
        }

        /* Listas ocultas en el riel… */
        .app-shell.sidebar-collapsed .app-sidebar ul.nav.flex-column { display: none !important; }
        /* …salvo la que está abierta como menú flotante */
        .app-shell.sidebar-collapsed .app-sidebar ul.nav.flex-column.flyout-open {
            display: flex !important;
            position: fixed;
            left: 70px;
            width: 240px;
            margin: 0;
            padding: 6px;
            overflow-y: auto;
            background: var(--brand-black);
            border: 1px solid rgba(255,255,255,0.12);
            border-left: 3px solid var(--sec, var(--brand-red));
            border-radius: 10px;
            box-shadow: 0 12px 32px rgba(0,0,0,.45);
            z-index: 1060;
            animation: flyoutIn .12s ease-out;
        }
        .app-shell.sidebar-collapsed .app-sidebar ul.nav.flex-column.flyout-open::before {
            content: attr(data-title);
            display: block;
            padding: 6px 10px 8px;
            color: #fff;
            font-size: .7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .12em;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            margin-bottom: 4px;
        }
        @keyframes flyoutIn { from { opacity: 0; transform: translateX(-6px); } to { opacity: 1; transform: none; } }
    }
    .sidebar-section-title .sec-icon { display: none; }

    /* ── Topbar (oscuro elegante con acento rojo) ───────────────── */
    .app-topbar {
        background: #fff;
        border: 0;
        border-bottom: 1px solid var(--border-soft);
        border-radius: 0;
        padding: 12px 20px;
        margin-left: -14px;
        margin-right: -14px;
        margin-bottom: 22px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.03);
    }

    .topbar-label {
        color: var(--text-primary);
        font-size: 0.92rem;
        font-weight: 700;
        letter-spacing: -0.01em;
    }

    .topbar-separator {
        color: var(--border-medium);
        font-size: 0.85rem;
    }

    /* ── Top-right buttons ──────────────────────────────────────── */
    .btn-icon {
        width: 36px; height: 36px;
        border-radius: 9px;
        border: 1px solid var(--border-soft);
        background: #fff;
        color: var(--text-primary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        line-height: 1;
        transition: all .15s ease;
    }
    .btn-icon > i { line-height: 1; vertical-align: middle; }
    .btn-icon:hover {
        background: var(--brand-red-tint);
        color: var(--brand-red);
        border-color: var(--brand-red-soft);
    }

    .dropdown-item-logout { color: var(--text-secondary); font-weight: 500; }
    .dropdown-item-logout:hover,
    .dropdown-item-logout:focus {
        background: var(--brand-red-tint);
        color: var(--brand-red-dark);
    }

    /* ── Cash register button states ────────────────────────────── */
    /* Caja cerrada: neutro oscuro con indicador rojo (llama la
       atención sin parecer botón destructivo) */
    .btn-cash-closed {
        border: 1px solid var(--brand-black);
        background: var(--brand-black);
        color: #fff;
        border-radius: 9px;
        padding: 7px 14px;
        font-size: 0.85rem;
        font-weight: 500;
        white-space: nowrap;
        transition: all .15s ease;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        position: relative;
    }
    .btn-cash-closed::before {
        content: '';
        width: 8px; height: 8px;
        border-radius: 50%;
        background: var(--brand-red);
        box-shadow: 0 0 0 2px rgba(230,57,70,.25);
        animation: pulse-red 2s ease-in-out infinite;
    }
    .btn-cash-closed:hover {
        background: var(--brand-black-2);
        border-color: var(--brand-black-2);
        color: #fff;
        transform: translateY(-1px);
        box-shadow: 0 4px 10px rgba(34,36,46,.20);
    }

    @keyframes pulse-red {
        0%, 100% { box-shadow: 0 0 0 2px rgba(230,57,70,.25); }
        50%      { box-shadow: 0 0 0 4px rgba(230,57,70,.05); }
    }

    /* Caja abierta: verde suave (estado positivo activo) */
    .btn-cash-open {
        border: 1px solid #bbf7d0;
        background: #f0fdf4;
        color: #15803d;
        border-radius: 9px;
        padding: 7px 14px;
        font-size: 0.85rem;
        font-weight: 600;
        white-space: nowrap;
        transition: all .15s ease;
    }
    .btn-cash-open:hover {
        background: #dcfce7;
        border-color: #86efac;
        color: #14532d;
    }

    /* ── Empresa selector en topbar ─────────────────────────────── */
    .app-topbar .btn-outline-light {
        border-color: var(--border-soft);
        background: #fff;
        color: var(--text-secondary);
        font-weight: 500;
    }
    .app-topbar .btn-outline-light:hover {
        background: var(--surface-muted);
        color: var(--text-primary);
        border-color: var(--border-medium);
    }

    /* ── Breadcrumb ─────────────────────────────────────────────── */
    .breadcrumb {
        background: transparent;
        padding: 0;
        font-size: 0.85rem;
    }
    .breadcrumb-item.active { color: var(--text-secondary); }

    /* ── Responsive ─────────────────────────────────────────────── */
    @media (max-width: 991.98px) {
        .app-sidebar { display: none; }
        .app-sidebar::before { display: none; }

        .app-main { padding: 0 10px 20px; }

        .app-topbar {
            margin-left: -10px;
            margin-right: -10px;
        }
    }

    /* ── Offcanvas mobile sidebar ───────────────────────────────── */
    #appSidebarMobile {
        background: var(--brand-black);
        color: #d8d8da;
        max-width: 280px;
    }
    #appSidebarMobile .offcanvas-header {
        border-bottom: 1px solid rgba(255,255,255,0.06);
    }
    #appSidebarMobile .offcanvas-title { color: #fff; }
    #appSidebarMobile .btn-close { filter: invert(1); opacity: 0.7; }
    #appSidebarMobile .brand-icon { width: 38px; height: 38px; border-radius: 9px; }

    /* ── Secciones colapsables del menú ─────────────────────────── */
    .sidebar-section-title {
        display: flex;
        align-items: center;
        justify-content: space-between;
        cursor: pointer;
        user-select: none;
        transition: color .15s ease;
    }
    .sidebar-section-title:hover { color: #b9b9bf; }
    .sidebar-section-title .sec-chevron {
        font-size: 0.6rem;
        opacity: 0.55;
        transition: transform .2s ease;
    }
    .sidebar-section-title.collapsed .sec-chevron { transform: rotate(-90deg); }
    .nav-section-hidden { display: none !important; }

    /* ── Color por sección (mismo criterio que la app móvil) ─────────
       Cada recuadro del menú lleva su color: punto en el título, íconos
       de sus enlaces y, al estar activa, el contorno y el enlace. */
    [data-sec="general"], [data-sec="general"] + ul { --sec: #90a4ae; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="sistema"], [data-sec="sistema"] + ul { --sec: #b0bec5; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="admin"], [data-sec="admin"] + ul { --sec: #ffa726; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="inventario"], [data-sec="inventario"] + ul { --sec: #7986cb; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="ventas"], [data-sec="ventas"] + ul { --sec: #66bb6a; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="creditos"], [data-sec="creditos"] + ul { --sec: #d4e157; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="taller"], [data-sec="taller"] + ul { --sec: #b39ddb; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="motos"], [data-sec="motos"] + ul { --sec: #ff8a65; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="alquileres"], [data-sec="alquileres"] + ul { --sec: #4dd0e1; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="fidelizacion"], [data-sec="fidelizacion"] + ul { --sec: #f48fb1; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="compras"], [data-sec="compras"] + ul { --sec: #bcaaa4; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="mercado"], [data-sec="mercado"] + ul { --sec: #ffd54f; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="finanzas"], [data-sec="finanzas"] + ul { --sec: #4db6ac; }   /* la variable no cruza a hermanos: también en la lista */
    [data-sec="reportes"], [data-sec="reportes"] + ul { --sec: #64b5f6; }   /* la variable no cruza a hermanos: también en la lista */

    .sidebar-section-title[data-sec]::before {
        content: '';
        display: inline-block;
        width: 8px; height: 8px;
        border-radius: 50%;
        background: var(--sec);
        margin-right: 8px;
        flex: 0 0 auto;
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--sec) 22%, transparent);
    }
    /* El título es flex (space-between): texto + chevron; el punto va pegado al texto. */
    .sidebar-section-title[data-sec] { justify-content: flex-start; }
    .sidebar-section-title[data-sec] .sec-chevron { margin-left: auto; }

    body .sidebar-section-title[data-sec] + ul .app-link i { color: color-mix(in srgb, var(--sec) 85%, #fff); }
    body .sidebar-section-title[data-sec] + ul .app-link:hover i { color: var(--sec); }
    body .sidebar-section-title[data-sec]:has(+ ul .app-link.active) {
        color: #fff;
        background: color-mix(in srgb, var(--sec) 16%, transparent);
        border-color: color-mix(in srgb, var(--sec) 45%, transparent);
    }
    body .sidebar-section-title[data-sec] + ul.nav.flex-column:has(.app-link.active) {
        border-color: color-mix(in srgb, var(--sec) 45%, transparent);
    }
    body .sidebar-section-title[data-sec] + ul .app-link.active {
        background: linear-gradient(90deg, color-mix(in srgb, var(--sec) 18%, transparent) 0%, transparent 100%);
        border-color: color-mix(in srgb, var(--sec) 35%, transparent);
    }
    body .sidebar-section-title[data-sec] + ul .app-link.active::before { background: var(--sec); }
    body .sidebar-section-title[data-sec] + ul .app-link.active i { color: var(--sec); }

    /* ── Toast emergente (mensaje de éxito) ─────────────────────── */
    .app-toast {
        position: fixed;
        top: 1rem; right: 1rem;
        z-index: 1090;
        display: flex; align-items: center; gap: .6rem;
        max-width: 360px;
        background: #fff;
        border: 1px solid var(--border-soft);
        border-left: 4px solid #16a34a;
        border-radius: 10px;
        padding: .7rem .9rem;
        box-shadow: 0 8px 26px rgba(16,24,40,.16);
        font-size: .88rem;
        animation: app-toast-in .25s ease;
    }
    .app-toast-success i { color: #16a34a; font-size: 1.1rem; }
    .app-toast-close {
        border: 0; background: transparent; color: #9aa0a6;
        font-size: 1.2rem; line-height: 1; cursor: pointer; padding: 0 .1rem;
    }
    .app-toast-close:hover { color: #444; }
    .app-toast.hide { opacity: 0; transform: translateX(12px); transition: opacity .3s ease, transform .3s ease; }
    @keyframes app-toast-in { from { opacity: 0; transform: translateX(16px); } to { opacity: 1; transform: translateX(0); } }
</style>
@endpush

@push('scripts')
<script>
(function () {
    // ── 4. Secciones colapsables (acordeón con memoria) ──────────
    function setupCollapsibleSections(scope) {
        scope.querySelectorAll('.sidebar-section-title').forEach(function (title) {
            const list = title.nextElementSibling;
            if (!list || list.tagName !== 'UL') return;

            // Chevron (idempotente)
            if (!title.querySelector('.sec-chevron')) {
                const chev = document.createElement('i');
                chev.className = 'bi bi-chevron-down sec-chevron';
                title.appendChild(chev);
            }

            const label    = (title.textContent || '').trim();
            const key       = 'vrSec:' + label;
            const hasActive = !!list.querySelector('.app-link.active');
            const saved     = localStorage.getItem(key);

            // Abierta si: contiene el activo, o el usuario la dejó abierta.
            // Por defecto (sin estado guardado) las que no tienen activo van colapsadas.
            let open = hasActive || saved === 'open';
            if (saved === null && !hasActive) open = false;
            if (saved === null && hasActive)  open = true;

            applyState(title, list, open);

            title.addEventListener('click', function () {
                // En el riel contraído el clic abre el menú flotante, no el acordeón.
                const shell = title.closest('.app-shell');
                if (title.closest('.app-sidebar') && shell && shell.classList.contains('sidebar-collapsed')
                    && window.innerWidth >= 992) return;
                const nowOpen = title.classList.contains('collapsed'); // si estaba colapsada → abrir
                applyState(title, list, nowOpen);
                localStorage.setItem(key, nowOpen ? 'open' : 'closed');
            });
        });
    }

    function applyState(title, list, open) {
        title.classList.toggle('collapsed', !open);
        list.classList.toggle('nav-section-hidden', !open);
    }

    // ── 3. Persistir scroll del sidebar / mantener visible el activo ──
    function setupSidebarScroll() {
        const sb = document.querySelector('.app-sidebar');
        if (!sb) return;
        const KEY = 'vrSidebarScroll';

        const saved = sessionStorage.getItem(KEY);
        if (saved !== null) {
            sb.scrollTop = parseInt(saved, 10) || 0;
        } else {
            // Centrar el item activo sin mover la página
            const active = sb.querySelector('.app-link.active');
            if (active) {
                const r  = active.getBoundingClientRect();
                const sr = sb.getBoundingClientRect();
                sb.scrollTop += (r.top - sr.top) - (sb.clientHeight / 2) + (r.height / 2);
            }
        }

        // Guardar al navegar
        sb.querySelectorAll('a.app-link').forEach(function (a) {
            a.addEventListener('click', function () {
                sessionStorage.setItem(KEY, sb.scrollTop);
            });
        });
        // Guardar al hacer scroll (con debounce)
        let t;
        sb.addEventListener('scroll', function () {
            clearTimeout(t);
            t = setTimeout(function () { sessionStorage.setItem(KEY, sb.scrollTop); }, 120);
        });
    }

    // ── Hamburguesa: colapsar/mostrar el sidebar en escritorio ───
    function setupSidebarToggle() {
        const shell  = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (!shell || !toggle) return;
        const KEY = 'vrSidebarCollapsed';
        const sidebar = document.querySelector('.app-sidebar');
        const isCollapsed = function () {
            return shell.classList.contains('sidebar-collapsed') && window.innerWidth >= 992;
        };

        // Icono por sección: en el riel contraído solo se ven estos iconos y
        // al pasar el mouse se abre un menú flotante con sus módulos.
        const SEC_ICONS = {
            general: 'bi-house-door', sistema: 'bi-gear', admin: 'bi-briefcase',
            inventario: 'bi-box-seam', ventas: 'bi-cart3', creditos: 'bi-credit-card',
            taller: 'bi-tools', motos: 'bi-bicycle', alquileres: 'bi-key',
            fidelizacion: 'bi-gift', compras: 'bi-bag', mercado: 'bi-graph-up-arrow',
            finanzas: 'bi-cash-coin', reportes: 'bi-bar-chart-line'
        };
        let openPair = null, closeTimer = null;
        function closeFlyout() {
            clearTimeout(closeTimer);
            if (!openPair) return;
            openPair.title.classList.remove('flyout-on');
            openPair.list.classList.remove('flyout-open');
            openPair.list.style.top = openPair.list.style.maxHeight = '';
            openPair = null;
        }
        function openFlyout(title, list) {
            clearTimeout(closeTimer);
            if (openPair && openPair.list === list) return;
            closeFlyout();
            title.classList.add('flyout-on');
            list.classList.add('flyout-open');
            const r   = title.getBoundingClientRect();
            const h   = list.offsetHeight;
            const top = Math.max(8, Math.min(r.top, window.innerHeight - h - 8));
            list.style.top = top + 'px';
            list.style.maxHeight = (window.innerHeight - top - 8) + 'px';
            openPair = { title: title, list: list };
        }
        const laterClose = function () {
            clearTimeout(closeTimer);
            closeTimer = setTimeout(closeFlyout, 220);
        };
        if (sidebar) {
            sidebar.querySelectorAll('.sidebar-section-title').forEach(function (title) {
                const list = title.nextElementSibling;
                if (!list || list.tagName !== 'UL') return;
                const label = (title.textContent || '').replace(/\s+/g, ' ').trim();
                const icon = document.createElement('i');
                icon.className = 'bi ' + (SEC_ICONS[title.dataset.sec] || 'bi-grid') + ' sec-icon';
                title.insertBefore(icon, title.firstChild);
                list.dataset.title = label;
                title.dataset.label = label;

                title.addEventListener('mouseenter', function () { if (isCollapsed()) openFlyout(title, list); });
                title.addEventListener('mouseleave', function () { if (isCollapsed()) laterClose(); });
                list.addEventListener('mouseenter', function () { clearTimeout(closeTimer); });
                list.addEventListener('mouseleave', function () { if (isCollapsed()) laterClose(); });
                // Tocar el icono (pantallas táctiles) abre/cierra el menú flotante.
                title.addEventListener('click', function () {
                    if (!isCollapsed()) return;
                    if (openPair && openPair.list === list) closeFlyout(); else openFlyout(title, list);
                });
            });
            sidebar.addEventListener('scroll', closeFlyout);
        }
        document.addEventListener('click', function (e) {
            if (openPair && !e.target.closest('.app-sidebar')) closeFlyout();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeFlyout(); });
        window.addEventListener('resize', closeFlyout);

        function syncTitles() {
            const collapsed = shell.classList.contains('sidebar-collapsed');
            toggle.setAttribute('title', collapsed ? 'Expandir menú' : 'Contraer menú');
            if (sidebar) sidebar.querySelectorAll('.sidebar-section-title').forEach(function (t) {
                if (collapsed && t.dataset.label) t.setAttribute('aria-label', t.dataset.label);
                else t.removeAttribute('aria-label');
            });
        }
        if (localStorage.getItem(KEY) === '1') shell.classList.add('sidebar-collapsed');
        syncTitles();
        toggle.addEventListener('click', function () {
            closeFlyout();
            shell.classList.toggle('sidebar-collapsed');
            localStorage.setItem(KEY, shell.classList.contains('sidebar-collapsed') ? '1' : '0');
            syncTitles();
        });
    }

    // ── Toast de éxito: auto-cierre ──────────────────────────────
    function setupFlashToast() {
        const toast = document.getElementById('appFlashToast');
        if (!toast) return;
        const delay = parseInt(toast.dataset.delay, 10) || 4000;
        const close = function () {
            toast.classList.add('hide');
            setTimeout(function () { toast.remove(); }, 320);
        };
        toast.querySelector('.app-toast-close')?.addEventListener('click', close);
        setTimeout(close, delay);
    }

    document.addEventListener('DOMContentLoaded', function () {
        const desktop = document.querySelector('.app-sidebar');
        if (desktop) setupCollapsibleSections(desktop);
        const mobile = document.querySelector('#appSidebarMobile');
        if (mobile) setupCollapsibleSections(mobile);
        setupSidebarScroll();
        setupSidebarToggle();
        setupFlashToast();
    });
})();
</script>
@endpush
@endsection
