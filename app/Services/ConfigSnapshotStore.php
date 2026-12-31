<?php

namespace App\Services;

use App\Models\ConfigBaseline;
use App\Models\ConfigSnapshot;
use App\Models\Firewall;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DURG-CMS 3.3: the configuration history of the units. Each version is one file, encrypted with the key of this
 * DURG-CMS (APP_KEY): a configuration holds password hashes, API keys and VPN keys. Without that key the files cannot
 * be read, so APP_KEY belongs in the DURG-CMS backup.
 */
class ConfigSnapshotStore
{
    /** an identical configuration only updates "last seen" of the newest version */
    public function add(Firewall $fw, string $xml, string $reason): ConfigSnapshot
    {
        $hash = hash('sha256', $xml);
        $last = $this->latest($fw);
        if ($last && $last->sha256_hash === $hash && Storage::disk('local')->exists($last->path)) {
            $last->update(['last_seen_at' => now()]);

            return $last;
        }
        $path = "config-snapshots/{$fw->id}/".now()->format('Ymd-His').'-'.Str::lower(Str::random(12)).'.enc';
        if (! Storage::disk('local')->put($path, Crypt::encryptString($xml)) || $this->decrypt($path) !== $xml) {
            Storage::disk('local')->delete($path);
            throw new RuntimeException('the configuration could not be stored');
        }
        $snap = ConfigSnapshot::create(['firewall_id' => $fw->id, 'path' => $path, 'sha256_hash' => $hash, 'size_bytes' => strlen($xml),
            'reason' => $reason, 'taken_at' => now(), 'last_seen_at' => now()]);
        $this->prune($fw);

        return $snap;
    }

    public function latest(Firewall $fw): ?ConfigSnapshot
    {
        return ConfigSnapshot::where('firewall_id', $fw->id)->orderByDesc('id')->first();
    }

    public function baseline(Firewall $fw): ?ConfigBaseline
    {
        return ConfigBaseline::with('snapshot')->where('firewall_id', $fw->id)->orderByDesc('id')->first();
    }

    /** the XML; the stored fingerprint is checked, so a damaged or exchanged file is noticed */
    public function read(ConfigSnapshot $snap): string
    {
        $xml = $this->decrypt($snap->path);
        if (! hash_equals($snap->sha256_hash, hash('sha256', $xml))) {
            throw new RuntimeException('the stored configuration does not match its fingerprint');
        }

        return $xml;
    }

    /** keeps the newest versions and the approved baseline */
    public function prune(Firewall $fw): int
    {
        $keep = ConfigSnapshot::where('firewall_id', $fw->id)->orderByDesc('id')->limit((int) config('durg-config.keep', 30))->pluck('id')
            ->push($this->baseline($fw)?->config_snapshot_id)->filter()->all();
        $old = ConfigSnapshot::where('firewall_id', $fw->id)->whereNotIn('id', $keep)->get();
        foreach ($old as $s) {
            Storage::disk('local')->delete($s->path);
            $s->delete();
        }

        return $old->count();
    }

    /** files and rows of firewalls that no longer exist */
    public function removeOrphans(): int
    {
        $n = 0;
        ConfigSnapshot::whereNotIn('firewall_id', Firewall::query()->select('id'))->delete();
        foreach (Storage::disk('local')->directories('config-snapshots') as $dir) {
            if (! Firewall::whereKey((int) basename($dir))->exists()) {
                Storage::disk('local')->deleteDirectory($dir);
                $n++;
            }
        }

        return $n;
    }

    /**
     * The single unencrypted copy that DURG-CMS 3.2 and older kept per unit: imported, then deleted. The file is only
     * deleted after the encrypted copy was read back.
     */
    public function importLegacy(Firewall $fw): bool
    {
        $rec = $fw->configBackup()->first();
        $path = (string) $rec?->path;
        if (! str_starts_with($path, 'firewall-backups/') || ! Storage::disk('local')->exists($path)) {
            return false;
        }
        try {
            $snap = $this->add($fw, (string) Storage::disk('local')->get($path), 'imported');
            $snap->update(['taken_at' => $rec->pulled_at ?? $snap->taken_at, 'last_seen_at' => $rec->pulled_at ?? $snap->last_seen_at]);
            $this->read($snap);
            Storage::disk('local')->delete($path);
            $rec->update(['path' => null]);

            return true;
        } catch (\Throwable $e) {
            Log::warning("Firewall [{$fw->id}] old configuration backup not imported: ".$e->getMessage());

            return false;
        }
    }

    private function decrypt(string $path): string
    {
        $data = Storage::disk('local')->get($path);
        if ($data === null) {
            throw new RuntimeException('the stored configuration is missing');
        }

        return Crypt::decryptString($data);
    }
}
