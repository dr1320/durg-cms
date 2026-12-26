<?php

namespace App\Console\Commands;

use App\Models\Firewall;
use App\Services\DurgFwApiService;
use Illuminate\Console\Command;

/**
 * DURG-CMS 3.1: acceptance check of alias management against a live DURG-FW.
 *
 * Creates one host alias named durgcms_verify_<time>, applies it, reads it back by its uuid and
 * deletes exactly that alias again (never by list position). Output goes to the console only
 * (3.0.0 wrote a debug file into the read-only application folder and failed in the container).
 */
class VerifyAliases extends Command
{
    protected $signature = 'verify:aliases {--firewall= : id of the firewall (default: the first one)}';

    protected $description = 'Verify alias create / read / delete against a live DURG-FW (creates and removes one test alias)';

    public function handle(): int
    {
        $firewall = $this->option('firewall') ? Firewall::find((int) $this->option('firewall')) : Firewall::orderBy('id')->first();
        if (! $firewall) {
            $this->error('No firewall found.');

            return self::FAILURE;
        }
        $this->info("Firewall #{$firewall->id} {$firewall->name}");
        $api = new DurgFwApiService($firewall);
        $name = 'durgcms_verify_'.time();
        $uuid = null;
        try {
            $created = $api->createFirewallAlias([
                'name' => $name, 'type' => 'host', 'content' => '198.51.100.250',
                'description' => 'DURG-CMS verify:aliases (removed again)', 'enabled' => '1',
            ]);
            $uuid = $created['uuid'] ?? ($created['data']['uuid'] ?? null);
            if (($created['result'] ?? ($created['data']['result'] ?? '')) !== 'saved' || ! $uuid) {
                $this->error('create: '.json_encode($created));

                return self::FAILURE;
            }
            $this->line("create  : saved ({$uuid})");
            $api->applyFirewallAliases();
            $back = $api->getFirewallAlias($uuid);
            $readName = $back['data']['name'] ?? null;
            if ($readName !== $name) {
                $this->error('read back: name does not match ('.json_encode($readName).')');

                return self::FAILURE;
            }
            $this->line('read    : ok');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('error: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($uuid) {
                try {
                    $api->deleteFirewallAlias($uuid);
                    $api->applyFirewallAliases();
                    $this->line('delete  : ok (only the test alias)');
                } catch (\Throwable $e) {
                    $this->error("delete failed - remove alias {$name} by hand: ".$e->getMessage());
                }
            }
        }
    }
}
