<?php

namespace App\Jobs;

use App\Models\Firewall;
use App\Models\FirewallSummary;
use App\Models\SystemSetting;
use App\Services\DurgAlertRules;
use App\Services\DurgSecurityCollector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * DURG-CMS 2.9.0: every 5 minutes per unit - read the security summary (one API call on DURG-FW 4.0.21+)
 * and re-evaluate the alert rules. A unit that is offline is not called; its offline time is tracked
 * from the status poll (CheckFirewallStatusJob, every minute) and raises the "Unit offline" alert.
 */
class CollectSecuritySummaryJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 90;
    public int $uniqueFor = 280;

    public function __construct(public Firewall $firewall)
    {
    }

    public function uniqueId(): string
    {
        return 'firewall_summary_' . $this->firewall->id;
    }

    /** DURG-CMS 3.0.0: today's row for the reports (the latest 24-hour figures; 5 offline minutes per offline run) */
    private function recordDay(Firewall $fw, FirewallSummary $sum, bool $offline): void
    {
        try {
            $today = now()->toDateString();
            $row = \App\Models\FirewallDailyStat::where('firewall_id', $fw->id)->whereDate('day', $today)->first()
                ?? new \App\Models\FirewallDailyStat(['firewall_id' => $fw->id, 'day' => $today]);
            $row->samples = (int) $row->samples + 1;
            if ($offline) {
                $row->offline_minutes = min(1440, (int) $row->offline_minutes + 5);
            }
            $d = is_array($sum->data) ? $sum->data : [];
            if (!$offline && $sum->collected_at && $sum->collected_at->gt(now()->subMinutes(10)) && $d) {
                $a = $d['ids']['alerts_24h'] ?? [];
                $row->fill([
                    'ids_total' => (int) ($a['total'] ?? 0), 'ids_high' => (int) ($a['high'] ?? 0), 'ids_blocked' => (int) ($a['blocked'] ?? 0),
                    'apps_total' => (int) ($d['apps']['total'] ?? 0), 'apps_blocked' => (int) ($d['apps']['blocked'] ?? 0),
                    'av_detections' => (int) ($d['av']['detections_24h'] ?? 0), 'failed_logins' => (int) ($d['logins']['failed_24h'] ?? 0),
                    'ai_pending' => (int) ($d['ai']['pending'] ?? 0),
                    'top' => ['signatures' => $d['ids']['top_signatures'] ?? [], 'sources' => $d['ids']['top_sources'] ?? [],
                        'apps' => $d['apps']['top'] ?? [], 'av' => $d['av']['top_detections'] ?? [], 'logins' => $d['logins']['top_sources'] ?? []],
                ]);
            }
            $row->save();
        } catch (\Throwable $e) {
            Log::warning("Firewall [{$fw->id}] daily stats not recorded: " . $e->getMessage());
        }
    }

    public function handle(DurgSecurityCollector $collector, DurgAlertRules $rules): void
    {
        $fw = $this->firewall;
        $status = Cache::get('firewall_status_' . $fw->id);
        $sum = FirewallSummary::firstOrNew(['firewall_id' => $fw->id]);

        if (is_array($status) && ($status['online'] ?? true) === false) {
            $sum->offline_since ??= now();
        } elseif (is_array($status)) {
            $sum->offline_since = null;
            try {
                $r = $collector->collect($fw);
                if ($r['data'] !== null) {
                    $sum->data = $r['data'];
                    $sum->source = $r['source'];
                    $sum->collected_at = now();
                }
                $sum->error = $r['error'];
            } catch (\Throwable $e) {
                $sum->error = mb_substr($e->getMessage(), 0, 290);
                Log::warning("Firewall [{$fw->id}] security summary failed: " . $e->getMessage());
            }
        }
        $sum->save();
        if (is_array($status) && ($status['online'] ?? true) !== false) {
            app(\App\Services\CapabilityMatrix::class)->record($fw, $sum, $status);
        }
        $this->recordDay($fw, $sum, is_array($status) && ($status['online'] ?? true) === false);

        $baseline = SystemSetting::where('key', 'durg_baseline_release')->value('value');
        $result = $rules->evaluate($fw, is_array($status) ? $status : null, $sum, $baseline ?: null, $fw->configBackup()->first());
        $rules->sync($fw, $result);
    }
}
