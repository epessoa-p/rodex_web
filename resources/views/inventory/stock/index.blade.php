@extends('layouts.app')
@section('title', 'Inventario')

@section('page')
@include('partials.photo-viewer')
<div class="container-fluid">

    {{-- ── HEADER ─────────────────────────────────────────────────────── --}}
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-5">
                <i class="bi bi-clipboard-data me-2 text-danger"></i>Inventario
            </h1>
            <p class="text-muted mb-0 small">
                Consulta y ajusta precios, costos y cantidades por almacén.
            </p>
        </div>
        @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('products.create', auth()->user()->getCurrentCompany()))
        <div class="d-flex gap-2 flex-wrap">
            <div class="dropdown">
                <button class="btn btn-sm btn-light border dropdown-toggle" type="button"
                        data-bs-toggle="dropdown" aria-expanded="false" title="Exportar inventario">
                    <i class="bi bi-download me-1"></i>Exportar
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2"
                           href="{{ route('inventory.stock.export.pdf', ['warehouse' => request('warehouse', 'all')]) }}"
                           target="_blank" rel="noopener">
                            <i class="bi bi-file-earmark-pdf text-danger"></i>Descargar PDF
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2"
                           href="{{ route('inventory.stock.export.excel', ['warehouse' => request('warehouse', 'all')]) }}">
                            <i class="bi bi-file-earmark-excel text-success"></i>Descargar Excel
                        </a>
                    </li>
                </ul>
            </div>
            @php
                // Cambiar precios/costos de productos existentes: permiso propio (Cargos).
                $canEditPrices = \App\Support\PricePermission::allowed();
            @endphp
            @if($canEditPrices)
            {{-- Ámbar: acción masiva sobre precios, que se distinga de los demás botones. --}}
            <button type="button" class="btn btn-sm btn-bulk-price" data-bs-toggle="modal" data-bs-target="#bulkPriceModal"
                    title="Subir o bajar un % o un monto a los precios que estás viendo">
                <i class="bi bi-tags me-1"></i>Ajustar precios
            </button>
            @endif
            <a href="{{ route('inventory.stock.import.table') }}"
               class="btn btn-sm btn-primary">
                <i class="bi bi-upload me-1"></i>Importar productos
            </a>
            <a href="{{ route('products.index') }}"
               class="btn btn-sm btn-light border">
                <i class="bi bi-box-seam me-1"></i>Productos
            </a>
        </div>
        @endif
    </div>

    {{-- ── WAREHOUSE TABS ──────────────────────────────────────────────── --}}
    @if($warehouses->count())
    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
        <a href="{{ route('inventory.stock', ['warehouse' => 'all']) }}"
           class="wh-pill btn btn-sm rounded-pill px-3 {{ $isAll ? 'active' : '' }}">
            <i class="bi bi-grid-3x3-gap me-1"></i>Todos
        </a>
        @foreach($warehouses as $wh)
        <a href="{{ route('inventory.stock', ['warehouse' => $wh->id]) }}"
           class="wh-pill btn btn-sm rounded-pill px-3 {{ !$isAll && $whId == $wh->id ? 'active' : '' }}">
            <i class="bi bi-building me-1"></i>{{ $wh->name }}
        </a>
        @endforeach
    </div>
    @endif

    {{-- ── FILTERS: categorías (scroll) + búsqueda ───────────────────── --}}
    <div class="d-flex align-items-center gap-2 mb-2 flex-nowrap">
        <button type="button" class="btn btn-light border btn-sm flex-shrink-0 px-2"
                id="sortToggle" title="Ordenar por nombre" aria-label="Ordenar">
            <i class="bi bi-sort-alpha-down" id="sortIcon"></i>
        </button>

        <div class="cat-filter-bar flex-grow-1 min-w-0">
            <button type="button" class="cat-pill active" data-cat="">Ver todos</button>
            <button type="button" class="cat-pill" data-cat="__nostock__">
                <i class="bi bi-exclamation-circle me-1 text-danger" style="font-size:.72rem;"></i>Sin stock
            </button>
            @foreach($categories as $cat)
            <button type="button" class="cat-pill" data-cat="{{ $cat->id }}">
                {{ $cat->name }}@if($cat->code) ({{ $cat->code }})@endif
            </button>
            @endforeach
        </div>

        <div class="input-group input-group-sm flex-shrink-0" style="width:200px;">
            <span class="input-group-text bg-white border-end-0 pe-1">
                <i class="bi bi-search text-muted" style="font-size:.78rem;"></i>
            </span>
            <input type="text" id="stockSearch" class="form-control border-start-0 ps-1"
                   placeholder="Nombre, SKU, código…" autocomplete="off">
            <button type="button" class="btn btn-light border" id="clearStockSearch"
                    style="display:none;" title="Limpiar búsqueda">
                <i class="bi bi-x-lg" style="font-size:.72rem;"></i>
            </button>
        </div>
    </div>

    {{-- ── FILTERS: marcas (scroll) ───────────────────────────────────── --}}
    @if($brands->count())
    <div class="d-flex align-items-center gap-2 mb-3 flex-nowrap">
        <span class="text-muted flex-shrink-0" style="font-size:.72rem;"><i class="bi bi-award me-1"></i>Marca</span>
        <div class="cat-filter-bar flex-grow-1 min-w-0">
            <button type="button" class="cat-pill brand-pill active" data-brand="">Todas</button>
            @foreach($brands as $brand)
            <button type="button" class="cat-pill brand-pill" data-brand="{{ $brand->id }}">{{ $brand->name }}</button>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ── KPIs: valor de stock ───────────────────────────────────────── --}}
    <div class="row g-2 mb-3" id="stockKpis">
        <div class="col-6 col-lg">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="d-flex align-items-center gap-2 text-muted" style="font-size:.66rem;letter-spacing:.04em;">
                        <i class="bi bi-box-seam"></i>PRODUCTOS
                    </div>
                    <div class="fw-bold" style="font-size:1.05rem;" id="kpiProducts">{{ number_format($productCount) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="d-flex align-items-center gap-2 text-muted" style="font-size:.66rem;letter-spacing:.04em;">
                        <i class="bi bi-stack"></i>UNIDADES
                    </div>
                    <div class="fw-bold" style="font-size:1.05rem;" id="kpiUnits">{{ number_format($totalUnits) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="d-flex align-items-center gap-2 text-muted" style="font-size:.66rem;letter-spacing:.04em;">
                        <i class="bi bi-cash-stack"></i>VALOR A COSTO
                    </div>
                    <div class="fw-bold text-dark" style="font-size:1.05rem;">{{ currency_symbol() }} <span id="kpiCost">{{ number_format($valueCost, 2) }}</span></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="d-flex align-items-center gap-2 text-muted" style="font-size:.66rem;letter-spacing:.04em;">
                        <i class="bi bi-tag"></i>VALOR A VENTA
                    </div>
                    <div class="fw-bold text-success" style="font-size:1.05rem;">{{ currency_symbol() }} <span id="kpiPrice">{{ number_format($valuePrice, 2) }}</span></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg">
            <div class="card border-0 shadow-sm h-100" style="background:linear-gradient(135deg,#22242e,#2a2a2a);">
                <div class="card-body py-2 px-3 text-white">
                    <div class="d-flex align-items-center gap-2" style="font-size:.66rem;letter-spacing:.04em;opacity:.8;">
                        <i class="bi bi-graph-up-arrow"></i>GANANCIA POTENCIAL
                    </div>
                    <div class="fw-bold" style="font-size:1.05rem;">{{ currency_symbol() }} <span id="kpiProfit">{{ number_format($potentialProfit, 2) }}</span></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Warehouse mode indicator --}}
    @if(!$isAll)
    <div class="alert alert-info border-0 py-2 px-3 mb-3 d-flex align-items-center gap-2"
         style="font-size:.83rem;background:#eff6ff;">
        <i class="bi bi-info-circle-fill text-primary"></i>
        Editando cantidades en el almacén
        <strong>{{ $warehouses->firstWhere('id', $whId)?->name }}</strong>.
        Los precios y costos se actualizan globalmente.
    </div>
    @else
    <div class="alert border-0 py-2 px-3 mb-3 d-flex align-items-center gap-2"
         style="font-size:.83rem;background:#f9f9f9;color:#666;">
        <i class="bi bi-eye text-muted"></i>
        Vista consolidada. Selecciona un almacén para editar cantidades.
    </div>
    @endif

    {{-- ── MAIN TABLE ──────────────────────────────────────────────────── --}}
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size:.8rem;" id="stockTable">
                    <thead>
                        <tr class="table-light border-bottom">
                            <th class="ps-3 py-2 fw-semibold text-muted text-uppercase"
                                style="letter-spacing:.04em;width:38px;font-size:.72rem;"></th>
                            <th class="py-2 fw-semibold text-muted text-uppercase"
                                style="letter-spacing:.04em;font-size:.72rem;">Producto</th>
                            <th class="py-2 fw-semibold text-muted text-uppercase"
                                style="letter-spacing:.04em;font-size:.72rem;">Precio</th>
                            <th class="py-2 fw-semibold text-muted text-uppercase"
                                style="letter-spacing:.04em;font-size:.72rem;">Costo</th>
                            <th class="py-2 fw-semibold text-muted text-uppercase text-center"
                                style="letter-spacing:.04em;font-size:.72rem;min-width:130px;">
                                Cantidad disponible
                            </th>
                            <th class="py-2 fw-semibold text-muted text-uppercase"
                                style="letter-spacing:.04em;font-size:.72rem;min-width:110px;"
                                title="Dónde está el producto en este almacén (pasillo, vitrina…)">
                                <i class="bi bi-geo-alt"></i> Ubicación
                            </th>
                            <th class="py-2 fw-semibold text-muted text-uppercase text-center"
                                style="letter-spacing:.04em;font-size:.72rem;">Ganancia</th>
                            <th class="py-2 pe-3" style="width:28px;"></th>
                        </tr>
                    </thead>
                    <tbody id="stockBody">
                        @forelse($products as $product)
                        @php
                            $mainPhoto = $product->mainPhoto();
                            $displayStock = $isAll
                                ? (float) $product->current_stock
                                : (float) ($stockMap[$product->id] ?? 0);
                            $minStock     = (float) ($product->min_stock ?? 0);
                            $isLow        = $minStock > 0 && $displayStock <= $minStock;
                            $margin       = ($product->cost > 0)
                                ? round(($product->price - $product->cost) / $product->cost * 100, 1)
                                : 0;
                        @endphp
                        <tr class="border-bottom border-light stock-row"
                            data-category="{{ $product->category_id }}"
                            data-brand="{{ $product->brand_id }}"
                            data-name="{{ strtolower($product->name) }}"
                            data-sku="{{ strtolower($product->sku ?? '') }}"
                            data-code="{{ strtolower($product->code ?? '') }}"
                            data-stock="{{ $displayStock }}">

                            {{-- Thumbnail --}}
                            <td class="ps-3 py-2">
                                @if($mainPhoto)
                                {{-- Miniatura (320 px): el original pesa megas y aquí se ve a 32 px --}}
                                <img src="{{ $mainPhoto->thumb_url }}"
                                     alt="{{ $product->name }}" loading="lazy"
                                     class="rounded-2 border object-fit-cover"
                                     data-photos="{{ json_encode($product->photoUrls()) }}" data-photo-title="{{ $product->name }}"
                                     title="Ver fotos"
                                     style="width:32px;height:32px;object-fit:cover;">
                                @else
                                <div class="rounded-2 bg-light border d-flex align-items-center
                                            justify-content-center fw-bold text-muted"
                                     style="width:32px;height:32px;font-size:.75rem;">
                                    {{ strtoupper(substr($product->name, 0, 1)) }}
                                </div>
                                @endif
                            </td>

                            {{-- Producto --}}
                            <td class="py-2">
                                <a href="{{ route('products.show', $product) }}"
                                   class="text-decoration-none text-dark fw-semibold d-block lh-sm">
                                    {{ $product->name }}
                                </a>
                                <span class="text-muted" style="font-size:.73rem;">
                                    {{ $product->code ?: $product->sku }}
                                </span>
                                @if($product->origin)
                                <span class="badge bg-light text-dark border fw-normal ms-1" style="font-size:.66rem;vertical-align:middle;">
                                    <i class="bi bi-globe-americas me-1 text-muted"></i>{{ $product->origin->name }}
                                </span>
                                @endif
                                @if($isLow)
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1"
                                      style="font-size:.68rem;vertical-align:middle;">
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Unidades bajas
                                </span>
                                @endif
                            </td>

                            {{-- Precio --}}
                            <td class="py-2">
                                <div class="input-group input-group-sm" style="max-width:130px;">
                                    <span class="input-group-text bg-light px-2 text-muted"
                                          style="font-size:.78rem;">{{ currency_symbol() }}</span>
                                    <input type="number"
                                           class="form-control form-control-sm fld-input"
                                           data-field="price"
                                           data-id="{{ $product->id }}"
                                           value="{{ number_format($product->price, 2, '.', '') }}"
                                           min="0" step="0.01"
                                           @unless(\App\Support\PricePermission::allowed()) readonly title="Sin permiso para cambiar precios" tabindex="-1" @endunless
                                           style="max-width:80px;">
                                </div>
                            </td>

                            {{-- Costo --}}
                            <td class="py-2">
                                <div class="input-group input-group-sm" style="max-width:130px;">
                                    <span class="input-group-text bg-light px-2 text-muted"
                                          style="font-size:.78rem;">{{ currency_symbol() }}</span>
                                    <input type="number"
                                           class="form-control form-control-sm fld-input"
                                           data-field="cost"
                                           data-id="{{ $product->id }}"
                                           value="{{ number_format($product->cost, 2, '.', '') }}"
                                           min="0" step="0.01"
                                           @unless(\App\Support\PricePermission::allowed()) readonly title="Sin permiso para cambiar precios" tabindex="-1" @endunless
                                           style="max-width:80px;">
                                </div>
                            </td>

                            {{-- Cantidad disponible --}}
                            <td class="py-2 text-center">
                                <input type="number"
                                       class="form-control form-control-sm qty-input mx-auto"
                                       data-id="{{ $product->id }}"
                                       value="{{ $displayStock }}"
                                       min="0" step="1"
                                       @if($isAll) disabled title="Selecciona un almacén para editar cantidades" @endif
                                       style="max-width:90px;text-align:center;">
                            </td>

                            {{-- Ubicación en el almacén elegido (PA5-VI2) --}}
                            <td class="py-2">
                                @if($isAll)
                                    @php $locs = $product->relationLoaded('locations') ? $product->locations->pluck('location')->unique()->implode(', ') : ''; @endphp
                                    <span class="text-muted small" title="Elige un almacén para editar la ubicación">{{ $locs ?: '—' }}</span>
                                @else
                                    <input type="text" maxlength="40"
                                           class="form-control form-control-sm loc-input text-uppercase"
                                           data-id="{{ $product->id }}"
                                           value="{{ $product->locationIn($whId) }}"
                                           placeholder="PA5-VI2" data-no-uppercase
                                           style="max-width:110px;">
                                @endif
                            </td>

                            {{-- Ganancia --}}
                            <td class="py-2 text-center">
                                <span class="badge margin-badge bg-success-subtle text-success border border-success-subtle"
                                      data-id="{{ $product->id }}"
                                      style="font-size:.78rem;min-width:44px;">
                                    {{ $margin }}%
                                </span>
                            </td>

                            {{-- Save state --}}
                            <td class="py-2 pe-3 text-center" style="width:28px;">
                                <span class="save-state" data-id="{{ $product->id }}"></span>
                            </td>
                        </tr>
                        @empty
                        <tr id="stockEmptyRow">
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-clipboard-data fs-1 d-block mb-2 opacity-25"></i>
                                <p class="mb-0">No hay productos en el inventario.</p>
                                @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('products.create', auth()->user()->getCurrentCompany()))
                                <a href="{{ route('inventory.stock.import.table') }}"
                                   class="btn btn-sm btn-primary mt-3">
                                    <i class="bi bi-upload me-1"></i>Importar productos
                                </a>
                                @endif
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- No results message (shown by JS) --}}
            <div id="stockNoResults" class="text-center py-5 text-muted" style="display:none;">
                <i class="bi bi-search fs-1 d-block mb-2 opacity-25"></i>
                <p class="mb-0">Sin resultados para esa búsqueda.</p>
            </div>
        </div>
    </div>

    {{-- Pagination (client-side: opera sobre el conjunto filtrado) --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3"
         id="stockPaginationWrap" style="display:none;">
        <div class="text-muted small" id="stockPageInfo"></div>
        <nav aria-label="Paginación de inventario">
            <ul class="pagination pagination-sm mb-0" id="stockPagination"></ul>
        </nav>
    </div>

</div>

{{-- Hidden: active warehouse id for JS --}}
<span id="activeWarehouseId" data-wh="{{ $whId ?? '' }}" style="display:none;"></span>

@push('styles')
<style>
/* ── Warehouse pills ─────────────────────────────────────── */
.wh-pill {
    background: #fff;
    border: 1px solid #e3e3e3;
    color: #555;
    font-weight: 500;
    transition: all .15s ease;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.wh-pill:hover {
    border-color: var(--brand-black, #22242e);
    color: var(--brand-black, #22242e);
    text-decoration: none;
}
.wh-pill.active {
    background: var(--brand-black, #22242e);
    border-color: var(--brand-black, #22242e);
    color: #fff;
}

.btn-bulk-price { background:#fff7e6; color:#b45309; border:1px solid #f5c26b; font-weight:600; }
.btn-bulk-price:hover, .btn-bulk-price:focus { background:#f59e0b; color:#fff; border-color:#f59e0b; }
.bp-scope { background: rgba(13,110,253,.06); border: 1px solid rgba(13,110,253,.18); }
.bp-diff-up { color: #198754; }
.bp-diff-down { color: #dc3545; }

/* Confirmación: tarjeta chica DENTRO del modal (no se apilan backdrops). */
#bulkPriceModal .modal-content { position: relative; overflow: hidden; }
.bp-confirm {
    position: absolute; inset: 0; z-index: 5;
    display: flex; align-items: center; justify-content: center;
    background: rgba(33,37,41,.45); backdrop-filter: blur(2px);
    animation: bpFade .15s ease-out;
}
.bp-confirm-card {
    width: min(360px, calc(100% - 2rem));
    background: #fff; border-radius: 1rem; padding: 1.25rem;
    animation: bpPop .18s ease-out;
}
.bp-confirm-icon {
    width: 48px; height: 48px; border-radius: 50%; font-size: 1.35rem;
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto .75rem;
}
.bp-confirm-icon.up   { background: rgba(25,135,84,.12);  color: #198754; }
.bp-confirm-icon.down { background: rgba(220,53,69,.12);  color: #dc3545; }
.bp-confirm-example {
    background: #f8f9fa; border: 1px dashed #dee2e6;
    border-radius: .5rem; padding: .4rem .6rem;
}
@keyframes bpFade { from { opacity: 0; } to { opacity: 1; } }
@keyframes bpPop  { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: none; } }

/* ── Category filter bar ─────────────────────────────────── */
.cat-filter-bar {
    display: flex;
    gap: .4rem;
    overflow-x: auto;
    white-space: nowrap;
    padding-bottom: .25rem;
    scrollbar-width: thin;
    min-width: 0;
}
.cat-filter-bar::-webkit-scrollbar { height: 4px; }
.cat-filter-bar::-webkit-scrollbar-thumb { background: #ddd; border-radius: 2px; }

.cat-pill {
    display: inline-flex;
    align-items: center;
    padding: .28rem .8rem;
    border-radius: 50rem;
    font-size: .78rem;
    font-weight: 500;
    border: 1.5px solid #dee2e6;
    background: #fff;
    color: #495057;
    cursor: pointer;
    transition: all .15s ease;
    white-space: nowrap;
    flex-shrink: 0;
}
.cat-pill:hover  { border-color: #22242e; color: #22242e; }
.cat-pill.active { background: #22242e; border-color: #22242e; color: #fff; }
.brand-pill { padding: .2rem .7rem; font-size: .74rem; }

/* ── Tabla compacta (small) ─────────────────────────────── */
#stockTable td, #stockTable th { padding-top: .35rem; padding-bottom: .35rem; }
#stockTable .form-control-sm { font-size: .78rem; padding-top: .15rem; padding-bottom: .15rem; }

/* ── Field inputs ────────────────────────────────────────── */
.fld-input {
    max-width: 80px;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.fld-input:focus { border-color: #22242e; box-shadow: 0 0 0 .18rem rgba(34,36,46,.1); }
.fld-input.saving { border-color: #fd7e14; }
.fld-input.saved  { border-color: #198754; }
.fld-input.error  { border-color: #dc3545; }

.qty-input {
    max-width: 90px;
    text-align: center;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.qty-input:not(:disabled):focus {
    border-color: #22242e;
    box-shadow: 0 0 0 .18rem rgba(34,36,46,.1);
}
.qty-input:disabled { background: #f8f9fa; cursor: not-allowed; opacity: .75; }

/* ── Save state indicator ───────────────────────────────── */
.save-state {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    font-size: .8rem;
    border-radius: 50%;
    transition: opacity .3s ease;
}
.save-state.ok    { color: #198754; }
.save-state.error { color: #dc3545; }
.save-state.spin  { color: #fd7e14; }

/* ── Responsive tweaks ──────────────────────────────────── */
@media (max-width: 767.98px) {
    .fld-input  { max-width: 70px; }
    .qty-input  { max-width: 72px; }
}
</style>
@endpush

@push('scripts')
<script>
(function () {
    // ── Blade-generated route templates ──────────────────────────────
    const FIELD_URL    = '{{ route('inventory.stock.field', '__ID__') }}';
    const QTY_URL      = '{{ route('inventory.stock.quantity', '__ID__') }}';
    const CSRF         = '{{ csrf_token() }}';
    const activeWhEl   = document.getElementById('activeWarehouseId');
    const activeWhId   = activeWhEl ? activeWhEl.dataset.wh : '';

    // ── Generic JSON POST helper ──────────────────────────────────────
    function postJson(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept':       'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify(body),
        });
    }

    // ── Save-state helpers ────────────────────────────────────────────
    function setStateIcon(id, state) {
        const el = document.querySelector('.save-state[data-id="' + id + '"]');
        if (!el) return;
        el.className = 'save-state ' + state;
        if (state === 'ok') {
            el.innerHTML = '<i class="bi bi-check-circle-fill"></i>';
            setTimeout(function () { el.innerHTML = ''; el.className = 'save-state'; }, 2000);
        } else if (state === 'error') {
            el.innerHTML = '<i class="bi bi-x-circle-fill"></i>';
            setTimeout(function () { el.innerHTML = ''; el.className = 'save-state'; }, 3000);
        } else if (state === 'spin') {
            el.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:.8rem;height:.8rem;border-width:2px;"></span>';
        }
    }

    function flashInput(input, cls) {
        input.classList.add(cls);
        setTimeout(function () { input.classList.remove(cls); }, 1800);
    }

    // ── Margin badge update ───────────────────────────────────────────
    function updateMargin(id, price, cost) {
        const badge = document.querySelector('.margin-badge[data-id="' + id + '"]');
        if (!badge) return;
        const margin = cost > 0 ? Math.round((price - cost) / cost * 100 * 10) / 10 : 0;
        badge.textContent = margin + '%';
        // Colour: negative → danger, low (<20%) → warning, else success
        badge.className = 'badge margin-badge border';
        if (margin < 0) {
            badge.classList.add('bg-danger-subtle', 'text-danger', 'border-danger-subtle');
        } else if (margin < 20) {
            badge.classList.add('bg-warning-subtle', 'text-warning', 'border-warning-subtle');
        } else {
            badge.classList.add('bg-success-subtle', 'text-success', 'border-success-subtle');
        }
    }

    // ── Recalcular KPIs de valor de stock en vivo ────────────────────
    function fmtMoney(n) {
        return Number(n).toLocaleString('es', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function recalcStockKpis() {
        let products = 0, units = 0, cost = 0, price = 0;
        document.querySelectorAll('#stockBody .stock-row').forEach(function (row) {
            products++;
            const qty = parseInt(row.querySelector('.qty-input')?.value, 10) || 0;
            const c   = parseFloat(row.querySelector('.fld-input[data-field="cost"]')?.value) || 0;
            const p   = parseFloat(row.querySelector('.fld-input[data-field="price"]')?.value) || 0;
            units += qty; cost += qty * c; price += qty * p;
        });
        const set = function (id, val) { const el = document.getElementById(id); if (el) el.textContent = val; };
        set('kpiProducts', products.toLocaleString('es'));
        set('kpiUnits', units.toLocaleString('es'));
        set('kpiCost', fmtMoney(cost));
        set('kpiPrice', fmtMoney(price));
        set('kpiProfit', fmtMoney(price - cost));
    }

    // ── Get sibling field value (price or cost) from same row ─────────
    function getSiblingValue(id, field) {
        const sibling = document.querySelector('.fld-input[data-field="' + field + '"][data-id="' + id + '"]');
        return sibling ? parseFloat(sibling.value) || 0 : 0;
    }

    // ── Inline save: price / cost ─────────────────────────────────────
    document.querySelectorAll('.fld-input').forEach(function (input) {
        input.addEventListener('change', function () {
            const id    = this.dataset.id;
            const field = this.dataset.field;
            const value = parseFloat(this.value);
            if (isNaN(value) || value < 0) return;

            setStateIcon(id, 'spin');
            flashInput(this, 'saving');

            postJson(FIELD_URL.replace('__ID__', id), { field: field, value: value })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok) throw new Error(res.d.message || 'Error');
                    flashInput(input, 'saved');
                    setStateIcon(id, 'ok');

                    // Refresh margin badge
                    const price = field === 'price' ? value : getSiblingValue(id, 'price');
                    const cost  = field === 'cost'  ? value : getSiblingValue(id, 'cost');
                    if (res.d.margin !== undefined) {
                        const badge = document.querySelector('.margin-badge[data-id="' + id + '"]');
                        if (badge) {
                            updateMargin(id, price, cost);
                        }
                    } else {
                        updateMargin(id, price, cost);
                    }
                    recalcStockKpis();
                })
                .catch(function () {
                    flashInput(input, 'error');
                    setStateIcon(id, 'error');
                });
        });
    });

    // ── Inline save: ubicación en el almacén elegido ──────────────────
    const LOC_URL = '{{ route('inventory.stock.location', '__ID__') }}';
    document.querySelectorAll('.loc-input').forEach(function (input) {
        input.addEventListener('change', function () {
            if (!activeWhId) return;
            const id = this.dataset.id;
            setStateIcon(id, 'spin');
            flashInput(this, 'saving');
            postJson(LOC_URL.replace('__ID__', id), { warehouse_id: activeWhId, location: this.value })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok) throw new Error(res.d.message || 'Error');
                    input.value = res.d.location || '';
                    flashInput(input, 'saved');
                    setStateIcon(id, 'ok');
                })
                .catch(function () { flashInput(input, 'error'); setStateIcon(id, 'error'); });
        });
    });

    // ── Inline save: quantity ─────────────────────────────────────────
    document.querySelectorAll('.qty-input:not(:disabled)').forEach(function (input) {
        const originalValue = input.value;

        input.addEventListener('change', function () {
            if (!activeWhId) return; // safety: should be disabled already on "Todos"
            const id  = this.dataset.id;
            const qty = parseInt(this.value, 10);
            if (isNaN(qty) || qty < 0) { this.value = originalValue; return; }

            setStateIcon(id, 'spin');

            const row = this.closest('tr');
            postJson(QTY_URL.replace('__ID__', id), {
                warehouse_id: activeWhId,
                quantity:     qty,
            })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok) throw new Error(res.d.message || 'Error');
                    const newStock = res.d.warehouse_stock !== undefined
                        ? parseFloat(res.d.warehouse_stock)
                        : qty;
                    input.value = newStock;
                    if (row) row.dataset.stock = newStock;
                    flashInput(input, 'saved');
                    setStateIcon(id, 'ok');
                    recalcStockKpis();
                })
                .catch(function () {
                    input.value = originalValue;
                    flashInput(input, 'error');
                    setStateIcon(id, 'error');
                });
        });
    });

    // ── Category + brand + search filters + paginación client-side ────
    let activeCat   = '';
    let activeBrand = '';
    let searchQ     = '';
    let sortAsc     = true;

    const PAGE_SIZE     = 25;          // productos por página
    let currentPage     = 1;
    let filteredRows    = [];          // filas que pasan los filtros (en orden del DOM)

    // Determina qué filas pasan los filtros (sin tocar la visibilidad todavía).
    function computeFiltered() {
        const rows = document.querySelectorAll('#stockBody .stock-row');
        const q    = searchQ.toLowerCase().trim();
        filteredRows = [];

        rows.forEach(function (row) {
            const cat   = row.dataset.category || '';
            const brand = row.dataset.brand || '';
            const stock = parseFloat(row.dataset.stock) || 0;
            const name  = row.dataset.name  || '';
            const sku   = row.dataset.sku   || '';
            const code  = row.dataset.code  || '';

            // Category filter
            let catMatch = true;
            if (activeCat === '__nostock__') {
                catMatch = stock <= 0;
            } else if (activeCat !== '') {
                catMatch = cat == activeCat;
            }

            // Brand filter
            let brandMatch = activeBrand === '' || brand == activeBrand;

            // Search filter
            let searchMatch = true;
            if (q) {
                searchMatch = name.includes(q) || sku.includes(q) || code.includes(q);
            }

            if (catMatch && brandMatch && searchMatch) filteredRows.push(row);
        });
    }

    // Muestra solo las filas de la página actual del conjunto ya filtrado.
    function renderPage() {
        const allRows = document.querySelectorAll('#stockBody .stock-row');
        const noRes   = document.getElementById('stockNoResults');
        const total   = filteredRows.length;
        const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));

        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const start = (currentPage - 1) * PAGE_SIZE;
        const end   = start + PAGE_SIZE;

        // Ocultar todo, luego mostrar solo la porción de la página.
        allRows.forEach(function (row) { row.style.display = 'none'; });
        for (let i = start; i < end && i < total; i++) {
            filteredRows[i].style.display = '';
        }

        if (noRes) noRes.style.display = (total === 0 && allRows.length > 0) ? '' : 'none';

        renderPagination(total, totalPages, start, Math.min(end, total));
    }

    // Construye la barra de paginación (Bootstrap) + el texto informativo.
    function renderPagination(total, totalPages, start, shownEnd) {
        const wrap = document.getElementById('stockPaginationWrap');
        const ul   = document.getElementById('stockPagination');
        const info = document.getElementById('stockPageInfo');
        if (!wrap || !ul) return;

        // Si todo cabe en una sola página, ocultar la barra.
        if (total <= PAGE_SIZE) {
            wrap.style.display = 'none';
            ul.innerHTML = '';
            if (info) info.textContent = '';
            return;
        }
        wrap.style.display = '';

        if (info) {
            info.textContent = 'Mostrando ' + (start + 1) + '–' + shownEnd + ' de ' +
                total.toLocaleString('es') + ' productos';
        }

        // Ventana de páginas alrededor de la actual.
        const pages = [];
        const win = 2;
        let from = Math.max(1, currentPage - win);
        let to   = Math.min(totalPages, currentPage + win);
        if (from > 1)          { pages.push(1); if (from > 2) pages.push('…'); }
        for (let p = from; p <= to; p++) pages.push(p);
        if (to < totalPages)   { if (to < totalPages - 1) pages.push('…'); pages.push(totalPages); }

        let html = '';
        // Prev
        html += '<li class="page-item ' + (currentPage === 1 ? 'disabled' : '') + '">' +
                '<a class="page-link" href="#" data-page="' + (currentPage - 1) + '" aria-label="Anterior">&laquo;</a></li>';
        // Numbers
        pages.forEach(function (p) {
            if (p === '…') {
                html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
            } else {
                html += '<li class="page-item ' + (p === currentPage ? 'active' : '') + '">' +
                        '<a class="page-link" href="#" data-page="' + p + '">' + p + '</a></li>';
            }
        });
        // Next
        html += '<li class="page-item ' + (currentPage === totalPages ? 'disabled' : '') + '">' +
                '<a class="page-link" href="#" data-page="' + (currentPage + 1) + '" aria-label="Siguiente">&raquo;</a></li>';

        ul.innerHTML = html;

        ul.querySelectorAll('a.page-link[data-page]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                const p = parseInt(this.dataset.page, 10);
                if (isNaN(p) || p < 1 || p > totalPages || p === currentPage) return;
                currentPage = p;
                renderPage();
                // Llevar la vista al inicio de la tabla.
                const tbl = document.getElementById('stockTable');
                if (tbl) tbl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
    }

    // Punto de entrada: recalcula filtros, vuelve a la página 1 y pinta.
    function applyFilters() {
        computeFiltered();
        currentPage = 1;
        renderPage();
    }

    // Pintado inicial.
    applyFilters();

    // Category pills (tienen data-cat)
    document.querySelectorAll('.cat-pill[data-cat]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.cat-pill[data-cat]').forEach(function (b) { b.classList.remove('active'); });
            this.classList.add('active');
            activeCat = this.dataset.cat;
            applyFilters();
        });
    });

    // Brand pills (tienen data-brand)
    document.querySelectorAll('.cat-pill[data-brand]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.cat-pill[data-brand]').forEach(function (b) { b.classList.remove('active'); });
            this.classList.add('active');
            activeBrand = this.dataset.brand;
            applyFilters();
        });
    });

    // Search
    const searchInput = document.getElementById('stockSearch');
    const clearBtn    = document.getElementById('clearStockSearch');

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            searchQ = this.value;
            if (clearBtn) clearBtn.style.display = this.value ? '' : 'none';
            applyFilters();
        });
    }
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            searchInput.value = '';
            searchQ = '';
            this.style.display = 'none';
            applyFilters();
        });
    }

    // Sort toggle (by product name)
    const sortToggle = document.getElementById('sortToggle');
    const sortIcon   = document.getElementById('sortIcon');
    if (sortToggle) {
        sortToggle.addEventListener('click', function () {
            sortAsc = !sortAsc;
            sortIcon.className = sortAsc ? 'bi bi-sort-alpha-down' : 'bi bi-sort-alpha-up';

            const tbody = document.getElementById('stockBody');
            if (!tbody) return;
            const rows = Array.from(tbody.querySelectorAll('.stock-row'));
            rows.sort(function (a, b) {
                const na = a.dataset.name || '';
                const nb = b.dataset.name || '';
                return sortAsc ? na.localeCompare(nb) : nb.localeCompare(na);
            });
            rows.forEach(function (row) { tbody.appendChild(row); });

            // Reordenado el DOM, recalcular el conjunto filtrado y volver a paginar.
            applyFilters();
        });
    }


    // ── Ajuste masivo de precios ──────────────────────────────────────
    (function () {
        const modalEl = document.getElementById('bulkPriceModal');
        if (!modalEl) return;
        const alertBox = document.getElementById('bpAlert');
        const percent  = document.getElementById('bpPercent');
        const rounding = document.getElementById('bpRounding');
        const withCost = document.getElementById('bpWithCost');
        const body     = document.getElementById('bpPreviewBody');
        const applyBtn = document.getElementById('bpApply');
        const SYMBOL   = @json(currency_symbol());
        let debounce   = null;

        const money = n => SYMBOL + ' ' + (Number(n) || 0).toFixed(2);
        /// Última vista previa: de ahí sale el ejemplo de la confirmación.
        let lastRows = [];
        let lastCount = 0;
        let lastSkipped = 0;

        /// Mismo toast verde que usa el layout para los mensajes flash.
        function bpToast(text) {
            const el = document.createElement('div');
            el.className = 'app-toast app-toast-success';
            el.setAttribute('role', 'status');
            el.innerHTML = '<i class="bi bi-check-circle-fill"></i><span class="flex-grow-1"></span>'
                + '<button type="button" class="app-toast-close" aria-label="Cerrar">&times;</button>';
            el.querySelector('span').textContent = text;
            document.body.appendChild(el);
            const close = function () {
                el.classList.add('hide');
                setTimeout(function () { el.remove(); }, 320);
            };
            el.querySelector('.app-toast-close').addEventListener('click', close);
            setTimeout(close, 4000);
        }
        const mode  = () => document.querySelector('input[name="bpMode"]:checked').value;

        /// Ids de las filas que pasan los filtros actuales (no solo la página).
        /// Si los filtros no dejan ninguna, son cero: nunca "todos".
        function visibleIds() {
            const rows = filteredRows;
            // El id vive en los inputs de la fila (data-id), no en el <tr>.
            return rows
                .map(r => r.querySelector('.fld-input[data-field="price"]')?.dataset.id)
                .filter(Boolean);
        }

        const type = () => document.querySelector('input[name="bpType"]:checked').value;
        /// 3 -> "3,00" (coma decimal).
        const fmtAmount = n => (Number(n) || 0).toFixed(2).replace('.', ',');

        /// Cambia etiqueta, sufijo/prefijo, máximo y atajos según porcentaje o monto.
        function applyType(resetValue) {
            const isPct = type() === 'percent';
            document.getElementById('bpValueLabel').textContent = isPct ? 'Porcentaje' : 'Monto';
            document.getElementById('bpSuffix').classList.toggle('d-none', !isPct);
            document.getElementById('bpPrefix').classList.toggle('d-none', isPct);
            document.getElementById('bpQuickPercent').classList.toggle('d-none', !isPct);
            document.getElementById('bpQuickAmount').classList.toggle('d-none', isPct);
            percent.max = isPct ? '100' : '1000000';
            if (resetValue) percent.value = isPct ? '5' : '1';
        }

        function payload() {
            return {
                ids: visibleIds(),
                type: type(),
                value: parseFloat(percent.value) || 0,
                mode: mode(),
                with_cost: withCost.checked,
                rounding: rounding.value,
            };
        }

        /// "1 producto" / "8 productos".
        const word = n => 'producto' + (n === 1 ? '' : 's');

        function refreshCount() {
            const n = visibleIds().length;
            document.getElementById('bpCount').textContent = n;
            document.getElementById('bpCountBtn').textContent = n;
            document.getElementById('bpCountWord').textContent = word(n);
            document.getElementById('bpBtnWord').textContent = word(n);
            applyBtn.disabled = n === 0;
        }

        /// Explica en palabras la opción de redondeo elegida.
        function refreshRoundingHint() {
            const hint = document.getElementById('bpRoundingHint');
            if (hint) hint.textContent = rounding.getAttribute('data-hint-' + rounding.value) || '';
        }

        function preview() {
            const data = payload();
            const skipNote = document.getElementById('bpSkipNote');
            skipNote.classList.add('d-none');
            if (!data.ids.length || !(data.value > 0)) {
                lastRows = [];
                lastCount = 0;
                lastSkipped = 0;
                body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Elige un porcentaje o un monto para ver el resultado.</td></tr>';
                document.getElementById('bpMore').textContent = '';
                return;
            }
            postJson('{{ route('inventory.stock.bulk-price.preview') }}', data)
                .then(r => r.json())
                .then(d => {
                    if (!d.ok) {
                        body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">'
                            + 'No se pudo calcular la vista previa.</td></tr>';
                        return;
                    }
                    const up = mode() === 'increase';
                    lastRows = d.rows || [];
                    lastCount = d.count || 0;
                    lastSkipped = d.skipped || 0;
                    body.innerHTML = d.rows.map(function (r) {
                        const cls = up ? 'bp-diff-up' : 'bp-diff-down';
                        if (r.skipped) {
                            return '<tr class="text-muted">'
                                + '<td class="ps-3">' + r.name + (r.sku ? ' <span>· ' + r.sku + '</span>' : '') + '</td>'
                                + '<td class="text-end">' + money(r.price) + '</td>'
                                + '<td></td>'
                                + '<td class="text-end pe-3"><span class="badge text-bg-secondary" title="Quedaría en 0 o menos">Sin cambio</span></td>'
                                + '</tr>';
                        }
                        return '<tr>'
                            + '<td class="ps-3">' + r.name + (r.sku ? ' <span class="text-muted">· ' + r.sku + '</span>' : '') + '</td>'
                            + '<td class="text-end text-muted">' + money(r.price) + '</td>'
                            + '<td class="text-center ' + cls + '"><i class="bi bi-arrow-' + (up ? 'up' : 'down') + '"></i></td>'
                            + '<td class="text-end pe-3 fw-bold ' + cls + '">' + money(r.new_price) + '</td>'
                            + '</tr>';
                    }).join('');
                    const shown = d.rows.filter(r => !r.skipped).length;
                    const rest = d.count - shown;
                    document.getElementById('bpMore').textContent = rest > 0 ? ('y ' + rest + ' producto' + (rest === 1 ? '' : 's') + ' más') : '';
                    if (d.skipped > 0) {
                        skipNote.textContent = d.skipped + ' ' + (d.skipped === 1 ? 'producto no cambiará' : 'productos no cambiarán')
                            + ': su precio quedaría en 0 o menos.';
                        skipNote.classList.remove('d-none');
                    }
                    applyBtn.disabled = d.count === 0 || visibleIds().length === 0;
                })
                .catch(function () {
                    body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">'
                        + 'No se pudo calcular la vista previa. Revisa tu conexión.</td></tr>';
                });
        }

        function schedulePreview() {
            clearTimeout(debounce);
            debounce = setTimeout(preview, 300);
        }

        modalEl.addEventListener('shown.bs.modal', function () {
            refreshCount();
            refreshRoundingHint();
            preview();
        });
        rounding.addEventListener('change', refreshRoundingHint);
        [percent, rounding, withCost].forEach(el => el.addEventListener('input', schedulePreview));
        document.querySelectorAll('input[name="bpMode"]').forEach(el => el.addEventListener('change', preview));
        document.querySelectorAll('input[name="bpType"]').forEach(el => el.addEventListener('change', function () {
            applyType(true);
            preview();
        }));
        document.querySelectorAll('.bp-quick').forEach(function (b) {
            b.addEventListener('click', function () { percent.value = b.dataset.p; preview(); });
        });

        /// Confirmación en una tarjeta dentro del modal: se ve mucho mejor que
        /// el confirm() del navegador y permite mostrar el ejemplo real.
        const confirmBox = document.getElementById('bpConfirm');

        function askConfirm(data) {
            if (!confirmBox) return Promise.resolve(true);

            const up   = data.mode === 'increase';
            const verb = up ? 'aumentar' : 'disminuir';
            const n    = lastCount > 0 ? lastCount : data.ids.length;
            const amt  = data.type === 'amount'
                ? SYMBOL + ' ' + fmtAmount(data.value)
                : String(data.value).replace('.', ',') + '%';

            const icon = document.getElementById('bpConfirmIcon');
            icon.className   = 'bp-confirm-icon ' + (up ? 'up' : 'down');
            icon.innerHTML   = '<i class="bi bi-arrow-' + (up ? 'up' : 'down') + '-right"></i>';

            document.getElementById('bpConfirmTitle').textContent =
                '¿' + verb.charAt(0).toUpperCase() + verb.slice(1) + ' ' + amt + ' a ' + n + ' ' + word(n) + '?';
            document.getElementById('bpConfirmText').textContent = (data.with_cost
                ? 'Se actualizarán el precio de venta y el costo.'
                : 'Se actualizará solo el precio de venta.')
                + (lastSkipped > 0 ? ' (' + lastSkipped + ' no cambian)' : '');

            // Ejemplo con un producto real de la vista previa.
            const ex  = document.getElementById('bpConfirmExample');
            const row = lastRows.find(r => !r.skipped);
            if (row) {
                ex.innerHTML = '<span class="text-muted">' + row.name + '</span><br>'
                    + money(row.price) + ' <i class="bi bi-arrow-right mx-1"></i>'
                    + '<strong class="' + (up ? 'bp-diff-up' : 'bp-diff-down') + '">' + money(row.new_price) + '</strong>';
                ex.classList.remove('d-none');
            } else {
                ex.classList.add('d-none');
            }

            const yes = document.getElementById('bpConfirmYes');
            const no  = document.getElementById('bpConfirmNo');
            yes.className   = 'btn flex-fill ' + (up ? 'btn-success' : 'btn-danger');
            yes.textContent = 'Sí, ' + verb;

            confirmBox.classList.remove('d-none');
            yes.focus();

            return new Promise(function (resolve) {
                function close(answer) {
                    confirmBox.classList.add('d-none');
                    yes.removeEventListener('click', onYes);
                    no.removeEventListener('click', onNo);
                    confirmBox.removeEventListener('click', onBackdrop);
                    document.removeEventListener('keydown', onKey);
                    resolve(answer);
                }
                function onYes() { close(true); }
                function onNo()  { close(false); }
                // Tocar fuera de la tarjeta o Esc = cancelar (sin cerrar el modal).
                function onBackdrop(e) { if (e.target === confirmBox) close(false); }
                function onKey(e) {
                    if (e.key !== 'Escape') return;
                    e.preventDefault();
                    e.stopPropagation();
                    close(false);
                }
                yes.addEventListener('click', onYes);
                no.addEventListener('click', onNo);
                confirmBox.addEventListener('click', onBackdrop);
                document.addEventListener('keydown', onKey, true);
            });
        }
        applyBtn.addEventListener('click', function () {
            const data = payload();
            if (!data.ids.length || !(data.value > 0)) return;
            askConfirm(data).then(function (ok) { if (ok) runApply(data); });
        });

        function runApply(data) {
            alertBox.classList.add('d-none');
            const original = applyBtn.innerHTML;
            applyBtn.disabled = true;
            applyBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Aplicando…';

            postJson('{{ route('inventory.stock.bulk-price') }}', data)
                .then(r => r.json().then(d => ({ ok: r.ok, d })))
                .then(function (res) {
                    if (!res.ok || !res.d.ok) {
                        alertBox.textContent = res.d.message || 'No se pudo aplicar el ajuste.';
                        alertBox.classList.remove('d-none');
                        return;
                    }
                    // Refresca la tabla en el sitio (sin recargar ni perder filtros).
                    Object.entries(res.d.products).forEach(function ([id, vals]) {
                        const pIn = document.querySelector('.fld-input[data-field="price"][data-id="' + id + '"]');
                        const cIn = document.querySelector('.fld-input[data-field="cost"][data-id="' + id + '"]');
                        if (pIn) { pIn.value = Number(vals.price).toFixed(2); flashInput(pIn, 'saved'); }
                        if (cIn && data.with_cost) { cIn.value = Number(vals.cost).toFixed(2); flashInput(cIn, 'saved'); }
                        updateMargin(id, Number(vals.price), Number(cIn ? cIn.value : vals.cost));
                    });
                    recalcStockKpis();
                    bootstrap.Modal.getInstance(modalEl)?.hide();
                    bpToast('Precios actualizados en ' + res.d.updated + ' producto' + (res.d.updated === 1 ? '' : 's') + '.'
                        + (res.d.skipped > 0 ? ' ' + res.d.skipped + ' no cambiaron (quedarían en 0 o menos).' : ''));
                })
                .catch(function () {
                    alertBox.textContent = 'Error de conexión.';
                    alertBox.classList.remove('d-none');
                })
                .finally(function () {
                    applyBtn.disabled = false;
                    applyBtn.innerHTML = original;
                });
        }

        // Al cerrar el modal, la confirmación no debe quedar abierta.
        modalEl.addEventListener('hidden.bs.modal', function () {
            if (confirmBox) confirmBox.classList.add('d-none');
        });
    })();
})();
</script>
@endpush

{{-- ── Ajuste masivo de precios (inflación) ─────────────────────────── --}}
@if($canEditPrices ?? false)
<div class="modal fade" id="bulkPriceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-semibold"><i class="bi bi-tags me-2 text-primary"></i>Ajustar precios</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <div id="bpAlert" class="alert alert-danger d-none py-2 small"></div>

        {{-- A quién se aplica: lo que el usuario está viendo con sus filtros --}}
        <div class="bp-scope d-flex align-items-center gap-2 p-3 rounded mb-3">
          <i class="bi bi-funnel fs-5 text-primary"></i>
          <div class="small">
            Se aplicará a <strong id="bpCount">0</strong> <span id="bpCountWord">productos</span> de la lista actual
            <span class="text-muted">(según los filtros de categoría, marca y búsqueda).</span>
          </div>
        </div>

        <div class="row g-3">
          {{-- Subir / bajar --}}
          <div class="col-12">
            <label class="form-label fw-semibold small">¿Qué quieres hacer?</label>
            <div class="btn-group w-100" role="group">
              <input type="radio" class="btn-check" name="bpMode" id="bpUp" value="increase" checked>
              <label class="btn btn-outline-success" for="bpUp"><i class="bi bi-arrow-up-right me-1"></i>Aumentar</label>
              <input type="radio" class="btn-check" name="bpMode" id="bpDown" value="decrease">
              <label class="btn btn-outline-danger" for="bpDown"><i class="bi bi-arrow-down-right me-1"></i>Disminuir</label>
            </div>
          </div>

          {{-- Porcentaje o monto fijo --}}
          <div class="col-12">
            <label class="form-label fw-semibold small">¿Cómo?</label>
            <div class="btn-group w-100" role="group">
              <input type="radio" class="btn-check" name="bpType" id="bpTypePercent" value="percent" checked>
              <label class="btn btn-outline-primary" for="bpTypePercent"><i class="bi bi-percent me-1"></i>Porcentaje (%)</label>
              <input type="radio" class="btn-check" name="bpType" id="bpTypeAmount" value="amount">
              <label class="btn btn-outline-primary" for="bpTypeAmount"><i class="bi bi-cash-coin me-1"></i>Monto fijo ({{ currency_symbol() }})</label>
            </div>
          </div>

          {{-- Valor + atajos --}}
          <div class="col-md-5">
            <label class="form-label fw-semibold small" for="bpPercent" id="bpValueLabel">Porcentaje</label>
            <div class="input-group">
              <span class="input-group-text bg-light d-none" id="bpPrefix">{{ currency_symbol() }}</span>
              <input type="number" id="bpPercent" class="form-control" min="0.01" max="100" step="0.01" value="5">
              <span class="input-group-text bg-light" id="bpSuffix">%</span>
            </div>
            <div class="d-flex gap-1 mt-2 flex-wrap" id="bpQuickPercent">
              @foreach([3, 5, 10, 15, 20] as $q)
              <button type="button" class="btn btn-sm btn-light border bp-quick" data-p="{{ $q }}">{{ $q }}%</button>
              @endforeach
            </div>
            <div class="d-flex gap-1 mt-2 flex-wrap d-none" id="bpQuickAmount">
              @foreach([1, 2, 3, 5, 10] as $q)
              <button type="button" class="btn btn-sm btn-light border bp-quick" data-p="{{ $q }}">{{ currency_symbol() }} {{ $q }}</button>
              @endforeach
            </div>
          </div>

          {{-- Redondeo --}}
          <div class="col-md-4">
            <label class="form-label fw-semibold small" for="bpRounding">
              Redondear a
              <i class="bi bi-question-circle text-muted"
                 title="Después de subir o bajar el precio, queda con centavos raros (ej. {{ currency_symbol() }} 52,47). El redondeo lo acomoda al valor cerrado más cercano para cobrar sin buscar cambio."></i>
            </label>
            <select id="bpRounding" class="form-select" data-no-search
                    data-hint-none="Los precios quedan tal cual salen del cálculo, con centavos (ej. {{ currency_symbol() }} 52,47)."
                    data-hint-0.50="Los precios terminan en 0,00 o 0,50 (ej. {{ currency_symbol() }} 52,47 → {{ currency_symbol() }} 52,50)."
                    data-hint-1="Precios enteros, sin centavos (ej. {{ currency_symbol() }} 52,47 → {{ currency_symbol() }} 52)."
                    data-hint-5="Precios de 5 en 5 (ej. {{ currency_symbol() }} 52,47 → {{ currency_symbol() }} 50).">
              <option value="none">Sin redondeo</option>
              <option value="0.50">{{ currency_symbol() }} 0,50</option>
              <option value="1">{{ currency_symbol() }} 1</option>
              <option value="5">{{ currency_symbol() }} 5</option>
            </select>
            <div class="form-text" id="bpRoundingHint"></div>
          </div>

          {{-- También el costo --}}
          <div class="col-md-3">
            <label class="form-label fw-semibold small d-block">Aplicar a</label>
            <div class="border rounded p-2">
              <div class="small fw-semibold mb-1"><i class="bi bi-check2 text-success"></i> Precio de venta</div>
              <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" id="bpWithCost">
                <label class="form-check-label small" for="bpWithCost">También el costo</label>
              </div>
            </div>
          </div>
        </div>

        {{-- Vista previa: ver antes de aplicar --}}
        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
          <h6 class="fw-semibold mb-0"><i class="bi bi-eye me-1 text-muted"></i>Vista previa</h6>
          <span class="text-muted small" id="bpMore"></span>
        </div>
        <div class="table-responsive border rounded">
          <table class="table table-sm align-middle mb-0" style="font-size:.85rem;">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Producto</th>
                <th class="text-end">Precio actual</th>
                <th class="text-center" style="width:34px;"></th>
                <th class="text-end pe-3">Precio nuevo</th>
              </tr>
            </thead>
            <tbody id="bpPreviewBody">
              <tr><td colspan="4" class="text-center text-muted py-3">Elige un porcentaje o un monto para ver el resultado.</td></tr>
            </tbody>
          </table>
        </div>
        <div id="bpSkipNote" class="alert alert-warning py-1 small mt-2 mb-0 d-none"></div>
      </div>
      {{-- Confirmación: tarjeta sobre el propio modal, sin apilar diálogos --}}
      <div class="bp-confirm d-none" id="bpConfirm">
        <div class="bp-confirm-card shadow-lg" role="alertdialog" aria-modal="true" aria-labelledby="bpConfirmTitle">
          <div class="bp-confirm-icon up" id="bpConfirmIcon"><i class="bi bi-arrow-up-right"></i></div>
          <h6 class="fw-bold text-center mb-1" id="bpConfirmTitle"></h6>
          <p class="text-muted small text-center mb-2" id="bpConfirmText"></p>
          <div class="bp-confirm-example small text-center mb-3 d-none" id="bpConfirmExample"></div>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-light border flex-fill" id="bpConfirmNo">Cancelar</button>
            <button type="button" class="btn btn-success flex-fill" id="bpConfirmYes">Sí, aplicar</button>
          </div>
        </div>
      </div>

      <div class="modal-footer border-top">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-primary px-4" id="bpApply">
          <i class="bi bi-check-lg me-1"></i>Aplicar a <span id="bpCountBtn">0</span> <span id="bpBtnWord">productos</span>
        </button>
      </div>
    </div>
  </div>
</div>
@endif

@endsection