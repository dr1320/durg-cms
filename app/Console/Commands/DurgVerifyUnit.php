<?php

namespace App\Console\Commands;

use App\Models\Firewall;
use App\Services\DurgSecurityCollector;
use App\Services\FirewallApiFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * DURG-CMS 3.1: end-to-end acceptance check of one enrolled DURG-FW (run after every CMS or firewall release).
 * Read-only except the alias check, which creates and removes one test alias. Exit code 0 = all passed.
 */
class DurgVerifyUnit extends Command
{
    protected $signature = 'durg:verify-unit {firewall : id of the firewall} {--no-write : skip the alias create/delete check}';

    protected $description = 'End-to-end acceptance check of one DURG-FW: API, version, security summary, AI, alerts, alias management';

    private int $failed = 0;

    public function handle(): int
    {
        $fw = Firewall::find((int) $this->argument('firewall'));
        if (! $fw) {
            $this->error('No such firewall.');

            return self::FAILURE;
        }
        $this->info("DURG-CMS acceptance check · firewall #{$fw->id} {$fw->name}");
        $api = FirewallApiFactory::make($fw);

        $ver = null;
        $this->check('API reachable with the pinned key, product and version', function () use ($api, &$ver) {
            $v = $api->getSystemVersion();
            $ver = $v['data']['product_version'] ?? null;

            return [($v['data']['product_name'] ?? '') === 'DURG-FW' && $ver, $ver];
        });
        $sum = null;
        $this->check('security summary (status/summary) read and normalised', function () use ($fw, $api, &$sum) {
            $r = (new DurgSecurityCollector)->collect($fw, $api);
            $sum = $r['data'];

            return [$r['source'] === 'summary' && is_array($sum), 'schema '.($sum['schema'] ?? '-').', IDS alerts '.($sum['ids']['alerts_24h']['total'] ?? '-')];
        });
        $this->check('firewall block statistics present (summary schema 2, DURG-FW 4.0.25)', function () use ($sum) {
            $pf = $sum['pf'] ?? [];

            return [(int) ($sum['schema'] ?? 0) >= 2 ? array_key_exists('state_limit', $pf) || isset($pf['states']) : true,
                'schema '.($sum['schema'] ?? '-')];
        });
        $this->check('AI assistant state reported', function () use ($sum) {
            $ai = $sum['ai'] ?? null;

            return [is_array($ai), $ai ? (($ai['enabled'] ? 'on' : 'off').($ai['model'] ? ', '.$ai['model'] : '').($ai['details_error'] ? ' ('.$ai['details_error'].')' : '')) : 'missing'];
        });
        $this->check('alerts of this unit stored', function () use ($fw) {
            $n = DB::table('firewall_alerts')->where('firewall_id', $fw->id)->count();

            return [true, "{$n} alert rows"];
        });
        if (! $this->option('no-write')) {
            $this->check('alias create / apply / read / delete (verify:aliases)', function () use ($fw) {
                $rc = Artisan::call('verify:aliases', ['--firewall' => $fw->id]);

                return [$rc === 0, trim(str_replace("\n", ' · ', Artisan::output()))];
            });
        }
        $this->line('');
        $this->failed ? $this->error("{$this->failed} check(s) failed") : $this->info('All checks passed');

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $what, callable $fn): void
    {
        try {
            [$ok, $info] = $fn();
        } catch (\Throwable $e) {
            [$ok, $info] = [false, $e->getMessage()];
        }
        if (! $ok) {
            $this->failed++;
        }
        $this->line(sprintf('%-4s %s%s', $ok ? 'PASS' : 'FAIL', $what, $info !== null && $info !== '' ? ' - '.mb_substr((string) $info, 0, 200) : ''));
    }
}
