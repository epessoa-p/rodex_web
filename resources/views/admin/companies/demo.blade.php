@extends('layouts.app')

@section('title', 'Datos de prueba · ' . $company->name)

@section('page')
@php
    $todayStr   = today()->format('Y-m-d');
    $defFrom    = today()->subDays(90)->format('Y-m-d');
    $hasStaff   = !empty($staff);
    $marketLoaded = $marketReady && is_array($market) && ($market['competitors'] ?? 0) > 0;
    $moduleIcons = ['sales' => 'bi-cart3', 'workshop' => 'bi-tools', 'appointments' => 'bi-calendar-check', 'purchases' => 'bi-bag'];
    $moduleTexts = [
        'sales'     => ['count' => 'ventas',   'extra' => 'a crédito',        'extraKey' => 'credit',  'help' => 'Varía según el día: más los sábados, pocos los domingos.'],
        'workshop'  => ['count' => 'órdenes',  'extra' => 'abiertas',         'extraKey' => 'open',    'help' => 'Varía según el día: más los sábados, pocos los domingos.'],
        'appointments' => ['count' => 'citas', 'extra' => 'próximas (agendadas)', 'extraKey' => 'upcoming', 'help' => 'Si el período llega a hoy, también agenda las próximas 2 semanas. Casi no hay citas los domingos.'],
        'purchases' => ['count' => 'compras',  'extra' => 'con pago pendiente', 'extraKey' => 'pending', 'help' => 'Varía según el día. No hay compras los domingos.'],
    ];
@endphp

<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-flask me-2 text-primary"></i>Datos de prueba</h1>
        <div class="text-muted small"><i class="bi bi-building me-1"></i>{{ $company->name }}</div>
    </div>
    <a href="{{ route('companies.show', $company) }}" class="btn btn-light border"><i class="bi bi-arrow-left"></i> Volver a la empresa</a>
</div>

@if($errors->any() && !$errors->has('from') && !$errors->has('to') && !$errors->has('per_day') && !$errors->has('frequency') && !$errors->has('products'))
    <div class="alert alert-danger">
        <ul class="mb-0 small">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

{{-- Aviso informativo --}}
<div class="alert alert-info border-0 shadow-sm d-flex gap-2 mb-3">
    <i class="bi bi-info-circle fs-5"></i>
    <div class="small">
        Los datos de prueba solo crean historial (ventas, órdenes de trabajo, citas, compras, cuotas y pagos) marcado como <strong>[DEMO]</strong> y con códigos <code>VEN-D…</code>, <code>OT-D…</code>, <code>COM-D…</code>. No mueven stock, caja ni tesorería, y se pueden borrar cuando quieras.
        <div class="mt-1">
            <i class="bi bi-people me-1"></i>Responsables al azar:
            @if($hasStaff)
                <strong>{{ implode(', ', $staff) }}</strong>
            @else
                <span class="text-muted">ninguno</span>
            @endif
        </div>
    </div>
</div>

@unless($hasStaff)
    <div class="alert alert-warning border-0 shadow-sm small">
        <i class="bi bi-exclamation-triangle me-1"></i>La empresa no tiene personal con cargo y usuario. Créalo en Administración → Personal antes de cargar Ventas, Taller, Citas o Compras.
    </div>
@endunless

{{-- Cargar todo --}}
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <form action="{{ route('companies.demo.load', [$company, 'all']) }}" method="POST" class="flex-grow-1" data-demo-load>
                @csrf
                <div class="fw-semibold mb-2"><i class="bi bi-lightning-charge me-1 text-warning"></i>Cargar todo</div>
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="allFrom">Desde</label>
                        <input type="date" id="allFrom" name="from" data-demo-from class="form-control form-control-sm @error('from') is-invalid @enderror" value="{{ old('from', $defFrom) }}" max="{{ $todayStr }}" required>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="allTo">Hasta</label>
                        <input type="date" id="allTo" name="to" data-demo-to class="form-control form-control-sm @error('to') is-invalid @enderror" value="{{ old('to', $todayStr) }}" max="{{ $todayStr }}" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <span class="text-muted small me-1">Atajos:</span>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="1">1 mes</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="3">3 meses</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="6">6 meses</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="12">1 año</button>
                        </div>
                    </div>
                </div>
                <div class="text-muted small mt-2 mb-2">Usa la cantidad sugerida de cada módulo (Ventas 8, Taller 2, Citas 3, Compras 1 por día). Los módulos que ya tienen datos se omiten.</div>
                <button type="submit" class="btn btn-primary btn-sm" data-demo-submit data-label="Cargar todo"><i class="bi bi-magic me-1"></i>Cargar todo</button>
            </form>

            <form action="{{ route('companies.demo.clear', [$company, 'all']) }}" method="POST"
                  onsubmit="return confirm(@js('¿Borrar todos los datos de prueba de esta empresa (incluye Mercado)?'))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Borrar todo</button>
            </form>
        </div>
        @if($errors->has('from') || $errors->has('to'))
            <div class="text-danger small mt-2">{{ $errors->first('from') ?: $errors->first('to') }}</div>
        @endif
    </div>
</div>

<div class="row g-3">
    {{-- ── Mercado ── --}}
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-semibold"><i class="bi bi-graph-up-arrow me-2"></i>Mercado</h6>
                @if(!$marketReady)
                    <span class="badge bg-secondary-subtle text-secondary-emphasis border">No disponible</span>
                @elseif($marketLoaded)
                    <span class="badge bg-success">Cargado</span>
                @else
                    <span class="badge bg-secondary">Sin datos</span>
                @endif
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">Carga tiendas de la competencia, precios, cotizaciones y un tablero de ejemplo usando los productos de esta empresa. No cambia precios ni stock. Todo queda marcado como [DEMO] y se puede borrar.</p>

                @if(!$marketReady)
                    <div class="text-muted small">Faltan las tablas de este módulo.</div>
                @elseif($marketLoaded)
                    @if(!empty($market['from']) && !empty($market['to']))
                        <div class="small mb-1"><i class="bi bi-calendar-range me-1"></i>Período: del {{ \Carbon\Carbon::parse($market['from'])->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($market['to'])->format('d/m/Y') }}</div>
                    @endif
                    <div class="text-muted small mb-2">{{ $market['competitors'] }} tiendas · {{ $market['prices'] }} precios · {{ $market['quotes'] }} cotizaciones · {{ $market['cells'] }} celdas del tablero</div>
                    <div class="text-muted small mb-3">Para cargar otro período, borra primero los datos de prueba.</div>
                    <form action="{{ route('companies.demo.market.clear', $company) }}" method="POST"
                          onsubmit="return confirm(@js('¿Borrar los datos de prueba de Mercado de esta empresa? Lo registrado a mano no se toca.'))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Borrar datos de prueba</button>
                    </form>
                @else
                    @php $mProducts = (int) ($market['products'] ?? 0); $mMax = max(1, min((int) $maxProducts, $mProducts)); @endphp
                    <form action="{{ route('companies.demo.market.load', $company) }}" method="POST" data-demo-load>
                        @csrf
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small mb-1" for="mkFrom">Desde</label>
                                <input type="date" id="mkFrom" name="from" data-demo-from class="form-control form-control-sm @error('from') is-invalid @enderror" value="{{ old('from', $defFrom) }}" max="{{ $todayStr }}" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1" for="mkTo">Hasta</label>
                                <input type="date" id="mkTo" name="to" data-demo-to class="form-control form-control-sm @error('to') is-invalid @enderror" value="{{ old('to', $todayStr) }}" max="{{ $todayStr }}" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1" for="mkFreq">Frecuencia</label>
                                <select id="mkFreq" name="frequency" data-no-search class="form-select form-select-sm @error('frequency') is-invalid @enderror">
                                    @foreach($frequencies as $fKey => $freq)
                                        <option value="{{ $fKey }}" @selected(old('frequency', 'twice_week') === $fKey)>{{ $freq[0] }}</option>
                                    @endforeach
                                </select>
                                @error('frequency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1" for="mkProducts">Productos</label>
                                <input type="number" id="mkProducts" name="products" min="1" max="{{ $mMax }}" class="form-control form-control-sm @error('products') is-invalid @enderror" value="{{ old('products', $defaultProducts) }}" required>
                                @error('products')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        @if($errors->has('from') || $errors->has('to'))
                            <div class="text-danger small mb-2">{{ $errors->first('from') ?: $errors->first('to') }}</div>
                        @endif
                        <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                            <span class="text-muted small me-1">Atajos:</span>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="1">1 mes</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="3">3 meses</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="6">6 meses</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="12">1 año</button>
                        </div>
                        <div class="text-muted small mb-3">
                            Esta empresa tiene {{ $mProducts }} productos activos con precio.
                            Se registran precios como si alguien hubiera visitado las tiendas en cada fecha (con su día y hora).
                            Para que aparezcan alertas, "Hasta" debe estar dentro de los últimos 90 días.
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" data-demo-submit data-label="Cargar datos de prueba" @disabled($mProducts === 0)><i class="bi bi-magic me-1"></i>Cargar datos de prueba</button>
                        @if($mProducts === 0)
                            <div class="text-muted small mt-2">Esta empresa no tiene productos activos con precio.</div>
                        @endif
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- ── Ventas / Taller / Compras ── --}}
    @foreach($modules as $key => $m)
        @php
            $s      = $m['status'] ?? null;
            $loaded = is_array($s) && ($s['count'] ?? 0) > 0;
            $t      = $moduleTexts[$key] ?? ['count' => 'registros', 'extra' => '', 'extraKey' => null, 'help' => ''];
        @endphp
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-semibold"><i class="bi {{ $moduleIcons[$key] ?? 'bi-box' }} me-2"></i>{{ $m['title'] }}</h6>
                    @if(!$m['ready'])
                        <span class="badge bg-secondary-subtle text-secondary-emphasis border">No disponible</span>
                    @elseif($loaded)
                        <span class="badge bg-success">Cargado</span>
                    @else
                        <span class="badge bg-secondary">Sin datos</span>
                    @endif
                </div>
                <div class="card-body">
                    @if(!$m['ready'])
                        <div class="text-muted small">Faltan las tablas de este módulo.</div>
                    @elseif($loaded)
                        @if(!empty($s['from']) && !empty($s['to']))
                            <div class="small mb-2"><i class="bi bi-calendar-range me-1"></i>Período: del {{ \Carbon\Carbon::parse($s['from'])->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($s['to'])->format('d/m/Y') }}</div>
                        @endif
                        <div class="d-flex align-items-baseline gap-2 flex-wrap mb-1">
                            <span class="fs-4 fw-bold">{{ number_format($s['count'], 0, ',', '.') }}</span>
                            <span class="text-muted">{{ $t['count'] }}</span>
                            @isset($s['total'])<span class="ms-auto fw-semibold">{{ money($s['total']) }}</span>@endisset
                        </div>
                        @if($t['extraKey'] !== null)
                            <div class="text-muted small mb-3">{{ number_format($s[$t['extraKey']] ?? 0, 0, ',', '.') }} {{ $t['extra'] }}</div>
                        @endif
                        <form action="{{ route('companies.demo.clear', [$company, $key]) }}" method="POST"
                              onsubmit="return confirm(@js('¿Borrar los datos de prueba de ' . $m['title'] . ' de esta empresa? Lo registrado a mano no se toca.'))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Borrar</button>
                        </form>
                    @else
                        <form action="{{ route('companies.demo.load', [$company, $key]) }}" method="POST" data-demo-load>
                            @csrf
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small mb-1" for="{{ $key }}From">Desde</label>
                                    <input type="date" id="{{ $key }}From" name="from" data-demo-from class="form-control form-control-sm @error('from') is-invalid @enderror" value="{{ old('from', $defFrom) }}" max="{{ $todayStr }}" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1" for="{{ $key }}To">Hasta</label>
                                    <input type="date" id="{{ $key }}To" name="to" data-demo-to class="form-control form-control-sm @error('to') is-invalid @enderror" value="{{ old('to', $todayStr) }}" max="{{ $todayStr }}" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1" for="{{ $key }}PerDay">Aprox. por día</label>
                                    <input type="number" id="{{ $key }}PerDay" name="per_day" step="0.1" min="0.1" max="50" class="form-control form-control-sm @error('per_day') is-invalid @enderror" value="{{ old('per_day', $m['default']) }}" required>
                                    @error('per_day')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            @if($errors->has('from') || $errors->has('to'))
                                <div class="text-danger small mb-2">{{ $errors->first('from') ?: $errors->first('to') }}</div>
                            @endif
                            <div class="text-muted small mb-2">{{ $t['help'] }}</div>
                            <div class="d-flex flex-wrap align-items-center gap-1 mb-3">
                                <span class="text-muted small me-1">Atajos:</span>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="1">1 mes</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="3">3 meses</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="6">6 meses</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-demo-months="12">1 año</button>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" data-demo-submit data-label="Cargar" @disabled(!$hasStaff)><i class="bi bi-magic me-1"></i>Cargar</button>
                            @unless($hasStaff)
                                <div class="text-muted small mt-2">Se necesita personal con cargo y usuario.</div>
                            @endunless
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>

@push('scripts')
<script>
(function () {
    var MAX_DAYS = {{ (int) $maxDays }};
    function fmt(d) {
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    document.querySelectorAll('[data-demo-months]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var form = btn.closest('form');
            var from = form.querySelector('[data-demo-from]');
            var to = form.querySelector('[data-demo-to]');
            if (!from || !to) { return; }
            var end = to.value ? new Date(to.value + 'T00:00:00') : new Date();
            var start = new Date(end.getTime());
            start.setMonth(start.getMonth() - parseInt(btn.getAttribute('data-demo-months'), 10));
            var min = new Date(end.getTime());
            min.setDate(min.getDate() - MAX_DAYS);
            if (start < min) { start = min; }
            from.value = fmt(start);
        });
    });
    document.querySelectorAll('form[data-demo-load]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            var b = form.querySelector('[data-demo-submit]');
            if (!b) { return; }
            if (b.disabled) { e.preventDefault(); return; }
            // Se deshabilita tras el envío para que el botón no se pierda del formulario.
            setTimeout(function () {
                b.disabled = true;
                b.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Generando… (puede tardar unos segundos)';
            }, 0);
        });
    });
})();
</script>
@endpush
@endsection
