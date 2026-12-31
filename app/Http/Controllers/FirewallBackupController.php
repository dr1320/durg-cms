<?php
namespace App\Http\Controllers;
use App\Models\Firewall;
use Illuminate\Support\Carbon;

class FirewallBackupController extends Controller
{
    public function download(Firewall $firewall)
    {
        $store = app(\App\Services\ConfigSnapshotStore::class);
        $store->importLegacy($firewall);
        $snap = $store->latest($firewall);
        if (!$snap) {
            return back()->with('error', 'Backup file not found or invalid.');
        }
        return app(FirewallConfigController::class)->download($firewall, $snap);
    }

    public function trigger(Firewall $firewall)
    {
        \App\Jobs\PullFirewallConfigBackupJob::dispatch($firewall->id, 'manual');
        return response()->json(['queued' => true]);
    }

    public function status(Firewall $firewall)
    {
        $backup = $firewall->configBackup;
        if (!$backup) return response()->json(['status' => 'none']);

        // Auto-expire stale 'running' status after 2 minutes so the UI never locks up
        if ($backup->status === 'running' && $backup->last_attempted_at?->lt(Carbon::now()->subMinutes(2))) {
            $backup->update(['status' => 'failed', 'error_message' => 'Backup timed out. Please try again.']);
        }

        return response()->json([
            'status'       => $backup->status,
            'pulled_at'    => $backup->pulled_at?->utc()->toIso8601String(),
            'attempted_at' => $backup->last_attempted_at?->utc()->toIso8601String(),
            'size_kb'      => $backup->size_bytes ? number_format($backup->size_bytes / 1024, 2) : null,
            'hash'         => $backup->sha256_hash ? substr($backup->sha256_hash, 0, 12) : null,
            'error'        => $backup->error_message,
        ]);
    }
}
