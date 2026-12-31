<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\MaintenanceWindow;
use App\Models\VpnExpectation;
use App\Support\DurgAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** DURG-CMS 3.3: maintenance windows, and the VPN connections of a unit that must be up (administrators) */
class MaintenanceController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $windows = MaintenanceWindow::with(['firewall', 'company', 'createdBy'])->managedBy($user)->where('ends_at', '>', now()->subDays(30))->orderByDesc('starts_at')->get();
        $mine = fn ($q) => $user->isGlobalAdmin() ? $q : $q->where('company_id', $user->company_id);

        return view('maintenance.index', ['windows' => $windows, 'global' => $user->isGlobalAdmin(),
            'units' => $mine(Firewall::query())->orderBy('name')->get(['id', 'name']),
            'companies' => $user->isGlobalAdmin() ? Company::orderBy('name')->get(['id', 'name']) : Company::whereKey($user->company_id)->get(['id', 'name'])]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $v = $request->validate(['target' => ['required', 'regex:/^(fleet|unit:\d+|group:\d+)$/'], 'starts_at' => ['nullable', 'date'],
            'hours' => ['required', 'numeric', 'min:0.25', 'max:'.MaintenanceWindow::MAX_HOURS], 'reason' => ['required', 'string', 'max:500']]);
        [$kind, $id] = explode(':', $v['target']) + [1 => null];
        $row = ['firewall_id' => null, 'company_id' => null];
        if ($kind === 'fleet') {
            abort_unless($user->isGlobalAdmin(), 403);
        } elseif ($kind === 'unit') {
            $fw = Firewall::findOrFail($id);
            abort_unless($user->isGlobalAdmin() || (int) $fw->company_id === (int) $user->company_id, 404);
            $row['firewall_id'] = $fw->id;
        } else {
            abort_unless($user->isGlobalAdmin() || (int) $id === (int) $user->company_id, 404);
            $row['company_id'] = Company::findOrFail($id)->id;
        }
        $from = isset($v['starts_at']) ? Carbon::parse($v['starts_at'], config('app.timezone')) : now();
        if ($from->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['starts_at' => 'The start is in the past.']);
        }
        $w = MaintenanceWindow::create($row + ['starts_at' => $from, 'ends_at' => $from->copy()->addMinutes((int) round($v['hours'] * 60)),
            'reason' => $v['reason'], 'created_by' => $user->id]);
        DurgAudit::log('maintenance-window', ['window' => $w->id, 'target' => $v['target'], 'from' => $from->toIso8601String(), 'to' => $w->ends_at->toIso8601String()]);

        return back()->with('success', 'Maintenance window saved: '.$w->target().' until '.$w->ends_at->toDateTimeString().'.');
    }

    public function end(Request $request, int $window)
    {
        $w = MaintenanceWindow::managedBy($request->user())->findOrFail($window);
        if ($w->ends_at->isFuture()) {
            $w->starts_at->isFuture() ? $w->delete() : $w->update(['ends_at' => now()]);
            DurgAudit::log('maintenance-window-ended', ['window' => $window]);
        }

        return back()->with('success', 'The maintenance window has ended. Open alerts are mailed with the next run.');
    }

    /** replaces the list of VPN connections that must be up */
    public function expect(Request $request, Firewall $firewall)
    {
        $v = $request->validate(['peers' => ['nullable', 'array', 'max:50'], 'peers.*' => ['string', 'max:100'], 'ipsec' => ['nullable', 'integer', 'min:0', 'max:500']]);
        $known = collect($firewall->securitySummary?->data['vpn']['peers'] ?? [])->pluck('name', 'id')
            ->union(VpnExpectation::where('firewall_id', $firewall->id)->where('kind', 'wireguard')->pluck('label', 'peer'));
        $rows = [];
        foreach (array_unique($v['peers'] ?? []) as $p) {
            if ($known->has($p)) {
                $rows[] = ['firewall_id' => $firewall->id, 'kind' => 'wireguard', 'peer' => $p, 'label' => mb_substr((string) $known[$p], 0, 100), 'minimum' => 1];
            }
        }
        if (($n = (int) ($v['ipsec'] ?? 0)) > 0) {
            $rows[] = ['firewall_id' => $firewall->id, 'kind' => 'ipsec', 'peer' => 'established', 'label' => 'IPsec', 'minimum' => $n];
        }
        VpnExpectation::where('firewall_id', $firewall->id)->delete();
        foreach ($rows as $r) {
            VpnExpectation::create($r);
        }
        DurgAudit::log('vpn-expected', ['firewall' => $firewall->id, 'connections' => count($rows)]);

        return back()->with('success', 'Saved. An alert is raised when one of these connections is down.');
    }
}
