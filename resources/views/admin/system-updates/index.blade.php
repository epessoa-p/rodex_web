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

    <div class="mb-3">
        <a class="small text-decoration-none" data-bs-toggle="collapse" href="#suInfo" role="button" aria-expanded="false" aria-controls="suInfo">
            <i class="bi bi-info-circle me-1"></i>¿Cómo cargar novedades por script?
        </a>
        <div class="collapse mt-2" id="suInfo">
            <div class="alert alert-info small mb-0">
                También puedes cargarlas por script: los archivos de <code>database/sql/novedades/</code> se ejecutan en phpMyAdmin y no se duplican.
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
                    @php $k = $kinds[$u->kind] ?? ['Novedad', 'secondary', 'bi-megaphone']; @endphp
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
                            @else
                                <span class="badge text-bg-secondary">Borrador</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('system-updates.edit', $u) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Editar</a>
                            <form method="POST" action="{{ route('system-updates.toggle', $u) }}" class="d-inline">
                                @csrf @method('PATCH')
                                <button class="btn btn-sm btn-outline-{{ $u->isPublished() ? 'warning' : 'success' }}">
                                    <i class="bi {{ $u->isPublished() ? 'bi-eye-slash' : 'bi-send' }} me-1"></i>{{ $u->isPublished() ? 'Pasar a borrador' : 'Publicar' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('system-updates.destroy', $u) }}" class="d-inline"
                                  onsubmit="return confirm('¿Eliminar la novedad «{{ e(addslashes($u->title)) }}»?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="Eliminar" aria-label="Eliminar"><i class="bi bi-trash"></i></button>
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
