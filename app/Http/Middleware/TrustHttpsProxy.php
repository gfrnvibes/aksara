<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrustHttpsProxy
{
    /**
     * Ensure HTTPS scheme is preserved when traffic passes through Cloudflare Tunnel -> Traefik (HTTP).
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $cfVisitor = (string) $request->header('CF-Visitor', '');
        $isHttpsProduction = app()->isProduction()
            && str_starts_with((string) config('app.url'), 'https://');

        if (str_contains($cfVisitor, '"https"') || $isHttpsProduction) {
            $request->headers->set('X-Forwarded-Proto', 'https');
            $request->headers->set('X-Forwarded-Port', '443');
            $request->server->set('HTTPS', 'on');
            $request->server->set('SERVER_PORT', 443);
        }

        return $next($request);
    }
}
