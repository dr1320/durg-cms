<?php

namespace App\Services;

use App\Jobs\FleetBlockJob;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\FleetBlock;
use App\Models\User;
use App\Support\DurgAudit;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * DURG-CMS 3.3: emergency block of one address on all units of a group or the fleet. It acts at once and is reviewed
 * afterwards (decision 3); the typed phrase holds the exact number of firewalls.
 */
class FleetBlocker
{
    public function __construct(private DurgIpBlocker $blocker) {}

    /** @return Collection<int, Firewall> */
    public function units(?Company $group): Collection
    {
        return Firewall::with('securitySummary')->when($group, fn ($q) => $q->where('company_id', $group->id))->orderBy('name')->get()
            ->reject(fn (Firewall $f) => $f->isMonitorTier() || ($f->ha_role === 'secondary' && $f->ha_peer_id && ! $f->offers('block')))->values()->toBase();
    }

    public function phrase(int $n): string
    {
        return "BLOCK ON {$n} FIREWALL".($n === 1 ? '' : 'S');
    }

    public function block(string $ip, int $hours, string $reason, ?Company $group, string $phrase, User $user, ?string $from): FleetBlock
    {
        if (! config('durg-security.ip_block.enabled', true)) {
            throw new RuntimeException('IP blocking is switched off (DURG_IP_BLOCK=0).');
        }
        if (! $user->isGlobalAdmin() && (! $user->isAdmin() || $group === null || $group->id !== $user->company_id)) {
            throw new RuntimeException('You can block only on the firewalls of your own group.');
        }
        $ip = (string) inet_ntop((string) inet_pton($ip));
        $units = $this->units($group);
        if ($units->isEmpty()) {
            throw new RuntimeException('There is no firewall to block on.');
        }
        if ($from !== null && @inet_pton($from) === inet_pton($ip)) {
            throw new RuntimeException('This is your own address.');
        }
        // no unit may lose another managed unit either
        foreach (Firewall::all() as $fw) {
            if ($why = $this->blocker->refusal($fw, $ip)) {
                throw new RuntimeException($why);
            }
        }
        if ($phrase !== $this->phrase($units->count())) {
            throw new RuntimeException('Type exactly: '.$this->phrase($units->count()));
        }
        if (FleetBlock::where('ip', $ip)->where('company_id', $group?->id)->whereNull('removed_at')->where('expires_at', '>', now())->exists()) {
            throw new RuntimeException('This address is already blocked there.');
        }
        $b = FleetBlock::create(['ip' => $ip, 'hours' => $hours, 'reason' => $reason, 'company_id' => $group?->id, 'created_by' => $user->id, 'expires_at' => now()->addHours($hours)]);
        // listed with the overrides until somebody has looked at it
        Approval::create(['subject_type' => 'fleet block', 'subject_id' => $b->id, 'hash' => hash('sha256', $ip.'|'.$b->id), 'decision' => 'emergency', 'requested_by' => $user->id, 'decided_by' => $user->id,
            'reason' => mb_substr("{$ip} for {$hours} h on {$units->count()} firewalls: {$reason}", 0, 500)]);
        DurgAudit::log('fleet-block', ['block' => $b->id, 'ip' => $ip, 'hours' => $hours, 'group' => $group?->id, 'firewalls' => $units->count(), 'reason' => $reason]);
        foreach ($units as $fw) {
            FleetBlockJob::dispatch($b->id, $fw->id, $user->id);
        }

        return $b;
    }

    /** @return int units that could not be reached; the block ends there with its time */
    public function remove(FleetBlock $b, User $user): int
    {
        $b->update(['removed_at' => now()]);        // jobs that have not started yet do nothing any more
        DurgAudit::log('fleet-block-removed', ['block' => $b->id, 'ip' => $b->ip]);
        $left = 0;
        foreach ($b->blocks()->active()->with('firewall')->get() as $x) {
            try {
                $this->blocker->remove($x, 'manual', $user);
            } catch (\Throwable) {
                $x->update(['expires_at' => now(), 'removed_reason' => 'manual']);    // durg:ip-blocks repeats it every minute
                $left++;
            }
        }

        return $left;
    }
}
