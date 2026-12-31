<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\FleetBlock;
use App\Models\UnitExposure;
use App\Services\DurgIpBlocker;
use App\Services\ExposureScore;
use App\Services\FleetBlocker;
use App\Services\VulnerabilityIntel;
use Illuminate\Http\Request;
use RuntimeException;

/** DURG-CMS 3.3: exposure, known vulnerabilities, and blocks for a group or the fleet (administrators) */
class ExposureController extends Controller
{
    public function index(Request $request, VulnerabilityIntel $intel)
    {
        $user = $request->user();
        $units = Firewall::when(! $user->isGlobalAdmin(), fn ($q) => $q->where('company_id', $user->company_id))->orderBy('name')->get();
        $rows = UnitExposure::whereIn('firewall_id', $units->pluck('id'))->get()->keyBy('firewall_id');

        return view('exposure.index', ['units' => $units->sortByDesc(fn ($f) => $rows[$f->id]->score ?? -1)->values(), 'rows' => $rows, 'intel' => $intel->info(), 'age' => $intel->ageDays(), 'stale' => $intel->stale()]);
    }

    public function show(Request $request, int $firewall, VulnerabilityIntel $intel)
    {
        $user = $request->user();
        $fw = Firewall::when(! $user->isGlobalAdmin(), fn ($q) => $q->where('company_id', $user->company_id))->findOrFail($firewall);

        return view('exposure.show', ['fw' => $fw, 'x' => UnitExposure::where('firewall_id', $fw->id)->first(), 'version' => ExposureScore::VERSION,
            'intel' => $intel->info(), 'age' => $intel->ageDays(), 'stale' => $intel->stale()]);
    }

    public function blocks(Request $request, FleetBlocker $blocker)
    {
        $user = $request->user();
        $groups = $user->isGlobalAdmin() ? Company::orderBy('name')->get() : Company::whereKey($user->company_id)->get();

        $targets = $user->isGlobalAdmin() ? ['fleet' => ['name' => __('Whole fleet'), 'phrase' => $blocker->phrase($blocker->units(null)->count())]] : [];
        foreach ($groups as $g) {
            $targets["group:{$g->id}"] = ['name' => __('Group').' '.$g->name, 'phrase' => $blocker->phrase($blocker->units($g)->count())];
        }

        return view('exposure.blocks', ['targets' => collect($targets), 'hours' => DurgIpBlocker::HOURS,
            'blocks' => FleetBlock::managedBy($user)->with(['createdBy', 'company'])->withCount(['blocks as set_count' => fn ($q) => $q->whereNull('removed_at')])->orderByDesc('id')->limit(100)->get()]);
    }

    public function block(Request $request, FleetBlocker $blocker)
    {
        $v = $request->validate(['ip' => ['required', 'ip'], 'target' => ['required', 'regex:/^(fleet|group:\d+)$/'], 'hours' => ['required', 'integer', 'in:'.implode(',', DurgIpBlocker::HOURS)],
            'reason' => ['required', 'string', 'min:5', 'max:400'], 'phrase' => ['required', 'string', 'max:60']]);
        $group = $v['target'] === 'fleet' ? null : Company::findOrFail((int) substr($v['target'], 6));
        try {
            $blocker->block($v['ip'], (int) $v['hours'], $v['reason'], $group, $v['phrase'], $request->user(), $request->ip());
        } catch (RuntimeException $e) {
            return back()->withInput($request->except('phrase'))->with('error', $e->getMessage());
        }

        return redirect()->route('exposure.blocks')->with('success', 'The address is being blocked.');
    }

    public function unblock(Request $request, int $block, FleetBlocker $blocker)
    {
        $b = FleetBlock::managedBy($request->user())->findOrFail($block);
        if ($b->ended()) {
            return back()->with('error', 'This block has already ended.');
        }
        $left = $blocker->remove($b, $request->user());

        return back()->with('success', $left ? "Released. {$left} firewalls did not answer; DURG-CMS tries again every minute." : 'Released.');
    }
}
