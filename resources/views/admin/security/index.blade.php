@extends('layouts.app')
@section('title', 'Seguridad')
@section('page')
@php
    $activeBlocks = $blocked->filter(fn ($b) => $b->isActive())->count();
    $tabs = [
        'blocked'  => ['IPs bloqueadas',       'bi-slash-circle',   $activeBlocks],
        'attempts' => ['Intentos de ingreso',  'bi-key',            $attempts->count()],
        'trusted'  => ['IPs de confianza',     'bi-shield-check',   $trusted->count()],
    ];
    $browserOf = function (?string $ua) {
        if (!$ua) return '—';
        if (stripos($ua, 'Dart') !== false) return 'App Rodex';
        $os = 'Otro';
        foreach (['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Mac OS' => 'Mac', 'Linux' => 'Linux'] as $k => $v) {
            if (stripos($ua, $k) !== false) { $os = $v; break; }
        }
        $br = 'Navegador';
        if (stripos($ua, 'Edg') !== false) $br = 'Edge';
        elseif (stripos($ua, 'Firefox') !== false) $br = 'Firefox';
        elseif (stripos($ua, 'Chrome') !== false || stripos($ua, 'CriOS') !== false) $br = 'Chrome';
        elseif (stripos($ua, 'Safari') !== false) $br = 'Safari';
        return $br . ' · ' . $os;
    };
@endphp
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1 fw-bold fs-4"><i class="bi bi-shield-lock me-2 text-dark"></i>Seguridad</h1>
            <p class="text-muted mb-0 small">Quién intenta entrar al sistema, qué conexiones están bloqueadas y cuáles son de confianza.</p>
        </div>
        <div class="d-flex align-items-center gap-2 bg-white border rounded-pill px-3 py-1 shadow-sm small">
            <i class="bi bi-geo-alt text-muted"></i>
            <span class="text-muted">Tu IP:</span>
            <code class="fw-semibold" id="myIpText">{{ $myIp }}</code>
            <button type="button" class="btn btn-sm btn-light border py-0 px-2" id="copyIpBtn" title="Copiar mi IP"><i class="bi bi-clipboard"></i></button>
        </div>
    </div>

    @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if($sharedIp)
    <div class="alert alert-warning border-0 shadow-sm d-flex flex-column flex-md-row gap-2 align-items-md-center justify-content-between">
        <div>
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>{{ $sharedIp->users }}</strong> usuarios distintos entraron desde la misma IP (<code>{{ $sharedIp->ip }}</code>) en las últimas 24 h.
            Si tu sistema está detrás de Cloudflare u otro intermediario, el servidor podría estar viendo la IP del intermediario y no la de cada persona: bloquearla dejaría fuera a todos.
            Pide a tu técnico configurar <code>TRUSTED_PROXIES</code> en el .env. Si es la red de tu oficina, márcala como IP de confianza.
        </div>
        @unless(in_array($sharedIp->ip, $trustedIps))
        <form method="POST" action="{{ route('security.trust') }}" class="flex-shrink-0">
            @csrf
            <input type="hidden" name="ip" value="{{ $sharedIp->ip }}">
            <input type="hidden" name="label" value="Red compartida">
            <button class="btn btn-sm btn-warning text-nowrap"><i class="bi bi-shield-check me-1"></i>Marcar como de confianza</button>
        </form>
        @endunless
    </div>
    @endif

    @if($kpis['auto_24h'] > 0)
    <div class="alert alert-danger border-0 shadow-sm">
        <i class="bi bi-shield-exclamation me-2"></i>
        Hubo <strong>{{ $kpis['auto_24h'] }}</strong> {{ $kpis['auto_24h'] == 1 ? 'bloqueo automático' : 'bloqueos automáticos' }} en las últimas 24 h: alguien intentó adivinar contraseñas.
        <a href="{{ route('security.index', ['tab' => 'blocked']) }}" class="alert-link ms-1">Ver IPs bloqueadas</a>
    </div>
    @endif

    {{-- KPIs --}}
    <div class="row g-2 mb-3">
        @foreach([
            ['Intentos fallidos (24 h)',   $kpis['fails_24h'],     'text-danger',  'bi-x-octagon'],
            ['IPs bloqueadas ahora',       $kpis['active_blocks'], 'text-dark',    'bi-slash-circle'],
            ['Bloqueos automáticos (24 h)', $kpis['auto_24h'],     'text-warning', 'bi-robot'],
            ['Accesos rechazados',         $kpis['rejected'],      'text-secondary','bi-door-closed'],
        ] as [$label, $val, $cls, $icon])
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
                <div class="small {{ $cls }}" style="font-size:.7rem;"><i class="bi {{ $icon }} me-1"></i>{{ mb_strtoupper($label) }}</div>
                <div class="fw-bold fs-4">{{ number_format($val, 0, ',', '.') }}</div>
            </div></div>
        </div>
        @endforeach
    </div>

    {{-- Cómo funciona --}}
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <a class="d-flex justify-content-between align-items-center text-decoration-none text-dark fw-semibold small" data-bs-toggle="collapse" href="#howItWorks" role="button" aria-expanded="false" aria-controls="howItWorks">
                <span><i class="bi bi-info-circle me-2 text-primary"></i>¿Cómo funciona la protección?</span>
                <i class="bi bi-chevron-down"></i>
            </a>
            <div class="collapse" id="howItWorks">
                <ul class="small text-muted mt-2 mb-1 ps-3">
                    <li class="mb-1">Si alguien falla la contraseña de un usuario <strong>{{ $limits['per_login'] }}</strong> veces, debe esperar 5 minutos.</li>
                    <li class="mb-1">Si desde una misma conexión (IP) fallan <strong>{{ $limits['per_ip'] }}</strong> intentos, debe esperar 5 minutos.</li>
                    <li class="mb-1">Si una IP acumula <strong>{{ $limits['auto_fails'] }}</strong> intentos fallidos o prueba <strong>{{ $limits['auto_users'] }}</strong> usuarios distintos en 24 h, queda bloqueada <strong>{{ $limits['auto_hours'] }}</strong> horas para todo el sistema (web y app).</li>
                    <li>Las IPs de confianza nunca se bloquean.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- Pestañas --}}
    <ul class="nav nav-pills small mb-3 flex-nowrap overflow-auto pb-1">
        @foreach($tabs as $key => [$label, $icon, $count])
        <li class="nav-item">
            <a class="nav-link text-nowrap {{ $tab === $key ? 'active' : '' }}" href="{{ route('security.index', ['tab' => $key]) }}">
                <i class="bi {{ $icon }} me-1"></i>{{ $label }}
                <span class="badge rounded-pill {{ $tab === $key ? 'bg-light text-dark' : 'bg-secondary' }} ms-1">{{ $count }}</span>
            </a>
        </li>
        @endforeach
    </ul>

    {{-- ===================== BLOQUEADAS ===================== --}}
    @if($tab === 'blocked')
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <h2 class="fs-6 fw-bold mb-3"><i class="bi bi-slash-circle me-2 text-danger"></i>Bloquear una IP</h2>
            <form method="POST" action="{{ route('security.block') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-3">
                    <label for="blk_ip" class="form-label small mb-1">IP</label>
                    <input type="text" name="ip" id="blk_ip" class="form-control @error('ip') is-invalid @enderror" required placeholder="Ej. 181.115.20.4" value="{{ old('ip') }}">
                    @error('ip')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-4">
                    <label for="blk_reason" class="form-label small mb-1">Motivo (opcional)</label>
                    <input type="text" name="reason" id="blk_reason" class="form-control" maxlength="255" placeholder="Ej. Intentos sospechosos" value="{{ old('reason') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label for="blk_hours" class="form-label small mb-1">Duración</label>
                    <select name="hours" id="blk_hours" class="form-select" data-no-search>
                        <option value="24" selected>24 horas</option>
                        <option value="168">7 días</option>
                        <option value="720">30 días</option>
                        <option value="0">Sin fecha de fin</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 d-grid">
                    <button class="btn btn-danger"><i class="bi bi-slash-circle me-1"></i>Bloquear</button>
                </div>
            </form>
            <div class="form-text">No puedes bloquear tu propia IP ({{ $myIp }}).</div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        @if($blocked->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bi bi-shield-check text-success" style="font-size:3rem;"></i>
            <p class="mb-0 mt-2">No hay IPs bloqueadas. ¡Todo tranquilo!</p>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr><th>IP</th><th>Motivo</th><th>Estado</th><th class="text-end">Accesos rechazados</th><th>Desde</th><th class="text-end">Acción</th></tr>
                </thead>
                <tbody>
                @foreach($blocked as $b)
                    @php $act = $b->isActive(); @endphp
                    <tr class="{{ $act ? '' : 'text-muted' }}">
                        <td class="text-nowrap">
                            <code class="{{ $act ? 'text-dark' : 'text-muted' }}">{{ $b->ip }}</code>
                            <span class="badge {{ $b->auto ? 'bg-warning text-dark' : 'bg-secondary' }} ms-1">{{ $b->auto ? 'Automático' : 'Manual' }}</span>
                        </td>
                        <td style="min-width:160px;">{{ $b->reason ?: '—' }}</td>
                        <td class="text-nowrap">
                            @if(!$act)
                                <span class="badge bg-light text-muted border">Vencido</span>
                            @elseif($b->blocked_until)
                                <span class="text-danger fw-semibold" title="{{ $b->blocked_until->diffForHumans() }}">Bloqueada hasta {{ $b->blocked_until->format('d/m/Y H:i') }}</span>
                            @else
                                <span class="text-danger fw-semibold">Sin fecha de fin</span>
                            @endif
                        </td>
                        <td class="text-end">{{ number_format($b->hits, 0, ',', '.') }}</td>
                        <td class="text-nowrap" title="{{ $b->created_at?->diffForHumans() }}">{{ $b->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('security.unblock', $b) }}" onsubmit="return confirm('¿Desbloquear la IP {{ $b->ip }}?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-success text-nowrap"><i class="bi bi-unlock me-1"></i>Desbloquear</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
    @endif

    {{-- ===================== INTENTOS ===================== --}}
    @if($tab === 'attempts')
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('security.index') }}" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="attempts">
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1" for="f_ip">IP</label>
                    <input type="text" id="f_ip" name="ip" class="form-control form-control-sm" value="{{ request('ip') }}" placeholder="Ej. 181.115.20.4">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1" for="f_login">Usuario o correo</label>
                    <input type="text" id="f_login" name="login" class="form-control form-control-sm" value="{{ request('login') }}" placeholder="Usuario o correo">
                </div>
                <div class="col-12 col-md-2">
                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="f_failed" name="failed" value="1" @checked(request('failed'))>
                        <label class="form-check-label small" for="f_failed">Solo fallidos</label>
                    </div>
                </div>
                <div class="col-12 col-md-4 d-flex gap-2 flex-wrap">
                    <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filtrar</button>
                    <a href="{{ route('security.index', ['tab' => 'attempts']) }}" class="btn btn-sm btn-light border">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        @if($attempts->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bi bi-search" style="font-size:2.5rem;"></i>
            <p class="mb-0 mt-2">Sin intentos registrados con estos filtros.</p>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr><th>Fecha</th><th>Resultado</th><th>Usuario intentado</th><th>IP</th><th>Canal</th><th>Navegador</th><th class="text-end"></th></tr>
                </thead>
                <tbody>
                @foreach($attempts as $a)
                    @php
                        $isMe = $a->ip === $myIp;
                        $isTrusted = in_array($a->ip, $trustedIps);
                        $isBlocked = in_array($a->ip, $blockedIps);
                    @endphp
                    <tr>
                        <td class="text-nowrap" title="{{ $a->created_at?->diffForHumans() }}">{{ $a->created_at?->format('d/m H:i') }}</td>
                        <td>
                            @if($a->success)<span class="badge bg-success">Correcto</span>
                            @else<span class="badge bg-danger">Fallido</span>@endif
                        </td>
                        <td>
                            <div class="text-break">{{ $a->login ?: '—' }}</div>
                            @if($a->user)<div class="text-muted" style="font-size:.75rem;">{{ $a->user->name }}</div>@endif
                        </td>
                        <td class="text-nowrap">
                            <code class="text-dark">{{ $a->ip }}</code>
                            @if($isMe)<span class="badge bg-primary" style="font-size:.65rem;">Tú</span>@endif
                            @if($isBlocked)<span class="badge bg-danger" style="font-size:.65rem;">Bloqueada</span>@endif
                            @if($isTrusted)<span class="badge bg-success" style="font-size:.65rem;">Confianza</span>@endif
                        </td>
                        <td class="text-nowrap">
                            @if($a->channel === 'api')<i class="bi bi-phone me-1"></i>App
                            @else<i class="bi bi-laptop me-1"></i>Web @endif
                        </td>
                        <td class="text-nowrap" title="{{ $a->user_agent }}">{{ $browserOf($a->user_agent) }}</td>
                        <td class="text-end">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-light border py-0" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-label="Acciones"><i class="bi bi-three-dots-vertical"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end small">
                                    <li><a class="dropdown-item" href="{{ route('security.index', ['tab' => 'attempts', 'ip' => $a->ip]) }}"><i class="bi bi-funnel me-2"></i>Filtrar por esta IP</a></li>
                                    @if(!$isMe && !$isTrusted && !$isBlocked)
                                    <li>
                                        <form method="POST" action="{{ route('security.block') }}">
                                            @csrf
                                            <input type="hidden" name="ip" value="{{ $a->ip }}">
                                            <input type="hidden" name="hours" value="24">
                                            <input type="hidden" name="reason" value="Desde intentos de inicio de sesión">
                                            <button class="dropdown-item text-danger"><i class="bi bi-slash-circle me-2"></i>Bloquear 24 h</button>
                                        </form>
                                    </li>
                                    @endif
                                    @if(!$isTrusted)
                                    <li>
                                        <form method="POST" action="{{ route('security.trust') }}">
                                            @csrf
                                            <input type="hidden" name="ip" value="{{ $a->ip }}">
                                            <button class="dropdown-item"><i class="bi bi-shield-check me-2"></i>Marcar de confianza</button>
                                        </form>
                                    </li>
                                    @endif
                                </ul>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white border-0 text-muted small">Se guardan los últimos 90 días.</div>
        @endif
    </div>
    @endif

    {{-- ===================== CONFIANZA ===================== --}}
    @if($tab === 'trusted')
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <p class="text-muted small mb-3"><i class="bi bi-info-circle me-1"></i>Las IPs de confianza (por ejemplo, la conexión de tu oficina) nunca se bloquean, aunque alguien se equivoque muchas veces la contraseña. El límite de 5 intentos por usuario sigue aplicando.</p>
            <form method="POST" action="{{ route('security.trust') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-3">
                    <label for="tr_ip" class="form-label small mb-1">IP</label>
                    <input type="text" name="ip" id="tr_ip" class="form-control @error('ip') is-invalid @enderror" required placeholder="Ej. 181.115.20.4" value="{{ old('ip') }}">
                </div>
                <div class="col-12 col-md-5">
                    <label for="tr_label" class="form-label small mb-1">Nombre (opcional)</label>
                    <input type="text" name="label" id="tr_label" class="form-control" maxlength="100" placeholder="Ej. Oficina central" value="{{ old('label') }}">
                </div>
                <div class="col-12 col-md-4 d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Agregar</button>
                    @unless(in_array($myIp, $trustedIps))
                    <button type="submit" class="btn btn-outline-secondary" form="trustMeForm"><i class="bi bi-person-check me-1"></i>Agregar mi IP actual ({{ $myIp }})</button>
                    @endunless
                </div>
            </form>
            @unless(in_array($myIp, $trustedIps))
            <form method="POST" action="{{ route('security.trust') }}" id="trustMeForm" class="d-none">
                @csrf
                <input type="hidden" name="ip" value="{{ $myIp }}">
                <input type="hidden" name="label" value="Mi conexión">
            </form>
            @endunless
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        @if($trusted->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bi bi-shield" style="font-size:2.5rem;"></i>
            <p class="mb-0 mt-2">Aún no hay IPs de confianza.</p>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light"><tr><th>Nombre</th><th>IP</th><th>Agregada</th><th class="text-end">Acción</th></tr></thead>
                <tbody>
                @foreach($trusted as $t)
                    <tr>
                        <td>{{ $t->label ?: '—' }}</td>
                        <td class="text-nowrap">
                            <code class="text-dark">{{ $t->ip }}</code>
                            @if($t->ip === $myIp)<span class="badge bg-primary" style="font-size:.65rem;">Tú</span>@endif
                        </td>
                        <td class="text-nowrap" title="{{ $t->created_at?->diffForHumans() }}">{{ $t->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('security.untrust', $t) }}" onsubmit="return confirm('¿Quitar la IP {{ $t->ip }} de las de confianza?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger text-nowrap"><i class="bi bi-x-lg me-1"></i>Quitar</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
document.getElementById('copyIpBtn')?.addEventListener('click', function () {
    var btn = this, ip = document.getElementById('myIpText').textContent.trim();
    var done = function () {
        btn.innerHTML = '<i class="bi bi-check2 text-success"></i>';
        setTimeout(function () { btn.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
    };
    if (navigator.clipboard) { navigator.clipboard.writeText(ip).then(done); }
});
</script>
@endpush
