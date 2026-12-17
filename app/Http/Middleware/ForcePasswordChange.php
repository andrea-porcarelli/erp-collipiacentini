<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ForcePasswordChange
{
    /**
     * Se l'utente autenticato ha `must_change_password = true`, blocca ogni
     * richiesta che non sia relativa al cambio password o al logout.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        $allowedRoutes = ['change-password', 'reset-password', 'logout'];
        $currentRoute = $request->route()?->getName();
        $currentPath = $request->path();

        if (in_array($currentRoute, $allowedRoutes, true) || in_array($currentPath, $allowedRoutes, true)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Devi aggiornare la password prima di continuare.',
                'redirect' => route('change-password'),
            ], 403);
        }

        return redirect()->route('change-password');
    }
}
