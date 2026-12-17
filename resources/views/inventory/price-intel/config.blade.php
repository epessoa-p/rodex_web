@extends('layouts.app')
@section('title', 'Configuración de Mercado')
@section('page')
@php
    $fmtDate = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : null;
    $num     = fn ($n) => number_format((int) $n, 0, ',', '.');
    $selected = (string) old('price_retention_months', $retention === null ? '' : (string) $retention);
    $marginVal = old('min_margin_pct', rtrim(rtrim(number_format($minMargin, 2, '.', ''), '0'), '.'));
    $savedKey = $retention === null ? '' : (string) $retention;
    $curTotal = (int) ($current['total'] ?? 0);
    $curCut   = $fmtDate($current['cutoff'] ?? null);
    $canPurge = $retention !== null && $curTotal > 0;
@endphp
<style>
    .ret-card { cursor: pointer; transition: border-color .15s, background-color .15s, box-shadow .15s; }
    .ret-card:hover { border-color: #adb5bd !important; }
    .ret-radio:checked + .ret-card { border-color: #212529 !important; background: #f8f9fa; box-shadow: 0 0 0 2px rgba(33,37,41,.15); }
    .ret-radio:focus-visible + .ret-card { outline: 2px solid #0d6efd; outline-offset: 2px; }
    .ret-radio:checked + .ret-card .ret-check { visibility: visible; }
    .ret-check { visibility: hidden; }
</style>
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-gear me-2 text-dark"></i>Configuración de Mercado</h1>
            <p class="text-muted mb-0 small">Define tu margen mínimo y cuánto tiempo guardar los precios registrados.</p>
        </div>
        <a href="{{ route('price-intel.index') }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i>Volver a Mercado</a>
    </div>

    @if(session('success'))
    <div class="alert alert-success border-0 shadow-sm"><i class="bi bi-check-circle me-2"></i>{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm"><i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}</div>
    @endif

    <form method="POST" action="{{ route('price-intel.config.update') }}" id="configForm">
        @csrf
        @method('PUT')

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h2 class="fs-6 fw-bold mb-3"><i class="bi bi-percent me-2"></i>Precio sugerido</h2>
                <label for="min_margin_pct" class="form-label small mb-1">Margen mínimo</label>
                <div class="input-group" style="max-width:200px;">
                    <input type="number" step="0.5" min="0" max="500" name="min_margin_pct" id="min_margin_pct"
                           class="form-control text-end @error('min_margin_pct') is-invalid @enderror"
                           value="{{ $marginVal }}" required aria-describedby="marginHelp">
                    <span class="input-group-text">%</span>
                </div>
                @error('min_margin_pct')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                <div id="marginHelp" class="form-text">El precio sugerido nunca deja menos que este margen sobre el costo.</div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h2 class="fs-6 fw-bold mb-1"><i class="bi bi-calendar-x me-2"></i>Limpieza de registros antiguos</h2>
                <p class="text-muted small mb-3">Se borran solos, una vez al día, los precios de la competencia y las cotizaciones de proveedores con fecha anterior al límite, junto con sus fotos. Los comentarios, tareas y etiquetas del Tablero no se tocan.</p>

                <fieldset>
                    <legend class="form-label small mb-2">¿Cuánto tiempo quieres guardar los registros?</legend>
                    <div class="row g-2" role="radiogroup">
                        @foreach($options as $key => $label)
                        @php
                            $key = (string) $key;
                            $pv  = $previews[$key] ?? ['total' => 0];
                            $sub = $key === '' ? 'Se guarda todo' : ((int) $pv['total'] === 0 ? 'Nada que borrar' : 'Borraría ' . $num($pv['total']) . ' hoy');
                        @endphp
                        <div class="col-12 col-sm-6 col-lg-4">
                            <input type="radio" class="btn-check ret-radio visually-hidden" name="price_retention_months"
                                   id="ret_{{ $key === '' ? 'none' : $key }}" value="{{ $key }}" @checked($selected === $key)>
                            <label for="ret_{{ $key === '' ? 'none' : $key }}" class="ret-card card border h-100 w-100 p-3 d-flex flex-row align-items-center gap-2">
                                <span class="flex-grow-1">
                                    <span class="d-block fw-semibold">{{ $label }}</span>
                                    <span class="d-block small {{ $key !== '' && (int) $pv['total'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $sub }}</span>
                                </span>
                                <i class="bi bi-check-circle-fill text-dark fs-5 ret-check" aria-hidden="true"></i>
                            </label>
                        </div>
                        @endforeach
                    </div>
                </fieldset>
                @error('price_retention_months')<div class="text-danger small mt-2">{{ $message }}</div>@enderror

                <p class="small text-muted mt-3 mb-2">
                    <i class="bi bi-info-circle me-1"></i>Tienes {{ $num($total) }} registros de precios{{ $oldest ? " desde el " . $fmtDate($oldest) : "" }}.
                </p>

                <div id="retPreview" class="alert alert-light border small mb-3" role="status" aria-live="polite"></div>

                <button type="submit" class="btn btn-dark"><i class="bi bi-check2 me-1"></i>Guardar configuración</button>
            </div>
        </div>
    </form>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h2 class="fs-6 fw-bold mb-1"><i class="bi bi-eraser me-2"></i>Limpiar ahora</h2>
            @if($retention === null)
                <p class="text-muted small mb-2">Primero elige un plazo y guarda.</p>
            @elseif($curTotal === 0)
                <p class="text-muted small mb-2">No hay registros antiguos para borrar.</p>
            @else
                <p class="text-muted small mb-2">Según lo guardado se borrarían {{ $num($curTotal) }} registros anteriores al {{ $curCut }}.</p>
            @endif
            <form method="POST" action="{{ route('price-intel.config.purge') }}" id="purgeForm"
                  @if($canPurge) onsubmit="return confirm('¿Borrar {{ $num($curTotal) }} registros anteriores al {{ $curCut }}? No se puede deshacer.');" @endif>
                @csrf
                <button type="submit" class="btn btn-outline-danger" id="purgeBtn" @disabled(! $canPurge)>
                    <i class="bi bi-eraser me-1"></i><span>Limpiar ahora</span>
                </button>
                <div id="purgeStale" class="form-text text-warning-emphasis mt-2 d-none">
                    <i class="bi bi-exclamation-circle me-1"></i>Guarda primero para limpiar con el nuevo plazo.
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var previews = @json($previews);
    var savedKey = @json($savedKey);
    var box = document.getElementById('retPreview');
    var stale = document.getElementById('purgeStale');
    var radios = document.querySelectorAll('input[name="price_retention_months"]');

    function n(v) { return Number(v || 0).toLocaleString('es-ES'); }
    function d(s) { if (!s) return ''; var p = s.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
    function plural(c, one, many) { return c === 1 ? one : many; }

    function render() {
        var sel = document.querySelector('input[name="price_retention_months"]:checked');
        var key = sel ? sel.value : '';
        var p = previews[key] || { prices: 0, quotes: 0, photos: 0, total: 0, cutoff: null };
        var cls = 'alert alert-light border', msg;
        if (key === '') {
            msg = 'No se borrará nada.';
        } else if (!p.total) {
            msg = 'Con esta opción hoy no hay nada para borrar (límite: ' + d(p.cutoff) + ').';
        } else {
            cls = 'alert alert-warning';
            msg = 'Con esta opción se borrarían ' + n(p.prices) + ' ' + plural(p.prices, 'precio', 'precios') + ' de la competencia y '
                + n(p.quotes) + ' ' + plural(p.quotes, 'cotización', 'cotizaciones') + ' (' + n(p.photos) + ' con foto), anteriores al ' + d(p.cutoff) + '.';
        }
        box.className = cls + ' small mb-3';
        box.textContent = msg;
        if (stale) stale.classList.toggle('d-none', key === savedKey);
    }

    radios.forEach(function (r) { r.addEventListener('change', render); });
    render();

    var pf = document.getElementById('purgeForm');
    var pb = document.getElementById('purgeBtn');
    if (pf && pb) {
        pf.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            setTimeout(function () {
                pb.disabled = true;
                pb.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Borrando…';
            }, 0);
        });
    }
})();
</script>
@endpush
