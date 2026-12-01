<?php

namespace App\Http\Middleware;

use App\Models\Partner;
use Closure;
use Illuminate\Http\Request;

class ApiToken
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->header('token') ?? $request->bearerToken();

        if (! $token) {
            return response()->json([
                'error' => 'Token mancante',
                'message' => 'Il parametro token è richiesto',
            ], 401);
        }

        $partner = Partner::where('token', $token)->first();

        if (! $partner) {
            return response()->json([
                'error' => 'Token non valido',
                'message' => 'Nessun partner trovato con questo token',
            ], 401);
        }

        if (! $partner->is_active) {
            return response()->json([
                'error' => 'Accesso non consentito',
                'message' => 'Il partner non è attivo',
            ], 403);
        }

        $request->merge(['partner' => $partner]);

        return $next($request);
    }
}
