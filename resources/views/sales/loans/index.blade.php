@extends('layouts.app')
@section('title', 'Préstamos de repuestos')
@section('page')
@php
    $u   = auth()->user();
    $co  = $u->getCurrentCompany();
    $can = fn ($p) => $u->is_super_admin || $u->hasPermissionInCompany($p, $co);
@endphp
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-box-arrow-up-right me-2 text-dark"></i>Préstamos de repuestos</h1>
            <p class="text-muted mb-0 small">Lo que se llevaron mecánicos o clientes: ciérralo cuando lo devuelvan o lo usen (se vende).</p>
        </div>
        @if($can('loans.create'))
        <a href="{{ route('loans.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Prestar repuesto
        </a>
        @endif
    </div>

    @if(session('success'))
    <div class="alert alert-success border-0 shadow-sm"><i class="bi bi-check-circle me-2"></i>{{ session('success') }}</div>
    @endif

    {{-- Resumen --}}
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:.7rem;">PENDIENTES</div>
                <div class="fw-bold fs-5">{{ $counts['pending'] }}</div>
            </div></div>
        </div>
        <div class="col-6 col-md-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
                <div class="text-danger" style="font-size:.7rem;"><i class="bi bi-alarm me-1"></i>VENCIDOS</div>
                <div class="fw-bold fs-5 {{ $counts['overdue'] ? 'text-danger' : '' }}">{{ $counts['overdue'] }}</div>
            </div></div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:.7rem;">VALOR AFUERA (PRECIO DE VENTA)</div>
                <div class="fw-bold fs-5">{{ money($pendingValue, $co) }}</div>
            </div></div>
        </div>
    </div>

    {{-- Pestañas + búsqueda --}}
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="btn-group btn-group-sm" role="group">
            @foreach(['pending' => 'Pendientes', 'overdue' => 'Vencidos', 'closed' => 'Cerrados'] as $key => $lbl)
            <a href="{{ route('loans.index', array_filter(['tab' => $key, 'q' => $q])) }}"
               class="btn {{ $tab === $key ? ($key === 'overdue' ? 'btn-danger' : 'btn-primary') : 'btn-light border' }}">
                {{ $lbl }}
                @if($key !== 'closed' && $counts[$key])<span class="badge {{ $tab === $key ? 'bg-white text-dark' : ($key === 'overdue' ? 'bg-danger' : 'bg-secondary') }} ms-1">{{ $counts[$key] }}</span>@endif
            </a>
            @endforeach
        </div>
        <form method="GET" class="d-flex gap-1" style="max-width:320px;width:100%;">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="Buscar mecánico, cliente, repuesto…">
            <button class="btn btn-sm btn-light border"><i class="bi bi-search"></i></button>
        </form>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="list-group list-group-flush">
            @forelse($loans as $loan)
                @php
                    $overdue  = $loan->isOverdue();
                    $pending  = $loan->items->filter(fn ($i) => $i->pending_qty > 0);
                    $shown    = $loan->status === 'closed' ? $loan->items : $pending;
                    $waText   = "Hola {$loan->borrower_name}, te recordamos que tienes " . $loan->pending_qty
                        . " repuesto(s) prestado(s) desde el " . $loan->loan_date->format('d/m/Y') . ": "
                        . $pending->map(fn ($i) => $i->pending_qty . ' x ' . $i->product?->name)->implode(', ')
                        . ". ¿Los devuelves o los usaste? Gracias. — " . ($co?->name ?? config('brand.name'));
                @endphp
                <div class="list-group-item py-3 px-3 {{ $overdue ? 'loan-overdue' : '' }}">
                    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                        <div class="me-auto" style="min-width:0;">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <a href="{{ route('loans.show', $loan) }}" class="fw-semibold text-dark text-decoration-none">{{ $loan->borrower_name }}</a>
                                <span class="badge bg-light text-muted border">{{ $loan->borrower_type }}</span>
                                <span class="badge bg-{{ $loan->status_color }}-subtle text-{{ $loan->status_color }}-emphasis border border-{{ $loan->status_color }}-subtle">{{ $loan->status_label }}</span>
                                @if($overdue)<span class="badge bg-danger"><i class="bi bi-alarm me-1"></i>Vencido</span>@endif
                            </div>
                            <div class="small text-muted mt-1">
                                <span class="font-monospace">{{ $loan->code }}</span> ·
                                {{ $loan->loan_date->format('d/m/Y H:i') }}
                                @if($loan->status !== 'closed')
                                    · <span class="{{ $overdue ? 'text-danger fw-semibold' : '' }}">{{ $loan->days_out === 0 ? 'hoy' : 'hace ' . $loan->days_out . ' día' . ($loan->days_out === 1 ? '' : 's') }}</span>
                                    @if($loan->due_date) · devolver hasta {{ $loan->due_date->format('d/m/Y') }}@endif
                                @else
                                    · cerrado el {{ $loan->closed_at?->format('d/m/Y') }}
                                @endif
                            </div>
                            <div class="small mt-1 text-truncate">
                                {{ $shown->map(fn ($i) => ($loan->status === 'closed' ? $i->quantity : $i->pending_qty) . ' × ' . $i->product?->name)->implode(' · ') }}
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            @if($loan->status !== 'closed')
                                <span class="fw-semibold small text-nowrap">{{ money($loan->pending_value, $co) }}</span>
                                @if($loan->whatsapp_phone)
                                <a href="https://wa.me/{{ $loan->whatsapp_phone }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener"
                                   class="btn btn-sm btn-outline-success" title="Recordar por WhatsApp"><i class="bi bi-whatsapp"></i></a>
                                @endif
                            @endif
                            <a href="{{ route('loans.show', $loan) }}" class="btn btn-sm btn-light border">
                                {{ $loan->status !== 'closed' && $can('loans.settle') ? 'Cerrar' : 'Ver' }} <i class="bi bi-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-5">
                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                    {{ $tab === 'closed' ? 'Aún no hay préstamos cerrados.' : ($tab === 'overdue' ? 'No hay préstamos vencidos.' : 'No hay repuestos prestados.') }}
                </div>
            @endforelse
        </div>
    </div>

    <div class="mt-3">{{ $loans->links() }}</div>
</div>

<style>
    .loan-overdue { border-left: 3px solid var(--bs-danger) !important; background: #fff8f8; }
</style>
@endsection
