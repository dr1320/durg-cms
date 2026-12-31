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
        foreach (\App\Models\Firewall::with('securitySummary')->where('blocks_on_unit', false)->get() as $fw) {
            try {
                $blocker->move($fw);
            } catch (\Throwable $e) {
                $this->warn("{$fw->name}: blocks not moved to the unit yet (" . mb_substr($e->getMessage(), 0, 200) . ')');
            }
        }
        $r = $blocker->expire();
        if ($r['removed'] || $r['failed']) {
            $this->info("removed {$r['removed']}, failed {$r['failed']} (retried next run)");
        }
        return self::SUCCESS;
    }
}
