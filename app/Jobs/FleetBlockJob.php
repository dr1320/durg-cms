<?php

namespace App\Jobs;

use App\Models\Firewall;
use App\Models\FleetBlock;
use App\Models\User;
use App\Services\DurgIpBlocker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** DURG-CMS 3.3: sets one block of a group or the fleet on one unit; repeated while the unit does not answer */
class FleetBlockJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 85;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public int $blockId, public int $firewallId, public int $userId) {}

    public function handle(DurgIpBlocker $blocker): void
    {
        $b = FleetBlock::find($this->blockId);
        $fw = Firewall::find($this->firewallId);
        $user = User::find($this->userId);
        if ($b && $fw && $user && ! $b->ended()) {
            $blocker->place($fw, $b->ip, max(1, (int) ceil(now()->diffInMinutes($b->expires_at) / 60)), $user, null, $b->reason, $b);
        }
    }
}
