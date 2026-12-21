<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Se l'utente autenticato ha `two_factor_enforced=true` ma non ha ancora
 * completato il setup (`two_factor_confirmed_at` null), lo blocca e redirige
 * al flusso di enrollment. Simmetrico a ForcePasswordChange.
 */
class Require2FA
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('two_factor.enabled')) {
            return $next($request);
        }

        $user = Auth::user();

        if (! $user || ! $user->two_factor_enforced || $user->hasTwoFactorEnabled()) {
            return $next($request);
        }

        // Priorità al cambio password: se l'utente deve prima aggiornare la
        // password, lascia il turno a ForcePasswordChange. Senza questo bypass
        // i due middleware si rimbalzano fra /change-password (non in whitelist
        // qui) e /two-factor/setup (non in whitelist là), generando un loop.
        if ($user->must_change_password) {
            return $next($request);
        }

        $allowedRoutes = ['two-factor.setup', 'two-factor.enable', 'two-factor.confirm', 'logout'];
        $currentRoute = $request->route()?->getName();

        if (in_array($currentRoute, $allowedRoutes, true)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Devi attivare la verifica in due passaggi prima di continuare.',
                'redirect' => route('two-factor.setup'),
            ], 403);
        }

        return redirect()->route('two-factor.setup');
    }
}
