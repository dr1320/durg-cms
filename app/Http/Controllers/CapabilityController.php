<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Models\SystemSetting;
use App\Models\TestedRelease;
use App\Services\CapabilityMatrix;
use App\Support\DurgAudit;
use Illuminate\Http\Request;

/** DURG-CMS 3.3: what DURG-CMS can do with each unit; tested releases, lab units and the switch that refuses untested changes */
class CapabilityController extends Controller
{
    public function __construct(private CapabilityMatrix $matrix) {}

    public function show(Firewall $firewall)
    {
        return view('capabilities.show', ['firewall' => $firewall, 'capabilities' => $this->matrix->all($firewall), 'enforced' => $this->matrix->enforced()]);
    }

    public function index()
    {
        $units = Firewall::with(['company', 'securitySummary', 'configDrift'])->orderBy('name')->get()->map(function (Firewall $fw) {
            $all = collect($this->matrix->all($fw));

            return ['fw' => $fw, 'states' => $all->countBy('state')->all(), 'refused' => $all->filter(fn ($c) => $c['write']
                && $c['state'] !== 'supported' && ! ($c['state'] === 'untested' && $fw->is_lab))->count(),
                'reason' => $all->firstWhere('state', '!=', 'supported')['reason'] ?? null];
        });

        return view('capabilities.index', ['units' => $units, 'enforced' => $this->matrix->enforced(),
            'tested' => TestedRelease::with('approvedBy')->orderByDesc('id')->get(),
            'releases' => $units->pluck('fw.platform_release')->filter()->countBy()->sortDesc()->all()]);
    }

    public function addRelease(Request $request)
    {
        $v = $request->validate(['release' => ['required', 'string', 'max:60', 'regex:/^\d+\.\d+[0-9A-Za-z._-]*$/', 'unique:tested_releases,release'],
            'note' => ['required', 'string', 'max:500']]);
        TestedRelease::create($v + ['approved_by' => $request->user()->id]);
        DurgAudit::log('release-tested', ['release' => $v['release']]);

        return back()->with('success', "Release {$v['release']} is on the list of tested releases.");
    }

    public function removeRelease(TestedRelease $testedRelease)
    {
        $testedRelease->delete();
        DurgAudit::log('release-tested-removed', ['release' => $testedRelease->release]);

        return back()->with('success', "Release {$testedRelease->release} is no longer on the list.");
    }

    public function enforce(Request $request)
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        SystemSetting::updateOrCreate(['key' => CapabilityMatrix::SETTING], ['value' => $on ? '1' : '0']);
        DurgAudit::log('capability-enforce', ['on' => (bool) $on]);

        return back()->with('success', $on ? 'Untested changes are refused from now on.' : 'Untested changes are allowed again.');
    }

    public function lab(Request $request, Firewall $firewall)
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $firewall->forceFill(['is_lab' => $on])->saveQuietly();
        DurgAudit::log('lab-unit', ['firewall' => $firewall->id, 'on' => $on]);

        return back()->with('success', "{$firewall->name} is ".($on ? 'now' : 'no longer').' a lab unit.');
    }
}
