<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Services\FirewallApiService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Log;

class FirewallScheduleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('deny.readonly', only: ['create', 'store', 'edit', 'update', 'destroy']),
        ];
    }

    public function index(Firewall $firewall)
    {
        try {
            $api = new FirewallApiService($firewall);
            $response = $api->getSchedules();
            $schedules = $response['data'] ?? [];

            return view('firewall.schedules.index', compact('firewall', 'schedules'));
        } catch (\Exception $e) {
            Log::error('Failed to fetch schedules: ' . $e->getMessage());
            return back()->with('error', 'Failed to fetch schedules: ' . $e->getMessage());
        }
    }

    public function create(Firewall $firewall)
    {
        return redirect()->route('firewall.schedules.index', $firewall)
            ->with('error', 'Firewall schedules are not supported via API on DURG-FW. Please configure schedules directly in the DURG-FW Web GUI.');
    }

    public function store(Request $request, Firewall $firewall)
    {
        return redirect()->route('firewall.schedules.index', $firewall)
            ->with('error', 'Firewall schedules are not supported via API on DURG-FW. Please configure schedules directly in the DURG-FW Web GUI.');
    }

    public function edit(Firewall $firewall, string $id)
    {
        return redirect()->route('firewall.schedules.index', $firewall)
            ->with('error', 'Firewall schedules are not supported via API on DURG-FW. Please configure schedules directly in the DURG-FW Web GUI.');
    }

    public function update(Request $request, Firewall $firewall, string $id)
    {
        return redirect()->route('firewall.schedules.index', $firewall)
            ->with('error', 'Firewall schedules are not supported via API on DURG-FW. Please configure schedules directly in the DURG-FW Web GUI.');
    }

    public function destroy(Firewall $firewall, string $id)
    {
        return redirect()->route('firewall.schedules.index', $firewall)
            ->with('error', 'Firewall schedules are not supported via API on DURG-FW. Please configure schedules directly in the DURG-FW Web GUI.');
    }
}
