<?php

namespace App\Jobs;

use App\Models\Firewall;
use App\Services\ConfigDriftDetector;
use App\Services\ConfigNormalizer;
use App\Services\ConfigSnapshotStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PullFirewallConfigBackupJob implements ShouldQueue
{
    use Queueable;

    public int $firewallId;

    public string $reason;

    public function __construct(int $firewallId, string $reason = 'scheduled')
    {
        $this->firewallId = $firewallId;
        $this->reason = $reason;
    }

    public function handle(): void
    {
        $lock = Cache::lock("firewall-backup:{$this->firewallId}", 120);
        if (!$lock->get()) return;

        try {
            $firewall = Firewall::find($this->firewallId);
            if (!$firewall) return;

            $backupRecord = $firewall->configBackup()->firstOrCreate(
                ['firewall_id' => $firewall->id],
                ['status' => 'missing']
            );

            $backupRecord->update(['status' => 'running', 'last_attempted_at' => now(), 'error_message' => null]);

            $host = parse_url($firewall->url, PHP_URL_HOST);
            if (!$host) {
                $backupRecord->update(['status' => 'failed', 'error_message' => 'Could not determine host from firewall URL.']);
                return;
            }

            $api = new \App\Services\DurgFwApiService($firewall);
            $res = $api->downloadBackup();
            $content = is_array($res) ? ($res['data'] ?? '') : (string) $res;

            // every supported DURG-FW build writes the configuration root <durgfw>
            if (empty($content) || !preg_match('/<durgfw>/', $content)) {
                $backupRecord->update(['status' => 'failed', 'error_message' => 'Firewall API backup download failed or returned invalid XML (no DURG-FW configuration root).']);
                return;
            }
            app(ConfigNormalizer::class)->normalize($content);      // refuses broken XML

            $store = app(ConfigSnapshotStore::class);
            $store->importLegacy($firewall);
            $snap = $store->add($firewall, $content, $this->reason);

            $backupRecord->update([
                'path'          => null,
                'sha256_hash'   => $snap->sha256_hash,
                'size_bytes'    => $snap->size_bytes,
                'status'        => 'success',
                'pulled_at'     => now(),
                'error_message' => null,
            ]);
        } catch (\Throwable $e) {
            // before 3.3 an unreachable unit left the record at "running"
            if (isset($backupRecord)) {
                $backupRecord->update(['status' => 'failed', 'error_message' => mb_substr($e->getMessage(), 0, 500)]);
            }
            Log::warning("Firewall [{$this->firewallId}] configuration backup failed: " . $e->getMessage());
            return;
        } finally {
            $lock->release();
        }

        try {
            app(ConfigDriftDetector::class)->check($firewall);
            app(\App\Services\ExposureService::class)->score($firewall);
        } catch (\Throwable $e) {
            Log::warning("Firewall [{$this->firewallId}] drift check or exposure score failed: " . $e->getMessage());
        }
    }
}
