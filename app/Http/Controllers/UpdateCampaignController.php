<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\Firewall;
use App\Models\UpdateCampaign;
use App\Models\UpdatePack;
use App\Services\TwoPersonRule;
use App\Services\UpdateCampaigns;
use App\Support\DurgAudit;
use Illuminate\Http\Request;
use RuntimeException;

/** DURG-CMS 3.3: update campaigns (global administrators) */
class UpdateCampaignController extends Controller
{
    public function __construct(private UpdateCampaigns $campaigns, private TwoPersonRule $rule) {}

    public function index()
    {
        return view('update-campaigns.index', ['campaigns' => UpdateCampaign::with(['pack', 'units.run', 'createdBy'])->orderByDesc('id')->paginate(30),
            'packs' => UpdatePack::where('kind', 'firmware')->orderByDesc('id')->get(),
            'units' => Firewall::with(['company', 'securitySummary'])->orderBy('name')->get()->reject(fn ($f) => $f->isMonitorTier())]);
    }

    public function store(Request $request)
    {
        $v = $request->validate(['name' => ['required', 'string', 'max:150'], 'pack' => ['required', 'integer'], 'rings' => ['required', 'array'],
            'rings.*' => ['nullable', 'in:canary,pilot,production'], 'force' => ['nullable', 'boolean'], 'window_only' => ['nullable', 'boolean']]);
        $pack = UpdatePack::where('kind', 'firmware')->findOrFail($v['pack']);
        try {
            $c = $this->campaigns->create($pack, $v['name'], array_filter($v['rings']), ! empty($v['force']), ! empty($v['window_only']), $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('campaigns.show', $c)->with('success', 'Campaign saved. Nothing has been sent.');
    }

    public function show(Request $request, UpdateCampaign $campaign)
    {
        $campaign->load(['pack', 'units.firewall.securitySummary', 'units.run', 'createdBy']);
        $this->campaigns->finishIfDone($campaign);
        $next = $this->campaigns->next($campaign);
        $hash = $next ? $this->campaigns->hash($campaign, $next) : null;

        return view('update-campaigns.show', ['c' => $campaign, 'rings' => $this->campaigns->rings($campaign), 'svc' => $this->campaigns, 'next' => $next, 'hash' => $hash,
            'needsApproval' => $next && $this->campaigns->needsApproval($campaign, $next), 'approval' => $hash ? $this->rule->current('update', $campaign->id, $hash) : null,
            'decisions' => Approval::with('decidedBy')->where('subject_type', 'update')->where('subject_id', $campaign->id)->orderBy('id')->get(), 'user' => $request->user()]);
    }

    public function decide(Request $request, UpdateCampaign $campaign)
    {
        $v = $request->validate(['decision' => ['required', 'in:approved,rejected,override'], 'hash' => ['required', 'string', 'size:64'], 'reason' => ['nullable', 'string', 'max:500']]);
        $campaign->load(['pack', 'units.firewall.securitySummary', 'units.run']);
        $next = $this->campaigns->next($campaign);
        try {
            if (! $next || ! hash_equals($this->campaigns->hash($campaign, $next), $v['hash'])) {
                throw new RuntimeException('The campaign has changed since you opened it. Look at it again.');
            }
            $this->rule->decide('update', $campaign->id, $v['hash'], $campaign->created_by, $request->user(), $v['decision'], $v['reason'] ?? null, now()->addHours(72));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', ucfirst($v['decision']).': '.$next.'.');
    }

    public function start(Request $request, UpdateCampaign $campaign)
    {
        $v = $request->validate(['ring' => ['required', 'in:canary,pilot,production'], 'hash' => ['required', 'string', 'size:64'], 'phrase' => ['required', 'string', 'max:60']]);
        try {
            $r = $this->campaigns->start($campaign, $v['ring'], $v['hash'], $v['phrase'], $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$r['queued']} firewalls are being updated.".($r['skipped'] ? ' Skipped: '.implode(', ', array_slice($r['skipped'], 0, 10)).'.' : ''));
    }

    public function cancel(UpdateCampaign $campaign)
    {
        if (in_array($campaign->status, ['open', 'stopped'], true)) {
            $campaign->update(['status' => 'cancelled']);
            DurgAudit::log('update-campaign-cancelled', ['campaign' => $campaign->id]);
        }

        return back()->with('success', 'Cancelled. Updates that are already running go on; nothing new starts.');
    }
}
