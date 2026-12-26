<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** DURG-CMS 2.7.0: the site status board as CSV (audit evidence: state of every managed DURG-FW). */
class FirewallStatusExportController extends Controller
{
    public function __invoke()
    {
        $user = auth()->user();
        $q = Firewall::with(['company', 'configBackup'])->orderBy('name');
        if (!$user->isGlobalAdmin()) {
            $q->where('company_id', $user->company_id);
        }
        $baseline = (string) (SystemSetting::where('key', 'durg_baseline_release')->value('value') ?? '');
        $cell = function ($v) {
            $v = (string) $v;
            if ($v !== '' && str_contains('=+-@', $v[0])) {
                $v = "'" . $v;                       // no spreadsheet formulas
            }
            return '"' . str_replace('"', '""', $v) . '"';
        };
        $rows = [['group', 'name', 'site_id', 'tier', 'address', 'management_url', 'status', 'last_check_utc', 'release',
            'baseline', 'last_backup_utc', 'api_user_expires', 'certificate_trust']];
        foreach ($q->get() as $fw) {
            $c = Cache::get('firewall_status_' . $fw->id);
            $online = is_array($c) && array_key_exists('online', $c) ? ((bool) $c['online'] ? 'online' : 'offline') : 'unknown';
            $flat = is_array($c['data'] ?? null) ? $c['data'] : [];
            $bk = $fw->configBackup;
            $rows[] = [
                $fw->company->name ?? '', $fw->name, $fw->durg_site_id, $fw->durg_tier, $fw->address, $fw->url, $online,
                isset($c['updated_at']) ? Carbon::parse($c['updated_at'])->utc()->format('Y-m-d H:i') : '',
                $flat['product_version'] ?? $flat['version'] ?? '', $baseline,
                ($bk && $bk->status === 'success' && $bk->pulled_at) ? $bk->pulled_at->utc()->format('Y-m-d H:i') : ($bk->status ?? 'none'),
                optional($fw->durg_api_user_expires)->format('Y-m-d'),
                $fw->tls_public_key_pin ? 'key pin' : (config('services.firewall.ca_bundle') ? 'fleet CA' : 'not pinned'),
            ];
        }
        $csv = implode("\r\n", array_map(fn ($r) => implode(',', array_map($cell, $r)), $rows)) . "\r\n";
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="durg-cms-site-status-' . now()->format('Ymd-His') . '.csv"',
        ]);
    }
}
