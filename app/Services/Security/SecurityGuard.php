<?php

namespace App\Services\Security;

use App\Models\Security\BlockedIp;
use App\Models\Security\LoginAttempt;
use App\Models\Security\TrustedIp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Registro de inicios de sesión y bloqueo de IPs.
 *
 * Además del freno corto de LoginThrottle (5 por usuario / 10 por IP, 5 min),
 * una IP que insiste queda bloqueada 24 h para TODO el sistema (web y API):
 *   - 30 fallos en 24 h, o
 *   - 15 usuarios distintos probados en 24 h.
 * Las IPs de confianza nunca se bloquean.
 *
 * Si el SQL (20261207_security.sql) aún no se corrió, todo esto se apaga
 * solo y el login funciona como antes.
 */
class SecurityGuard
{
    public const AUTO_MAX_FAILS = 30;
    public const AUTO_MAX_USERS = 15;
    public const AUTO_HOURS = 24;
    public const KEEP_DAYS = 90;

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('blocked_ips');
    }

    /** Guarda el intento; si es un fallo, evalúa el bloqueo automático. */
    public static function record(string $login, string $ip, bool $success, string $channel, ?int $userId = null, ?string $ua = null): void
    {
        if (! self::ready()) {
            return;
        }
        LoginAttempt::create([
            'ip'         => $ip,
            'login'      => Str::limit(Str::lower(trim($login)), 185, ''),
            'user_id'    => $userId,
            'success'    => $success,
            'channel'    => $channel,
            'user_agent' => $ua ? Str::limit($ua, 250, '') : null,
        ]);
        if (! $success) {
            self::escalate($ip);
        }
        // Limpieza ocasional por si el servidor no corre el scheduler.
        if (random_int(1, 200) === 1) {
            self::prune();
        }
    }

    /** Bloqueo automático por 24 h si la IP insiste. Devuelve true si bloqueó. */
    public static function escalate(string $ip): bool
    {
        if (self::isTrusted($ip) || self::isBlocked($ip)) {
            return false;
        }
        $since = now()->subDay();
        $fails = LoginAttempt::where('ip', $ip)->where('success', false)->where('created_at', '>=', $since);
        $count = (clone $fails)->count();
        $users = (clone $fails)->distinct()->count('login');

        if ($count < self::AUTO_MAX_FAILS && $users < self::AUTO_MAX_USERS) {
            return false;
        }

        self::block($ip, "{$count} intentos fallidos en 24 h ({$users} usuario" . ($users === 1 ? '' : 's') . ')', self::AUTO_HOURS, null, true);

        return true;
    }

    public static function isBlocked(string $ip): bool
    {
        if (! self::ready()) {
            return false;
        }

        return Cache::remember(self::cacheKey($ip), 60, fn () => BlockedIp::where('ip', $ip)->active()->exists());
    }

    public static function isTrusted(string $ip): bool
    {
        if (! self::ready()) {
            return false;
        }

        return Cache::remember('iptrust:' . $ip, 60, fn () => TrustedIp::where('ip', $ip)->exists());
    }

    public static function block(string $ip, ?string $reason, ?int $hours, ?int $by = null, bool $auto = false): BlockedIp
    {
        $b = BlockedIp::updateOrCreate(['ip' => $ip], [
            'reason'        => $reason,
            'auto'          => $auto,
            'blocked_until' => $hours ? now()->addHours($hours) : null,
            'blocked_by'    => $by,
        ]);
        Cache::forget(self::cacheKey($ip));

        return $b;
    }

    public static function unblock(string $ip): void
    {
        BlockedIp::where('ip', $ip)->delete();
        Cache::forget(self::cacheKey($ip));
        // Que pueda volver a intentar ya, sin esperar el freno corto.
        \Illuminate\Support\Facades\RateLimiter::clear('login-ip:' . $ip);
    }

    public static function trust(string $ip, ?string $label, ?int $by): TrustedIp
    {
        $t = TrustedIp::updateOrCreate(['ip' => $ip], ['label' => $label, 'created_by' => $by]);
        Cache::forget('iptrust:' . $ip);
        self::unblock($ip);

        return $t;
    }

    public static function untrust(TrustedIp $t): void
    {
        $t->delete();
        Cache::forget('iptrust:' . $t->ip);
    }

    /** Cuenta un rechazo mientras la IP está bloqueada (sin tocar la caché). */
    public static function hit(string $ip): void
    {
        BlockedIp::where('ip', $ip)->increment('hits');
    }

    /** Limpieza diaria: intentos viejos y bloqueos vencidos. */
    public static function prune(): void
    {
        if (! self::ready()) {
            return;
        }
        LoginAttempt::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        BlockedIp::whereNotNull('blocked_until')->where('blocked_until', '<', now()->subDays(7))->delete();
    }

    private static function cacheKey(string $ip): string
    {
        return 'ipblock:' . $ip;
    }
}
