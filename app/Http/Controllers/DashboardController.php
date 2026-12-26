<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Services\FirewallApiFactory;
use App\Services\FirewallApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /**
     * DURG-CMS 2.9.0: the fleet dashboard - what needs attention (alerts), threats of the last 24 hours
     * (IDS/IPS, antivirus, failed logins), signature freshness, compliance with the baseline and the fleet
     * table. Built from the database and the status cache only (DurgFleetDashboard); the units are read
     * by the background jobs (status every minute, security summary every 5 minutes).
     */
    public function index(Request $request, \App\Services\DurgFleetDashboard $fleet)
    {
        $user = $request->user();
        $cid = $request->integer('company') ?: null;
        $data = $fleet->build($user, $cid);

        return view('dashboard', $data + [
            'totalFirewalls' => $data['total'],
            'offlineFirewalls' => $data['offline'],
            'canAcknowledge' => !$user->isReadOnly(),
        ]);
    }

    /**
     * AJAX endpoint to fetch real-time status for a specific firewall.
     * Use shared logic with Background Jobs.
     *
     * @param Firewall $firewall
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkStatus(Firewall $firewall)
    {
        // Close session write lock to allow concurrent requests
        session_write_close();

        try {
            $api = FirewallApiFactory::make($firewall);


            // Apply the same fast-fail logic as CheckFirewallStatusJob:
            // If the firewall is already cached as offline, use a 5s timeout per call
            // (~10s total) instead of the default 20s×2=40s. This lets fetchStatus()
            // on the dashboard card resolve quickly, cancel the 30s safety timeout,
            // and show the offline overlay cleanly — rather than the timeout being the
            // first thing to resolve the card after 30s.
            $cachedForTimeout = \Illuminate\Support\Facades\Cache::get('firewall_status_' . $firewall->id);
            if ($cachedForTimeout && ($cachedForTimeout['online'] ?? true) === false) {
                $api->setApiTimeout(5);
            }

            // Use the shared service method (Same as Job)
            $dynamicStatus = $api->refreshSystemStatus();

            // Broadcast so WebSocket listeners get it too
            $statusEventData = [
                'online' => true,
                'data' => $dynamicStatus,
                'api_version' => $dynamicStatus['api_version'] ?? null,
                'updated_at' => now()->toIso8601String()
            ];

            // Cache with 1-day TTL to match CheckFirewallStatusJob — prevents a subsequent
            // job failure from immediately overwriting a successful live check with an offline
            // entry that persists for 24 hours.
            \Illuminate\Support\Facades\Cache::put('firewall_status_' . $firewall->id, $statusEventData, now()->addDay());

            event(new \App\Events\DeviceStatusUpdateEvent($firewall, $statusEventData));

            return response()->json([
                'online' => true,
                'status' => $statusEventData, // Return consistent wrapper
                'source' => 'live_sync'
            ]);

        } catch (\Exception $e) {
            $cached = Cache::get('firewall_status_' . $firewall->id);

            // Prepare offline status while preserving last known data if possible
            $offlineStatus = [
                'online' => false,
                'error' => $e->getMessage(),
                'updated_at' => now()->toIso8601String(),
                'data' => $cached['data'] ?? null, // Use last known data
                'api_version' => $cached['api_version'] ?? null,
                'gateways' => $cached['gateways'] ?? []
            ];

            // Broadcast offline event with preserved data
            event(new \App\Events\DeviceStatusUpdateEvent($firewall, $offlineStatus));

            return response()->json([
                'online' => false,
                'error' => $e->getMessage(),
                'status' => $offlineStatus
            ]);
        }
    }

    public function firewall(Request $request, Firewall $firewall)
    {
        // Pass the raw cache object to the view. The template reads systemStatus.data.*
        // and systemStatus.api_version, which matches the cache wrapper shape exactly.
        $initialStatus = Cache::get('firewall_status_' . $firewall->id) ?: null;

        // rc12: Security components section (from the stored security summary, no call to the firewall)
        $componentSummary = \App\Models\FirewallSummary::where('firewall_id', $firewall->id)->first();

        return view('firewall.dashboard', compact('firewall', 'initialStatus', 'componentSummary'));
    }
}
