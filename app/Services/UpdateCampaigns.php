<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\MaintenanceWindow;
use App\Models\UpdateCampaign;
use App\Models\UpdateCampaignUnit;
use App\Models\UpdatePack;
use App\Models\UpdatePackPush;
use App\Models\User;
use App\Support\DurgAudit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * DURG-CMS 3.3: firmware updates ring by ring. A person starts each ring; that is possible only when every unit of the
 * rings before it is installed and healthy. A failure stops the campaign: what has not started yet does not start.
 *
 * A second person approves each ring (TwoPersonRule), except a ring of lab units only. The approval is bound to the pack,
 * the options, the units and the results so far.
 */
class UpdateCampaigns
{
    public function __construct(private UpdatePusher $pusher, private TwoPersonRule $rule) {}

    /** @param array<int, string> $rings firewall id => ring */
    public function create(UpdatePack $pack, string $name, array $rings, bool $force, bool $windowOnly, User $user): UpdateCampaign
    {
        $units = Firewall::whereIn('id', array_keys($rings))->get();
        if ($units->isEmpty() || ! in_array('canary', $rings, true)) {
            throw new RuntimeException('Choose at least one firewall for the canary ring.');
        }
        foreach ($units as $fw) {
            if ($fw->isMonitorTier()) {
                throw new RuntimeException("{$fw->name} is enrolled in the monitor tier and cannot be updated from here.");
            }
            if ($fw->ha_peer_id && ($rings[$fw->ha_peer_id] ?? $rings[$fw->id]) !== $rings[$fw->id]) {
                throw new RuntimeException("{$fw->name} and its HA partner have to be in the same ring.");
            }
        }

        return DB::transaction(function () use ($pack, $name, $rings, $force, $windowOnly, $user, $units) {
            $c = UpdateCampaign::create(['name' => $name, 'update_pack_id' => $pack->id, 'force' => $force, 'window_only' => $windowOnly, 'created_by' => $user->id]);
            foreach ($units as $fw) {
                UpdateCampaignUnit::create(['update_campaign_id' => $c->id, 'firewall_id' => $fw->id, 'ring' => $rings[$fw->id]]);
            }
            DurgAudit::log('update-campaign', ['campaign' => $c->id, 'pack' => $pack->id, 'units' => array_count_values($rings)]);

            return $c;
        });
    }

    /** why a unit does not count as updated and healthy; null when it does */
    public function problem(UpdateCampaignUnit $u): ?string
    {
        $p = $u->run;
        $fw = $u->firewall;
        if (! $p) {
            return 'not started';
        }
        if ($p->state !== 'installed') {
            return $p->state === 'failed' ? 'failed: '.mb_substr((string) $p->message, 0, 200) : $p->state;
        }
        if ((Cache::get('firewall_status_'.$fw->id)['online'] ?? false) !== true) {
            return 'installed, but not online';
        }
        $sum = $fw->securitySummary;
        if ($sum?->source !== 'summary' || ! $sum->collected_at || $sum->collected_at->lte($p->finished_at ?? $p->updated_at)) {
            return 'installed; waiting for its first status summary';
        }
        if ($fw->ha_peer_id) {
            $s = DurgHaPair::state($fw);
            if (! $s || ! in_array(DurgHaPair::role($s), ['MASTER', 'BACKUP'], true) || (int) $s['demotion'] > 0 || $s['maintenance']) {
                return 'installed, but its HA state is not healthy';
            }
        }
        $a = FirewallAlert::where('firewall_id', $fw->id)->whereNull('resolved_at')->where('severity', 'critical')->where('first_seen_at', '>=', $p->created_at)->first();

        return $a ? 'new critical alert: '.$a->title : null;
    }

    /** @return Collection<string, Collection<int, UpdateCampaignUnit>> the rings that have units, in order */
    public function rings(UpdateCampaign $c): Collection
    {
        $out = [];
        foreach (UpdateCampaign::RINGS as $r) {
            $units = $c->units->where('ring', $r)->values()->toBase();
            if ($units->isNotEmpty()) {
                $out[$r] = $units;
            }
        }

        return collect($out);
    }

    /** the ring to start next: the first one with units that are not updated and not running; null when none can start */
    public function next(UpdateCampaign $c): ?string
    {
        if (! in_array($c->status, ['open', 'stopped'], true)) {
            return null;
        }
        foreach ($this->rings($c) as $ring => $units) {
            if ($units->contains(fn ($u) => $u->run && in_array($u->run->state, UpdatePackPush::ACTIVE, true))) {
                return null;
            }
            if ($this->due($units)->isNotEmpty()) {
                return $ring;
            }
            if ($units->contains(fn ($u) => $this->problem($u) !== null)) {
                return null;
            }
        }

        return null;
    }

    /** units without a successful push: never started, or failed */
    private function due(Collection $units): Collection
    {
        return $units->filter(fn ($u) => ! $u->run || $u->run->state === 'failed');
    }

    /** covers what the approver sees: pack, options, units of the ring and every result so far */
    public function hash(UpdateCampaign $c, string $ring): string
    {
        $units = $c->units->sortBy('firewall_id')->map(fn ($u) => [$u->firewall_id, $u->ring, $u->update_pack_push_id, $u->run?->state])->values()->all();

        return hash('sha256', json_encode([$c->id, $c->pack->sha256, $c->force, $c->window_only, $ring, $units], JSON_THROW_ON_ERROR));
    }

    public function needsApproval(UpdateCampaign $c, string $ring): bool
    {
        return $c->units->where('ring', $ring)->contains(fn ($u) => ! $u->firewall->is_lab);
    }

    public function phrase(UpdateCampaign $c, string $ring): string
    {
        $n = $this->due($c->units->where('ring', $ring))->count();

        return 'UPDATE '.$n.' FIREWALL'.($n === 1 ? '' : 'S');
    }

    public function start(UpdateCampaign $c, string $ring, string $hash, string $phrase, User $user): array
    {
        return Cache::lock("update-campaign:{$c->id}", 60)->block(5, function () use ($c, $ring, $hash, $phrase, $user) {
            $c = UpdateCampaign::with(['pack', 'units.firewall.securitySummary', 'units.run'])->findOrFail($c->id);
            if ($this->next($c) !== $ring) {
                throw new RuntimeException('This ring cannot start: every firewall of the rings before it has to be installed and healthy.');
            }
            if (! hash_equals($this->hash($c, $ring), $hash)) {
                throw new RuntimeException('The campaign has changed since you opened it. Look at it again.');
            }
            if ($phrase !== $this->phrase($c, $ring)) {
                throw new RuntimeException('Type exactly: '.$this->phrase($c, $ring));
            }
            if (! is_readable($c->pack->path())) {
                throw new RuntimeException('The pack file is missing on DURG-CMS; import it again.');
            }
            $due = $this->due($c->units->where('ring', $ring));
            if ($ring === 'production' && $c->window_only) {
                $held = MaintenanceWindow::heldUnits();
                $out = $due->reject(fn ($u) => in_array($u->firewall_id, $held, true));
                if ($out->isNotEmpty()) {
                    throw new RuntimeException('Production starts only inside a maintenance window. Without one now: '.$out->take(5)->map(fn ($u) => $u->firewall->name)->implode(', ').($out->count() > 5 ? ' and more' : '').'.');
                }
            }
            if ($this->needsApproval($c, $ring) && ! $this->rule->consume('update', $c->id, $hash)) {
                throw new RuntimeException('Another administrator has to approve this ring first.');
            }
            $c->update(['status' => 'open', 'message' => null]);
            $by = $due->keyBy('firewall_id');
            $r = $this->pusher->push($c->pack, $due->map(fn ($u) => $u->firewall), $user->id, true, $c->force,
                fn (UpdatePackPush $p) => $by[$p->firewall_id]->update(['update_pack_push_id' => $p->id]));
            DurgAudit::log('update-campaign-ring', ['campaign' => $c->id, 'ring' => $ring, 'queued' => $r['queued'], 'skipped' => count($r['skipped'])]);

            return $r;
        });
    }

    /** why a queued push of a campaign must not start any more */
    public static function hold(UpdatePackPush $p): ?string
    {
        $u = UpdateCampaignUnit::with('campaign')->where('update_pack_push_id', $p->id)->first();
        $c = $u?->campaign;
        if (! $c) {
            return null;
        }
        if ($c->status !== 'open') {
            return 'Not started: the campaign was '.$c->status.'.';
        }
        if ($u->ring === 'production' && $c->window_only && ! in_array($u->firewall_id, MaintenanceWindow::heldUnits(), true)) {
            return 'Not started: the maintenance window has ended.';
        }

        return null;
    }

    /** a failed push stops its campaign */
    public static function failed(UpdatePackPush $p, string $why): void
    {
        $u = UpdateCampaignUnit::with(['campaign', 'firewall'])->where('update_pack_push_id', $p->id)->first();
        if ($u && $u->campaign->status === 'open') {
            $u->campaign->update(['status' => 'stopped', 'message' => mb_substr("{$u->firewall->name}: {$why}", 0, 500)]);
            DurgAudit::log('update-campaign-stopped', ['campaign' => $u->campaign->id, 'firewall' => $u->firewall_id, 'ring' => $u->ring]);
        }
    }

    public function finishIfDone(UpdateCampaign $c): void
    {
        if ($c->status === 'open' && $c->units->every(fn ($u) => $this->problem($u) === null)) {
            $c->update(['status' => 'done']);
            DurgAudit::log('update-campaign-done', ['campaign' => $c->id]);
        }
    }
}
