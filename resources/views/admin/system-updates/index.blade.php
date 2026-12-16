@extends('layouts.app')
@section('title', 'Novedades')
@section('page')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-megaphone me-2 text-dark"></i>Novedades</h1>
            <p class="text-muted mb-0 small">Anuncia a tus clientes lo nuevo del sistema. Aparecen en la campanita.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('notifications.updates') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-eye me-1"></i>Ver como cliente</a>
            <a href="{{ route('system-updates.create') }}" class="btn btn-dark btn-sm"><i class="bi bi-plus-lg me-1"></i>Nueva novedad</a>
        </div>
    </div>

    <div class="alert alert-light border small py-2 mb-3">
        <i class="bi bi-calendar-check me-1"></i>Las novedades de cada actualización de Rodex llegan solas y se publican al día siguiente a las 09:00. También puedes programar las tuyas.
    </div>

    <div class="mb-3">
        <a class="small text-decoration-none" data-bs-toggle="collapse" href="#suInfo" role="button" aria-expanded="false" aria-controls="suInfo">
            <i class="bi bi-info-circle me-1"></i>¿Cómo llegan las novedades automáticas?
        </a>
        <div class="collapse mt-2" id="suInfo">
            <div class="alert alert-info small mb-0">
                Cada actualización de Rodex trae sus novedades en <code>database/novedades/</code>. Al subir el código se cargan solas
                (sin ejecutar SQL) y quedan programadas para el día siguiente a las 09:00. Si editas una, tus cambios se respetan;
                si la ocultas, queda en borrador. Para cargarlas al instante: <code>php artisan novedades:sync</code>.
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        @if(count($updates) === 0)
            <div class="card-body text-center py-5 text-muted">
                <i class="bi bi-megaphone display-5 d-block mb-2"></i>
                <div class="fw-semibold text-body">Aún no hay novedades</div>
                <div class="small mb-3">Crea la primera para avisar de lo nuevo.</div>
                <a href="{{ route('system-updates.create') }}" class="btn btn-dark btn-sm"><i class="bi bi-plus-lg me-1"></i>Nueva novedad</a>
            </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Título</th>
                        <th>Tipo</th>
                        <th>Versión</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($updates as $u)
                    @php
                        $k = $kinds[$u->kind] ?? ['Novedad', 'secondary', 'bi-megaphone'];
                        $fromCode = \App\Services\Notifications\SystemUpdateSync::isFromCode($u->slug);
                        $isLive = (bool) $u->published_at; // publicada o programada
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $u->title }}</div>
                            <div class="small text-muted font-monospace">{{ $u->slug }}</div>
                        </td>
                        <td><span class="badge text-bg-{{ $k[1] }}"><i class="bi {{ $k[2] }} me-1"></i>{{ $k[0] }}</span></td>
                        <td>{{ $u->version ? 'v' . $u->version : '—' }}</td>
                        <td>
                            @if($u->isPublished())
                                <span class="badge text-bg-success">Publicada</span>
                                <div class="small text-muted">{{ $u->published_at->format('d/m/Y H:i') }}</div>
                            @elseif($u->isScheduled())
                                <span class="badge text-bg-warning"><i class="bi bi-clock me-1"></i>Programada</span>
                                <div class="small text-muted">{{ $u->published_at->format('d/m/Y H:i') }} · {{ $u->published_at->diffForHumans() }}</div>
                            @else
                                <span class="badge text-bg-secondary">Borrador</span>
                            @endif
                            @if($fromCode)
                                <span class="badge text-bg-light border" style="font-size:.65rem" title="Llegó con una actualización de Rodex"><i class="bi bi-magic me-1"></i>Automática</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('system-updates.edit', $u) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Editar</a>
                            <form method="POST" action="{{ route('system-updates.toggle', $u) }}" class="d-inline">
                                @csrf @method('PATCH')
                                <button class="btn btn-sm btn-outline-{{ $isLive ? 'warning' : 'success' }}">
                                    <i class="bi {{ $isLive ? 'bi-eye-slash' : 'bi-send' }} me-1"></i>{{ $isLive ? 'Pasar a borrador' : 'Publicar ahora' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('system-updates.destroy', $u) }}" class="d-inline"
                                  onsubmit="return confirm({{ $fromCode ? "'Esta novedad viene con el código: no se elimina, queda en borrador.'" : "'¿Eliminar la novedad «" . e(addslashes($u->title)) . "»?'" }})">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="{{ $fromCode ? 'Ocultar' : 'Eliminar' }}" aria-label="{{ $fromCode ? 'Ocultar' : 'Eliminar' }}"><i class="bi {{ $fromCode ? 'bi-eye-slash' : 'bi-trash' }}"></i>@if($fromCode)<span class="ms-1">Ocultar</span>@endif</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    @if(method_exists($updates, 'hasPages') && $updates->hasPages())
        <div class="mt-3">{{ $updates->links() }}</div>
    @endif
</div>
@endsection
