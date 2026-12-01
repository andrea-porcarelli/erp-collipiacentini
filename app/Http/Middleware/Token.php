<?php

namespace App\Http\Middleware;

use App\Models\Partner;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class Token
{
    public function handle(Request $request, Closure $next)
    {
        $host = $request->getHost();
        $partner = Partner::where('domain_name', $host)->first()
            ?? Partner::where('slug_name', $host)->first();

        if (! $partner) {
            return response()->json([
                'error' => 'Partner non trovato',
                'message' => 'Nessun partner associato a questo dominio',
            ], 404);
        }

        Session::put('partner', $partner);
        $request->merge(['partner' => $partner]);

        return $next($request);
    }
}
