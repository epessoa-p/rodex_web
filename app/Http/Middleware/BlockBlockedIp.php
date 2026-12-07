<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Corta toda petición (web y API) que venga de una IP bloqueada. */
class BlockBlockedIp
{
    public const MESSAGE = 'El acceso desde tu conexión está bloqueado temporalmente por seguridad. Si crees que es un error, contacta al administrador.';

    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();
        if ($ip === '' || $request->is('up') || ! SecurityGuard::isBlocked($ip)) {
            return $next($request);
        }

        SecurityGuard::hit($ip);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => self::MESSAGE, 'code' => 'ip_blocked'], 403);
        }

        return response()->view('errors.ip-blocked', ['message' => self::MESSAGE], 403);
    }
}
