<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Services\FirewallApiService;
use Illuminate\Http\Request;

class DiagnosticsStatesController extends Controller
{
    public function index(Firewall $firewall)
    {
        $api = new FirewallApiService($firewall);
        $states = null;
        $error = null;

        try {
            $response = $api->getFirewallStates();
            $states = $response['data'] ?? [];
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return view('diagnostics.states.index', compact('firewall', 'states', 'error'));
    }

    public function summary(Firewall $firewall)
    {
        $api = new FirewallApiService($firewall);
        $summary = null;
        $error = null;

        try {
            $response = $api->getStatesSummary();
            $summary = $response['data'] ?? [];
            // DURG-FW/DURG-FW answer with the state list, not a summary: count it (the view shows scalar values only)
            if (is_array($summary) && array_is_list($summary)) {
                $counts = ['total_states' => count($summary)];
                foreach ($summary as $state) {
                    $proto = is_array($state) ? strtolower((string) ($state['proto'] ?? 'other')) : 'other';
                    $key = ($proto !== '' ? $proto : 'other') . '_states';
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
                $summary = $counts;
            }
            $summary = array_filter((array) $summary, fn ($v) => is_scalar($v) || $v === null);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return view('diagnostics.states_summary.index', compact('firewall', 'summary', 'error'));
    }
}
