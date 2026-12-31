<?php

namespace App\Services;

use App\Jobs\CheckSafeApplyJob;
use App\Models\ChangePlan;
use App\Models\ChangePlanTarget;
use App\Models\ConfigBaseline;
use App\Models\ConfigSnapshot;
use App\Support\DurgAudit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * DURG-CMS 3.3: sends one target of a plan: fresh backup, unchanged since the plan?, send, apply, read back.
 *
 * A unit of build 144 or later saves its rules first (safe apply) and takes the change back by itself unless DURG-CMS
 * reads the result over a new connection and confirms it.
 */
class ChangePusher
{
    public function __construct(private ChangePlanner $planner, private CapabilityMatrix $matrix, private ConfigDriftDetector $drift) {}

    public function push(ChangePlanTarget $t): void
    {
        $fw = $t->firewall;
        $lock = Cache::lock("change-push:{$fw->id}", 120);
        if (! $lock->get()) {
            $this->finish($t, 'failed', 'Another change is being pushed to this firewall.');

            return;
        }
        try {
            if (ChangePlanTarget::whereKey($t->id)->where('status', 'queued')->update(['status' => 'pushing']) !== 1) {
                return;     // delivered twice
            }
            $t->refresh();
            foreach (['aliases', 'rules', 'nat'] as $c) {
                if ($why = $this->matrix->refusal($fw, $c)) {
                    throw new RuntimeException($why);
                }
            }
            $before = $this->planner->fetch($fw, 'before-push');
            $t->update(['snapshot_before' => $before->id]);
            if (! hash_equals((string) $t->base_hash, $this->planner->scopeHash($this->planner->items($before)))) {
                $this->finish($t, 'stale', 'The aliases, rules or NAT of this firewall were changed after the plan was made. Nothing was sent; make the change again.');

                return;
            }
            $t->update(['was_clean' => $this->drift->check($fw)?->changes === 0]);
            $this->begin($t);
            $this->send($t);
            $this->readBack($t);
        } catch (\Throwable $e) {
            Log::warning("Plan target {$t->id} failed: ".$e->getMessage());
            $this->finish($t, 'failed', $e->getMessage());
        } finally {
            $lock->release();
        }
    }

    private function begin(ChangePlanTarget $t): void
    {
        if (! $t->firewall->offers('safeapply')) {
            return;
        }
        $n = (int) config('durg-config.safe_seconds');
        $res = $t->firewall->durgFwApi()->post('/api/durgcms/safeapply/begin', ['seconds' => $n]);
        if (($res['status'] ?? '') !== 'ok' || ! preg_match('/\A[0-9a-f]{32}\z/', (string) ($res['id'] ?? ''))) {
            throw new RuntimeException('The firewall did not start a safe apply, nothing was sent: '.mb_substr((string) ($res['message'] ?? 'no reason given'), 0, 200));
        }
        $t->update(['safe_id' => $res['id'], 'safe_deadline' => now()->addSeconds($n), 'rollback' => 'unit']);
    }

    private function send(ChangePlanTarget $t): void
    {
        $api = $t->firewall->durgFwApi()->setApiTimeout(20);
        $done = [];
        try {
            foreach ($t->operations as $o) {
                $done[] = $o;       // before the answer: a lost answer may hide a saved entry
                $res = $this->call($api, $o['kind'], $o['op'], $o['uuid'], $o['fields']);
                if (is_array($res) && (($res['result'] ?? '') === 'failed' || isset($res['errorMessage']))) {
                    array_pop($done);       // refused: not saved
                }
                $this->confirm($o['op'], $res);
            }
            $this->reload($api, array_column($t->operations, 'kind'));
        } catch (\Throwable $e) {
            $why = $e->getMessage();
            if ($t->safe_id) {
                try {
                    $res = $api->post('/api/durgcms/safeapply/cancel', ['id' => $t->safe_id]);
                    $back = ($res['state'] ?? '') === 'rolled_back';
                } catch (\Throwable) {
                    $back = false;
                }
                throw new RuntimeException($why.($back ? ' The firewall took the change back.' : " The firewall takes the change back by itself until {$t->safe_deadline->toTimeString()}; check it then."), 0, $e);
            }
            try {
                $this->undo($api, $done);
                if ($done) {
                    $this->reload($api, array_column($done, 'kind'));
                    $why .= ' The changes already sent were taken back.';
                }
            } catch (\Throwable $x) {
                $why .= ' Taking back the changes already sent failed too ('.$x->getMessage().'): check this firewall now.';
            }
            throw new RuntimeException($why, 0, $e);
        }
    }

    private function call(DurgFwApiService $api, string $kind, string $op, string $uuid, array $fields): mixed
    {
        if ($kind === 'snat_mode') {
            return $api->post('/api/firewall/source_nat/set', ['filter' => ['general' => ['snat_mode' => $fields['mode']]]]);
        }
        $what = $kind === 'alias' ? 'Item' : 'Rule';
        if ($op === 'del') {
            return $api->post("/api/firewall/{$kind}/del{$what}/{$uuid}");
        }
        $nested = [];
        foreach ($fields as $k => $v) {
            data_set($nested, str_replace('/', '.', $k), $v);
        }

        // "set" with a new id creates the entry
        return $api->post("/api/firewall/{$kind}/set{$what}/{$uuid}", [PlanRecorder::KINDS[$kind][1] => $nested]);
    }

    private function confirm(string $op, mixed $res): void
    {
        DurgFwApiService::assertSaved($res, $op === 'del' ? 'The firewall refused to delete an entry' : 'The firewall refused an entry');
        if (! in_array($res['result'] ?? '', $op === 'del' ? ['deleted', 'not found'] : ['saved'], true)) {
            throw new RuntimeException('The firewall did not confirm an entry');
        }
    }

    /** a deleted entry whose secret DURG-CMS does not keep cannot be restored from here */
    private function undo(DurgFwApiService $api, array $done): void
    {
        foreach (array_reverse($done) as $o) {
            if ($o['op'] === 'add') {
                $this->confirm('del', $this->call($api, $o['kind'], 'del', $o['uuid'], []));
            } else {
                if (str_contains(implode('', $o['before']), ConfigNormalizer::HIDDEN)) {
                    throw new RuntimeException('an entry contains a secret');
                }
                $this->confirm('set', $this->call($api, $o['kind'], 'set', $o['uuid'], $o['before']));
            }
        }
    }

    private function reload(DurgFwApiService $api, array $kinds): void
    {
        $steps = [];
        foreach ($kinds as $k) {
            $steps[$k === 'alias' ? 'alias/reconfigure' : 'filter/apply'] = true;
        }
        foreach (array_keys($steps) as $s) {      // every apply reloads the whole filter
            $res = $api->post("/api/firewall/{$s}");
            DurgFwApiService::assertSaved($res, 'the firewall did not load the changes');
            if (stripos((string) ($res['status'] ?? ''), 'ok') === false) {
                throw new RuntimeException('the firewall did not load the changes ('.mb_substr((string) ($res['status'] ?? 'no status'), 0, 100).')');
            }
        }
    }

    /** a new connection; the saved entries must be what was planned */
    private function readBack(ChangePlanTarget $t): void
    {
        $fw = $t->firewall;
        try {
            $snap = $this->planner->fetch($fw, 'after-push');
            if ($t->safe_id) {
                $res = $fw->durgFwApi()->post('/api/durgcms/safeapply/confirm', ['id' => $t->safe_id]);
                if (($res['status'] ?? '') !== 'ok') {
                    // too late, or a confirmation whose answer was lost: the unit knows
                    $this->outcome($t, $snap);

                    return;
                }
            }
        } catch (\Throwable $e) {
            if ($t->safe_id) {
                $t->update(['message' => "Applied, but the firewall does not answer. It takes the change back at {$t->safe_deadline->toTimeString()} unless DURG-CMS reaches it before."]);
                CheckSafeApplyJob::dispatch($t)->delay(now()->addSeconds(20));

                return;
            }
            $this->finish($t, 'check', 'Sent and applied, but the firewall does not answer any more: '.$e->getMessage().' Check it now.');

            return;
        }
        $this->compare($t, $snap);
    }

    /** CheckSafeApplyJob: once more until the unit answers, at most ten minutes longer than its own limit */
    public function checkAgain(ChangePlanTarget $t): void
    {
        $t->refresh();
        if ($t->status !== 'pushing' || ! $t->safe_id) {
            return;
        }
        if ($t->safe_deadline->isFuture()) {
            $this->readBack($t);

            return;
        }
        try {
            $this->outcome($t, null);
        } catch (\Throwable $e) {
            if ($t->safe_deadline->copy()->addMinutes(10)->isFuture()) {
                CheckSafeApplyJob::dispatch($t)->delay(now()->addSeconds(45));

                return;
            }
            $this->finish($t, 'failed', 'The firewall still does not answer, although it should have taken the change back: '.$e->getMessage().' Check it now.');
        }
    }

    /** what the unit itself says about the change */
    private function outcome(ChangePlanTarget $t, ?ConfigSnapshot $snap): void
    {
        $res = $t->firewall->durgFwApi()->get('/api/durgcms/safeapply/status', ['id' => $t->safe_id]);
        $state = $res['state'] ?? '';
        if ($state === 'confirmed') {
            $this->compare($t, $snap ?? $this->planner->fetch($t->firewall, 'after-push'));
        } elseif ($state === 'rolled_back') {
            $this->finish($t, 'rolled_back', 'The firewall took the change back: '.mb_substr((string) ($res['message'] ?? ''), 0, 300).'. The rules are those from before the push.');
            $this->planner->fetch($t->firewall, 'after-push');
            $this->drift->check($t->firewall);
        } elseif ($state === 'pending') {
            throw new RuntimeException('the change is still waiting');
        } else {
            $this->finish($t, 'check', 'The firewall does not know this change any more. Compare the versions.');
        }
    }

    private function compare(ChangePlanTarget $t, ConfigSnapshot $snap): void
    {
        $fw = $t->firewall;
        $t->update(['snapshot_after' => $snap->id]);
        $items = $this->planner->items($snap)['items'];
        $bad = [];
        $last = [];
        foreach ($t->operations as $o) {
            $last[$o['kind'].$o['uuid']] = $o;
        }
        foreach ($last as $o) {
            if ($o['kind'] === 'snat_mode') {
                if (($items['settings|nat']['fields']['outbound/mode'] ?? 'automatic') !== $o['fields']['mode']) {
                    $bad[] = 'outbound NAT mode';
                }

                continue;
            }
            $i = $items[PlanRecorder::KINDS[$o['kind']][0].'|'.$o['uuid']] ?? null;
            if (($o['op'] === 'del') === ($i !== null)) {
                $bad[] = $o['op'] === 'del' ? 'an entry still exists' : 'an entry is missing';
            } elseif ($i) {
                foreach ($o['fields'] as $k => $v) {
                    $is = $i['fields'][$k] ?? '';
                    if (! str_contains($is, ConfigNormalizer::HIDDEN) && ! ChangePlanner::same($k, $v, $is)) {
                        $bad[] = "{$i['label']}: {$k}";
                    }
                }
            }
        }
        if ($bad) {
            $this->finish($t, 'check', 'Applied. The firewall saved some values differently: '.implode(', ', array_slice($bad, 0, 5)).'. Compare the versions.');
        } else {
            $this->finish($t, 'done', 'Applied and read back.');
        }
        // a unit that matched its baseline before the push: the planned state is the new baseline
        if (! $bad && $t->was_clean) {
            ConfigBaseline::create(['firewall_id' => $fw->id, 'config_snapshot_id' => $snap->id, 'approved_by' => $t->plan->pushed_by, 'note' => "Change plan {$t->change_plan_id}: ".mb_substr($t->plan->title, 0, 400)]);
        }
        $this->drift->check($fw);
    }

    public function finish(ChangePlanTarget $t, string $status, string $message): void
    {
        $t->update(['status' => $status, 'message' => mb_substr($message, 0, 1000)]);
        DurgAudit::log('change-push-result', ['plan' => $t->change_plan_id, 'firewall' => $t->firewall_id, 'result' => $status]);
        $all = ChangePlanTarget::where('change_plan_id', $t->change_plan_id)->pluck('status');
        if ($all->intersect(['queued', 'pushing'])->isEmpty()) {
            $ok = $all->every(fn ($s) => $s === 'done');
            ChangePlan::whereKey($t->change_plan_id)->update(['status' => $ok ? 'done' : ($all->intersect(['done', 'check'])->isNotEmpty() ? 'partly' : 'failed')]);
        }
    }
}
