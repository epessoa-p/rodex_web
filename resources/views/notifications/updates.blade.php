@extends('layouts.app')
@section('title', 'Novedades')
@section('page')
@php
    $isPager = $updates instanceof \Illuminate\Contracts\Pagination\Paginator;
    $unreadIds = $unreadIds ?? [];
@endphp
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-megaphone me-2 text-dark"></i>Novedades de Rodex</h1>
            <p class="text-muted mb-0 small">Lo nuevo y lo mejorado en el sistema.</p>
        </div>
        @if(auth()->user()->is_super_admin)
            <a href="{{ route('system-updates.index') }}" class="btn btn-outline-dark btn-sm"><i class="bi bi-gear me-1"></i>Gestionar novedades</a>
        @endif
    </div>

    @if(count($updates) === 0)
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5 text-muted">
                <i class="bi bi-megaphone display-5 d-block mb-2"></i>
                <div class="fw-semibold text-body">Aún no hay novedades</div>
                <div class="small">Cuando agreguemos algo nuevo, lo verás aquí.</div>
            </div>
        </div>
    @else
        <div class="nv-timeline">
            @foreach($updates as $u)
                @php
                    $k = $kinds[$u->kind] ?? ['Novedad', 'secondary', 'bi-megaphone'];
                    $isNew = in_array($u->id, $unreadIds);
                @endphp
                <div class="nv-item">
                    <span class="nv-dot bg-{{ $k[1] }}"><i class="bi {{ $k[2] }}"></i></span>
                    <div class="card border-0 shadow-sm {{ $isNew ? 'nv-new' : '' }}">
                        <div class="card-body">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2 small">
                                <span class="badge text-bg-{{ $k[1] }}"><i class="bi {{ $k[2] }} me-1"></i>{{ $k[0] }}</span>
                                @if($u->version)<span class="text-muted">v{{ $u->version }}</span>@endif
                                @if($isNew)<span class="badge text-bg-primary">Nuevo</span>@endif
                                <span class="text-muted ms-sm-auto" title="{{ $u->published_at?->diffForHumans() }}">
                                    <i class="bi bi-calendar3 me-1"></i>{{ $u->published_at?->format('d/m/Y') }}
                                </span>
                            </div>
                            <h2 class="fs-5 fw-bold mb-1">{{ $u->title }}</h2>
                            @if($u->body)<div class="nv-body">{{ $u->body }}</div>@endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if($isPager && method_exists($updates, 'hasPages') && $updates->hasPages())
            <div class="mt-3">{{ $updates->links() }}</div>
        @endif
    @endif
</div>

@push('styles')
<style>
    .nv-timeline{position:relative;padding-left:22px;max-width:820px}
    .nv-timeline::before{content:"";position:absolute;left:15px;top:6px;bottom:6px;width:2px;background:rgba(0,0,0,.1)}
    .nv-item{position:relative;padding-left:32px;margin-bottom:16px}
    .nv-dot{position:absolute;left:-22px;top:12px;width:32px;height:32px;border-radius:50%;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.9rem;box-shadow:0 0 0 4px #f8f9fa}
    .nv-body{white-space:pre-line;color:#495057;font-size:.92rem}
    .nv-new{border-left:3px solid #0d6efd!important;background:rgba(13,110,253,.04)}
    @media (max-width:575.98px){.nv-timeline{padding-left:14px}.nv-item{padding-left:26px}.nv-dot{left:-14px;width:28px;height:28px}.nv-timeline::before{left:0}}
</style>
@endpush
@endsection
