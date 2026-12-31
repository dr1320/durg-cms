<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\UnitExposure;

/** DURG-CMS 3.3: keeps the exposure score and the known vulnerabilities of each unit up to date */
class ExposureService
{
    public function __construct(private ConfigSnapshotStore $store, private ConfigNormalizer $normalizer, private ExposureScore $score, private VulnerabilityIntel $intel) {}

    /** from the newest stored configuration; nothing is read from the unit */
    public function score(Firewall $fw): ?UnitExposure
    {
        $snap = $this->store->latest($fw);
        if (! $snap) {
            return null;
        }
        $r = $this->score->score($this->normalizer->normalize($this->store->read($snap)));

        return UnitExposure::updateOrCreate(['firewall_id' => $fw->id], ['score' => $r['score'], 'weights' => $r['version'], 'findings' => $r['findings'], 'config_snapshot_id' => $snap->id, 'scored_at' => now()]);
    }

    /** reads the list of installed packages from the unit */
    public function packages(Firewall $fw): void
    {
        $info = $fw->durgFwApi()->get('/api/core/firmware/info');
        $list = [];
        foreach (['package', 'plugin'] as $k) {
            foreach (is_array($info[$k] ?? null) ? $info[$k] : [] as $p) {
                $n = (string) ($p['name'] ?? '');
                $v = (string) ($p['version'] ?? '');
                if (in_array($p['installed'] ?? '1', ['1', 1, true], true) && preg_match('/\A[A-Za-z0-9._+-]{1,100}\z/', $n) && preg_match('/\A[A-Za-z0-9._,+*~-]{1,60}\z/', $v)) {
                    $list[$n] = $v;
                }
            }
        }
        if (! $list) {
            throw new \RuntimeException('the firewall did not list its packages');
        }
        ksort($list);
        UnitExposure::updateOrCreate(['firewall_id' => $fw->id], ['packages' => $list, 'packages_at' => now()]);
    }

    /** compares every stored package list with the pack in use */
    public function matchAll(): int
    {
        $pack = $this->intel->info()['sha256'] ?? null;
        $n = 0;
        if ($pack) {
            foreach (UnitExposure::whereNotNull('packages')->cursor() as $u) {
                $u->update(['vulnerabilities' => $this->intel->match($u->packages ?? []), 'intel' => $pack]);
                $n++;
            }
        }

        return $n;
    }
}
