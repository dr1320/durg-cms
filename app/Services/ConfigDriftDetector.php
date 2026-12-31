<?php

namespace App\Services;

use App\Models\ConfigDrift;
use App\Models\ConfigSnapshot;
use App\Models\Firewall;

/** DURG-CMS 3.3: compares the newest configuration of a unit with its approved baseline and keeps the drift alert in step */
class ConfigDriftDetector
{
    public function __construct(private ConfigSnapshotStore $store, private ConfigNormalizer $normalizer, private ConfigSemanticDiff $diff, private DurgAlertRules $rules) {}

    /** @return list<array> the changes from $a to $b (ConfigSemanticDiff::compare) */
    public function changes(ConfigSnapshot $a, ConfigSnapshot $b): array
    {
        if ($a->is($b)) {
            return [];
        }

        return $this->diff->compare($this->normalizer->normalize($this->store->read($a)), $this->normalizer->normalize($this->store->read($b)));
    }

    /** null: no baseline or no configuration yet */
    public function check(Firewall $fw): ?ConfigDrift
    {
        $base = $this->store->baseline($fw);
        $last = $this->store->latest($fw);
        if (! $base?->snapshot || ! $last) {
            ConfigDrift::where('firewall_id', $fw->id)->delete();
            $this->rules->sync($fw, ['alerts' => [], 'categories' => ['config']]);

            return null;
        }
        $changes = $this->changes($base->snapshot, $last);
        $sections = ConfigSemanticDiff::sections($changes);
        $drift = ConfigDrift::updateOrCreate(['firewall_id' => $fw->id], ['config_baseline_id' => $base->id, 'config_snapshot_id' => $last->id,
            'changes' => count($changes), 'sections' => $sections, 'checked_at' => now()]);

        $alerts = [];
        if ($n = count($changes)) {
            $words = $n === 1 ? '1 difference' : "{$n} differences";
            $alerts[] = ['key' => 'drift', 'sev' => isset($sections['Users & groups']) ? 'high' : 'warning', 'cat' => 'config',
                'title' => "Configuration drift: {$words} from the approved baseline",
                'detail' => implode(', ', array_map(fn ($s, $c) => "{$s} {$c}", array_keys($sections), $sections)),
                // names only: no values in alerts and alert mails
                'evidence' => array_map(fn ($c) => "{$c['section']}: ".($c['label'] ?: $c['list'])." {$c['type']}", array_slice($changes, 0, 20)),
                'advice' => 'Review the differences (Appliance Management: Configuration history). Approve a new baseline if they were planned; otherwise find out who made them.',
                'count' => $n];
        }
        $this->rules->sync($fw, ['alerts' => $alerts, 'categories' => ['config']]);

        return $drift;
    }
}
