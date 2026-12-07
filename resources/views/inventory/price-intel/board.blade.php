@extends('layouts.app')
@section('title', 'Tablero de mercado')
@section('page')
@php
    $co  = auth()->user()->getCurrentCompany();
    $sym = currency_symbol($co);
    $axisIcons = ['product' => 'bi-box-seam', 'competitor' => 'bi-shop', 'brand' => 'bi-award'];
    $daysVal = $days === null ? 'all' : (string) $days;
    $periods = ['30' => '30 d', '90' => '90 d', '180' => '180 d', '365' => '1 año', 'all' => 'Todo'];
    $showAll = request()->boolean('all');
    $qv  = request('q');
    $cqv = request('cq');
    $keep = ['q' => $qv, 'cq' => $cqv, 'all' => $showAll ? 1 : null];
    $mk = fn (array $o) => route('price-intel.board', array_filter(array_merge(['rows' => $rowAxis, 'cols' => $colAxis, 'days' => $daysVal], $keep, $o), fn ($v) => $v !== null && $v !== ''));
    $pos = function ($d) {
        if ($d === null) return null;
        if ($d > 3)  return ['hi', 'Tú +' . number_format(round($d), 0) . ' %', min(1, $d / 25)];
        if ($d < -3) return ['lo', 'Tú −' . number_format(round(abs($d)), 0) . ' %', min(1, abs($d) / 25)];
        return ['eq', 'Parejo', 0];
    };
    $fmt = fn ($v) => number_format((float) $v, 2);
@endphp

@push('styles')
<style>
    .pib-wrap { max-height: calc(100vh - 260px); min-height: 280px; overflow: auto; position: relative; }
    .pib-table { border-collapse: separate; border-spacing: 0; width: max-content; min-width: 100%; font-size: .85rem; }
    .pib-table th, .pib-table td { border-bottom: 1px solid #eef0f3; border-right: 1px solid #f1f3f5; background: #fff; }
    .pib-table thead th { position: sticky; top: 0; z-index: 3; background: #f8f9fb; vertical-align: bottom; padding: .5rem .6rem; min-width: 140px; max-width: 170px; font-weight: 600; }
    .pib-table thead th.pib-corner { left: 0; z-index: 5; min-width: 190px; max-width: 240px; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #6c757d; }
    .pib-table tbody th { position: sticky; left: 0; z-index: 2; background: #fff; padding: .45rem .7rem; min-width: 190px; max-width: 240px; text-align: left; font-weight: 600; box-shadow: 1px 0 0 #e5e7eb; }
    .pib-name { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pib-sub { display: block; font-weight: 400; font-size: .72rem; color: #8a94a0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pib-own { display: inline-block; margin-top: 2px; font-size: .7rem; font-weight: 500; color: #495057; background: #f1f3f5; border-radius: 10px; padding: 0 .45rem; }
    .pib-cell { position: relative; cursor: pointer; padding: .4rem .6rem; min-width: 140px; height: 66px; vertical-align: middle; transition: background .12s; }
    .pib-cell:focus-visible { outline: 2px solid #0d6efd; outline-offset: -2px; z-index: 1; }
    .pib-cell.hi { background: rgba(220,53,69, calc(.05 + var(--i, 0) * .13)); }
    .pib-cell.lo { background: rgba(25,135,84, calc(.05 + var(--i, 0) * .13)); }
    .pib-cell.eq { background: #f6f7f9; }
    .pib-cell.has-flag::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--flag, #adb5bd); }
    .pib-price { font-weight: 700; font-size: .98rem; line-height: 1.1; font-variant-numeric: tabular-nums; }
    .pib-price small { font-weight: 400; color: #6c757d; font-size: .68rem; }
    .pib-range { font-size: .68rem; color: #6c757d; font-variant-numeric: tabular-nums; }
    .pib-pill { display: inline-block; font-size: .68rem; font-weight: 600; border-radius: 10px; padding: 0 .4rem; margin-top: 2px; }
    .pib-pill.hi { background: #dc3545; color: #fff; } .pib-pill.lo { background: #198754; color: #fff; } .pib-pill.eq { background: #adb5bd; color: #fff; }
    .pib-ico { position: absolute; right: 5px; top: 4px; display: flex; gap: 5px; font-size: .68rem; color: #6c757d; align-items: center; }
    .pib-ico .badge { font-size: .62rem; padding: .15em .4em; }
    .pib-add { opacity: 0; color: #adb5bd; font-size: 1.1rem; transition: opacity .12s; }
    .pib-cell.empty { text-align: center; color: #ced4da; }
    .pib-cell.empty:hover .pib-add, .pib-cell.empty:focus .pib-add { opacity: 1; }
    .pib-cell.hl-row, .pib-cell.hl-col { box-shadow: inset 0 0 0 100px rgba(13,110,253,.045); }
    .pib-table tr.hl-row > th { background: #eef4ff; }
    .pib-table thead th.hl-col { background: #eef4ff; }
    .pib-cell.active { box-shadow: inset 0 0 0 2px #0d6efd; z-index: 1; }
    .pib-seg .btn { font-size: .78rem; padding: .2rem .6rem; }
    .pib-legend { font-size: .72rem; color: #6c757d; display: flex; flex-wrap: wrap; gap: .35rem .9rem; align-items: center; }
    .pib-dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 4px; vertical-align: -1px; }
    .pib-kpi .v { font-size: 1.35rem; font-weight: 700; line-height: 1.1; }
    .pib-kpi .l { font-size: .72rem; color: #6c757d; }
    /* Panel */
    #pibPanel { width: 440px; max-width: 100vw; }
    @media (max-width: 575.98px) { #pibPanel { width: 100% !important; } .pib-wrap { max-height: calc(100vh - 220px); } .pib-table thead th.pib-corner, .pib-table tbody th { min-width: 130px; max-width: 150px; } }
    #pibPanel .pib-sec { padding: .85rem 1rem; border-bottom: 1px solid #eef0f3; }
    #pibPanel .pib-sec-t { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: #8a94a0; font-weight: 600; margin-bottom: .5rem; }
    .pib-flagchip { border: 1px solid #dee2e6; background: #fff; border-radius: 16px; padding: .15rem .65rem; font-size: .78rem; cursor: pointer; }
    .pib-flagchip:hover { background: #f8f9fa; }
    .pib-flagchip.on { color: #fff; border-color: transparent; }
    .pib-obs { display: flex; gap: .6rem; padding: .5rem 0; border-bottom: 1px dashed #eef0f3; }
    .pib-obs:last-child { border-bottom: 0; }
    .pib-thumb { width: 44px; height: 44px; object-fit: cover; border-radius: 6px; cursor: pointer; border: 1px solid #e5e7eb; flex: none; }
    .pib-avatar { width: 30px; height: 30px; border-radius: 50%; color: #fff; font-size: .7rem; font-weight: 700; display: flex; align-items: center; justify-content: center; flex: none; }
    .pib-cm { display: flex; gap: .55rem; padding: .5rem 0; }
    .pib-cm .pib-del { opacity: 0; transition: opacity .12s; }
    .pib-cm:hover .pib-del, .pib-cm .pib-del.confirm, .pib-cm .pib-del:focus { opacity: 1; }
    .pib-cm.done .pib-body { text-decoration: line-through; opacity: .55; }
    .pib-body { white-space: pre-wrap; word-break: break-word; font-size: .86rem; }
    .pib-composer { border-top: 1px solid #e5e7eb; padding: .6rem .8rem; background: #fff; }
    .pib-composer textarea { resize: none; overflow: hidden; max-height: 140px; }
    .pib-skel { height: 14px; border-radius: 6px; background: linear-gradient(90deg,#eef0f3 25%,#f8f9fa 50%,#eef0f3 75%); background-size: 200% 100%; animation: pibsk 1.2s infinite; margin-bottom: .7rem; }
    @keyframes pibsk { to { background-position: -200% 0; } }
    .pib-results { position: absolute; z-index: 20; left: 0; right: 0; top: 100%; background: #fff; border: 1px solid #dee2e6; border-radius: 8px; box-shadow: 0 6px 18px rgba(0,0,0,.12); max-height: 220px; overflow: auto; }
    .pib-results button { display: block; width: 100%; text-align: left; border: 0; background: none; padding: .4rem .7rem; font-size: .85rem; }
    .pib-results button:hover, .pib-results button:focus { background: #eef4ff; }
    #pibToasts { position: fixed; right: 1rem; bottom: 1rem; z-index: 2000; display: flex; flex-direction: column; gap: .5rem; }
    .pib-toast { background: #212529; color: #fff; padding: .55rem .9rem; border-radius: 8px; font-size: .86rem; box-shadow: 0 6px 18px rgba(0,0,0,.25); max-width: 320px; animation: pibin .18s ease-out; }
    .pib-toast.err { background: #dc3545; }
    @keyframes pibin { from { opacity: 0; transform: translateY(8px); } }
</style>
@endpush

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-grid-3x3-gap me-2 text-dark"></i>Tablero de mercado</h1>
            <p class="text-muted mb-0 small">Cruza productos, competidores y marcas. Toca una celda para ver el historial, etiquetar, comentar o registrar un precio.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('price-intel.index') }}" class="btn btn-light border"><i class="bi bi-bell me-1"></i>Ver alertas</a>
            @if($canCapture)
            <button type="button" class="btn btn-primary" id="pibNewBtn"><i class="bi bi-plus-lg me-1"></i>Registrar precio</button>
            @endif
        </div>
    </div>

    {{-- KPIs --}}
    <div class="row g-2 mb-3">
        @foreach([
            ['Precios registrados', $stats['prices'], 'bi-tags'],
            ['Tiendas', $stats['competitors'], 'bi-shop'],
            ['Productos con precio', $stats['products'], 'bi-box-seam'],
            ['Tareas pendientes', $stats['open_tasks'], 'bi-check2-square'],
        ] as [$l, $v, $ic])
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3 pib-kpi d-flex align-items-center gap-3">
                <i class="bi {{ $ic }} fs-4 text-secondary"></i>
                <div><div class="v">{{ number_format($v) }}</div><div class="l">{{ $l }}</div></div>
            </div></div>
        </div>
        @endforeach
    </div>

    {{-- Controles --}}
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('price-intel.board') }}" id="pibForm" class="row g-2 align-items-end">
                <input type="hidden" name="days" value="{{ $daysVal }}">
                <div class="col-auto">
                    <label class="form-label small text-muted mb-0" for="pibRows">Filas</label>
                    <select name="rows" id="pibRows" class="form-select form-select-sm" data-no-search>
                        @foreach($axes as $k => $a)<option value="{{ $k }}" @selected($rowAxis === $k)>{{ $a[1] }}</option>@endforeach
                    </select>
                </div>
                <div class="col-auto pb-1">
                    <a href="{{ $mk(['rows' => $colAxis, 'cols' => $rowAxis]) }}" class="btn btn-sm btn-light border" title="Intercambiar filas y columnas" aria-label="Intercambiar filas y columnas"><i class="bi bi-arrow-left-right"></i></a>
                </div>
                <div class="col-auto">
                    <label class="form-label small text-muted mb-0" for="pibCols">Columnas</label>
                    <select name="cols" id="pibCols" class="form-select form-select-sm" data-no-search>
                        @foreach($axes as $k => $a)<option value="{{ $k }}" @selected($colAxis === $k)>{{ $a[1] }}</option>@endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <span class="form-label small text-muted mb-0 d-block">Periodo</span>
                    <div class="btn-group pib-seg" role="group" aria-label="Periodo">
                        @foreach($periods as $k => $lbl)
                        <a href="{{ $mk(['days' => $k]) }}" class="btn btn-outline-secondary {{ $daysVal === (string) $k ? 'active' : '' }}" @if($daysVal === (string) $k) aria-current="true" @endif>{{ $lbl }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="col-12 col-sm">
                    <label class="form-label small text-muted mb-0" for="pibQ">Buscar {{ mb_strtolower($axes[$rowAxis][1]) }}</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" name="q" id="pibQ" class="form-control" value="{{ $qv }}" placeholder="Filas…">
                    </div>
                </div>
                <div class="col-12 col-sm-auto">
                    <label class="form-label small text-muted mb-0" for="pibCq">Buscar columna</label>
                    <input type="search" name="cq" id="pibCq" class="form-control form-control-sm" value="{{ $cqv }}" placeholder="Columnas…" style="min-width:150px;">
                </div>
                <div class="col-auto pb-1">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" name="all" value="1" id="pibAll" @checked($showAll)>
                        <label class="form-check-label small" for="pibAll">Mostrar también sin datos</label>
                    </div>
                </div>
            </form>
            <div class="pib-legend mt-2 pt-2 border-top">
                <span><span class="pib-dot" style="background:#dc3545"></span>Más caro que la tienda</span>
                <span><span class="pib-dot" style="background:#adb5bd"></span>Parejo (±3 %)</span>
                <span><span class="pib-dot" style="background:#198754"></span>Más barato</span>
                <span class="text-body-secondary">|</span>
                @foreach($flags as $fk => $f)
                <span><span class="pib-dot" style="background:var(--bs-{{ $f[1] }})"></span>{{ $f[0] }}</span>
                @endforeach
            </div>
        </div>
    </div>

    @if($cols_total > $cols->count())
    <div class="alert alert-info border-0 shadow-sm py-2 small"><i class="bi bi-info-circle me-1"></i>Mostrando {{ $cols->count() }} de {{ number_format($cols_total) }} columnas: usa el buscador de columnas para acotar.</div>
    @endif

    @if($rows->count() === 0)
    <div class="card border-0 shadow-sm"><div class="card-body text-center py-5">
        <i class="bi bi-graph-up-arrow display-3 text-secondary opacity-50"></i>
        <h5 class="mt-3 mb-1">Todavía no hay precios de la competencia en este periodo</h5>
        <p class="text-muted small mb-3">Registra lo que cobran otras tiendas para comparar contra tus precios.</p>
        <div class="d-flex gap-2 justify-content-center flex-wrap">
            @if($canCapture)<button type="button" class="btn btn-primary" id="pibNewBtn2"><i class="bi bi-plus-lg me-1"></i>Registrar el primer precio</button>@endif
            @if($daysVal !== 'all')<a href="{{ $mk(['days' => 'all']) }}" class="btn btn-light border">Ver todo el historial</a>@endif
        </div>
    </div></div>
    @else
    <div class="card border-0 shadow-sm">
        <div class="pib-wrap" id="pibWrap">
            <table class="pib-table" id="pibTable">
                <thead>
                    <tr>
                        <th class="pib-corner" scope="col">{{ $axes[$rowAxis][1] }} \ {{ $axes[$colAxis][1] }}</th>
                        @foreach($cols as $ci => $c)
                        <th scope="col" data-ci="{{ $ci }}" title="{{ $c['name'] }}">
                            <span class="pib-name">{{ $c['name'] }}</span>
                            @if(!empty($c['sub']))<span class="pib-sub">{{ $c['sub'] }}</span>@endif
                            @if($colAxis === 'product' && $c['price'] !== null)<span class="pib-own">Tú: {{ $sym }} {{ $fmt($c['price']) }}</span>@endif
                        </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $ri => $r)
                    <tr data-ri="{{ $ri }}">
                        <th scope="row" title="{{ $r['name'] }}">
                            <span class="pib-name">{{ $r['name'] }}</span>
                            @if(!empty($r['sub']))<span class="pib-sub">{{ $r['sub'] }}</span>@endif
                            @if($rowAxis === 'product' && $r['price'] !== null)<span class="pib-own">Tú: {{ $sym }} {{ $fmt($r['price']) }}</span>@endif
                        </th>
                        @foreach($cols as $ci => $c)
                        @php
                            $g = $grid[$r['id'] . '|' . $c['id']] ?? null;
                            $has = $g && ($g['n'] ?? 0) > 0;
                            $p = $has ? $pos($g['diff_pct'] ?? null) : null;
                            $fl = $g['flag'] ?? null;
                            $cls = $has ? ($p ? $p[0] : '') : 'empty';
                            if ($fl && isset($flags[$fl])) $cls .= ' has-flag';
                            $label = $r['name'] . ' × ' . $c['name'];
                            $sty = ($p ? '--i:' . round($p[2], 2) . ';' : '') . ($fl && isset($flags[$fl]) ? '--flag:var(--bs-' . $flags[$fl][1] . ')' : '');
                        @endphp
                        <td class="pib-cell {{ $cls }}" tabindex="0" role="button" data-r="{{ $r['id'] }}" data-c="{{ $c['id'] }}" data-ci="{{ $ci }}" aria-label="{{ $label }}"
                            @if($sty) style="{{ $sty }}" @endif
                            @if($has) title="Último: {{ \Carbon\Carbon::parse($g['last_at'])->format('d/m') }}{{ $fl && isset($flags[$fl]) ? ' · ' . $flags[$fl][0] : '' }}" @elseif($fl && isset($flags[$fl])) title="{{ $flags[$fl][0] }}" @endif>
                            @if($g && ($has || ($g['comments'] ?? 0) > 0 || ($g['open_tasks'] ?? 0) > 0 || $fl))
                                <span class="pib-ico">
                                    @if($has && !empty($g['photo']))<i class="bi bi-camera" title="Con foto"></i>@endif
                                    @if(($g['comments'] ?? 0) > 0)<span title="Comentarios"><i class="bi bi-chat-left-text"></i> {{ $g['comments'] }}</span>@endif
                                    @if(($g['open_tasks'] ?? 0) > 0)<span class="badge text-bg-warning" title="Tareas pendientes"><i class="bi bi-check2-square"></i> {{ $g['open_tasks'] }}</span>@endif
                                </span>
                            @endif
                            @if($has)
                                <div class="pib-price">@if($g['n'] > 1 && $g['min'] != $g['max'])<small>desde </small>@endif{{ $fmt($g['min']) }}</div>
                                @if($g['n'] > 1 && $g['min'] != $g['max'])<div class="pib-range">hasta {{ $fmt($g['max']) }}</div>@endif
                                @if($p)<span class="pib-pill {{ $p[0] }}">{{ $p[1] }}</span>@endif
                            @elseif($g)
                                <span class="text-muted small">Solo notas</span>
                            @elseif($canCapture)
                                <i class="bi bi-plus-lg pib-add"></i>
                            @else
                                —
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</div>

{{-- Panel lateral --}}
<div class="offcanvas offcanvas-end" tabindex="-1" id="pibPanel" aria-labelledby="pibPanelTitle">
    <div class="offcanvas-header border-bottom py-2">
        <div class="flex-grow-1 min-w-0" id="pibPanelTitle"></div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar panel"></button>
    </div>
    <div class="offcanvas-body p-0 d-flex flex-column">
        <div class="flex-grow-1 overflow-auto" id="pibBody"></div>
        <div class="pib-composer d-none" id="pibComposer">
            <textarea class="form-control form-control-sm" id="pibCmText" rows="1" placeholder="Escribe un comentario o una tarea…" aria-label="Nuevo comentario"></textarea>
            <div class="d-flex align-items-center justify-content-between mt-2">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="pibCmTask">
                    <label class="form-check-label small" for="pibCmTask"><i class="bi bi-check2-square me-1"></i>Es tarea</label>
                </div>
                <button type="button" class="btn btn-sm btn-primary" id="pibCmSend"><i class="bi bi-send me-1"></i>Enviar</button>
            </div>
            <div class="text-muted" style="font-size:.68rem;">Ctrl + Enter para enviar</div>
        </div>
    </div>
</div>

<div id="pibToasts" aria-live="polite"></div>

@include('partials.photo-viewer')

@push('scripts')
<script>
(function () {
    const SYM = @json($sym);
    const CSRF = @json(csrf_token());
    const CAN = @json((bool) $canCapture);
    const FLAGS = @json($flags);
    const COMPETITORS = @json($competitors->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values());
    const BRANDS = @json($brands->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values());
    const URLS = {
        cell: @json(route('price-intel.board.cell')),
        flag: @json(route('price-intel.board.flag')),
        products: @json(route('price-intel.board.products')),
        obs: @json(route('price-intel.observations.store')),
        cmStore: @json(route('price-intel.board.comments.store')),
        cmToggle: @json(route('price-intel.board.comments.toggle', '__ID__')),
        cmDestroy: @json(route('price-intel.board.comments.destroy', '__ID__')),
    };
    const ROW_AXIS = @json($rowAxis), COL_AXIS = @json($colAxis);
    const AX_ICON = { product: 'bi-box-seam', competitor: 'bi-shop', brand: 'bi-award' };
    const NF = new Intl.NumberFormat('es', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money = v => SYM + ' ' + NF.format(v);
    const $ = (s, r) => (r || document).querySelector(s);
    const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const todayStr = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

    /* ---------- Toast ---------- */
    function toast(msg, err) {
        const t = document.createElement('div');
        t.className = 'pib-toast' + (err ? ' err' : '');
        t.textContent = msg;
        $('#pibToasts').appendChild(t);
        setTimeout(() => t.remove(), err ? 5000 : 2800);
    }

    /* ---------- Fetch ---------- */
    async function api(url, method, body) {
        const opts = { method: method || 'GET', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' } };
        if (body) { if (!(body instanceof FormData)) { opts.headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); } opts.body = body; }
        let res, json = null;
        try { res = await fetch(url, opts); } catch (e) { toast('Sin conexión con el servidor', true); throw e; }
        try { json = await res.json(); } catch (e) { json = null; }
        if (!res.ok) {
            const err = new Error((json && json.message) || ('Error ' + res.status));
            err.status = res.status; err.json = json;
            if (res.status !== 422 || !json || !json.errors) toast(err.message, true);
            throw err;
        }
        return json;
    }

    /* ---------- Controles ---------- */
    const form = $('#pibForm');
    const selR = $('#pibRows'), selC = $('#pibCols');
    selR.addEventListener('change', () => { if (selC.value === selR.value) selC.value = ROW_AXIS; form.submit(); });
    selC.addEventListener('change', () => { if (selC.value === selR.value) selR.value = COL_AXIS; form.submit(); });
    $('#pibAll').addEventListener('change', () => form.submit());
    ['#pibQ', '#pibCq'].forEach(s => $(s).addEventListener('change', () => form.submit()));

    /* ---------- Scroll tras recarga ---------- */
    const wrap = $('#pibWrap');
    function saveScroll() { sessionStorage.setItem('pibScroll', JSON.stringify({ y: window.scrollY, l: wrap ? wrap.scrollLeft : 0, t: wrap ? wrap.scrollTop : 0, u: location.href })); }
    try {
        const s = JSON.parse(sessionStorage.getItem('pibScroll') || 'null');
        if (s && s.u === location.href) { requestAnimationFrame(() => { window.scrollTo(0, s.y); if (wrap) { wrap.scrollLeft = s.l; wrap.scrollTop = s.t; } }); }
        sessionStorage.removeItem('pibScroll');
    } catch (e) {}

    /* ---------- Resaltado cruz ---------- */
    const table = $('#pibTable');
    let hl = null;
    if (table) {
        table.addEventListener('mouseover', e => {
            const td = e.target.closest('.pib-cell'); if (td === hl) return;
            clearHl(); hl = td; if (!td) return;
            td.parentElement.classList.add('hl-row');
            $$('.pib-cell[data-ci="' + td.dataset.ci + '"], thead th[data-ci="' + td.dataset.ci + '"]', table).forEach(x => x.classList.add('hl-col'));
            $$('.pib-cell', td.parentElement).forEach(x => x.classList.add('hl-row'));
        });
        table.addEventListener('mouseleave', () => { clearHl(); hl = null; });
        function clearHl() { $$('.hl-row, .hl-col', table).forEach(x => x.classList.remove('hl-row', 'hl-col')); }
        table.addEventListener('click', e => { const td = e.target.closest('.pib-cell'); if (td && !e.target.closest('[data-photos]')) openCell(td); });
        table.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { const td = e.target.closest('.pib-cell'); if (td) { e.preventDefault(); openCell(td); } } });
    }

    /* ---------- Panel ---------- */
    const panelEl = $('#pibPanel');
    const panel = bootstrap.Offcanvas.getOrCreateInstance(panelEl);
    const body = $('#pibBody'), titleEl = $('#pibPanelTitle'), composer = $('#pibComposer');
    let dims = {}, data = null, dirty = false, activeTd = null, free = false, loadSeq = 0;

    panelEl.addEventListener('hidden.bs.offcanvas', () => {
        if (activeTd) { activeTd.classList.remove('active'); activeTd = null; }
        if (dirty) { saveScroll(); location.reload(); }
    });
    panelEl.addEventListener('shown.bs.offcanvas', () => { const f = $('#pibRegPrice'); if (f) f.focus(); });

    function dimsQuery() { return Object.keys(dims).map(k => 'dims[' + k + ']=' + encodeURIComponent(dims[k])).join('&'); }
    function dimsBody() { const o = {}; Object.keys(dims).forEach(k => o[k] = Number(dims[k])); return { dims: o }; }
    function dimsObj() { return { dims: Object.assign({}, dims) }; }

    function openCell(td) {
        if (activeTd) activeTd.classList.remove('active');
        activeTd = td; td.classList.add('active');
        free = false; dims = {};
        dims[ROW_AXIS] = td.dataset.r; dims[COL_AXIS] = td.dataset.c;
        titleEl.innerHTML = '<div class="fw-semibold small text-truncate">' + esc(td.getAttribute('aria-label')) + '</div>';
        body.innerHTML = skeleton(); composer.classList.add('d-none');
        panel.show();
        load();
    }

    function openFree() {
        if (activeTd) { activeTd.classList.remove('active'); activeTd = null; }
        free = true; dims = {}; data = null;
        titleEl.innerHTML = '<div class="fw-semibold"><i class="bi bi-plus-circle me-2"></i>Registrar precio</div>';
        composer.classList.add('d-none');
        body.innerHTML = '<div id="pibSecReg" class="pib-sec"></div>';
        renderReg(true);
        panel.show();
    }
    ['#pibNewBtn', '#pibNewBtn2'].forEach(s => { const b = $(s); if (b) b.addEventListener('click', openFree); });

    function skeleton() { return '<div class="p-3"><div class="pib-skel w-75"></div><div class="pib-skel w-50"></div><div class="pib-skel"></div><div class="pib-skel w-100" style="height:60px"></div><div class="pib-skel w-75"></div></div>'; }

    async function load() {
        const seq = ++loadSeq;
        try {
            const j = await api(URLS.cell + '?' + dimsQuery());
            if (seq !== loadSeq) return;
            data = j; renderAll(true);
        } catch (e) { if (seq === loadSeq) body.innerHTML = '<div class="p-4 text-center text-muted"><i class="bi bi-exclamation-triangle fs-3"></i><p class="small mt-2">No se pudo cargar la celda.</p><button class="btn btn-sm btn-light border" data-act="retry">Reintentar</button></div>'; }
    }

    function dimLabel(k) { return data.dims[k] ? data.dims[k].name : ''; }

    function renderAll(first) {
        const names = Object.keys(data.dims).map(k => '<span class="d-inline-flex align-items-center gap-1 text-truncate"><i class="bi ' + AX_ICON[k] + ' text-secondary"></i><span class="text-truncate">' + esc(data.dims[k].name) + '</span></span>');
        titleEl.innerHTML = '<div class="fw-semibold small d-flex flex-wrap align-items-center gap-1">' + names.join('<span class="text-muted">×</span>') + '</div>';
        if (first || !$('#pibSecSummary')) {
            body.innerHTML = '<div id="pibSecSummary" class="pib-sec"></div><div id="pibSecFlag" class="pib-sec"></div><div id="pibSecPrices" class="pib-sec"></div>' +
                (CAN ? '<div id="pibSecReg" class="pib-sec"></div>' : '') + '<div id="pibSecComments" class="pib-sec"></div>';
            if (CAN) renderReg(false);
        }
        renderSummary(); renderFlag(); renderPrices(); renderComments();
        composer.classList.toggle('d-none', !CAN);
        regRefreshProduct();
    }

    function pill(d) {
        if (d === null || d === undefined) return '';
        if (d > 3) return '<span class="pib-pill hi">Tú +' + Math.round(d) + ' %</span>';
        if (d < -3) return '<span class="pib-pill lo">Tú −' + Math.round(Math.abs(d)) + ' %</span>';
        return '<span class="pib-pill eq">Parejo</span>';
    }

    function renderSummary() {
        const s = data.summary, p = data.product;
        let h = '<div class="pib-sec-t">Resumen</div>';
        if (!s || !s.n) {
            h += '<div class="text-muted small"><i class="bi bi-emoji-smile me-1"></i>Sin precios en esta celda todavía.' + (p ? ' Tu precio: <strong>' + money(p.price) + '</strong>.' : '') + '</div>';
        } else {
            h += '<div class="d-flex align-items-center gap-3 flex-wrap">';
            if (p) h += '<div><div class="text-muted" style="font-size:.7rem">Tu precio</div><div class="fw-bold fs-5">' + money(p.price) + '</div></div>';
            h += '<div><div class="text-muted" style="font-size:.7rem">Competencia ' + (s.n > 1 && s.min !== s.max ? 'desde' : '') + '</div><div class="fw-bold fs-5">' + money(s.min) + '</div></div>';
            h += '<div>' + pill(s.diff_pct) + '</div></div>';
            if (s.n > 1 && s.min !== s.max) h += '<div class="text-muted small mt-1">Rango ' + money(s.min) + ' – ' + money(s.max) + ' · ' + s.n + ' registros</div>';
        }
        $('#pibSecSummary').innerHTML = h;
    }

    function renderFlag() {
        let h = '<div class="pib-sec-t">Etiqueta</div><div class="d-flex flex-wrap gap-1">';
        const cur = data.flag;
        if (!CAN) {
            h += cur && FLAGS[cur] ? '<span class="badge text-bg-' + FLAGS[cur][1] + '">' + esc(FLAGS[cur][0]) + '</span>' : '<span class="text-muted small">Sin etiqueta</span>';
        } else {
            Object.keys(FLAGS).forEach(k => {
                const on = cur === k;
                h += '<button type="button" class="pib-flagchip' + (on ? ' on bg-' + FLAGS[k][1] : '') + '" data-act="flag" data-flag="' + esc(k) + '" aria-pressed="' + on + '">' + esc(FLAGS[k][0]) + '</button>';
            });
            if (cur) h += '<button type="button" class="btn btn-sm btn-link text-muted py-0" data-act="flag" data-flag="">Quitar</button>';
        }
        $('#pibSecFlag').innerHTML = h + '</div>';
    }

    function relDate(d) {
        if (!d) return '';
        const a = new Date(d + 'T00:00:00'), n = new Date(); n.setHours(0, 0, 0, 0);
        const diff = Math.round((n - a) / 86400000);
        if (diff <= 0) return 'hoy'; if (diff === 1) return 'ayer'; if (diff < 30) return 'hace ' + diff + ' d';
        const p = d.split('-'); return p[2] + '/' + p[1] + '/' + p[0];
    }

    function obsHtml(o) {
        const showProd = !data.dims.product, showBrand = o.brand;
        let h = '<div class="pib-obs">';
        if (o.photo_url) h += '<img class="pib-thumb" src="' + esc(o.photo_url) + '" alt="Foto" loading="lazy" data-photos=\'' + esc(JSON.stringify([o.photo_url])) + '\' data-photo-title="' + esc(o.product + ' · ' + o.competitor) + '">';
        h += '<div class="flex-grow-1 min-w-0"><div class="d-flex justify-content-between gap-2"><div class="small fw-semibold text-truncate">' + esc(o.competitor) + '</div><div class="fw-bold">' + money(o.price) + '</div></div>';
        h += '<div class="text-muted" style="font-size:.74rem">';
        if (showProd) h += esc(o.product) + ' · ';
        if (showBrand) h += '<span class="badge text-bg-light border me-1">' + esc(o.brand) + '</span>';
        h += esc(relDate(o.date)) + (o.user ? ' · ' + esc(o.user) : '') + '</div>';
        if (o.notes) h += '<div class="small mt-1 text-body-secondary">' + esc(o.notes) + '</div>';
        return h + '</div></div>';
    }

    function renderPrices() {
        let h = '<div class="pib-sec-t">Precios</div>';
        if (!data.latest.length) h += '<div class="text-muted small">Aún no hay precios registrados aquí.</div>';
        else h += data.latest.map(obsHtml).join('');
        if (data.history.length > data.latest.length) h += '<details class="mt-2"><summary class="small text-primary" style="cursor:pointer">Ver historial (' + data.history.length + ')</summary><div class="mt-2">' + data.history.map(obsHtml).join('') + '</div></details>';
        const prev = $('#pibSecPrices details');
        const wasOpen = prev && prev.open;
        $('#pibSecPrices').innerHTML = h;
        if (wasOpen) { const d = $('#pibSecPrices details'); if (d) d.open = true; }
    }

    const COLORS = ['#0d6efd', '#6f42c1', '#d63384', '#fd7e14', '#198754', '#0dcaf0', '#6610f2', '#20c997', '#dc3545', '#6c757d'];
    function colorFor(n) { let h = 0; for (const c of String(n)) h = (h * 31 + c.charCodeAt(0)) >>> 0; return COLORS[h % COLORS.length]; }

    function renderComments() {
        let h = '<div class="pib-sec-t">Comentarios y tareas</div>';
        if (!data.comments.length) h += '<div class="text-muted small"><i class="bi bi-chat-left me-1"></i>Sin comentarios. Deja una nota para tu equipo.</div>';
        data.comments.forEach(c => {
            h += '<div class="pib-cm' + (c.done ? ' done' : '') + '"><div class="pib-avatar" style="background:' + colorFor(c.user) + '">' + esc(c.initials) + '</div><div class="flex-grow-1 min-w-0">';
            h += '<div class="d-flex align-items-center gap-2"><span class="small fw-semibold">' + esc(c.user) + '</span><span class="text-muted" style="font-size:.7rem">' + esc(c.ago) + '</span>';
            if (c.mine && CAN) h += '<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-auto pib-del" data-act="del" data-id="' + c.id + '" aria-label="Borrar comentario"><i class="bi bi-trash"></i></button>';
            h += '</div><div class="d-flex gap-2">';
            if (c.is_task) h += '<input type="checkbox" class="form-check-input mt-1 flex-none" data-act="toggle" data-id="' + c.id + '"' + (c.done ? ' checked' : '') + (CAN ? '' : ' disabled') + ' aria-label="Tarea hecha">';
            h += '<div class="pib-body">' + esc(c.body) + '</div></div></div></div>';
        });
        $('#pibSecComments').innerHTML = h;
    }

    /* ---------- Acciones del panel (delegación) ---------- */
    async function applyCell(promise) {
        try { data = await promise; dirty = true; renderAll(false); } catch (e) { /* toast ya mostrado */ }
    }

    panelEl.addEventListener('click', e => {
        const t = e.target.closest('[data-act]'); if (!t) return;
        const act = t.dataset.act;
        if (act === 'retry') { body.innerHTML = skeleton(); load(); }
        else if (act === 'flag') applyCell(api(URLS.flag, 'POST', Object.assign(dimsBody(), { flag: t.dataset.flag })));
        else if (act === 'del') {
            if (!t.classList.contains('confirm')) { t.classList.add('confirm'); t.innerHTML = '<i class="bi bi-trash"></i> ¿Seguro?'; setTimeout(() => { if (t.isConnected) { t.classList.remove('confirm'); t.innerHTML = '<i class="bi bi-trash"></i>'; } }, 3000); return; }
            applyCell(api(URLS.cmDestroy.replace('__ID__', t.dataset.id), 'DELETE'));
        }
        else if (act === 'regtoggle') { const f = $('#pibRegForm'); f.classList.toggle('d-none'); t.classList.toggle('d-none', !f.classList.contains('d-none')); if (!f.classList.contains('d-none')) $('#pibRegPrice').focus(); }
        else if (act === 'regcancel') { $('#pibRegForm').classList.add('d-none'); const b = $('#pibRegOpen'); if (b) b.classList.remove('d-none'); }
    });
    panelEl.addEventListener('change', e => {
        const t = e.target.closest('[data-act="toggle"]'); if (!t) return;
        applyCell(api(URLS.cmToggle.replace('__ID__', t.dataset.id), 'PATCH'));
    });

    /* ---------- Comentarios: composer ---------- */
    const cmText = $('#pibCmText');
    const grow = () => { cmText.style.height = 'auto'; cmText.style.height = Math.min(cmText.scrollHeight, 140) + 'px'; };
    cmText.addEventListener('input', grow);
    async function sendComment() {
        const txt = cmText.value.trim(); if (!txt) { cmText.focus(); return; }
        const btn = $('#pibCmSend'); btn.disabled = true;
        try {
            data = await api(URLS.cmStore, 'POST', Object.assign(dimsBody(), { body: txt, is_task: $('#pibCmTask').checked ? 1 : 0 }));
            cmText.value = ''; $('#pibCmTask').checked = false; grow(); dirty = true; renderAll(false);
            toast('Comentario agregado');
            body.scrollTop = body.scrollHeight;
        } catch (e) {} finally { btn.disabled = false; }
    }
    $('#pibCmSend').addEventListener('click', sendComment);
    cmText.addEventListener('keydown', e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); sendComment(); } });

    /* ---------- Registrar precio ---------- */
    let reg = { productId: null, ownPrice: null };
    function renderReg(open) {
        const box = $('#pibSecReg'); if (!box || !CAN) return;
        const d = data ? data.dims : {};
        reg = { productId: d.product ? d.product.id : null, ownPrice: data && data.product ? Number(data.product.price) : null };
        let h = '<div class="pib-sec-t">Registrar precio</div>';
        h += '<button type="button" class="btn btn-outline-primary btn-sm w-100' + (open ? ' d-none' : '') + '" id="pibRegOpen" data-act="regtoggle"><i class="bi bi-plus-lg me-1"></i>Registrar un precio nuevo</button>';
        h += '<form id="pibRegForm" class="' + (open ? '' : 'd-none') + '" novalidate>';
        if (d.product) h += '<div class="mb-2"><label class="form-label small mb-0">Producto</label><div class="fw-semibold small">' + esc(d.product.name) + '</div></div>';
        else h += '<div class="mb-2 position-relative"><label class="form-label small mb-0" for="pibRegProd">Producto</label><input type="search" class="form-control form-control-sm" id="pibRegProd" autocomplete="off" placeholder="Buscar producto…"><div class="pib-results d-none" id="pibRegRes"></div><div class="invalid-feedback d-block" data-err="product_id"></div></div>';
        if (d.competitor) h += '<div class="mb-2"><label class="form-label small mb-0">Tienda</label><div class="fw-semibold small">' + esc(d.competitor.name) + '</div></div>';
        else h += '<div class="mb-2"><label class="form-label small mb-0" for="pibRegComp">Tienda</label><select class="form-select form-select-sm" id="pibRegComp" data-no-search><option value="">Selecciona…</option>' + COMPETITORS.map(c => '<option value="' + c.id + '">' + esc(c.name) + '</option>').join('') + '</select><div class="invalid-feedback d-block" data-err="competitor_id"></div></div>';
        if (d.brand) h += '<div class="mb-2"><label class="form-label small mb-0">Marca</label><div class="fw-semibold small">' + esc(d.brand.name) + '</div></div>';
        else h += '<div class="mb-2"><label class="form-label small mb-0" for="pibRegBrand">Marca</label><select class="form-select form-select-sm" id="pibRegBrand" data-no-search><option value="">Marca del producto</option>' + BRANDS.map(b => '<option value="' + b.id + '">' + esc(b.name) + '</option>').join('') + '</select><div class="invalid-feedback d-block" data-err="brand_id"></div></div>';
        h += '<div class="row g-2 mb-2"><div class="col-6"><label class="form-label small mb-0" for="pibRegPrice">Precio</label><div class="input-group input-group-sm"><span class="input-group-text">' + esc(SYM) + '</span><input type="number" step="0.01" min="0" inputmode="decimal" class="form-control" id="pibRegPrice"></div><div class="invalid-feedback d-block" data-err="price"></div></div>';
        h += '<div class="col-6"><label class="form-label small mb-0" for="pibRegDate">Fecha</label><input type="date" class="form-control form-control-sm" id="pibRegDate" value="' + todayStr() + '" max="' + todayStr() + '"><div class="invalid-feedback d-block" data-err="observed_at"></div></div></div>';
        h += '<div class="small text-muted mb-2" id="pibRegLive"></div>';
        h += '<div class="mb-2"><label class="form-label small mb-0" for="pibRegNotes">Nota (opcional)</label><input type="text" class="form-control form-control-sm" id="pibRegNotes" maxlength="500"><div class="invalid-feedback d-block" data-err="notes"></div></div>';
        h += '<div class="mb-3"><label class="form-label small mb-0" for="pibRegPhoto">Foto (opcional)</label><input type="file" class="form-control form-control-sm" id="pibRegPhoto" accept="image/*" capture="environment"><div class="invalid-feedback d-block" data-err="photo"></div></div>';
        h += '<div class="d-flex gap-2"><button type="submit" class="btn btn-primary btn-sm flex-grow-1" id="pibRegSave"><i class="bi bi-check-lg me-1"></i>Guardar precio</button>' + (free ? '' : '<button type="button" class="btn btn-light border btn-sm" data-act="regcancel">Cancelar</button>') + '</div></form>';
        box.innerHTML = h;
        bindReg();
    }

    function regRefreshProduct() {
        if (data && data.product) { reg.productId = data.product.id; reg.ownPrice = Number(data.product.price); }
        regLive();
    }

    function regLive() {
        const el = $('#pibRegLive'); if (!el) return;
        const p = parseFloat($('#pibRegPrice').value);
        if (reg.ownPrice !== null && reg.ownPrice !== undefined && p > 0) {
            const d = (reg.ownPrice - p) / p * 100;
            el.innerHTML = 'Tú ' + money(reg.ownPrice) + ' · estás <strong class="' + (d > 3 ? 'text-danger' : d < -3 ? 'text-success' : '') + '">' + (d > 0 ? '+' : d < 0 ? '−' : '') + Math.abs(Math.round(d)) + ' %</strong>';
        } else if (reg.ownPrice !== null && reg.ownPrice !== undefined) el.textContent = 'Tu precio: ' + money(reg.ownPrice);
        else el.textContent = '';
    }

    function bindReg() {
        const form = $('#pibRegForm');
        $('#pibRegPrice').addEventListener('input', regLive);
        const prod = $('#pibRegProd');
        if (prod) {
            const res = $('#pibRegRes'); let timer = null;
            prod.addEventListener('input', () => {
                reg.productId = null; reg.ownPrice = null; regLive();
                clearTimeout(timer);
                const q = prod.value.trim(); if (q.length < 1) { res.classList.add('d-none'); return; }
                timer = setTimeout(async () => {
                    try {
                        const bid = dims.brand ? '&brand_id=' + encodeURIComponent(dims.brand) : '';
                        const list = await api(URLS.products + '?q=' + encodeURIComponent(q) + bid);
                        res.innerHTML = list.length ? list.map(p => '<button type="button" data-id="' + p.id + '" data-price="' + (p.price ?? '') + '" data-brand="' + (p.brand_id ?? '') + '" data-name="' + esc(p.name) + '">' + esc(p.name) + ' <span class="text-muted small">' + (p.price != null ? money(p.price) : '') + '</span></button>').join('') : '<div class="p-2 small text-muted">Sin resultados</div>';
                        res.classList.remove('d-none');
                    } catch (e) {}
                }, 250);
            });
            res.addEventListener('click', e => {
                const b = e.target.closest('button[data-id]'); if (!b) return;
                reg.productId = b.dataset.id; reg.ownPrice = b.dataset.price !== '' ? Number(b.dataset.price) : null;
                prod.value = b.dataset.name; res.classList.add('d-none'); regLive(); $('#pibRegPrice').focus();
            });
        }
        form.addEventListener('submit', async e => {
            e.preventDefault();
            $$('[data-err]', form).forEach(x => x.textContent = '');
            const fd = new FormData();
            const set = (k, v) => { if (v !== undefined && v !== null && v !== '') fd.append(k, v); };
            set('product_id', reg.productId);
            fd.append('source_type', 'competitor');
            set('competitor_id', dims.competitor || ($('#pibRegComp') ? $('#pibRegComp').value : ''));
            set('brand_id', dims.brand || ($('#pibRegBrand') ? $('#pibRegBrand').value : ''));
            set('price', $('#pibRegPrice').value);
            set('observed_at', $('#pibRegDate').value);
            set('notes', $('#pibRegNotes').value.trim());
            const ph = $('#pibRegPhoto').files[0]; if (ph) fd.append('photo', ph);
            const btn = $('#pibRegSave'); btn.disabled = true;
            try {
                await api(URLS.obs, 'POST', fd);
                toast('Precio registrado'); dirty = true;
                if (free) { panel.hide(); return; }
                const j = await api(URLS.cell + '?' + dimsQuery()); data = j; renderAll(true);
            } catch (err) {
                if (err.status === 422 && err.json && err.json.errors) {
                    Object.keys(err.json.errors).forEach(k => { const t = $('[data-err="' + k + '"]', form); if (t) t.textContent = err.json.errors[k][0]; });
                    toast(err.json.message || 'Revisa los campos', true);
                }
            } finally { if (btn.isConnected) btn.disabled = false; }
        });
    }
})();
</script>
@endpush
@endsection
