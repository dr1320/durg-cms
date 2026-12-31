<?php

namespace App\Console\Commands;

use App\Models\Firewall;
use App\Services\ConfigSnapshotStore;
use Illuminate\Console\Command;

/** DURG-CMS 3.3: moves the unencrypted copies of 3.2 and older into the encrypted history and removes left-over files */
class DurgConfigHistory extends Command
{
    protected $signature = 'durg:config-history';

    protected $description = 'Encrypt configuration backups kept by DURG-CMS 3.2 and older, and remove files of deleted firewalls';

    public function handle(ConfigSnapshotStore $store): int
    {
        $n = 0;
        foreach (Firewall::query()->orderBy('id')->get() as $fw) {
            $n += $store->importLegacy($fw) ? 1 : 0;
        }
        $this->info("{$n} old backup(s) encrypted, {$store->removeOrphans()} folder(s) of deleted firewalls removed.");

        return self::SUCCESS;
    }
}
