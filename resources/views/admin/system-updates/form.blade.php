@extends('layouts.app')
@section('title', $update->exists ? 'Editar novedad' : 'Nueva novedad')
@section('page')
@php
    $published = $update->exists && $update->isPublished();
    $curKind = old('kind', $update->kind ?: 'feature');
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
                <div class="card-footer bg-transparent border-0 pb-3 d-flex flex-wrap gap-2 align-items-center">
                    @if($published)
                        <button type="submit" class="btn btn-dark"><i class="bi bi-check2 me-1"></i>Guardar cambios</button>
                    @else
                        <button type="submit" name="publish" value="1" class="btn btn-dark"><i class="bi bi-send me-1"></i>Publicar ahora</button>
                        <button type="submit" class="btn btn-outline-secondary">Guardar borrador</button>
                    @endif
                    <a href="{{ route('system-updates.index') }}" class="btn btn-link text-muted">Cancelar</a>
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
})();
</script>
@endpush
@endsection
