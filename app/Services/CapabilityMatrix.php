<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\FirewallSummary;
use App\Models\SystemSetting;
use App\Models\TestedRelease;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * DURG-CMS 3.3: what DURG-CMS may do with a unit, and on what evidence.
 *
 *   unavailable  the unit's tier or release does not offer it
 *   stale        no version evidence, too old, or two sources disagree
 *   untested     the release was not tested with this DURG-CMS (list of tested releases)
 *   supported    tested release, current evidence
 *
 * With "Refuse untested changes" on, a change needs "supported"; on a lab unit "untested" is enough. Stale is refused
 * everywhere. Emergency IP blocks and update packs are not refused.
 */
class CapabilityMatrix
{
    public const SETTING = 'durg_capability_enforce';

    private ?array $tested = null;

    public function enforced(): bool
    {
        return SystemSetting::where('key', self::SETTING)->value('value') === '1';
    }

    /** @return array{state: string, reason: string} */
    public function state(Firewall $fw, string $capability): array
    {
        $c = config("durg-config.capabilities.{$capability}");
        if (! is_array($c)) {
            return ['state' => 'unavailable', 'reason' => 'unknown capability'];
        }
        if ($c['tier'] === 'manage' && $fw->isMonitorTier()) {
            return ['state' => 'unavailable', 'reason' => 'enrolled in the monitor tier'];
        }
        if (! $fw->platform_verified_at || ! $fw->platform_release) {
            return ['state' => 'stale', 'reason' => 'the release of this unit is not known yet'];
        }
        if ($fw->platform_verified_at->lt(now()->subHours((int) config('durg-config.stale_hours')))) {
            return ['state' => 'stale', 'reason' => 'release last seen '.$fw->platform_verified_at->diffForHumans()];
        }
        if ($fw->platform_conflict) {
            return ['state' => 'stale', 'reason' => $fw->platform_conflict];
        }
        if (($c['needs'] ?? null) === 'summary' && $fw->securitySummary?->source !== 'summary') {
            return ['state' => 'unavailable', 'reason' => DurgSecurityCollector::NEEDS];
        }
        if (($f = $c['feature'] ?? null) && ! $fw->offers($f)) {
            return ['state' => 'unavailable', 'reason' => 'needs DURG-FW build 144 or later'];
        }
        $this->tested ??= TestedRelease::pluck('release')->all();
        if (! in_array($fw->platform_release, $this->tested, true)) {
            return ['state' => 'untested', 'reason' => "release {$fw->platform_release} is not on the list of tested releases"];
        }

        return ['state' => 'supported', 'reason' => "tested release {$fw->platform_release}"];
    }

    /** all capabilities of a unit: key => [label, write, state, reason] */
    public function all(Firewall $fw): array
    {
        $out = [];
        foreach ((array) config('durg-config.capabilities') as $k => $c) {
            $out[$k] = ['label' => $c['label'], 'write' => $c['write']] + $this->state($fw, $k);
        }

        return $out;
    }

    /** null: allowed; otherwise why this change is refused */
    public function refusal(Firewall $fw, string $capability): ?string
    {
        if (! $this->enforced()) {
            return null;
        }
        $s = $this->state($fw, $capability);
        if ($s['state'] === 'supported' || ($s['state'] === 'untested' && $fw->is_lab)) {
            return null;
        }

        return "Not changed: {$fw->name} is \"{$s['state']}\" for this ({$s['reason']}). See Capabilities.";
    }

    public function refusalForRequest(Request $request): ?string
    {
        $fw = $request->route('firewall');
        if (! $fw instanceof Firewall) {
            $fw = is_scalar($fw) ? Firewall::where('id', $fw)->orWhere('netgate_id', $fw)->first() : null;
        }
        if (! $fw || $request->isMethodSafe() || ! preg_match('#^firewall/[^/]+/(.+)$#', $request->path(), $m)) {
            return null;
        }
        $restore = Str::is('diagnostics/backup*', $m[1]) || Str::is('status/carp*', $m[1]);
        if (! $restore && Str::is((array) config('durg-config.always_allowed'), $m[1])) {
            return null;
        }
        foreach ((array) config('durg-config.capabilities') as $k => $c) {
            if (Str::is($c['paths'] ?? [], $m[1])) {
                return $this->refusal($fw, $k);
            }
        }

        return $this->refusal($fw, 'system');   // an unlisted page is not a way around
    }

    /**
     * Records which release the unit runs (after each security summary). The status poll keeps its answer for up to a
     * day, so after an upgrade the two differ: the kept answer is dropped and the next poll settles it.
     */
    public function record(Firewall $fw, ?FirewallSummary $sum, ?array $status): void
    {
        $d = is_array($status['data'] ?? null) ? $status['data'] : [];
        $clean = fn ($v) => $v === 'DURG-FW' ? '' : (string) preg_replace('/-(amd64|arm64|aarch64)$/', '', trim((string) $v));
        $polled = $clean(DurgFwApiService::releaseLabel((string) ($d['product_version'] ?? ''), (string) ($d['release'] ?? ''), (string) ($d['product_version'] ?? '')));
        $said = $clean($sum?->data['product_version'] ?? '');
        $fresh = $sum?->source === 'summary' && $sum->collected_at?->gt(now()->subMinutes(10));
        if (! $fresh) {
            $said = '';
        }
        $release = $said !== '' && preg_match('/^\d+\.\d+/', $said) ? $said : $polled;
        if ($release === '') {
            return;      // no evidence: the old one ages
        }
        $conflict = null;
        // a unit's own build number (26.7.4_143) is not a different release, only another name of it
        if ($said !== '' && $polled !== '' && $said !== $polled && $said !== $clean($d['release'] ?? '')) {
            $conflict = "the unit reports release {$said}, the status poll {$polled}";
            Cache::forget('firewall_static_info_v10_'.$fw->id);
        }
        $fw->forceFill(['platform_release' => mb_substr($release, 0, 60), 'platform_verified_at' => now(), 'platform_conflict' => $conflict])->saveQuietly();
    }
}
