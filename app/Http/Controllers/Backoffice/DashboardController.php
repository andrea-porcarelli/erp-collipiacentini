<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\View\View;

class DashboardController extends Controller
{
    use AuthorizesRequests, ValidatesRequests;

    public function index(): View
    {
        return view('backoffice.dashboard.index');
    }
}
