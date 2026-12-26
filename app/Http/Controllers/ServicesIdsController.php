<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use Illuminate\Http\Request;

class ServicesIdsController extends Controller
{
    public function index(Firewall $firewall)
    {

        $api = $firewall->durgFwApi();
        $status = [];
        $settings = [];
        $alerts = [];
        $rulesets = [];
        $userRules = [];
        $applications = [];
        $error = null;

        try {
            $status = $api->getIdsStatus();
            $settingsData = $api->getIdsSettings();
            $settings = $settingsData['ids']['general'] ?? [];
            $alerts = $api->getIdsAlerts();
            $rulesets = $api->getIdsRulesets()['rows'] ?? [];
            $userRules = $api->getIdsUserRules()['rows'] ?? [];
            try {
                $applications = $api->getIdsApplications();     // DURG-CMS 3.0.0: Layer 7 application control
            } catch (\Throwable $e) {
                $applications = [];
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return view('services.ids.index', compact('firewall', 'status', 'settings', 'alerts', 'rulesets', 'userRules', 'applications', 'error'));
    }

    public function serviceAction(Firewall $firewall, string $action)
    {

        $api = $firewall->durgFwApi();

        try {
            switch ($action) {
                case 'start':
                    $api->startIdsService();
                    break;
                case 'stop':
                    $api->stopIdsService();
                    break;
                case 'restart':
                    $api->restartIdsService();
                    break;
                case 'reconfigure':
                    $api->reconfigureIdsService();
                    break;
                case 'update-rules':
                    $api->updateIdsRules();
                    break;
                default:
                    return back()->with('error', 'Invalid service action.');
            }

            $label = $action === 'reconfigure' ? 'reconfigured' : ($action === 'update-rules' ? 'rules updated' : "{$action}ed");
            return back()->with('success', "Intrusion Detection service {$label} successfully.");
        } catch (\Throwable $e) {
            return back()->with('error', "Failed to {$action} Intrusion Detection service: " . $e->getMessage());
        }
    }

    /**
     * DURG-CMS 3.0.0: Layer 7 - set one application to alert, block (drop; needs IPS mode on the unit) or off.
     */
    public function applicationMode(Request $request, Firewall $firewall)
    {
        $v = $request->validate([
            'app' => ['required', 'string', 'max:80'],
            'mode' => ['required', 'in:alert,block,off'],
        ]);
        $api = $firewall->durgFwApi();
        try {
            $app = collect($api->getIdsApplications())->firstWhere('name', $v['app']);
            if (!$app) {
                return back()->with('error', "Unknown application '{$v['app']}'.");
            }
            $n = $api->setIdsApplicationMode($app['sids'], $v['mode']);
            $api->reconfigureIdsService();
            \App\Support\DurgAudit::log('ids.application', ['firewall' => $firewall->name, 'app' => $app['name'], 'mode' => $v['mode'], 'rules' => $n]);
            $note = $v['mode'] === 'block' && ($api->getIdsSettings()['ids']['general']['mode']['pcap']['selected'] ?? 0)
                ? ' The IDS runs in IDS (PCAP) mode: blocking takes effect once the mode is Netmap or Divert (IPS).' : '';
            return back()->with('success', "{$app['name']}: {$v['mode']} ({$n} rules).{$note}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to change the application: ' . $e->getMessage());
        }
    }

    public function updateSettings(Request $request, Firewall $firewall)
    {

        $api = $firewall->durgFwApi();

        try {
            $payload = [
                'enabled' => $request->has('enabled') ? '1' : '0',
                'promisc' => $request->has('promisc') ? '1' : '0',
                'syslog' => $request->has('syslog') ? '1' : '0',
                'syslog_eve' => $request->has('syslog_eve') ? '1' : '0',
                'LogPayload' => $request->has('LogPayload') ? '1' : '0',
            ];

            if ($request->filled('mode')) {
                $payload['mode'] = $request->input('mode');
            }
            // DURG-CMS 2.9.0: the monitored interfaces (the default "wan" does not exist on every unit) and the
            // pattern matcher (ac-ks needs far less memory than ac with a large rule set)
            if (is_array($request->input('interfaces'))) {
                $ifs = array_values(array_filter($request->input('interfaces'), fn ($i) => is_string($i) && preg_match('/^[a-z0-9_]{1,32}$/', $i)));
                if ($ifs) {
                    $payload['interfaces'] = implode(',', $ifs);
                }
            }
            if ($request->filled('MPMAlgo') && preg_match('/^[a-z_-]{1,20}$/', (string) $request->input('MPMAlgo'))) {
                $payload['MPMAlgo'] = $request->input('MPMAlgo');
            }

            $api->updateIdsSettings($payload);
            $api->reconfigureIdsService();

            return back()->with('success', 'Intrusion Detection settings updated successfully.');
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Failed to update IDS settings: ' . $e->getMessage());
        }
    }

    public function toggleRuleset(Firewall $firewall, string $filename)
    {

        $api = $firewall->durgFwApi();

        try {
            $res = $api->toggleIdsRuleset($filename);
            $api->reconfigureIdsService();

            $statusText = ($res['status'] ?? '') === '1' ? 'enabled' : 'disabled';
            return back()->with('success', "Ruleset '{$filename}' {$statusText}.");
        } catch (\Throwable $e) {
            return back()->with('error', "Failed to toggle ruleset: " . $e->getMessage());
        }
    }

    public function storeUserRule(Request $request, Firewall $firewall)
    {

        $request->validate([
            'action' => 'required|in:alert,drop,pass',
            'description' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:255',
            'destination' => 'nullable|string|max:255',
            'fingerprint' => 'nullable|string|max:255',
        ]);

        $api = $firewall->durgFwApi();

        try {
            $payload = [
                'enabled' => $request->has('enabled') ? '1' : '0',
                'action' => $request->input('action'),
                'description' => (string) ($request->input('description') ?? ''),
                'source' => (string) ($request->input('source') ?? ''),
                'destination' => (string) ($request->input('destination') ?? ''),
                'fingerprint' => (string) ($request->input('fingerprint') ?? ''),
            ];

            $api->createIdsUserRule($payload);
            $api->reconfigureIdsService();

            return back()->with('success', "User rule created successfully.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Failed to create user rule: ' . $e->getMessage());
        }
    }

    public function toggleUserRule(Firewall $firewall, string $uuid)
    {

        $api = $firewall->durgFwApi();

        try {
            $res = $api->toggleIdsUserRule($uuid);
            $api->reconfigureIdsService();

            return back()->with('success', 'User rule toggled: ' . ($res['result'] ?? 'Success'));
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to toggle user rule: ' . $e->getMessage());
        }
    }

    public function destroyUserRule(Firewall $firewall, string $uuid)
    {

        $api = $firewall->durgFwApi();

        try {
            $api->deleteIdsUserRule($uuid);
            $api->reconfigureIdsService();

            return back()->with('success', 'User rule deleted successfully.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to delete user rule: ' . $e->getMessage());
        }
    }
}

