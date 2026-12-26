<?php

namespace App\Jobs;

use App\Models\Firewall;
use App\Services\FirewallApiFactory;
use App\Services\FirewallApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CheckFirewallStatusJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * One attempt only. On lock-miss the job exits cleanly (no exception),
     * so Laravel marks it complete and does NOT retry or re-queue it.
     * The next scheduler tick (Phase 1.5) or the next triggerUpdate() cycle
     * handles the next attempt naturally.
     */
    public int $tries = 1;

    /**
     * Layer 2 — queue deduplication.
     * Prevents a second job from being queued while one for the same firewall
     * is already pending (not yet picked up by a worker).
     * Lock is released by Laravel when the job starts executing — it does NOT
     * prevent concurrent execution. See Layer 3 (Cache::lock in handle()) for that.
     */
    public function uniqueId(): string
    {
        return 'firewall_status_' . $this->firewall->id;
    }

    /**
     * Queue-dedup lock TTL. If a job is abandoned without releasing its lock,
     * this prevents the firewall from being permanently suppressed from the queue.
     */
    public int $uniqueFor = 120;

    protected $firewall;

    /**
     * Create a new job instance.
     */
    public function __construct(Firewall $firewall)
    {
        $this->firewall = $firewall;
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        $firewall     = $this->firewall;
        $cacheKey     = 'firewall_status_' . $firewall->id;
        $hashKey      = 'firewall_status_hash_' . $firewall->id;
        $lockAcquired = false;

        // Layer 3 — concurrent execution prevention.
        //
        // ShouldBeUnique (Layer 2) only deduplicates the queue. Once a worker starts
        // this job, the ShouldBeUnique lock is released and a new dispatch can proceed.
        // This Cache::lock() is the actual guard against two workers calling the the generic API
        // API for the same firewall at the same time.
        //
        // TTL: 90s — must exceed the maximum the generic API API response time (typically ≤30s).
        // If the process crashes without reaching `finally`, the lock auto-expires.
        $executionLock = Cache::lock('firewall_poll_exec_' . $firewall->id, 90);

        try {
            if (!$executionLock->get()) {
                // Lock is held by a prior handle() still executing.
                // Exit cleanly — no exception means Laravel marks this job complete,
                // does NOT retry it, and does NOT re-queue it.
                // The next scheduler tick or triggerUpdate() cycle handles the next attempt.
                Log::debug("Firewall [{$firewall->id}] poll already executing — skipping cycle.");
                return;
            }

            $lockAcquired = true;

            // 3.1: no trust-on-first-use. The certificate pin comes only from the enrollment file (or an
            // uploaded certificate); an unpinned unit must present a certificate from a trusted CA.

            $api  = FirewallApiFactory::make($firewall);

            // Use a shorter timeout for firewalls that are currently cached as offline.
            // With QUEUE_CONNECTION=sync the job runs inside the HTTP request, so a
            // 20s timeout × 2 sequential calls = ~40s of blocked response time per
            // unreachable firewall. 5s still gives a real response if the firewall just
            // came back, while failing fast if it remains unreachable (~10s total).
            $cachedStatus = Cache::get($cacheKey);
            $isKnownOffline = $cachedStatus && ($cachedStatus['online'] ?? true) === false;
            if ($isKnownOffline) {
                $api->setApiTimeout(5);
            }

            try {
                $data   = $api->refreshSystemStatus();
                $status = [
                    'online'      => true,
                    'data'        => $data,
                    'api_version' => $data['api_version'] ?? ($data['data']['api_version'] ?? null),
                    'updated_at'  => now()->toIso8601String(),
                ];

                // Always update cache — HTTP fallback reads depend on fresh data.
                Cache::put($cacheKey, $status, now()->addDay());

                // rc11: back online - stop the offline clock at once and let the summary run resolve the alert
                try {
                    $sum = \App\Models\FirewallSummary::where('firewall_id', $firewall->id)->whereNotNull('offline_since')->first();
                    if ($sum) {
                        $sum->offline_since = null;
                        $sum->save();
                        CollectSecuritySummaryJob::dispatch($firewall);
                    }
                } catch (\Throwable $t) {
                    Log::warning("Firewall [{$firewall->id}] online bookkeeping failed: " . $t->getMessage());
                }

                // rc12: HA pairs - read the CARP state (one call) and keep the HA alerts in step, every minute
                if ($firewall->ha_peer_id) {
                    try {
                        \App\Services\DurgHaPair::refresh($firewall, $api);
                        \App\Services\DurgHaPair::evaluate($firewall);
                    } catch (\Throwable $t) {
                        Log::warning("Firewall [{$firewall->id}] HA evaluation failed: " . $t->getMessage());
                    }
                }

                // --- Change-detection fingerprint ---
                // Only fields that represent actionable UI state changes.
                // Noisy telemetry (gateway loss/delay, cpu, byte counters) is excluded.
                // Those are still available via HTTP fallback (fetchSystemStatus).
                $inner = $data['data'] ?? $data;

                $gatewayStatuses = collect($inner['gateways'] ?? [])
                    ->map(fn ($gw) => [
                        'name'   => $gw['name']   ?? null,
                        'status' => $gw['status'] ?? null,
                    ])
                    ->sortBy('name')
                    ->values()
                    ->toArray();

                $fingerprint = md5(json_encode([
                    'online'               => true,
                    'update_available'     => $inner['update_available']     ?? false,
                    'api_update_available' => $inner['api_update_available'] ?? false,
                    'product_version'      => $inner['product_version']      ?? null,
                    'api_version'          => $status['api_version'],
                    'gateway_statuses'     => $gatewayStatuses,
                ]));

                if ($fingerprint !== Cache::get($hashKey)) {
                    Cache::put($hashKey, $fingerprint, now()->addDay());
                    event(new \App\Events\DeviceStatusUpdateEvent($firewall, $status));
                    Log::debug("Firewall [{$firewall->id}] state changed — broadcasting.");
                } else {
                    Log::debug("Firewall [{$firewall->id}] state unchanged — skipping broadcast.");
                }

            } catch (\Exception $e) {
                // Log the actual error so we can diagnose why firewalls are being marked offline.
                Log::warning("Firewall [{$firewall->id}] status check failed: " . $e->getMessage(), [
                    'firewall_id'  => $firewall->id,
                    'firewall_url' => $firewall->url,
                ]);

                $cached = Cache::get($cacheKey);

                $offlineStatus = [
                    'online'      => false,
                    'error'       => empty($firewall->tls_public_key_pin) && preg_match('/SSL|certificate|cURL error 60/i', $e->getMessage())
                        ? 'No certificate pin for this firewall and its certificate is not from a trusted CA. Import its enrollment file (Firewalls › Import enrollment file).'
                        : $e->getMessage(),
                    'updated_at'  => now()->toIso8601String(),
                    'data'        => $cached['data']        ?? null,
                    'api_version' => $cached['api_version'] ?? null,
                    'gateways'    => $cached['gateways']    ?? [],
                ];

                // Always update cache.
                Cache::put($cacheKey, $offlineStatus, now()->addDay());

                // Broadcast offline transition only once — suppress while already known-offline.
                if (Cache::get($hashKey) !== 'offline') {
                    Cache::put($hashKey, 'offline', now()->addDay());
                    event(new \App\Events\DeviceStatusUpdateEvent($firewall, $offlineStatus));
                    Log::debug("Firewall [{$firewall->id}] went offline — broadcasting.");
                } else {
                    Log::debug("Firewall [{$firewall->id}] still offline — skipping broadcast.");
                }

                // rc11: the unit-offline alert counts from the first failed poll (this job, every minute) and is
                // evaluated as soon as the unit has been offline for DurgAlertRules::OFFLINE_AFTER_MIN minutes,
                // instead of waiting for the 5-minute summary run (which gave up to 11 minutes in the lab).
                try {
                    $sum = \App\Models\FirewallSummary::firstOrNew(['firewall_id' => $firewall->id]);
                    if (! $sum->offline_since) {
                        $sum->offline_since = now();
                        $sum->save();
                    } elseif ($sum->offline_since->lte(now()->subMinutes(\App\Services\DurgAlertRules::OFFLINE_AFTER_MIN))
                        && ! \App\Models\FirewallAlert::where('firewall_id', $firewall->id)->where('rule_key', 'offline')->whereNull('resolved_at')->exists()) {
                        CollectSecuritySummaryJob::dispatch($firewall);
                    }
                } catch (\Throwable $t) {
                    Log::warning("Firewall [{$firewall->id}] offline bookkeeping failed: " . $t->getMessage());
                }

                // rc12: an unreachable unit of an HA pair - its partner's state decides the pair alerts
                if ($firewall->ha_peer_id) {
                    try {
                        \App\Services\DurgHaPair::evaluate($firewall);
                    } catch (\Throwable $t) {
                        Log::warning("Firewall [{$firewall->id}] HA evaluation failed: " . $t->getMessage());
                    }
                }
            }

        } finally {
            // Only release if we actually acquired the lock.
            // Prevents accidentally releasing a lock owned by a concurrent execution.
            if ($lockAcquired) {
                $executionLock->release();
            }
        }
    }
}
