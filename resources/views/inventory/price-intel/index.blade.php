@extends('layouts.app')
@section('title', 'Análisis de precios')
@section('page')
@php
    $co   = auth()->user()->getCurrentCompany();
    $sym  = currency_symbol($co);
    $flags = \App\Services\Pricing\PriceIntelService::FLAGS;
    $pct  = fn ($v) => $v === null ? '—' : (($v > 0 ? '+' : '') . number_format($v, 1, ',', '.') . ' %');
    $tabs = [
        'alerts'       => ['Alertas', 'bi-bell'],
        'products'     => ['Competencia', 'bi-shop'],
        'suppliers'    => ['Proveedores', 'bi-truck'],
        'observations' => ['Precios registrados', 'bi-tags'],
        'competitors'  => ['Competidores', 'bi-people'],
    ];
@endphp
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-graph-up-arrow me-2 text-dark"></i>Análisis de precios</h1>
            <p class="text-muted mb-0 small">Tu precio frente a la competencia y lo que cobran tus proveedores (compras y cotizaciones).</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($canApply)
            <form method="POST" action="{{ route('price-intel.settings') }}" class="d-flex align-items-center gap-1" title="El precio sugerido nunca deja menos que este margen sobre el costo">
                @csrf
                <label class="small text-muted mb-0" for="min_margin_pct">Margen mínimo</label>
                <div class="input-group input-group-sm" style="width:110px;">
                    <input type="number" step="0.5" min="0" max="500" name="min_margin_pct" id="min_margin_pct" class="form-control text-end" value="{{ rtrim(rtrim(number_format($minMargin, 2, '.', ''), '0'), '.') }}">
                    <span class="input-group-text">%</span>
                </div>
                <button class="btn btn-sm btn-light border">Guardar</button>
            </form>
            @endif
            @if($canCapture)
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#obsModal">
                <i class="bi bi-plus-lg me-1"></i>Registrar precio
            </button>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success border-0 shadow-sm"><i class="bi bi-check-circle me-2"></i>{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- KPIs --}}
    <div class="row g-2 mb-3">
        @foreach([
            ['Con datos de competencia', $kpis['with_competition'], 'text-dark', 'bi-shop'],
            ['Estás caro', $kpis['expensive'], 'text-danger', 'bi-arrow-up-circle'],
            ['Podrías subir', $kpis['cheap'], 'text-info', 'bi-arrow-down-circle'],
            ['Margen apretado', $kpis['margin'], 'text-warning', 'bi-exclamation-triangle'],
        ] as [$label, $val, $cls, $icon])
        <div class="col-6 col-lg">
            <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
                <div class="small {{ $cls }}" style="font-size:.7rem;"><i class="bi {{ $icon }} me-1"></i>{{ mb_strtoupper($label) }}</div>
                <div class="fw-bold fs-5">{{ $val }}</div>
            </div></div>
        </div>
        @endforeach
        <div class="col-12 col-lg">
            <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
                <div class="small text-success" style="font-size:.7rem;"><i class="bi bi-truck me-1"></i>AHORRO POSIBLE POR UNIDAD</div>
                <div class="fw-bold fs-5">{{ money($kpis['savings'], $co) }}</div>
            </div></div>
        </div>
    </div>

    {{-- Pestañas + búsqueda --}}
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <ul class="nav nav-pills small">
            @foreach($tabs as $key => [$label, $icon])
            <li class="nav-item">
                <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('price-intel.index', ['tab' => $key]) }}">
                    <i class="bi {{ $icon }} me-1"></i>{{ $label }}
                    @if($key === 'alerts' && $tab !== 'alerts' && ($kpis['expensive'] + $kpis['margin']) > 0)
                        <span class="badge bg-danger ms-1">{{ $kpis['expensive'] + $kpis['margin'] }}</span>
                    @endif
                </a>
            </li>
            @endforeach
        </ul>
        @if($tab !== 'competitors')
        <form method="GET" class="d-flex gap-1" style="max-width:300px;width:100%;">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="Buscar producto…">
            <button class="btn btn-sm btn-light border"><i class="bi bi-search"></i></button>
        </form>
        @endif
    </div>

    @if(in_array($tab, ['alerts', 'products', 'suppliers'], true))
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0" style="font-size:.84rem;">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Producto</th>
                        <th class="text-end">Tu precio</th>
                        <th class="text-end">Costo</th>
                        @if($tab === 'suppliers')
                            <th>Último proveedor</th>
                            <th>Más barato</th>
                            <th class="text-end">Ahorro</th>
                        @else
                            <th class="text-center">Competencia<br><span class="fw-normal text-muted" style="font-size:.7rem;">mín · prom · máx</span></th>
                            <th class="text-end">Tu posición</th>
                            <th class="text-end">Sugerido</th>
                        @endif
                        <th class="pe-3"></th>
                    </tr>
                </thead>
                <tbody>
                @forelse($list as $r)
                    <tr>
                        <td class="ps-3">
                            <a href="{{ route('products.show', $r['id']) }}" class="fw-semibold text-dark text-decoration-none">{{ $r['name'] }}</a>
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                @foreach($r['flags'] as $f)
                                    <span class="badge bg-{{ $flags[$f]['color'] }}-subtle text-{{ $flags[$f]['color'] }}-emphasis border border-{{ $flags[$f]['color'] }}-subtle"><i class="bi bi-{{ $flags[$f]['icon'] }} me-1"></i>{{ $flags[$f]['label'] }}</span>
                                @endforeach
                            </div>
                            @if($r['note'] && $tab !== 'suppliers')<div class="small text-muted mt-1"><i class="bi bi-lightbulb me-1 text-warning"></i>{{ $r['note'] }}</div>@endif
                        </td>
                        <td class="text-end fw-semibold text-nowrap">{{ money($r['price'], $co) }}</td>
                        <td class="text-end text-nowrap">
                            {{ money($r['cost'], $co) }}
                            @if($r['margin_pct'] !== null)<div class="small {{ $r['margin_pct'] < $r['min_margin'] ? 'text-danger' : 'text-muted' }}">margen {{ $pct($r['margin_pct']) }}</div>@endif
                        </td>
                        @if($tab === 'suppliers')
                            <td class="small">
                                @if($r['last_supplier']){{ $r['last_supplier']['name'] }}<br><span class="text-muted">{{ money($r['last_supplier']['cost'], $co) }} · {{ \Illuminate\Support\Carbon::parse($r['last_supplier']['date'])->format('d/m/Y') }}</span>@else — @endif
                            </td>
                            <td class="small">
                                @if($r['cheapest'])
                                    {{ $r['cheapest']['name'] }}
                                    <span class="badge bg-light text-muted border">{{ $r['cheapest']['origin'] === 'quote' ? 'cotización' : 'compra' }}</span><br>
                                    <span class="text-muted">{{ money($r['cheapest']['cost'], $co) }} · {{ \Illuminate\Support\Carbon::parse($r['cheapest']['date'])->format('d/m/Y') }}</span>
                                @endif
                            </td>
                            <td class="text-end {{ $r['savings'] > 0 ? 'text-success fw-semibold' : 'text-muted' }}">{{ $r['savings'] > 0 ? money($r['savings'], $co) : '—' }}</td>
                        @else
                            <td class="text-center text-nowrap small">
                                @if($r['competition'])
                                    {{ money($r['competition']['min'], $co) }} · <strong>{{ money($r['competition']['avg'], $co) }}</strong> · {{ money($r['competition']['max'], $co) }}
                                    <div class="text-muted" style="font-size:.7rem;">{{ $r['competition']['count'] }} tienda{{ $r['competition']['count'] === 1 ? '' : 's' }}</div>
                                @else — @endif
                            </td>
                            <td class="text-end fw-semibold {{ ($r['position_pct'] ?? 0) > 10 ? 'text-danger' : (($r['position_pct'] ?? 0) < -10 ? 'text-info' : 'text-muted') }}">{{ $pct($r['position_pct']) }}</td>
                            <td class="text-end text-nowrap">
                                @if($r['suggested'] !== null)
                                    <strong>{{ money($r['suggested'], $co) }}</strong>
                                    <div class="small text-muted">margen {{ $pct($r['suggested_margin_pct']) }}</div>
                                @else <span class="text-muted">—</span> @endif
                            </td>
                        @endif
                        <td class="pe-3 text-end text-nowrap">
                            @if($canApply && $r['suggested'] !== null && $tab !== 'suppliers')
                            <button type="button" class="btn btn-sm btn-outline-primary" data-apply
                                    data-url="{{ route('price-intel.apply', $r['id']) }}" data-name="{{ $r['name'] }}"
                                    data-price="{{ $r['price'] }}" data-cost="{{ $r['cost'] }}" data-suggested="{{ $r['suggested'] }}">
                                Aplicar
                            </button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-5">
                        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                        @if($tab === 'alerts') Sin alertas: tus precios están en línea con lo registrado.
                        @elseif($tab === 'products') Aún no hay precios de la competencia. Regístralos desde la app (Inventario → Precios de mercado) o con «Registrar precio».
                        @else Aún no hay compras con proveedor ni cotizaciones. @endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @if($tab === 'observations')
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0" style="font-size:.84rem;">
                <thead class="table-light"><tr>
                    <th class="ps-3">Fecha</th><th>Producto</th><th>Dónde</th><th class="text-end">Precio</th><th class="text-end">Tu precio</th><th>Foto</th><th>Registró</th><th class="pe-3"></th>
                </tr></thead>
                <tbody>
                @forelse($observations as $o)
                    <tr>
                        <td class="ps-3 text-nowrap">{{ $o->observed_at->format('d/m/Y') }}</td>
                        <td><a href="{{ route('products.show', $o->product_id) }}" class="text-dark">{{ $o->product?->name }}</a></td>
                        <td>
                            {{ $o->source_name }}
                            <span class="badge bg-light text-muted border">{{ $o->source_type === 'competitor' ? 'competencia' : 'cotización' }}</span>
                            @if($o->notes)<div class="small text-muted">{{ $o->notes }}</div>@endif
                        </td>
                        <td class="text-end fw-semibold">{{ money($o->price, $co) }}</td>
                        <td class="text-end text-muted">{{ money($o->product?->price ?? 0, $co) }}</td>
                        <td>@if($o->photo_url)<img src="{{ $o->photo_url }}" alt="" class="rounded border" style="width:36px;height:36px;object-fit:cover;" data-photos="{{ json_encode([$o->photo_url]) }}" data-photo-title="{{ $o->product?->name }} · {{ $o->source_name }}">@endif</td>
                        <td class="small text-muted">{{ $o->user?->name }}</td>
                        <td class="pe-3 text-end">
                            @if($canCapture)
                            <form method="POST" action="{{ route('price-intel.observations.destroy', $o) }}" onsubmit="return confirm('¿Eliminar este registro?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-light border text-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-5">Aún no hay precios registrados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $observations->links() }}</div>
    @endif

    @if($tab === 'competitors')
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <ul class="list-group list-group-flush">
                @forelse($competitors as $c)
                    <li class="list-group-item">
                        <form method="POST" action="{{ route('price-intel.competitors.update', $c) }}" class="row g-2 align-items-center">
                            @csrf @method('PUT')
                            <div class="col-md-4"><input name="name" value="{{ $c->name }}" class="form-control form-control-sm" required {{ $canCapture ? '' : 'disabled' }}></div>
                            <div class="col-md-4"><input name="location" value="{{ $c->location }}" class="form-control form-control-sm" placeholder="Zona / dirección" {{ $canCapture ? '' : 'disabled' }}></div>
                            <div class="col-md-2 small text-muted">{{ $c->observations_count }} precio{{ $c->observations_count === 1 ? '' : 's' }}</div>
                            <div class="col-md-2 d-flex gap-2 align-items-center justify-content-end">
                                <div class="form-check form-switch mb-0" title="Activo">
                                    <input type="hidden" name="active" value="0">
                                    <input class="form-check-input" type="checkbox" name="active" value="1" {{ $c->active ? 'checked' : '' }} {{ $canCapture ? '' : 'disabled' }}>
                                </div>
                                @if($canCapture)<button class="btn btn-sm btn-light border" title="Guardar"><i class="bi bi-check2"></i></button>@endif
                            </div>
                        </form>
                    </li>
                @empty
                    <li class="list-group-item text-center text-muted py-4">Aún no registraste competidores.</li>
                @endforelse
                </ul>
            </div>
        </div>
        @if($canCapture)
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <h6 class="fw-semibold">Nuevo competidor</h6>
                <form method="POST" action="{{ route('price-intel.competitors.store') }}">
                    @csrf
                    <input name="name" class="form-control mb-2" placeholder="Nombre de la tienda *" required maxlength="150">
                    <input name="location" class="form-control mb-2" placeholder="Zona o dirección (opcional)" maxlength="255">
                    <button class="btn btn-primary w-100"><i class="bi bi-plus-lg me-1"></i>Agregar</button>
                </form>
            </div></div>
        </div>
        @endif
    </div>
    @endif
</div>

@include('partials.photo-viewer')

{{-- Aplicar precio --}}
@if($canApply)
<div class="modal fade" id="applyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 shadow" id="applyForm">
            @csrf
            <div class="modal-header border-0 pb-0"><h6 class="modal-title fw-bold" id="applyTitle"></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold" for="applyPrice">Nuevo precio de venta</label>
                <div class="input-group mb-2"><span class="input-group-text">{{ $sym }}</span>
                    <input type="number" step="0.01" min="0.01" name="price" id="applyPrice" class="form-control text-end" required></div>
                <div class="small" id="applyPreview"></div>
                <div class="small text-muted mt-2">Queda en el historial de precios como «Análisis de precios».</div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Aplicar precio</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Registrar precio (web) --}}
@if($canCapture)
<div class="modal fade" id="obsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('price-intel.observations.store') }}" enctype="multipart/form-data" class="modal-content border-0 shadow">
            @csrf
            <div class="modal-header border-0 pb-0"><h6 class="modal-title fw-bold"><i class="bi bi-tags me-1"></i>Registrar precio</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Producto *</label>
                <select name="product_id" class="form-select mb-2" required>
                    <option value="">Elige el producto…</option>
                    @foreach(\App\Models\Product::where('active', true)->orderBy('name')->get(['id', 'name']) as $p)
                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                    @endforeach
                </select>
                <div class="btn-group w-100 mb-2" role="group">
                    <input type="radio" class="btn-check" name="source_type" id="stComp" value="competitor" checked>
                    <label class="btn btn-outline-primary btn-sm" for="stComp">Competencia</label>
                    <input type="radio" class="btn-check" name="source_type" id="stQuote" value="supplier_quote">
                    <label class="btn btn-outline-primary btn-sm" for="stQuote">Cotización de proveedor</label>
                </div>
                <select name="competitor_id" id="obsCompetitor" class="form-select mb-2" data-no-search>
                    <option value="">Tienda de la competencia…</option>
                    @foreach($competitors->where('active', true) as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
                <select name="supplier_id" id="obsSupplier" class="form-select mb-2 d-none" data-no-search>
                    <option value="">Proveedor…</option>
                    @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
                @if(\App\Models\Pricing\MarketCell::ready())
                <select name="brand_id" class="form-select mb-2" title="La marca que ofrece la tienda">
                    <option value="">Marca: la del producto</option>
                    @foreach(\App\Models\Inventory\ProductBrand::where('active', true)->orderBy('name')->get(['id', 'name']) as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                </select>
                @endif
                <div class="row g-2 mb-2">
                    <div class="col-6"><div class="input-group"><span class="input-group-text">{{ $sym }}</span>
                        <input type="number" step="0.01" min="0.01" name="price" class="form-control text-end" placeholder="Precio *" required></div></div>
                    <div class="col-6"><input type="date" name="observed_at" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                </div>
                <input type="text" name="notes" class="form-control mb-2" maxlength="500" placeholder="Nota (opcional)">
                <input type="file" name="photo" accept="image/*" class="form-control form-control-sm">
                @if($competitors->isEmpty())<div class="form-text">Primero agrega la tienda en la pestaña <strong>Competidores</strong>.</div>@endif
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Guardar</button>
            </div>
        </form>
    </div>
</div>
@endif

@push('scripts')
<script>
(function () {
    'use strict';
    const fmt = n => (window.money ? window.money(n, 2) : Number(n).toFixed(2));

    // Aplicar: modal con el sugerido y la vista previa del margen.
    const modal = document.getElementById('applyModal');
    if (modal) {
        const form = document.getElementById('applyForm'), input = document.getElementById('applyPrice'),
              prev = document.getElementById('applyPreview');
        let cost = 0, old = 0;
        const preview = () => {
            const v = parseFloat(input.value) || 0;
            const m = cost > 0 ? (v - cost) / cost * 100 : null;
            prev.innerHTML = 'Antes ' + fmt(old) + ' → <strong>' + fmt(v) + '</strong>' +
                (m === null ? '' : ' · margen <strong class="' + (m < {{ $minMargin }} ? 'text-danger' : 'text-success') + '">' + m.toFixed(1).replace('.', ',') + ' %</strong>');
        };
        document.querySelectorAll('[data-apply]').forEach(b => b.addEventListener('click', function () {
            form.action = this.dataset.url;
            document.getElementById('applyTitle').textContent = this.dataset.name;
            cost = parseFloat(this.dataset.cost) || 0; old = parseFloat(this.dataset.price) || 0;
            input.value = this.dataset.suggested;
            preview();
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }));
        input.addEventListener('input', preview);
    }

    // Registrar: competencia o proveedor.
    const comp = document.getElementById('obsCompetitor'), sup = document.getElementById('obsSupplier');
    document.querySelectorAll('[name="source_type"]').forEach(r => r.addEventListener('change', function () {
        const isComp = this.value === 'competitor';
        comp.classList.toggle('d-none', !isComp); sup.classList.toggle('d-none', isComp);
        comp.required = isComp; sup.required = !isComp;
    }));
    if (comp) comp.required = true;
})();
</script>
@endpush
@endsection
