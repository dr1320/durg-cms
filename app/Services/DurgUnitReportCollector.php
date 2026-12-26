<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\FirewallUnitReport;

/**
 * DURG-CMS 3.2.0-rc10: collect the archived Security reports of a unit (DURG-FW 4.0.42 and later):
 * api/durgcms/report/archive, then api/durgcms/report/download for each report not stored yet. A report is kept only
 * when sha256(text) equals the fingerprint the unit lists for it. Needs the privilege "DURG-CMS: Security reports"
 * (api-durgcms-reports), granted at enrollment: units enrolled before 4.0.42 answer 403 until the enrollment is renewed.
 */
class DurgUnitReportCollector
{
    /** @return array{new:int, skipped:int, error:?string} */
    public function collect(Firewall $fw, ?DurgFwApiService $api = null): array
    {
        $api = $api ?? new DurgFwApiService($fw);
        $new = 0;
        $skipped = 0;
        try {
            $list = $api->get('/api/durgcms/report/archive');
        } catch (\Throwable $e) {
            $code = (int) $e->getCode();
            return ['new' => 0, 'skipped' => 0, 'error' => $code === 403
                ? 'the unit does not grant the Security reports privilege yet (renew the enrollment on DURG-FW 4.0.42 or later)'
                : ($code === 404 ? 'the unit has no report archive (DURG-FW older than 4.0.42)' : 'archive not readable: ' . mb_substr($e->getMessage(), 0, 160))];
        }
        $known = FirewallUnitReport::where('firewall_id', $fw->id)->pluck('report_id')->all();
        foreach (array_slice(is_array($list['reports'] ?? null) ? $list['reports'] : [], 0, 30) as $m) {
            $id = (string) ($m['id'] ?? '');
            if (! preg_match('/^\d{8}T\d{6}Z-[0-9a-f]{8}$/', $id) || in_array($id, $known, true)) {
                continue;
            }
            try {
                $d = $api->get('/api/durgcms/report/download', ['id' => $id]);
            } catch (\Throwable $e) {
                $skipped++;
                continue;
            }
            $text = (string) ($d['report'] ?? '');
            $fp = strtolower((string) ($m['sha256'] ?? ''));
            if ($text === '' || ! preg_match('/^[0-9a-f]{64}$/', $fp) || ! hash_equals($fp, hash('sha256', $text))) {
                $skipped++;
                continue;
            }
            $ts = fn ($v) => is_string($v) && strtotime($v) !== false ? date('Y-m-d H:i:s', strtotime($v)) : null;
            FirewallUnitReport::create([
                'firewall_id' => $fw->id, 'report_id' => $id, 'source' => ($m['source'] ?? '') === 'scheduled' ? 'scheduled' : 'manual',
                'made_by' => mb_substr((string) ($m['user'] ?? ''), 0, 120), 'generated_at' => $ts($m['generated'] ?? null),
                'period_from' => $ts($m['from'] ?? null), 'period_to' => $ts($m['to'] ?? null), 'sha256' => $fp, 'report' => $text,
            ]);
            $new++;
        }
        // keep the newest 100 per unit
        $old = FirewallUnitReport::where('firewall_id', $fw->id)->orderByDesc('generated_at')->skip(100)->take(1000)->pluck('id');
        if ($old->isNotEmpty()) {
            FirewallUnitReport::whereIn('id', $old)->delete();
        }
        return ['new' => $new, 'skipped' => $skipped, 'error' => null];
    }
}
