@extends('layouts.app')
@section('title', 'Préstamo ' . $loan->code)
@section('page')
@php
    $u        = auth()->user();
    $co       = $u->getCurrentCompany();
    $canSettle = $u->is_super_admin || $u->hasPermissionInCompany('loans.settle', $co);
    $overdue  = $loan->isOverdue();
    $pendingItems = $loan->items->filter(fn ($i) => $i->pending_qty > 0)->values();
    $settlements  = $loan->items->flatMap(fn ($i) => $i->settlements->map(fn ($s) => [$s, $i]))->sortByDesc(fn ($p) => $p[0]->created_at);
    $defaultClient = $loan->client ? ['id' => $loan->client->id, 'name' => $loan->client->full_name] : null;
@endphp
<div class="container-fluid" style="max-width:1080px;">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4">
                <i class="bi bi-box-arrow-up-right me-2 text-dark"></i>{{ $loan->borrower_name }}
                <span class="badge bg-{{ $loan->status_color }}-subtle text-{{ $loan->status_color }}-emphasis border border-{{ $loan->status_color }}-subtle fs-6 align-middle">{{ $loan->status_label }}</span>
                @if($overdue)<span class="badge bg-danger fs-6 align-middle"><i class="bi bi-alarm me-1"></i>Vencido</span>@endif
            </h1>
            <p class="text-muted mb-0 small">
                <span class="font-monospace">{{ $loan->code }}</span> · {{ $loan->borrower_type }}
                @if($loan->borrower_phone) · {{ $loan->borrower_phone }}@endif
                · prestado el {{ $loan->loan_date->format('d/m/Y H:i') }} por {{ $loan->user?->name ?? '—' }}
                · desde {{ $loan->warehouse?->name }}
            </p>
        </div>
        <a href="{{ route('loans.index') }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </div>

    @if(session('success'))
    <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-2 flex-wrap">
        <i class="bi bi-check-circle"></i><span class="me-auto">{{ session('success') }}</span>
        @if(session('loan_sale_id'))
        <a href="{{ route('sales.show', session('loan_sale_id')) }}" class="btn btn-sm btn-success"><i class="bi bi-receipt me-1"></i>Ver la venta</a>
        @endif
    </div>
    @endif
    @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">
        <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-2">
                    <h6 class="mb-0 fw-semibold"><i class="bi bi-wrench-adjustable me-2 text-muted"></i>Repuestos</h6>
                    @if($canSettle && $pendingItems->count())
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-light border" data-settle="return" data-all="1"><i class="bi bi-arrow-return-left me-1"></i>Devolvió todo</button>
                        <button type="button" class="btn btn-sm btn-success" data-settle="sale" data-all="1"><i class="bi bi-cart-check me-1"></i>Usó todo (vender)</button>
                    </div>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0" style="font-size:.86rem;">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Repuesto</th>
                                <th class="text-center">Prestado</th>
                                <th class="text-center">Devuelto</th>
                                <th class="text-center">Vendido</th>
                                <th class="text-center">Pendiente</th>
                                <th class="text-end">Precio</th>
                                @if($canSettle)<th class="pe-3"></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($loan->items as $item)
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold">{{ $item->product?->name ?? '—' }}</div>
                                    <div class="small text-muted">{{ $item->product?->code ?: $item->product?->sku }}</div>
                                </td>
                                <td class="text-center">{{ $item->quantity }}</td>
                                <td class="text-center text-muted">{{ $item->returned_qty ?: '—' }}</td>
                                <td class="text-center text-muted">{{ $item->sold_qty ?: '—' }}</td>
                                <td class="text-center">
                                    @if($item->pending_qty)<span class="badge bg-warning text-dark">{{ $item->pending_qty }}</span>
                                    @else<i class="bi bi-check-circle-fill text-success"></i>@endif
                                </td>
                                <td class="text-end text-nowrap">{{ money($item->unit_price, $co) }}</td>
                                @if($canSettle)
                                <td class="pe-3 text-end text-nowrap">
                                    @if($item->pending_qty)
                                    <button type="button" class="btn btn-sm btn-light border" data-settle="return" data-item="{{ $item->id }}" title="Lo devolvió: vuelve al stock">Devolvió</button>
                                    <button type="button" class="btn btn-sm btn-outline-success" data-settle="sale" data-item="{{ $item->id }}" title="Lo usó: se vende">Lo usó</button>
                                    @endif
                                </td>
                                @endif
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if($settlements->count())
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-2"><h6 class="mb-0 fw-semibold"><i class="bi bi-clock-history me-2 text-muted"></i>Historial de cierres</h6></div>
                <ul class="list-group list-group-flush small">
                    @foreach($settlements as [$s, $item])
                    @php $t = \App\Models\Sales\ProductLoanSettlement::TYPES[$s->type] ?? ['label' => $s->type, 'color' => 'secondary', 'icon' => 'dot']; @endphp
                    <li class="list-group-item d-flex align-items-center gap-2 flex-wrap">
                        <span class="badge bg-{{ $t['color'] }}"><i class="bi bi-{{ $t['icon'] }} me-1"></i>{{ $t['label'] }}</span>
                        <span>{{ $s->quantity }} × {{ $item->product?->name }}</span>
                        @if($s->sale)
                        <a href="{{ route('sales.show', $s->sale) }}" class="text-decoration-none"><i class="bi bi-receipt me-1"></i>{{ $s->sale->code }}</a>
                        @endif
                        <span class="ms-auto text-muted">{{ $s->created_at->format('d/m/Y H:i') }} · {{ $s->user?->name }}</span>
                    </li>
                    @endforeach
                </ul>
            </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm {{ $overdue ? 'border-start border-danger border-3' : '' }}">
                <div class="card-body small">
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Pendiente</span><strong>{{ $loan->pending_qty }} unid.</strong></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Valor pendiente</span><strong>{{ money($loan->pending_value, $co) }}</strong></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Devolver hasta</span>
                        <strong class="{{ $overdue ? 'text-danger' : '' }}">{{ $loan->due_date?->format('d/m/Y') ?? '—' }}</strong></div>
                    @if($loan->closed_at)
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Cerrado</span><strong>{{ $loan->closed_at->format('d/m/Y H:i') }}</strong></div>
                    @endif
                    @if($loan->notes)<hr><div class="text-muted">{{ $loan->notes }}</div>@endif
                </div>
            </div>
        </div>
    </div>
</div>

@if($canSettle && $pendingItems->count())
{{-- Devolvió --}}
<div class="modal fade" id="returnModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('loans.return', $loan) }}" class="modal-content border-0 shadow">
            @csrf
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-arrow-return-left me-2"></i>Devolvió</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Indica cuánto devolvió de cada repuesto. Vuelve al stock de {{ $loan->warehouse?->name }}.</p>
                @foreach($pendingItems as $item)
                <div class="d-flex align-items-center gap-2 mb-2 settle-line" data-item="{{ $item->id }}">
                    <span class="small me-auto">{{ $item->product?->name }} <span class="text-muted">(pendiente {{ $item->pending_qty }})</span></span>
                    <input type="number" name="items[{{ $item->id }}]" class="form-control form-control-sm text-center qty" style="width:80px;" min="0" max="{{ $item->pending_qty }}" value="0" data-pending="{{ $item->pending_qty }}">
                </div>
                @endforeach
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Registrar devolución</button>
            </div>
        </form>
    </div>
</div>

{{-- Lo usó → venta --}}
<div class="modal fade" id="saleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST" action="{{ route('loans.sell', $loan) }}" class="modal-content border-0 shadow" id="saleForm">
            @csrf
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-cart-check me-2 text-success"></i>Lo usó: registrar la venta</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">El stock ya se descontó al prestar: la venta no lo vuelve a descontar.</p>
                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead><tr><th>Repuesto</th><th class="text-center" style="width:90px;">Cant.</th><th class="text-end" style="width:120px;">Precio</th><th class="text-end" style="width:110px;">Subtotal</th></tr></thead>
                        <tbody>
                        @foreach($pendingItems as $item)
                        <tr class="settle-line" data-item="{{ $item->id }}">
                            <td>{{ $item->product?->name }} <span class="text-muted">(pendiente {{ $item->pending_qty }})</span></td>
                            <td><input type="number" name="items[{{ $item->id }}][quantity]" class="form-control form-control-sm text-center qty" min="0" max="{{ $item->pending_qty }}" value="0" data-pending="{{ $item->pending_qty }}"></td>
                            <td><input type="number" name="items[{{ $item->id }}][unit_price]" class="form-control form-control-sm text-end price" min="0" step="0.01" value="{{ $item->unit_price }}"></td>
                            <td class="text-end sub">0.00</td>
                        </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="3" class="text-end">Total</th><th class="text-end" id="saleTotal">0.00</th></tr></tfoot>
                    </table>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Cliente de la venta</label>
                        <input type="hidden" name="client_id" id="saleClientId" value="{{ $defaultClient['id'] ?? '' }}">
                        <div class="position-relative">
                            <input type="search" id="saleClientSearch" class="form-control form-control-sm" autocomplete="off"
                                   value="{{ $defaultClient['name'] ?? '' }}" placeholder="Cliente general (buscar para cambiar)">
                            <div id="saleClientResults" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index:1070;max-height:220px;overflow:auto;"></div>
                        </div>
                        @if($loan->mechanic_id)<div class="form-text">Lo llevó un mecánico: elige el cliente al que se le cobra, o deja Cliente general.</div>@endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Forma de venta</label>
                        <div class="btn-group w-100 btn-group-sm" role="group">
                            <input type="radio" class="btn-check" name="sale_type" id="stCash" value="cash" checked>
                            <label class="btn btn-outline-primary" for="stCash">Contado</label>
                            @if($canCredit)
                            <input type="radio" class="btn-check" name="sale_type" id="stCredit" value="credit">
                            <label class="btn btn-outline-primary" for="stCredit">A crédito</label>
                            @endif
                        </div>
                        <div id="cashBox" class="mt-2">
                            <select name="method" class="form-select form-select-sm" data-no-search>
                                @foreach($methods as $m)<option value="{{ $m }}">{{ \App\Models\CashMovement::shortLabel($m) }}</option>@endforeach
                            </select>
                            @unless($cashOpen)
                            <div class="small text-danger mt-1"><i class="bi bi-exclamation-triangle me-1"></i>Tu caja está cerrada: ábrela para cobrar al contado.</div>
                            @endunless
                        </div>
                        @if($canCredit)
                        <div id="creditBox" class="mt-2 d-none">
                            <label class="form-label small mb-1">Pagar hasta</label>
                            <input type="date" name="due_date" class="form-control form-control-sm" value="{{ today()->addDays(30)->toDateString() }}" min="{{ today()->toDateString() }}">
                            <div class="form-text">Una sola cuota. Requiere un cliente registrado.</div>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success"><i class="bi bi-check2 me-1"></i>Registrar venta</button>
            </div>
        </form>
    </div>
</div>
@endif

@push('scripts')
<script>
(function () {
    'use strict';
    const fmt = n => Number(n || 0).toFixed(2);

    // Abre el modal con la fila elegida (o todo lo pendiente) ya cargada.
    document.querySelectorAll('[data-settle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const modal = document.getElementById(this.dataset.settle === 'return' ? 'returnModal' : 'saleModal');
            const all = this.dataset.all === '1', only = this.dataset.item;
            modal.querySelectorAll('.settle-line').forEach(function (line) {
                const q = line.querySelector('.qty');
                q.value = (all || line.dataset.item === only) ? q.dataset.pending : 0;
            });
            recalc();
            bootstrap.Modal.getOrCreateInstance(modal).show();
        });
    });

    const saleForm = document.getElementById('saleForm');
    if (!saleForm) return;

    function recalc() {
        let total = 0;
        saleForm.querySelectorAll('.settle-line').forEach(function (line) {
            const sub = (+line.querySelector('.qty').value || 0) * (+line.querySelector('.price').value || 0);
            line.querySelector('.sub').textContent = fmt(sub);
            total += sub;
        });
        document.getElementById('saleTotal').textContent = fmt(total);
    }
    saleForm.addEventListener('input', recalc);

    // Contado / crédito
    const cashBox = document.getElementById('cashBox'), creditBox = document.getElementById('creditBox');
    saleForm.querySelectorAll('[name="sale_type"]').forEach(r => r.addEventListener('change', function () {
        cashBox.classList.toggle('d-none', this.value !== 'cash');
        creditBox?.classList.toggle('d-none', this.value !== 'credit');
    }));

    // Cliente de la venta (vacío = Cliente general)
    const cId = document.getElementById('saleClientId'), cSearch = document.getElementById('saleClientSearch'),
          cResults = document.getElementById('saleClientResults');
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    let t;
    cSearch.addEventListener('input', function () {
        cId.value = '';
        clearTimeout(t);
        t = setTimeout(function () {
            fetch(@json(route('loans.clients')) + '?q=' + encodeURIComponent(cSearch.value), { headers: { 'Accept': 'application/json' } })
                .then(r => r.json()).then(function (res) {
                    const list = res.data || [];
                    cResults.innerHTML = '<button type="button" class="list-group-item list-group-item-action py-1 small" data-id="">Cliente general</button>' +
                        list.map(c => '<button type="button" class="list-group-item list-group-item-action py-1 small" data-id="' + c.id + '" data-name="' + esc(c.full_name) + '">' +
                            esc(c.full_name) + (c.id_number ? ' <span class="text-muted">' + esc(c.id_number) + '</span>' : '') + '</button>').join('');
                    cResults.classList.remove('d-none');
                });
        }, 250);
    });
    cResults.addEventListener('click', function (e) {
        const it = e.target.closest('[data-id]'); if (!it) return;
        cId.value = it.dataset.id; cSearch.value = it.dataset.name || '';
        cResults.classList.add('d-none');
    });
    // Crédito exige cliente: validación nativa antes del envío.
    saleForm.querySelector('[type="submit"]').addEventListener('click', function () {
        const credit = saleForm.querySelector('[name="sale_type"]:checked').value === 'credit';
        cSearch.setCustomValidity(credit && !cId.value ? 'Para vender a crédito elige un cliente registrado.' : '');
    });
})();
</script>
@endpush
@endsection
