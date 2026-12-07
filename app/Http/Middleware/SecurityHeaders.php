<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad del navegador. Sin Content-Security-Policy por ahora:
 * las vistas usan muchos scripts inline y la romperían.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        $h->set('X-Frame-Options', 'SAMEORIGIN', false);              // no cargar Rodex dentro de otra web
        $h->set('X-Content-Type-Options', 'nosniff', false);
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $h->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()', false);
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000', false);
        }

        return $response;
    }
}
