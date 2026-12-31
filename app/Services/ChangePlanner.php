<?php

namespace App\Services;

use App\Jobs\PrepareChangePlanJob;
use App\Models\ChangePlan;
use App\Models\ChangePlanTarget;
use App\Models\ConfigSnapshot;
use App\Models\Firewall;
use App\Models\User;
use App\Support\DurgAudit;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** DURG-CMS 3.3: turns recorded operations into a plan: fresh configuration, differences, management guard, hash */
class ChangePlanner
{
    private const SCOPE = ['Aliases', 'Firewall rules', 'NAT'];

    public function __construct(private ConfigSnapshotStore $store, private ConfigNormalizer $normalizer, private ConfigSemanticDiff $diff, private ManagementGuard $guard) {}

    /** @param array<int, list<array>> $ops */
    public function create(string $title, array $ops, User $user): ChangePlan
    {
        $units = Firewall::whereIn('id', array_keys($ops))->get();
        $companies = $units->pluck('company_id')->unique();
        $plan = DB::transaction(function () use ($title, $ops, $user, $units, $companies) {
            $plan = ChangePlan::create(['title' => mb_substr($title, 0, 200), 'created_by' => $user->id, 'expires_at' => now()->addHours(ChangePlan::HOURS),
                'company_id' => $companies->count() === 1 ? $companies->first() : null]);
            foreach ($units as $fw) {
                ChangePlanTarget::create(['change_plan_id' => $plan->id, 'firewall_id' => $fw->id, 'operations' => $ops[$fw->id]]);
            }

            return $plan;
        });
        DurgAudit::log('change-plan', ['plan' => $plan->id, 'title' => $plan->title, 'firewalls' => $units->pluck('id')->all()]);
        foreach ($plan->targets as $t) {
            $units->count() === 1 ? PrepareChangePlanJob::dispatchSync($t) : PrepareChangePlanJob::dispatch($t);
        }

        return $plan->refresh();
    }

    /** reads the unit's configuration now and keeps it as a version */
    public function fetch(Firewall $fw, string $reason): ConfigSnapshot
    {
        $xml = $fw->durgFwApi()->downloadBackup();
        $this->normalizer->normalize($xml);

        return $this->store->add($fw, $xml, $reason);
    }

    public function items(ConfigSnapshot $s): array
    {
        return $this->normalizer->normalize($this->store->read($s));
    }

    /** the state of everything a plan can change; expiring IP blocks are not a change by somebody else */
    public function scopeHash(array $config): string
    {
        $r = [];
        foreach ($config['items'] as $id => $i) {
            if (in_array($i['section'], self::SCOPE, true) && ($i['fields']['name'] ?? '') !== DurgIpBlocker::ALIAS) {
                // a unit writes empty sections when it saves something else: not a change
                $f = $i['model'] || $i['settings'] ? array_filter($i['fields'], fn ($v) => $v !== '') : $i['fields'];
                if ($i['settings'] && ! $f) {
                    continue;
                }
                ksort($f);
                $r[$id] = $f;
            }
        }
        ksort($r);

        return hash_hmac('sha256', serialize([$r, $config['order']]), 'plan|'.config('app.key'));
    }

    /**
     * The configuration after the operations, and the operations with everything decided: a toggle becomes on or off, and
     * each one keeps the values it replaces.
     *
     * @return array{0: array<string, array>, 1: list<array>, 2: list<string>}
     */
    public function apply(array $items, array $ops): array
    {
        $touched = [];
        $order = array_keys($ops);
        foreach ($order as $n) {
            $o = $ops[$n];
            if ($o['kind'] === 'snat_mode') {
                $id = 'settings|nat';
                $items[$id] ??= ['section' => 'NAT', 'list' => 'nat', 'label' => 'settings', 'natural' => '', 'settings' => true, 'model' => false, 'fields' => []];
                $ops[$n]['before'] = ['mode' => $items[$id]['fields']['outbound/mode'] ?? 'automatic'];
                $items[$id]['fields']['outbound/mode'] = $o['fields']['mode'];
                $touched[] = $id;

                continue;
            }
            [$list, , $switch, $on] = PlanRecorder::KINDS[$o['kind']];
            $id = $list.'|'.$o['uuid'];
            $was = $items[$id] ?? null;
            if ($o['op'] !== 'add' && ! $was) {
                throw new RuntimeException('An entry of this change no longer exists on the firewall. Reload the list and try again.');
            }
            $touched[] = $id;
            if ($o['op'] === 'del') {
                $ops[$n]['before'] = $was['fields'];
                unset($items[$id]);

                continue;
            }
            $fields = $o['fields'];
            if ($o['op'] === 'toggle') {
                $off = $on === '1' ? '0' : '1';
                $fields = [$switch => $fields['to'] ?? (($was['fields'][$switch] ?? $on) === $on ? $off : $on)];
            }
            if ($was) {
                // the pages send every field; only what differs is part of the change
                $fields = array_filter($fields, fn ($v, $k) => ! self::same($k, $v, $was['fields'][$k] ?? ''), ARRAY_FILTER_USE_BOTH);
                if (! $fields) {
                    unset($ops[$n]);

                    continue;
                }
            }
            $new = $was ?? ['section' => $o['kind'] === 'alias' ? 'Aliases' : ($o['kind'] === 'filter' ? 'Firewall rules' : 'NAT'), 'list' => $list, 'natural' => '', 'settings' => false, 'model' => true, 'fields' => []];
            $ops[$n]['before'] = $was ? array_intersect_key($was['fields'], $fields) + array_fill_keys(array_keys($fields), '') : null;
            $ops[$n]['op'] = $o['op'] === 'add' ? 'add' : 'set';
            $ops[$n]['fields'] = $fields;
            $new['fields'] = array_merge($new['fields'], $fields);
            $new['label'] = mb_substr($new['fields']['name'] ?? $new['fields']['descr'] ?? $new['fields']['description'] ?? ($new['label'] ?? ''), 0, 120);
            $items[$id] = $new;
        }

        return [$items, array_values($ops), array_values(array_unique($touched))];
    }

    /** the same value for the unit: order of a list, letter case of a protocol, and empty, 0 or any for "not set" */
    public static function same(string $field, string $a, string $b): bool
    {
        if (in_array($field, ['name', 'description', 'descr'], true)) {
            return $a === $b;
        }
        $n = function (string $v) use ($field) {
            $v = trim($v);
            if ($field === 'protocol') {
                $v = strtolower($v);
            } elseif (in_array($field, ['content', 'interface', 'category', 'categories'], true)) {
                $p = array_unique(preg_split('/[\s,]+/', $v, -1, PREG_SPLIT_NO_EMPTY) ?: []);
                sort($p);
                $v = implode(' ', $p);
            }

            return in_array($v, ['', '0', 'any'], true) ? '' : $v;
        };

        return $n($a) === $n($b);
    }

    public function prepare(ChangePlanTarget $t): void
    {
        $fw = $t->firewall;
        try {
            if ($fw->ha_role === 'secondary' && $fw->haPeer) {
                throw new RuntimeException("This is the secondary of an HA pair: its rules come from {$fw->haPeer->name}. Make the change there.");
            }
            $snap = $this->fetch($fw, 'plan');
            $config = $this->items($snap);
            [$after, $ops, $touched] = $this->apply($config['items'], $t->operations);
            $changes = $this->diff->compare($config, ['items' => $after, 'order' => $config['order']]);
            $g = $this->guard->check($fw, $config['items'], $after, $touched);
            if (! $changes) {
                $g['refusals'][] = 'Nothing would change on this firewall.';
            }
            $t->update(['operations' => $ops, 'changes' => $changes, 'base_hash' => $this->scopeHash($config), 'refusals' => $g['refusals'], 'warnings' => $g['warnings'],
                'status' => $g['refusals'] ? 'refused' : 'ready', 'snapshot_before' => $snap->id, 'message' => null]);
        } catch (\Throwable $e) {
            $this->refuse($t, $e->getMessage());

            return;
        }
        $this->finishPreparing($t->plan);
    }

    public function refuse(ChangePlanTarget $t, string $why): void
    {
        $t->update(['status' => 'refused', 'refusals' => [mb_substr($why, 0, 500)]]);
        $this->finishPreparing($t->plan);
    }

    /** the last target closes the preparation; the hash covers targets, operations and starting configurations */
    private function finishPreparing(ChangePlan $plan): void
    {
        DB::transaction(function () use ($plan) {
            $p = ChangePlan::whereKey($plan->id)->lockForUpdate()->first();
            $targets = $p ? ChangePlanTarget::where('change_plan_id', $p->id)->orderBy('firewall_id')->get() : collect();
            if (! $p || $p->status !== 'preparing' || $targets->contains('status', 'preparing')) {
                return;
            }
            $p->update(['status' => $targets->contains('status', 'refused') ? 'refused' : 'ready', 'hash' => self::hash($targets)]);
        });
    }

    /** @param iterable<ChangePlanTarget> $targets */
    public static function hash(iterable $targets): string
    {
        $r = [];
        foreach ($targets as $t) {
            $r[$t->firewall_id] = [$t->operations, $t->base_hash];
        }
        ksort($r);

        return hash('sha256', json_encode($r, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** several firewalls, or a possible effect on the management connection */
    public function needsApproval(ChangePlan $plan): bool
    {
        return $plan->targets->count() > 1 || $plan->targets->contains(fn ($t) => (bool) $t->warnings);
    }
}
