@extends('layouts.app')
@section('title', $update->exists ? 'Editar novedad' : 'Nueva novedad')
@section('page')
@php
    $published = $update->exists && $update->isPublished();
    $curKind = old('kind', $update->kind ?: 'feature');
    $fromCode = $update->exists && \App\Services\Notifications\SystemUpdateSync::isFromCode($update->slug);
    $curPublish = old('publish', ! $update->exists ? 'now' : ($update->isScheduled() ? 'schedule' : 'draft'));
@endphp
<div class="container-fluid">

    <div class="mb-3">
        <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-megaphone me-2 text-dark"></i>{{ $update->exists ? 'Editar novedad' : 'Nueva novedad' }}</h1>
        <p class="text-muted mb-0 small">Cuenta lo nuevo en palabras simples. A la derecha ves cómo se verá.</p>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <form method="POST" action="{{ $update->exists ? route('system-updates.update', $update) : route('system-updates.store') }}" class="card border-0 shadow-sm">
                @csrf
                @if($update->exists) @method('PUT') @endif
                <div class="card-body">
                    @if($fromCode)
                        <div class="alert alert-light border small py-2"><i class="bi bi-magic me-1"></i>Esta novedad viene con el código de Rodex. Puedes corregir el texto; tus cambios se respetan.</div>
                    @endif
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="su_title">Título</label>
                        <input type="text" id="su_title" name="title" maxlength="150" required class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $update->title) }}">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-8">
                            <label class="form-label fw-semibold" for="su_kind">Tipo</label>
                            <select id="su_kind" name="kind" class="form-select @error('kind') is-invalid @enderror" data-no-search>
                                @foreach($kinds as $key => $k)
                                    <option value="{{ $key }}" @selected($curKind === $key)>{{ $k[0] }}</option>
                                @endforeach
                            </select>
                            @error('kind')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold" for="su_version">Versión <span class="text-muted fw-normal">(opcional)</span></label>
                            <input type="text" id="su_version" name="version" maxlength="20" placeholder="Ej. 2.4" class="form-control @error('version') is-invalid @enderror" value="{{ old('version', $update->version) }}">
                            @error('version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="su_body">Texto</label>
                        <textarea id="su_body" name="body" rows="8" maxlength="5000" class="form-control @error('body') is-invalid @enderror">{{ old('body', $update->body) }}</textarea>
                        <div class="form-text">Escribe en lenguaje simple: qué cambió y dónde encontrarlo. Usa saltos de línea para separar ideas.</div>
                        @error('body')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="card-footer bg-transparent border-0 pb-3">
                    @if($published)
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <button type="submit" class="btn btn-dark"><i class="bi bi-check2 me-1"></i>Guardar cambios</button>
                            <a href="{{ route('system-updates.index') }}" class="btn btn-link text-muted">Cancelar</a>
                        </div>
                    @else
                        <div class="fw-semibold mb-2">¿Cuándo se publica?</div>
                        <div class="row g-2 mb-2" role="radiogroup">
                            @foreach([
                                'now'      => ['bi-send', 'Ahora', 'Aparece en la campanita al guardar'],
                                'schedule' => ['bi-clock', 'Programar', 'Elige día y hora'],
                                'draft'    => ['bi-pencil', 'Borrador', 'No se muestra hasta que la publiques'],
                            ] as $val => $opt)
                                <div class="col-sm-4">
                                    <input type="radio" class="btn-check" name="publish" id="su_pub_{{ $val }}" value="{{ $val }}" @checked($curPublish === $val)>
                                    <label class="su-opt btn btn-outline-secondary w-100 text-start h-100" for="su_pub_{{ $val }}">
                                        <i class="bi {{ $opt[0] }} me-1"></i><span class="fw-semibold">{{ $opt[1] }}</span>
                                        <span class="d-block small opacity-75">{{ $opt[2] }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        <div id="suSchedWrap" class="mb-3 {{ $curPublish === 'schedule' ? '' : 'd-none' }}">
                            <label class="form-label fw-semibold small mb-1" for="su_publish_at">Fecha y hora</label>
                            <input type="datetime-local" id="su_publish_at" name="publish_at" class="form-control @error('publish_at') is-invalid @enderror" style="max-width:260px"
                                   value="{{ old('publish_at', $defaultSchedule->format('Y-m-d\TH:i')) }}">
                            <div class="form-text">Aparecerá sola en la campanita en esa fecha.</div>
                            @error('publish_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <button type="submit" class="btn btn-dark" id="suSubmit"><i class="bi bi-send me-1"></i><span>Publicar ahora</span></button>
                            <a href="{{ route('system-updates.index') }}" class="btn btn-link text-muted">Cancelar</a>
                        </div>
                    @endif
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="sticky-lg-top" style="top:80px;">
                <div class="small fw-semibold text-muted mb-2"><i class="bi bi-eye me-1"></i>Vista previa</div>
                <div class="card border-0 shadow-sm">
                    <div class="su-prev" id="suPrev"></div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    .btn-check:checked + .su-opt{background:#212529;border-color:#212529;color:#fff}
    .su-prev{padding:14px 16px}
    .su-prev .meta{display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-size:.75rem;color:#6c757d;margin-bottom:4px}
    .su-prev .t{font-weight:700;font-size:1rem;line-height:1.25}
    .su-prev .b{font-size:.88rem;color:#6c757d;white-space:pre-line;margin-top:4px;word-break:break-word}
</style>
@endpush
@push('scripts')
<script>
(function () {
    var KINDS = @json(collect($kinds)->map(fn ($k) => [$k[0], $k[1], $k[2]]));
    var t = document.getElementById('su_title'), k = document.getElementById('su_kind'),
        v = document.getElementById('su_version'), b = document.getElementById('su_body'),
        out = document.getElementById('suPrev');
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function draw() {
        var kd = KINDS[k.value] || KINDS.feature;
        out.innerHTML = '<div class="meta"><span class="badge text-bg-' + esc(kd[1]) + '"><i class="bi ' + esc(kd[2]) + ' me-1"></i>' + esc(kd[0]) + '</span>' +
            (v.value.trim() ? '<span>v' + esc(v.value.trim()) + '</span>' : '') + '<span>justo ahora</span></div>' +
            '<div class="t">' + (t.value.trim() ? esc(t.value) : '<span class="text-muted">Aquí va el título</span>') + '</div>' +
            '<div class="b">' + (b.value.trim() ? esc(b.value) : 'El texto de la novedad aparecerá aquí.') + '</div>';
    }
    [t, k, v, b].forEach(function (el) { el.addEventListener('input', draw); el.addEventListener('change', draw); });
    draw();

    var wrap = document.getElementById('suSchedWrap'), btn = document.getElementById('suSubmit');
    if (wrap && btn) {
        var LABELS = {now: ['bi-send', 'Publicar ahora'], schedule: ['bi-clock', 'Programar'], draft: ['bi-pencil', 'Guardar borrador']};
        var radios = document.querySelectorAll('input[name="publish"]');
        var sync = function () {
            var cur = 'now';
            radios.forEach(function (r) { if (r.checked) cur = r.value; });
            wrap.classList.toggle('d-none', cur !== 'schedule');
            btn.querySelector('i').className = 'bi ' + LABELS[cur][0] + ' me-1';
            btn.querySelector('span').textContent = LABELS[cur][1];
        };
        radios.forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    }
})();
</script>
@endpush
@endsection
