<?php

namespace App\Jobs;

use App\Models\Firewall;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PullFirewallConfigBackupJob implements ShouldQueue
{
    use Queueable;

    public int $firewallId;

    public function __construct(int $firewallId)
    {
        $this->firewallId = $firewallId;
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

            // DURG-FW 26.7.4_114+ (complete rename) writes <durgfw>; DURG-FW builds before 114 write <opnsense>
            if (empty($content) || !preg_match('/<(durgfw|opnsense)>/', $content)) {
                $backupRecord->update(['status' => 'failed', 'error_message' => 'Firewall API backup download failed or returned invalid XML (no DURG-FW configuration root).']);
                return;
            }

            $finalFile = "firewall-backups/{$firewall->company_id}/{$firewall->id}/config.xml";
            Storage::disk('local')->makeDirectory("firewall-backups/{$firewall->company_id}/{$firewall->id}");
            Storage::disk('local')->put($finalFile, $content);

            $backupRecord->update([
                'path'          => $finalFile,
                'sha256_hash'   => hash('sha256', $content),
                'size_bytes'    => strlen($content),
                'status'        => 'success',
                'pulled_at'     => now(),
                'error_message' => null,
            ]);

        } finally {
            $lock->release();
        }
    }
}
