@php
    $nbCount = 0;
    try {
        $nbCount = (int) \App\Services\Notifications\NotificationCenter::forCurrentUser()->badgeCount();
    } catch (\Throwable $e) {
        $nbCount = 0;
    }
@endphp
<div class="dropdown nb-wrap" id="nbWrap">
    <button class="btn btn-icon position-relative" type="button" id="nbBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside"
            aria-expanded="false" aria-haspopup="true" title="Notificaciones" aria-label="Notificaciones">
        <i class="bi bi-bell"></i>
        <span class="nb-badge {{ $nbCount > 0 ? '' : 'd-none' }}" id="nbBadge" aria-live="polite">{{ $nbCount > 9 ? '9+' : $nbCount }}</span>
    </button>
    <div class="dropdown-menu dropdown-menu-end nb-panel shadow border-0 p-0" id="nbPanel" aria-labelledby="nbBtn">
        <div class="nb-head">
            <div class="fw-bold">Notificaciones</div>
            <div class="nb-tabs" role="tablist">
                <button type="button" class="nb-tab active" data-nb-tab="alerts" role="tab" aria-selected="true">Avisos <span class="nb-pill" id="nbAlertsCount">0</span></button>
                <button type="button" class="nb-tab" data-nb-tab="updates" role="tab" aria-selected="false">Novedades <span class="nb-pill" id="nbUpdatesCount">0</span></button>
            </div>
        </div>
        <div class="nb-body" id="nbBody" aria-live="polite"></div>
        <div class="nb-foot d-none" id="nbFoot">
            <a href="{{ route('notifications.updates') }}">Ver todas las novedades <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
</div>

@once
@push('styles')
<style>
    /* Globo chico en la esquina, POR FUERA del botón, para no tapar la campana */
    #nbBtn > i{font-size:1.1rem}
    .nb-badge{position:absolute;top:-6px;right:-6px;min-width:10px;height:15px;padding:0 3px;border-radius:8px;background:#dc3545;color:#fff;font-size:9px;font-weight:700;line-height:15px;text-align:center;border:2px solid #fff;box-sizing:content-box;pointer-events:none;letter-spacing:-.02em;box-shadow:0 1px 3px rgba(0,0,0,.18)}
    .nb-panel{width:380px;max-width:calc(100vw - 16px);max-height:70vh;overflow:hidden;border-radius:14px;flex-direction:column}
    .nb-panel.show{display:flex}
    .nb-head{padding:12px 14px 10px;border-bottom:1px solid rgba(0,0,0,.07);flex:0 0 auto}
    .nb-tabs{display:flex;gap:6px;margin-top:8px}
    .nb-tab{border:0;background:rgba(0,0,0,.05);color:#495057;border-radius:999px;padding:4px 12px;font-size:.8rem;font-weight:600;display:inline-flex;align-items:center;gap:6px;transition:background .15s}
    .nb-tab:hover{background:rgba(0,0,0,.09)}
    .nb-tab.active{background:#212529;color:#fff}
    .nb-pill{background:rgba(0,0,0,.12);border-radius:999px;font-size:.7rem;padding:0 6px;min-width:18px;text-align:center}
    .nb-tab.active .nb-pill{background:rgba(255,255,255,.25)}
    .nb-tab .nb-pill.has{background:#dc3545;color:#fff}
    .nb-body{overflow-y:auto;flex:1 1 auto;min-height:120px}
    .nb-item{display:flex;gap:12px;align-items:center;padding:11px 14px;text-decoration:none;color:inherit;transition:background .15s;border-bottom:1px solid rgba(0,0,0,.05)}
    a.nb-item:hover{background:rgba(0,0,0,.04);color:inherit}
    .nb-ico{flex:0 0 38px;width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.05rem}
    .nb-ico.danger,.nb-cnt.danger{background:rgba(220,53,69,.12);color:#dc3545}
    .nb-ico.warning,.nb-cnt.warning{background:rgba(255,193,7,.2);color:#b78103}
    .nb-ico.info,.nb-cnt.info{background:rgba(13,110,253,.12);color:#0d6efd}
    .nb-txt{flex:1 1 auto;min-width:0;line-height:1.25}
    .nb-txt .t{font-weight:600;font-size:.9rem}
    .nb-txt .s{font-size:.78rem;color:#6c757d}
    .nb-cnt{flex:0 0 auto;border-radius:999px;font-size:.75rem;font-weight:700;padding:2px 9px}
    .nb-upd{padding:11px 14px;border-bottom:1px solid rgba(0,0,0,.05);position:relative}
    .nb-upd.unread{background:rgba(13,110,253,.06)}
    .nb-upd.unread::before{content:"";position:absolute;left:5px;top:18px;width:7px;height:7px;border-radius:50%;background:#0d6efd}
    .nb-upd .meta{display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-size:.72rem;color:#6c757d;margin-bottom:3px}
    .nb-upd .t{font-weight:700;font-size:.9rem;line-height:1.25}
    .nb-upd .b{font-size:.8rem;color:#6c757d;white-space:pre-line;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;margin-top:2px}
    .nb-empty{text-align:center;padding:34px 20px;color:#6c757d}
    .nb-empty i{font-size:2.6rem;display:block;margin-bottom:6px}
    .nb-foot{border-top:1px solid rgba(0,0,0,.07);padding:9px 14px;text-align:center;font-size:.85rem;font-weight:600;flex:0 0 auto}
    .nb-foot a{text-decoration:none}
    .nb-skel{padding:12px 14px;display:flex;gap:12px;align-items:center}
    .nb-skel i{width:38px;height:38px;border-radius:50%;background:#e9ecef;flex:0 0 38px}
    .nb-skel b{display:block;height:10px;border-radius:5px;background:#e9ecef;margin:5px 0;animation:nbp 1.2s infinite ease-in-out}
    @keyframes nbp{0%,100%{opacity:1}50%{opacity:.4}}
    @media (max-width:575.98px){
        .nb-wrap{position:static}
        .nb-panel{position:fixed!important;left:8px!important;right:8px!important;top:58px!important;width:auto;max-width:none;transform:none!important}
    }
</style>
@endpush

@push('scripts')
<script>
(function () {
    var wrap = document.getElementById('nbWrap');
    if (!wrap) return;
    var CSRF = @json(csrf_token());
    var URL_INDEX = @json(route('notifications.index'));
    var URL_SEEN = @json(route('notifications.seen'));
    var btn = document.getElementById('nbBtn');
    var panel = document.getElementById('nbPanel');
    var body = document.getElementById('nbBody');
    var foot = document.getElementById('nbFoot');
    var badge = document.getElementById('nbBadge');
    var cAlerts = document.getElementById('nbAlertsCount');
    var cUpdates = document.getElementById('nbUpdatesCount');
    var KINDS = {
        feature: ['Nueva función', 'primary', 'bi-stars'],
        improvement: ['Mejora', 'success', 'bi-arrow-up-circle'],
        fix: ['Corrección', 'secondary', 'bi-wrench-adjustable']
    };
    var data = null, tab = 'alerts', open = false, total = {{ (int) $nbCount }};

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function setBadge(n) {
        total = Math.max(0, n);
        badge.textContent = total > 9 ? '9+' : total;
        badge.classList.toggle('d-none', total === 0);
    }
    function sev(a) {
        var s = a.severity || a.color;
        return (s === 'danger' || s === 'warning' || s === 'info') ? s : 'info';
    }
    function skeleton() {
        var row = '<div class="nb-skel"><i></i><div class="flex-grow-1"><b style="width:60%"></b><b style="width:90%"></b></div></div>';
        body.innerHTML = row + row + row;
        foot.classList.add('d-none');
    }
    function counts() {
        var n = data.alerts ? data.alerts.length : 0;
        cAlerts.textContent = n;
        cAlerts.classList.toggle('has', n > 0);
        var u = data.unread_updates || 0;
        cUpdates.textContent = u;
        cUpdates.classList.toggle('has', u > 0);
    }
    function render() {
        if (!data) return;
        document.querySelectorAll('[data-nb-tab]').forEach(function (b) {
            var on = b.getAttribute('data-nb-tab') === tab;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        var html = '';
        if (tab === 'alerts') {
            var al = data.alerts || [];
            if (!al.length) {
                html = '<div class="nb-empty"><i class="bi bi-check2-circle text-success"></i><div class="fw-semibold text-body">Todo en orden</div><div class="small">No hay nada pendiente por ahora.</div></div>';
            } else {
                al.forEach(function (a) {
                    var s = sev(a);
                    var inner = '<span class="nb-ico ' + s + '"><i class="bi ' + esc(a.icon || 'bi-bell') + '"></i></span>' +
                        '<span class="nb-txt"><div class="t">' + esc(a.title) + '</div><div class="s">' + esc(a.text) + '</div></span>' +
                        (a.count ? '<span class="nb-cnt ' + s + '">' + esc(a.count) + '</span>' : '');
                    html += a.url ? '<a class="nb-item" href="' + esc(a.url) + '">' + inner + '</a>' : '<div class="nb-item">' + inner + '</div>';
                });
            }
            foot.classList.add('d-none');
        } else {
            var ups = data.updates || [];
            if (!ups.length) {
                html = '<div class="nb-empty"><i class="bi bi-megaphone"></i><div>Aún no hay novedades.</div></div>';
            } else {
                ups.forEach(function (u) {
                    var k = KINDS[u.kind] || KINDS.feature;
                    html += '<div class="nb-upd' + (u.unread ? ' unread' : '') + '">' +
                        '<div class="meta"><span class="badge text-bg-' + k[1] + '"><i class="bi ' + k[2] + ' me-1"></i>' + esc(u.kind_label || k[0]) + '</span>' +
                        (u.version ? '<span>v' + esc(u.version) + '</span>' : '') + '<span>' + esc(u.ago) + '</span></div>' +
                        '<div class="t">' + esc(u.title) + '</div>' +
                        (u.body ? '<div class="b">' + esc(u.body) + '</div>' : '') + '</div>';
                });
            }
            foot.classList.remove('d-none');
        }
        body.innerHTML = html;
    }
    function fail() {
        body.innerHTML = '<div class="nb-empty"><i class="bi bi-wifi-off"></i><div class="small">No se pudieron cargar las notificaciones. <a href="#" data-nb-retry>Reintentar</a></div></div>';
        foot.classList.add('d-none');
    }
    function load(showSkeleton) {
        if (showSkeleton) skeleton();
        return fetch(URL_INDEX, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                data = d;
                counts();
                setBadge((d.alerts ? d.alerts.length : 0) + (d.unread_updates || 0));
                if (open) {
                    if (showSkeleton) tab = (d.alerts && d.alerts.length) ? 'alerts' : ((d.unread_updates || 0) > 0 ? 'updates' : 'alerts');
                    render();
                    if (tab === 'updates') markSeen();
                }
            })
            .catch(function () { if (open) fail(); });
    }
    function markSeen() {
        if (!data || !(data.unread_updates > 0)) return;
        var n = data.unread_updates;
        fetch(URL_SEEN, {method: 'POST', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function () {
                data.unread_updates = 0;
                cUpdates.textContent = '0';
                cUpdates.classList.remove('has');
                setBadge(total - n);
            })
            .catch(function () {});
    }

    wrap.addEventListener('show.bs.dropdown', function () { open = true; load(true); });
    wrap.addEventListener('hidden.bs.dropdown', function () { open = false; });
    panel.addEventListener('click', function (e) {
        var t = e.target.closest('[data-nb-tab]');
        if (t) {
            tab = t.getAttribute('data-nb-tab');
            render();
            if (tab === 'updates') markSeen();
            return;
        }
        if (e.target.closest('[data-nb-retry]')) {
            e.preventDefault();
            load(true);
        }
    });
    setInterval(function () {
        if (document.visibilityState === 'visible' && !open) load(false);
    }, 300000);
})();
</script>
@endpush
@endonce
