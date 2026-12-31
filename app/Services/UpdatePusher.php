<?php

namespace App\Services;

use App\Jobs\PushUpdatePackJob;
use App\Models\Firewall;
use App\Models\UpdatePack;
use App\Models\UpdatePackPush;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * DURG-CMS 3.2/3.3: queues the pushes of one update pack. One update at a time per unit, and for firmware per HA pair: a
 * unit is skipped while its partner is being updated by another push.
 */
class UpdatePusher
{
    /**
     * @param  iterable<Firewall>  $units
     * @param  ?callable(UpdatePackPush): void  $created  called for each push before it starts
     * @return array{queued: int, skipped: list<string>, paired: int}
     *
     * @throws LockTimeoutException
     */
    public function push(UpdatePack $pack, iterable $units, ?int $userId, bool $reboot, bool $force, ?callable $created = null): array
    {
        $firmware = $pack->kind === 'firmware';
        $skipped = $pushes = [];
        $paired = 0;
        // two requests at the same moment must not both see a free pair
        Cache::lock('update-pusher', 60)->block(10, function () use ($pack, $units, $userId, $reboot, $force, $created, $firmware, &$skipped, &$pushes, &$paired) {
            foreach ($units as $fw) {
                if ($why = $this->refusal($fw, $firmware, array_keys($pushes))) {
                    $skipped[] = "{$fw->name} ({$why})";

                    continue;
                }
                $pushes[$fw->id] = [UpdatePackPush::create(['update_pack_id' => $pack->id, 'firewall_id' => $fw->id, 'created_by' => $userId,
                    'state' => 'queued', 'reboot' => $firmware && $reboot, 'force' => $firmware && $force]), $fw];
            }
            // a firmware update with reboot of both units of an HA pair runs in order - the secondary first; the primary
            // starts when the secondary runs the update and is a healthy standby again (PushUpdatePackJob)
            foreach ($pushes as [$push, $fw]) {
                if ($push->reboot && $fw->ha_role === 'primary' && $fw->ha_peer_id && isset($pushes[$fw->ha_peer_id])) {
                    [$first, $sec] = $pushes[$fw->ha_peer_id];
                    $push->update(['wait_for_push_id' => $first->id, 'message' => "Waits for the secondary {$sec->name} (HA pair order)."]);
                    $paired++;
                }
                if ($created) {
                    $created($push);
                }
            }
        });
        foreach ($pushes as [$push]) {
            PushUpdatePackJob::dispatch($push->id);
        }

        return ['queued' => count($pushes), 'skipped' => $skipped, 'paired' => $paired];
    }

    /** @param list<int> $same units of the same request: their order is kept by wait_for_push_id */
    private function refusal(Firewall $fw, bool $firmware, array $same): ?string
    {
        if ($fw->isMonitorTier()) {
            return __('monitor tier');
        }
        if (UpdatePackPush::active()->where('firewall_id', $fw->id)->exists()) {
            return __('an update is still running');
        }
        if ($firmware && ! in_array($fw->ha_peer_id, $same, true)) {
            $partners = Firewall::where('ha_peer_id', $fw->id)->pluck('id')->push($fw->ha_peer_id)->filter()->diff($same);
            if ($partners->isNotEmpty() && UpdatePackPush::active()->whereIn('firewall_id', $partners)
                ->whereHas('pack', fn ($q) => $q->where('kind', 'firmware'))->exists()) {
                return __('its HA partner is being updated');
            }
        }

        return null;
    }
}
