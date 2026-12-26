<?php

namespace App\Console\Commands;

use App\Models\Firewall;
use App\Models\SystemSetting;
use Illuminate\Console\Command;

/**
 * DURG-CMS 2.7.0: writes the input of sites/site-check.sh (sites.csv, keys/, pins.csv, tiers.csv, baseline.txt)
 * from the firewalls in the database, so "durgctl sites" checks exactly what the application manages.
 * Used inside a throw-away container only (the directory holds the API keys).
 */
class DurgSitesExport extends Command
{
    protected $signature = 'durg:sites-export {dir : output directory (created, mode 700)}';

    protected $description = 'Export the managed DURG-FW units for the site check';

    public function handle(): int
    {
        $d = rtrim((string) $this->argument('dir'), '/');
        @mkdir($d . '/keys', 0700, true);
        chmod($d, 0700);
        $csv = ["site_id,name,location,mgmt_url,api_user_expires,hostname,tunnel_ip,site_type"];
        $pins = $tiers = [];
        $clean = fn ($v) => str_replace([',', "\n", "\r"], [' ', ' ', ''], (string) $v);
        foreach (Firewall::orderBy('name')->get() as $fw) {
            $id = $fw->durg_site_id ?: 'fw' . $fw->id;
            $host = parse_url($fw->url, PHP_URL_HOST) ?: '';
            $csv[] = implode(',', [$id, $clean($fw->name), $clean($fw->address), $fw->url,
                optional($fw->durg_api_user_expires)->format('Y-m-d') ?? '', $clean($fw->name), $host, $fw->durg_site_type ?? 'closed']);
            if ($fw->tls_public_key_pin) {
                $pins[] = $id . ',' . substr($fw->tls_public_key_pin, 8);
            }
            $tiers[] = $id . ',' . ($fw->durg_tier ?: 'manage');
            $k = $d . '/keys/' . $id . '.txt';
            file_put_contents($k, 'key=' . $fw->api_key . "\nsecret=" . $fw->api_secret . "\n");
            chmod($k, 0600);
        }
        file_put_contents($d . '/sites.csv', implode("\n", $csv) . "\n");
        file_put_contents($d . '/pins.csv', $pins ? implode("\n", $pins) . "\n" : '');
        file_put_contents($d . '/tiers.csv', $tiers ? implode("\n", $tiers) . "\n" : '');
        $base = (string) (SystemSetting::where('key', 'durg_baseline_release')->value('value') ?? '');
        if ($base !== '') {
            file_put_contents($d . '/baseline.txt', $base . "\n");
        }
        $this->line('Exported ' . (count($csv) - 1) . ' firewall(s)' . ($base !== '' ? ", baseline $base" : ''));
        return 0;
    }
}
