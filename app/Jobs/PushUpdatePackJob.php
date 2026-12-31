<?php

namespace App\Jobs;

use App\Models\UpdatePackPush;
use App\Services\FirewallApiFactory;
use App\Services\UpdateCampaigns;
use App\Support\DurgAudit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * DURG-CMS 3.2: push one update pack to one unit (DURG-FW kit .56: api/durgcms/sigpack, api/durgcms/fwupdate).
 *
 * Every run is short (the queue retries jobs that run longer than 90 s): it sends pieces of 4 MB for at most
 * BUDGET seconds and queues itself again until the pack is on the unit; then the unit installs it in the
 * background and this job checks back:
 *   signatures  every 30 s until the unit reports installed or failed (at most an hour)
 *   firmware    every 60 s while the unit stages the update and reboots (an unreachable unit is expected
 *               then, at most 2 hours); a staged update without reboot is checked every 10 minutes for 7 days,
 *               until someone reboots the unit and it reports the new release
 */
class PushUpdatePackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CHUNK = 4194304;            // 4 MB per request (the unit takes up to 8 MB)
    // the request body of a piece (base64 JSON, ~5.6 MB) goes through a php://temp stream, which spills to /tmp - a
    // 64 MB tmpfs in the containers - and is freed only when PHP collects reference cycles: at most this many pieces
    // per step, and a collection after each one (3.2.0-rc3 failed after 11 pieces with "No space left on device")
    public const PIECES_PER_STEP = 8;
    public const BUDGET = 45;                // seconds of sending per run
    public const SIG_LIMIT = 3600;           // signatures: install within an hour
    public const FW_LIMIT = 7200;            // firmware: staged and rebooted within 2 hours
    public const FW_STAGED_LIMIT = 604800;   // firmware staged, waiting for a reboot: 7 days

    public int $tries = 1;
    public int $timeout = 85;

    public function __construct(public int $pushId)
    {
    }

    public function handle(): void
    {
        $push = UpdatePackPush::with(['pack', 'firewall'])->find($this->pushId);
        if (!$push || !in_array($push->state, UpdatePackPush::ACTIVE, true)) {
            return;
        }
        try {
            $this->step($push);
        } catch (\Throwable $e) {
            // a firmware update reboots the unit: no answer is expected for a while
            if ($push->pack?->kind === 'firmware' && in_array($push->state, ['installing', 'staged', 'rebooting'], true)
                && !$this->expired($push)) {
                $push->update(['message' => 'Waiting for the unit: ' . mb_substr($e->getMessage(), 0, 300)]);
                self::dispatch($push->id)->delay(now()->addSeconds($push->state === 'staged' ? 600 : 60));
                return;
            }
            $this->failed2($push, $e->getMessage());
        }
    }

    private function expired(UpdatePackPush $push): bool
    {
        $limit = $push->pack?->kind === 'firmware' ? ($push->state === 'staged' ? self::FW_STAGED_LIMIT : self::FW_LIMIT) : self::SIG_LIMIT;
        return $push->started_at !== null && $push->started_at->diffInSeconds(now()) > $limit;
    }

    private function step(UpdatePackPush $push): void
    {
        $fw = $push->firewall;
        $pack = $push->pack;
        if (!$fw || !$pack) {
            $this->failed2($push, 'The unit or the pack no longer exists.');
            return;
        }
        if ($push->state === 'queued' && ($why = UpdateCampaigns::hold($push))) {
            $this->failed2($push, $why);
            return;
        }
        // rc12: HA pair order - the primary waits until its secondary runs the update and is a healthy standby again
        if ($push->state === 'queued' && $push->wait_for_push_id) {
            if (!$this->pairReady($push)) {
                return;
            }
        }
        if ($fw->isMonitorTier()) {
            $this->failed2($push, 'The unit is enrolled in the read-only monitor tier.');
            return;
        }
        $base = $pack->apiBase();
        $api = FirewallApiFactory::make($fw)->setApiTimeout(60);

        if ($push->state === 'queued') {
            if (!is_readable($pack->path())) {
                $this->failed2($push, 'The pack file is missing on DURG-CMS.');
                return;
            }
            $r = $api->post("{$base}/begin", ['size' => $pack->size, 'sha256' => $pack->sha256]);
            if (($r['status'] ?? '') !== 'ok' || !preg_match('/^[0-9a-f]{32}$/', (string) ($r['id'] ?? ''))) {
                $this->failed2($push, 'The unit refused the upload: ' . ($r['message'] ?? json_encode($r)));
                return;
            }
            $push->update(['state' => 'uploading', 'upload_id' => $r['id'], 'next_chunk' => 0, 'sent' => 0,
                'started_at' => now(), 'message' => null]);
        }

        if ($push->state === 'uploading') {
            $fh = fopen($pack->path(), 'rb');
            if ($fh === false) {
                $this->failed2($push, 'Cannot read the pack file on DURG-CMS.');
                return;
            }
            try {
                fseek($fh, $push->next_chunk * self::CHUNK);
                $t0 = microtime(true);
                $n = 0;
                while ($push->sent < $pack->size && $n++ < self::PIECES_PER_STEP && microtime(true) - $t0 < self::BUDGET) {
                    $data = fread($fh, self::CHUNK);
                    if ($data === false || $data === '') {
                        throw new \RuntimeException('Cannot read the pack file on DURG-CMS.');
                    }
                    $r = $api->post("{$base}/chunk", ['id' => $push->upload_id, 'index' => $push->next_chunk, 'data' => base64_encode($data)]);
                    if (($r['status'] ?? '') !== 'ok') {
                        throw new \RuntimeException('The unit refused piece ' . $push->next_chunk . ': ' . ($r['message'] ?? json_encode($r)));
                    }
                    $push->update(['next_chunk' => $push->next_chunk + 1, 'sent' => $push->sent + strlen($data)]);
                    unset($data, $r);
                    gc_collect_cycles();
                }
            } finally {
                fclose($fh);
            }
            if ($push->sent < $pack->size) {
                self::dispatch($push->id);
                return;
            }
            $r = $api->setApiTimeout(80)->post("{$base}/finish", ['id' => $push->upload_id]
                + ($pack->kind === 'firmware' ? ['reboot' => $push->reboot ? 1 : 0, 'force' => $push->force ? 1 : 0] : []));
            if (($r['status'] ?? '') !== 'ok') {
                $this->failed2($push, 'The unit did not accept the pack: ' . ($r['message'] ?? json_encode($r)));
                return;
            }
            $push->update(['state' => 'installing', 'message' => 'Received by the unit; ' . ($pack->kind === 'firmware' ? 'checking and staging.' : 'installing.')]);
            self::dispatch($push->id)->delay(now()->addSeconds(30));
            return;
        }

        // installing / staged / rebooting: ask the unit
        $r = $api->get("{$base}/status", ['id' => $push->upload_id]);
        $state = $r['state'] ?? 'unknown';
        $out = mb_substr(trim((string) ($r['output'] ?? '')), -2000);
        // an upgrade: the unit runs the target release only after the reboot, so the release alone proves it (also
        // when the unit has lost the upload directory). A reinstall ("force") runs it before too: only the unit's
        // own "installed" counts (it reports that after a boot that came after staging)
        if ($pack->kind === 'firmware' && !$push->force && ($r['installed']['core_release'] ?? null) && $pack->target()
            && $r['installed']['core_release'] === $pack->target() && $push->state !== 'installing') {
            $state = 'installed';
        }
        if ($state === 'installed') {
            $push->update(['state' => 'installed', 'finished_at' => now(), 'message' => $out ?: 'Installed.']);
            DurgAudit::log('updatepack.installed', ['kind' => $pack->kind, 'pack' => $pack->id, 'firewall' => $fw->name,
                'release' => $r['installed']['core_release'] ?? null]);
            return;
        }
        if ($state === 'failed' || $state === 'unknown') {
            $this->failed2($push, 'The unit could not install the pack: ' . ($out ?: $state));
            return;
        }
        if ($this->expired($push)) {
            $this->failed2($push, $pack->kind === 'firmware' && $push->state === 'staged'
                ? 'The update was staged but the unit was not rebooted within 7 days.'
                : 'The unit did not finish within the time limit.');
            return;
        }
        if ($pack->kind === 'firmware' && in_array($state, ['staged', 'rebooting'], true)) {
            $push->update(['state' => $state, 'message' => $state === 'staged'
                ? 'Staged on the unit; it is installed at the next reboot.'
                : 'Staged; the unit is rebooting to install it.']);
        }
        $delay = $pack->kind === 'signatures' ? 30 : ($push->state === 'staged' ? 600 : 60);
        self::dispatch($push->id)->delay(now()->addSeconds($delay));
    }

    /** rc12: true when the primary's push may start; otherwise it is re-queued (or failed) here */
    private function pairReady(UpdatePackPush $push): bool
    {
        $w = UpdatePackPush::with('firewall')->find($push->wait_for_push_id);
        $sec = $w?->firewall;
        if (!$w || in_array($w->state, ['failed'], true)) {
            $this->failed2($push, 'Not started: the update of the secondary ' . ($sec?->name ?? '') . ' did not succeed. '
                . 'Check the pair before updating the primary (it still holds the shared addresses).');
            return false;
        }
        if ($w->state === 'installed') {
            $st = \App\Services\DurgHaPair::state($sec);
            $online = (\Illuminate\Support\Facades\Cache::get('firewall_status_' . $sec->id)['online'] ?? false) === true;
            $healthy = $online && (!$sec->ha_peer_id || ($st && \App\Services\DurgHaPair::role($st) === 'BACKUP' && (int) $st['demotion'] === 0 && !$st['maintenance']));
            if ($healthy) {
                $push->update(['wait_for_push_id' => null, 'message' => "The secondary {$sec->name} runs the update and is standby again; starting."]);
                return true;
            }
            $why = !$online ? 'not answering yet' : (!$st ? 'its CARP state is not known yet'
                : (\App\Services\DurgHaPair::role($st) !== 'BACKUP' ? 'it is ' . \App\Services\DurgHaPair::role($st) . ', not standby'
                : ((int) $st['demotion'] > 0 ? 'its CARP priority is still lowered (state sync not complete)' : 'it is in maintenance mode')));
        } else {
            $why = 'its update is ' . $w->state;
        }
        if ($push->created_at && $push->created_at->diffInSeconds(now()) > 6 * 3600) {
            $this->failed2($push, "Not started: waited 6 hours for the secondary {$sec?->name} ({$why}).");
            return false;
        }
        $push->update(['message' => "Waits for the secondary {$sec?->name} (HA pair order): {$why}."]);
        self::dispatch($push->id)->delay(now()->addSeconds(60));
        return false;
    }

    private function failed2(UpdatePackPush $push, string $msg): void
    {
        $push->update(['state' => 'failed', 'finished_at' => now(), 'message' => mb_substr($msg, 0, 2000)]);
        UpdateCampaigns::failed($push, $msg);
        DurgAudit::log('updatepack.failed', ['kind' => $push->pack?->kind, 'pack' => $push->update_pack_id,
            'firewall' => $push->firewall?->name, 'error' => mb_substr($msg, 0, 200)]);
    }
}
