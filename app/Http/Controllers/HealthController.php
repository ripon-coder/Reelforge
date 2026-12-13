<?php

namespace App\Http\Controllers;

use App\Services\HealthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class HealthController extends Controller
{
    public function index(HealthService $health): View
    {
        return view('health.index', ['r' => $health->report()]);
    }

    public function recover(): RedirectResponse
    {
        Artisan::call('reelforge:recover-leases');

        return redirect()->route('health.index')->with('success', trim(Artisan::output()));
    }

    public function backup(): RedirectResponse
    {
        $code = Artisan::call('reelforge:backup');
        $msg = trim(Artisan::output());

        return redirect()->route('health.index')->with($code === 0 ? 'success' : 'error', $msg);
    }
}
