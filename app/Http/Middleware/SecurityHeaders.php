<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Non applicare header a download file (il browser li rispetta comunque,
        // ma su stream lunghi aggiungere header dopo lo start può generare warning).
        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return $response;
        }

        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()');

        // CSP in Report-Only: raccoglie violazioni senza bloccare. Passare a
        // Content-Security-Policy (enforcing) dopo aver verificato i report.
        // 'unsafe-inline'/'unsafe-eval' presenti perché Livewire 3 + Alpine +
        // inline scripts del backoffice li richiedono: ridurre con nonce/hash
        // in un secondo step.
        $csp = "default-src 'self'; "
            ."script-src 'self' 'unsafe-inline' 'unsafe-eval' https://js.stripe.com; "
            ."style-src 'self' 'unsafe-inline' https:; "
            ."img-src 'self' data: blob: https:; "
            ."font-src 'self' data: https:; "
            ."connect-src 'self' https://api.stripe.com; "
            ."frame-src 'self' https://js.stripe.com https://hooks.stripe.com; "
            ."frame-ancestors 'none'; "
            ."base-uri 'self'; "
            ."form-action 'self'";
        $headers->set('Content-Security-Policy-Report-Only', $csp);

        return $response;
    }
}
