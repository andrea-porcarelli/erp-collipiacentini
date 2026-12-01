<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HealthController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $partner = $request->get('partner');

        return response()->json([
            'status' => 'ok',
            'version' => '0.6.0',
            'timestamp' => now()->toIso8601String(),
            'partner_id' => $partner instanceof Partner ? $partner->id : null,
        ]);
    }
}
