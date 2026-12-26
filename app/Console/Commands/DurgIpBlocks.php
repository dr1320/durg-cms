<?php

namespace App\Console\Commands;

use App\Services\DurgIpBlocker;
use Illuminate\Console\Command;

/** DURG-CMS 3.2: remove IP blocks whose time is up (scheduled every minute). */
class DurgIpBlocks extends Command
{
    protected $signature = 'durg:ip-blocks';
    protected $description = 'Remove expired IP blocks from the units (retries units that were unreachable).';

    public function handle(DurgIpBlocker $blocker): int
    {
        $r = $blocker->expire();
        if ($r['removed'] || $r['failed']) {
            $this->info("removed {$r['removed']}, failed {$r['failed']} (retried next run)");
        }
        return self::SUCCESS;
    }
}
