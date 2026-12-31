<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Models\FirewallAlert;
use Illuminate\Http\Request;

/**
 * DURG-CMS 3.0.0: the alerts of one firewall - open, acknowledged and resolved (last 90 days) - with details.
 */
class FirewallAlertsController extends Controller
{
    public function index(Request $request, Firewall $firewall)
    {
        $state = in_array($request->query('state'), ['open', 'resolved', 'all'], true) ? $request->query('state') : 'open';
        $q = FirewallAlert::with(['acknowledgedBy', 'events.user'])->where('firewall_id', $firewall->id)
            ->where('last_seen_at', '>=', now()->subDays(90));
        if ($state === 'open') {
            $q->whereNull('resolved_at');
        } elseif ($state === 'resolved') {
            $q->whereNotNull('resolved_at');
        }
        $alerts = $q->get()->sortBy([fn ($a, $b) => FirewallAlert::SEVERITIES[$a->severity] <=> FirewallAlert::SEVERITIES[$b->severity],
            fn ($a, $b) => $b->last_seen_at <=> $a->last_seen_at])->values();
        $summary = $firewall->securitySummary;
        return view('firewall.alerts', [
            'firewall' => $firewall,
            'alerts' => $alerts,
            'state' => $state,
            'summary' => $summary,
            'expected' => \App\Models\VpnExpectation::where('firewall_id', $firewall->id)->orderBy('label')->get(),
            'window' => \App\Models\MaintenanceWindow::of($firewall),
            'canAcknowledge' => !$request->user()->isReadOnly(),
            'counts' => FirewallAlert::where('firewall_id', $firewall->id)->whereNull('resolved_at')
                ->selectRaw('severity, count(*) as n')->groupBy('severity')->pluck('n', 'severity')->all(),
        ]);
    }
}
