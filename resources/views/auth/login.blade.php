@extends('layouts.auth')

@section('title', 'Acceso · ' . config('brand.name'))

@section('content')
<div class="auth-container">
    <div class="auth-card">
        <div class="auth-header">
            <img class="brand-logo" src="{{ asset(config('brand.logo')) }}" alt="{{ config('brand.name') }}">
            <h1 class="brand-name">{{ config('brand.name') }}</h1>
            <p>Accede al sistema de gestión</p>
        </div>

        @if($errors->any())
            <div class="alert alert-danger" id="loginAlert">
                <i class="bi bi-exclamation-triangle"></i>
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="alert alert-warning d-none" id="loginLockMsg" role="status" aria-live="polite">
            <i class="bi bi-hourglass-split"></i>
            Por seguridad, espera <strong id="loginLockTime">5:00</strong> para volver a intentar.
        </div>

        <form action="{{ route('login.store') }}" method="POST" id="loginForm">
            @csrf

            <div class="form-group">
                <label for="email" class="form-label">Usuario o Email</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input type="text" id="email" name="email" class="form-control @error('email') is-invalid @enderror"
                           placeholder="usuario o correo@ejemplo.com" value="{{ old('email') }}"
                           autocomplete="username" required>
                </div>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Contraseña</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror"
                           placeholder="••••••••" minlength="6" autocomplete="current-password" required>
                </div>
            </div>

            <div class="remember-me">
                <input type="checkbox" id="remember" name="remember" value="1">
                <label for="remember" style="margin: 0; cursor: pointer;">Recuerda mi información</label>
            </div>

            <button type="submit" class="btn btn-login" id="loginBtn">
                <i class="bi bi-box-arrow-in-right"></i> Iniciar Sesión
            </button>
        </form>


    </div>
</div>
@endsection

@push('scripts')
<script>
/*
 * Freno de intentos: mientras dure la espera, el formulario no envía nada
 * (botón y campos desactivados con cuenta regresiva). La hora de desbloqueo se
 * guarda en el navegador, así recargar la página no la salta. Además, al enviar
 * se desactiva el botón para que un doble clic no mande dos peticiones.
 */
(function () {
    const KEY = 'rodexLoginLockUntil';
    const form = document.getElementById('loginForm');
    const btn = document.getElementById('loginBtn');
    const msg = document.getElementById('loginLockMsg');
    const time = document.getElementById('loginLockTime');
    const alertBox = document.getElementById('loginAlert');
    const fields = form.querySelectorAll('input:not([type=hidden])');
    const btnHtml = btn.innerHTML;
    const serverWait = @json((int) session('login_wait', 0));

    if (serverWait > 0) {
        localStorage.setItem(KEY, String(Date.now() + serverWait * 1000));
    }

    let timer = null;
    const fmt = s => Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
    const left = () => Math.ceil(((parseInt(localStorage.getItem(KEY), 10) || 0) - Date.now()) / 1000);

    function setLocked(on, secs) {
        btn.disabled = on;
        fields.forEach(f => { f.readOnly = on; if (f.type === 'checkbox') f.disabled = on; });
        msg.classList.toggle('d-none', !on);
        if (alertBox) alertBox.classList.toggle('d-none', on); // el aviso con contador reemplaza al error
        btn.innerHTML = on ? '<i class="bi bi-hourglass-split"></i> Espera ' + fmt(secs) : btnHtml;
        if (on) time.textContent = fmt(secs);
    }

    function tick() {
        const s = left();
        if (s > 0) {
            setLocked(true, s);
            return;
        }
        clearInterval(timer); timer = null;
        localStorage.removeItem(KEY);
        setLocked(false, 0);
        document.getElementById('password').focus();
    }

    if (left() > 0) {
        tick();
        timer = setInterval(tick, 1000);
    } else {
        localStorage.removeItem(KEY);
    }

    form.addEventListener('submit', function (e) {
        if (left() > 0 || btn.dataset.sending) { e.preventDefault(); return; }
        btn.dataset.sending = '1';
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Ingresando…';
    });

    // Volver con el botón "atrás" del navegador: que el botón no quede trabado.
    window.addEventListener('pageshow', function (e) {
        if (e.persisted && left() <= 0) { delete btn.dataset.sending; setLocked(false, 0); }
    });
})();
</script>
@endpush
