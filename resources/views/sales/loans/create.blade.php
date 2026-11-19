@extends('layouts.app')
@section('title', 'Prestar repuesto')
@section('page')
@php
    $u = auth()->user();
    $canNewClient = $u->is_super_admin || $u->hasPermissionInCompany('clients.create', $u->getCurrentCompany());
    $single = $warehouses->count() === 1 ? $warehouses->first() : null;
@endphp
<div class="container-fluid" style="max-width:980px;">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-box-arrow-up-right me-2 text-dark"></i>Prestar repuesto</h1>
            <p class="text-muted mb-0 small">El stock baja ahora; vuelve si lo devuelven, o se vende si lo usaron.</p>
        </div>
        <a href="{{ route('loans.index') }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </div>

    @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">
        <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ route('loans.store') }}" id="loanForm">
        @csrf
        <div class="row g-3">
            <div class="col-lg-5">
                {{-- Quién --}}
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <label class="form-label fw-semibold small">¿Quién se lo lleva? <span class="text-danger">*</span></label>
                        <input type="hidden" name="borrower_type" id="borrowerType" value="{{ old('borrower_type') }}">
                        <input type="hidden" name="borrower_id" id="borrowerId" value="{{ old('borrower_id') }}">

                        <div id="borrowerChosen" class="d-none border rounded-3 p-2 d-flex align-items-center gap-2">
                            <i class="bi bi-person-badge fs-4 text-primary"></i>
                            <div class="me-auto" style="min-width:0;">
                                <div class="fw-semibold text-truncate" id="borrowerName"></div>
                                <div class="small text-muted" id="borrowerDetail"></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-light border" id="borrowerChange">Cambiar</button>
                        </div>

                        <div id="borrowerSearchBox" class="position-relative">
                            <input type="search" id="borrowerSearch" class="form-control" placeholder="Mecánico o cliente (nombre, CI, teléfono)" autocomplete="off">
                            <div id="borrowerResults" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index:20;max-height:280px;overflow:auto;"></div>
                            @if($canNewClient)
                            <button type="button" class="btn btn-link btn-sm px-0 mt-1" data-bs-toggle="collapse" data-bs-target="#newClientBox">
                                <i class="bi bi-person-plus me-1"></i>Registrar un cliente nuevo
                            </button>
                            <div class="collapse" id="newClientBox">
                                <div class="border rounded-3 p-2 mt-1">
                                    <input type="text" id="ncName" class="form-control form-control-sm mb-2" placeholder="Nombre completo *">
                                    <div class="d-flex gap-2">
                                        <input type="text" id="ncPhone" class="form-control form-control-sm" placeholder="Teléfono (para el recordatorio)">
                                        <button type="button" class="btn btn-sm btn-primary" id="ncSave">Guardar</button>
                                    </div>
                                </div>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Dónde / cuándo --}}
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body">
                        @if($single)
                            <input type="hidden" name="warehouse_id" id="warehouse" value="{{ $single->id }}">
                            <div class="small text-muted mb-3"><i class="bi bi-warehouse me-1"></i>Sale de <strong>{{ $single->name }}</strong></div>
                        @else
                            <label for="warehouse" class="form-label fw-semibold small">Almacén de donde sale</label>
                            <select name="warehouse_id" id="warehouse" class="form-select mb-3" data-no-search>
                                @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" {{ (int) old('warehouse_id', $defaultWarehouse) === $w->id ? 'selected' : '' }}>{{ $w->name }}</option>
                                @endforeach
                            </select>
                        @endif
                        <label for="due_date" class="form-label fw-semibold small">Devolver hasta</label>
                        <input type="date" name="due_date" id="due_date" class="form-control mb-1"
                               value="{{ old('due_date', today()->addDay()->toDateString()) }}" min="{{ today()->toDateString() }}">
                        <div class="form-text mb-3">Pasada esta fecha, el préstamo se marca como vencido.</div>
                        <label for="notes" class="form-label fw-semibold small">Nota</label>
                        <input type="text" name="notes" id="notes" class="form-control" maxlength="1000" value="{{ old('notes') }}" placeholder="Ej. para la moto de don Juan">
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <label class="form-label fw-semibold small">Repuestos <span class="text-danger">*</span></label>
                        <div class="position-relative mb-3">
                            <input type="search" id="productSearch" class="form-control" placeholder="Buscar repuesto por nombre o código" autocomplete="off">
                            <div id="productResults" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index:20;max-height:320px;overflow:auto;"></div>
                        </div>
                        <div id="cartEmpty" class="text-center text-muted small py-4 border rounded-3">
                            <i class="bi bi-wrench-adjustable fs-3 d-block mb-1"></i>Busca y agrega los repuestos que se lleva.
                        </div>
                        <div id="cart" class="list-group"></div>
                    </div>
                    <div class="card-footer bg-white d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary px-4" id="btnSave"><i class="bi bi-check2 me-1"></i>Registrar préstamo</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
(function () {
    'use strict';
    const URLS = {
        borrowers: @json(route('loans.borrowers')),
        products:  @json(route('loans.products')),
        newClient: @json(route('clients.quick-store')),
    };
    const CSRF = @json(csrf_token());
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
    const getJson = url => fetch(url, { headers: { 'Accept': 'application/json' } }).then(r => r.json());

    // ── Quién ──────────────────────────────────────────────────────
    const bType = document.getElementById('borrowerType'), bId = document.getElementById('borrowerId');
    const bSearch = document.getElementById('borrowerSearch'), bResults = document.getElementById('borrowerResults');
    const bChosen = document.getElementById('borrowerChosen'), bBox = document.getElementById('borrowerSearchBox');

    function chooseBorrower(b) {
        bType.value = b.type; bId.value = b.id;
        document.getElementById('borrowerName').textContent = b.name;
        document.getElementById('borrowerDetail').textContent = (b.detail || '') + (b.phone ? ' · ' + b.phone : '');
        bChosen.classList.remove('d-none'); bBox.classList.add('d-none'); bResults.classList.add('d-none');
    }
    document.getElementById('borrowerChange').addEventListener('click', function () {
        bType.value = ''; bId.value = '';
        bChosen.classList.add('d-none'); bBox.classList.remove('d-none'); bSearch.value = ''; bSearch.focus();
    });
    const searchBorrowers = debounce(function () {
        getJson(URLS.borrowers + '?q=' + encodeURIComponent(bSearch.value)).then(function (res) {
            const list = res.data || [];
            bResults.innerHTML = list.length ? list.map((b, i) =>
                '<button type="button" class="list-group-item list-group-item-action py-2" data-i="' + i + '">' +
                '<i class="bi ' + (b.type === 'mechanic' ? 'bi-tools text-warning' : 'bi-person text-primary') + ' me-2"></i>' +
                '<span class="fw-semibold">' + esc(b.name) + '</span> <span class="small text-muted">' + esc(b.detail) + '</span></button>').join('')
                : '<div class="list-group-item small text-muted">Sin resultados. Regístralo como cliente nuevo.</div>';
            bResults.classList.remove('d-none');
            bResults.onclick = e => { const it = e.target.closest('[data-i]'); if (it) chooseBorrower(list[+it.dataset.i]); };
        });
    }, 250);
    bSearch.addEventListener('input', searchBorrowers);
    bSearch.addEventListener('focus', searchBorrowers);

    document.getElementById('ncSave')?.addEventListener('click', function () {
        const name = document.getElementById('ncName').value.trim();
        if (!name) { document.getElementById('ncName').focus(); return; }
        const btn = this; btn.disabled = true;
        fetch(URLS.newClient, {
            method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ full_name: name, phone: document.getElementById('ncPhone').value.trim() || null }),
        }).then(r => r.json()).then(function (d) {
            if (!d.ok) throw new Error(d.message || 'No se pudo guardar el cliente.');
            chooseBorrower({ type: 'client', id: d.client.id, name: d.client.full_name, detail: 'Cliente nuevo', phone: document.getElementById('ncPhone').value.trim() });
            bootstrap.Collapse.getOrCreateInstance(document.getElementById('newClientBox')).hide();
        }).catch(e => window.showToast?.(e.message, 'danger')).finally(() => btn.disabled = false);
    });

    // ── Repuestos ──────────────────────────────────────────────────
    const wh = document.getElementById('warehouse');
    const pSearch = document.getElementById('productSearch'), pResults = document.getElementById('productResults');
    const cart = document.getElementById('cart'), cartEmpty = document.getElementById('cartEmpty');
    let lines = [];   // [{id, name, code, stock, location, qty}]

    function renderCart() {
        cartEmpty.classList.toggle('d-none', lines.length > 0);
        cart.innerHTML = lines.map((l, i) =>
            '<div class="list-group-item d-flex align-items-center gap-2 py-2">' +
            '<div class="me-auto" style="min-width:0;"><div class="fw-semibold small text-truncate">' + esc(l.name) + '</div>' +
            '<div class="text-muted" style="font-size:.75rem;">' + (l.code ? esc(l.code) + ' · ' : '') + 'Stock: ' + l.stock +
            (l.location ? ' · <i class="bi bi-geo-alt-fill text-danger"></i>' + esc(l.location) : '') + '</div></div>' +
            '<input type="hidden" name="items[' + i + '][product_id]" value="' + l.id + '">' +
            '<input type="number" name="items[' + i + '][quantity]" class="form-control form-control-sm text-center" style="width:74px;" min="1" max="' + l.stock + '" value="' + l.qty + '" data-q="' + i + '">' +
            '<button type="button" class="btn btn-sm btn-light border text-danger" data-del="' + i + '" title="Quitar"><i class="bi bi-x-lg"></i></button></div>').join('');
    }
    cart.addEventListener('input', e => { if (e.target.dataset.q !== undefined) lines[+e.target.dataset.q].qty = e.target.value; });
    cart.addEventListener('click', e => { const b = e.target.closest('[data-del]'); if (b) { lines.splice(+b.dataset.del, 1); renderCart(); } });

    const searchProducts = debounce(function () {
        const q = pSearch.value.trim();
        if (q.length < 2) { pResults.classList.add('d-none'); return; }
        getJson(URLS.products + '?warehouse_id=' + wh.value + '&q=' + encodeURIComponent(q)).then(function (res) {
            const list = res.data || [];
            pResults.innerHTML = list.length ? list.map((p, i) =>
                '<button type="button" class="list-group-item list-group-item-action py-2 d-flex justify-content-between gap-2" data-i="' + i + '"' + (p.stock <= 0 ? ' disabled' : '') + '>' +
                '<span style="min-width:0;"><span class="fw-semibold small">' + esc(p.name) + '</span><br><span class="text-muted" style="font-size:.75rem;">' +
                (p.code ? esc(p.code) : '') + (p.location ? ' · <i class="bi bi-geo-alt-fill text-danger"></i>' + esc(p.location) : '') + '</span></span>' +
                '<span class="small text-nowrap ' + (p.stock <= 0 ? 'text-danger' : 'text-muted') + '">' + (p.stock <= 0 ? 'Sin stock' : 'Stock ' + p.stock) + '</span></button>').join('')
                : '<div class="list-group-item small text-muted">No se encontró el repuesto.</div>';
            pResults.classList.remove('d-none');
            pResults.onclick = function (e) {
                const it = e.target.closest('[data-i]'); if (!it) return;
                const p = list[+it.dataset.i];
                const ex = lines.find(l => l.id === p.id);
                if (ex) ex.qty = Math.min(p.stock, (+ex.qty || 0) + 1);
                else lines.push({ id: p.id, name: p.name, code: p.code, stock: p.stock, location: p.location, qty: 1 });
                renderCart(); pSearch.value = ''; pResults.classList.add('d-none'); pSearch.focus();
            };
        });
    }, 250);
    pSearch.addEventListener('input', searchProducts);
    wh?.addEventListener('change', function () {
        if (lines.length && confirm('Cambiaste de almacén: se vacía la lista de repuestos. ¿Continuar?')) { lines = []; renderCart(); }
    });

    // Volvió con error: restaurar lo elegido.
    const oldBorrower = @json($oldBorrower);
    if (oldBorrower) chooseBorrower(oldBorrower); else { bType.value = ''; bId.value = ''; }
    lines = @json($oldLines);
    renderCart();

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#borrowerSearchBox')) bResults.classList.add('d-none');
        if (!e.target.closest('#productSearch') && !e.target.closest('#productResults')) pResults.classList.add('d-none');
    });

    // Validación nativa antes del submit (el spinner global no queda trabado).
    document.getElementById('btnSave').addEventListener('click', function () {
        bSearch.setCustomValidity(bId.value ? '' : 'Elige quién se lleva el repuesto.');
        pSearch.setCustomValidity(lines.length ? '' : 'Agrega al menos un repuesto.');
        if (!bId.value) { bBox.classList.remove('d-none'); }
    });
    bSearch.addEventListener('input', () => bSearch.setCustomValidity(''));
    pSearch.addEventListener('input', () => pSearch.setCustomValidity(''));
})();
</script>
@endpush
@endsection
