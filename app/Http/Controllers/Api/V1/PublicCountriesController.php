<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Country;
use Illuminate\Http\JsonResponse;

class PublicCountriesController extends Controller
{
    public function index(): JsonResponse
    {
        $countries = Country::orderBy('name')->get(['id', 'name', 'iso_code']);

        return response()->json([
            'countries' => $countries,
        ]);
    }
}
