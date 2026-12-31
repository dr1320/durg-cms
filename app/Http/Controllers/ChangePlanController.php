<?php

namespace App\Http\Controllers;

use App\Jobs\PushChangePlanJob;
use App\Models\Approval;
use App\Models\ChangePlan;
use App\Models\ChangePlanTarget;
use App\Models\User;
use App\Services\ChangePlanner;
use App\Services\TwoPersonRule;
use App\Support\DurgAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** DURG-CMS 3.3: view a change plan, approve or reject it, push it */
class ChangePlanController extends Controller
{
    public function __construct(private ChangePlanner $planner, private TwoPersonRule $rule) {}

    public function index(Request $request)
    {
        $user = $request->user();

        return view('changes.index', [
            'plans' => ChangePlan::visibleTo($user)->with(['createdBy', 'targets.firewall'])->orderByDesc('id')->paginate(30),
            'overrides' => $user->isGlobalAdmin() ? Approval::with('decidedBy')->whereIn('decision', ['override', 'emergency'])->whereNull('reviewed_at')->orderByDesc('id')->get() : collect(),
        ]);
    }

    public function show(Request $request, int $plan)
    {
        $p = $this->find($request, $plan);
        $approval = $p->hash ? $this->rule->current('plan', $p->id, $p->hash) : null;

        return view('changes.show', ['plan' => $p, 'approval' => $approval, 'needsApproval' => $this->planner->needsApproval($p),
            'decisions' => Approval::with(['decidedBy', 'reviewedBy'])->where('subject_type', 'plan')->where('subject_id', $p->id)->orderBy('id')->get(),
            'user' => $request->user()]);
    }

    public function decide(Request $request, int $plan)
    {
        $v = $request->validate(['decision' => ['required', 'in:approved,rejected,override'], 'hash' => ['required', 'string', 'size:64'], 'reason' => ['nullable', 'string', 'max:500']]);
        $p = $this->find($request, $plan);
        try {
            $this->assertOpen($p, $v['hash']);
            $this->rule->decide('plan', $p->id, $v['hash'], $p->created_by, $request->user(), $v['decision'], $v['reason'] ?? null, $p->expires_at);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', ['approved' => 'Approved.', 'rejected' => 'Rejected.', 'override' => 'Override recorded; it is listed for a later review.'][$v['decision']]);
    }

    public function push(Request $request, int $plan)
    {
        $v = $request->validate(['hash' => ['required', 'string', 'size:64'], 'phrase' => ['nullable', 'string', 'max:100']]);
        $this->find($request, $plan);
        try {
            $targets = DB::transaction(function () use ($request, $plan, $v) {
                $p = ChangePlan::visibleTo($request->user())->lockForUpdate()->findOrFail($plan);
                $p->load('targets.firewall');
                $this->assertOpen($p, $v['hash']);
                if (! hash_equals($v['hash'], ChangePlanner::hash($p->targets))) {
                    throw new RuntimeException('The content of this plan is not what was shown. Make the change again.');
                }
                if ($p->phrase() !== null && ($v['phrase'] ?? '') !== $p->phrase()) {
                    throw new RuntimeException('Type exactly: '.$p->phrase());
                }
                if ($this->planner->needsApproval($p) && ! $this->rule->consume('plan', $p->id, $v['hash'])) {
                    throw new RuntimeException('Another administrator has to approve this plan first.');
                }
                $p->update(['status' => 'pushing', 'pushed_by' => $request->user()->id, 'pushed_at' => now()]);
                ChangePlanTarget::where('change_plan_id', $p->id)->update(['status' => 'queued']);

                return $p->targets;
            });
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        DurgAudit::log('change-push', ['plan' => $plan, 'firewalls' => $targets->pluck('firewall_id')->all()]);
        foreach ($targets as $t) {
            PushChangePlanJob::dispatch($t);
        }

        return redirect()->route('changes.show', $plan)->with('success', 'The changes are being pushed.');
    }

    public function cancel(Request $request, int $plan)
    {
        $p = $this->find($request, $plan);
        $n = ChangePlan::whereKey($p->id)->whereIn('status', ['preparing', 'ready', 'refused'])->update(['status' => 'cancelled']);
        if ($n) {
            DurgAudit::log('change-plan-cancelled', ['plan' => $p->id]);
        }

        return back()->with($n ? 'success' : 'error', $n ? 'Cancelled; nothing was sent.' : 'This plan can no longer be cancelled.');
    }

    /** an emergency override is looked at afterwards, by somebody else when there is somebody else */
    public function review(Request $request, int $approval)
    {
        $a = Approval::whereIn('decision', ['override', 'emergency'])->whereNull('reviewed_at')->findOrFail($approval);
        $own = $a->decided_by === $request->user()->id;
        if ($own && User::where('role', 'admin')->whereNull('company_id')->whereKeyNot($a->decided_by)->exists()) {
            return back()->with('error', 'Another global administrator has to review this.');
        }
        $a->update(['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        DurgAudit::log('approval-override-reviewed', ['type' => $a->subject_type, 'id' => $a->subject_id, 'own' => $own]);

        return back()->with('success', 'Reviewed.');
    }

    /** a plan of another group is "not found" */
    private function find(Request $request, int $id): ChangePlan
    {
        return ChangePlan::visibleTo($request->user())->with(['targets.firewall', 'createdBy', 'pushedBy'])->findOrFail($id);
    }

    private function assertOpen(ChangePlan $p, string $hash): void
    {
        if ($p->status !== 'ready') {
            throw new RuntimeException("This plan is \"{$p->status}\" and cannot be used.");
        }
        if ($p->expired()) {
            throw new RuntimeException('This plan has expired. Make the change again.');
        }
        if (! hash_equals((string) $p->hash, $hash)) {
            throw new RuntimeException('This plan was changed after you opened it. Look at it again.');
        }
    }
}
