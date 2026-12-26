<?php

namespace App\Console\Commands;

use App\Models\Firewall;
use Illuminate\Console\Command;

/** DURG-CMS 2.7.0: "site_id,wg_pubkey" of every enrolled DURG-FW with a management tunnel (hub peer list). */
class DurgWgKeys extends Command
{
    protected $signature = 'durg:wg-keys';

    protected $description = 'WireGuard public keys of the enrolled DURG-FW units (for durg-cms-peers.sh on the hub)';

    public function handle(): int
    {
        foreach (Firewall::whereNotNull('durg_wg_pubkey')->orderBy('durg_site_id')->get() as $fw) {
            $this->line($fw->durg_site_id . ',' . $fw->durg_wg_pubkey);
        }
        return 0;
    }
}
