<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Security\BlockedIp;
use App\Models\Security\LoginAttempt;
use App\Models\Security\TrustedIp;
use App\Services\Security\SecurityGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sistema → Seguridad (solo super admin): intentos de login e IPs bloqueadas. */
class SecurityController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(SecurityGuard::ready(), 503, 'Falta aplicar el SQL de Seguridad (20261207_security.sql).');

        $tab = in_array($request->tab, ['blocked', 'attempts', 'trusted'], true) ? $request->tab : 'blocked';
        $myIp = (string) $request->ip();
        $since = now()->subDay();

        $attempts = LoginAttempt::with('user:id,name')
            ->when($request->boolean('failed'), fn ($q) => $q->where('success', false))
            ->when($request->filled('ip'), fn ($q) => $q->where('ip', trim((string) $request->input('ip'))))
            ->when($request->filled('login'), fn ($q) => $q->where('login', 'like', '%' . trim($request->input('login')) . '%'))
            ->latest('id')->limit(200)->get();

        // Señal de proxy: muchos usuarios distintos entrando bien desde la misma IP.
        $sharedIp = LoginAttempt::where('success', true)->where('created_at', '>=', $since)
            ->select('ip', DB::raw('COUNT(DISTINCT user_id) as users'))
            ->groupBy('ip')->having('users', '>', 5)->orderByDesc('users')->first();

        $blocked = BlockedIp::orderByRaw('(blocked_until IS NULL OR blocked_until > ?) DESC', [now()])
            ->latest('updated_at')->get();
        $trusted = TrustedIp::orderBy('label')->get();

        return view('admin.security.index', [
            'tab'      => $tab,
            'myIp'     => $myIp,
            'attempts' => $attempts,
            'blocked'  => $blocked,
            'trusted'  => $trusted,
            'trustedIps' => $trusted->pluck('ip')->all(),
            'blockedIps' => $blocked->filter->isActive()->pluck('ip')->all(),
            'sharedIp' => $sharedIp,
            'kpis'     => [
                'fails_24h'      => LoginAttempt::where('success', false)->where('created_at', '>=', $since)->count(),
                'active_blocks'  => $blocked->filter->isActive()->count(),
                'auto_24h'       => BlockedIp::where('auto', true)->where('updated_at', '>=', $since)->count(),
                'rejected'       => (int) $blocked->filter->isActive()->sum('hits'),
            ],
            'limits'   => [
                'per_login' => \App\Support\LoginThrottle::MAX_PER_LOGIN,
                'per_ip'    => \App\Support\LoginThrottle::MAX_PER_IP,
                'auto_fails' => SecurityGuard::AUTO_MAX_FAILS,
                'auto_users' => SecurityGuard::AUTO_MAX_USERS,
                'auto_hours' => SecurityGuard::AUTO_HOURS,
            ],
        ]);
    }

    public function block(Request $request)
    {
        $data = $request->validate([
            'ip'     => 'required|ip',
            'reason' => 'nullable|string|max:255',
            'hours'  => 'nullable|in:24,168,720,0',
        ], ['ip.ip' => 'La IP no es válida.']);

        if ($data['ip'] === $request->ip()) {
            return back()->with('error', 'No puedes bloquear tu propia IP: perderías el acceso.');
        }
        if (SecurityGuard::isTrusted($data['ip'])) {
            return back()->with('error', 'Esa IP es de confianza. Quítala de la lista antes de bloquearla.');
        }

        $hours = (int) ($data['hours'] ?? 24);
        SecurityGuard::block($data['ip'], $data['reason'] ?: 'Bloqueo manual', $hours ?: null, auth()->id());

        return back()->with('success', "IP {$data['ip']} bloqueada " . ($hours ? 'por ' . $this->duration($hours) : 'sin fecha de fin') . '.');
    }

    public function unblock(BlockedIp $blockedIp)
    {
        SecurityGuard::unblock($blockedIp->ip);

        return back()->with('success', "IP {$blockedIp->ip} desbloqueada.");
    }

    public function trust(Request $request)
    {
        $data = $request->validate([
            'ip'    => 'required|ip',
            'label' => 'nullable|string|max:100',
        ], ['ip.ip' => 'La IP no es válida.']);

        SecurityGuard::trust($data['ip'], $data['label'] ?? null, auth()->id());

        return back()->with('success', "IP {$data['ip']} marcada como de confianza.");
    }

    public function untrust(TrustedIp $trustedIp)
    {
        SecurityGuard::untrust($trustedIp);

        return back()->with('success', "IP {$trustedIp->ip} quitada de las IPs de confianza.");
    }

    private function duration(int $hours): string
    {
        return match ($hours) {
            24 => '24 horas',
            168 => '7 días',
            720 => '30 días',
            default => "{$hours} horas",
        };
    }
}
