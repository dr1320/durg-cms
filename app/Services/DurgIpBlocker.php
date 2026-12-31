<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallIpBlock;
use App\Models\User;
use App\Support\DurgAudit;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * DURG-CMS 3.2: block a source address on one unit for a limited time, from an alert.
 *
 * On the unit: one host alias "durg_cms_block" holds every address DURG-CMS blocks, and one floating
 * rule (block, quick, inbound, IPv4+IPv6, logged) drops traffic from it. Both are created on first use.
 * The block lives in the unit's configuration, so it survives a reboot; DURG-CMS takes the address out
 * of the alias when the block expires (durg:ip-blocks, every minute) or when an operator removes it.
 *
 * 3.3: a unit of build 144 or later keeps the blocks itself (api/durgcms/block, no configuration change) and ends them
 * without DURG-CMS; move() takes the alias and the rule of older builds away once.
 *
 * Only addresses the alert names can be blocked (the IDS source, failed-login sources). DURG-CMS never
 * blocks its own address, the unit's management address, DURG_NEVER_BLOCK, or a non-unicast address.
 */
class DurgIpBlocker
{
    public const ALIAS = 'durg_cms_block';
    public const RULE_DESCR = 'DURG-CMS: blocked sources (managed by DURG-CMS, do not edit)';
    public const HOURS = [1, 4, 24, 72, 168, 720];

    /** @var callable(Firewall): DurgFwApiService */
    private $api;

    public function __construct(?callable $api = null)
    {
        $this->api = $api ?? fn (Firewall $fw) => FirewallApiFactory::make($fw);
    }

    /** addresses an alert names as a source (only these may be blocked from it) */
    public static function candidates(FirewallAlert $alert): array
    {
        $ips = [];
        if (str_starts_with((string) $alert->rule_key, 'ids_src:')) {
            $ips[] = substr($alert->rule_key, 8);
        }
        if ($alert->rule_key === 'logins') {
            foreach ($alert->evidence ?? [] as $line) {
                if (preg_match('/^\s*([0-9a-fA-F:.]+):\s*\d+\s*$/', (string) $line, $m)) {
                    $ips[] = $m[1];
                }
            }
        }
        $ips = array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false);
        return array_values(array_unique($ips));
    }

    /** why this address must not be blocked on this unit, or null when it may */
    public function refusal(Firewall $fw, string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return 'Not an IP address.';
        }
        // loopback, unspecified, link-local, multicast, broadcast, documentation-reserved: never a real attacker
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false
            || IpUtils::checkIp($ip, ['224.0.0.0/4', '255.255.255.255/32', 'ff00::/8', '169.254.0.0/16', 'fe80::/10'])) {
            return 'Reserved, loopback, link-local or multicast addresses are not blocked.';
        }
        $own = [];
        foreach ([config('app.url'), $fw->url] as $u) {
            $h = parse_url((string) $u, PHP_URL_HOST);
            if ($h) {
                $h = trim($h, '[]');
                $own = array_merge($own, filter_var($h, FILTER_VALIDATE_IP) ? [$h] : (gethostbynamel($h) ?: []));
            }
        }
        if (IpUtils::checkIp($ip, $own)) {
            return 'This is the address of DURG-CMS or of the unit itself; blocking it would cut management access.';
        }
        $never = config('durg-security.ip_block.never', []);
        if ($never && IpUtils::checkIp($ip, $never)) {
            return 'This address is on the never-block list (DURG_NEVER_BLOCK).';
        }
        return null;
    }

    /** block $ip on the alert's unit for $hours; returns the block row (an active one is extended) */
    public function block(FirewallAlert $alert, string $ip, int $hours, User $user, ?string $comment = null): FirewallIpBlock
    {
        $fw = $alert->firewall;
        if (!config('durg-security.ip_block.enabled', true)) {
            throw new \RuntimeException('IP blocking is switched off (DURG_IP_BLOCK=0).');
        }
        if (!$fw) {
            throw new \RuntimeException('The unit of this alert no longer exists.');
        }
        if ($fw->isMonitorTier()) {
            throw new \RuntimeException('This unit is enrolled in the read-only monitor tier; DURG-CMS cannot change it.');
        }
        if (!in_array($ip, self::candidates($alert), true)) {
            throw new \RuntimeException('Only an address named by this alert can be blocked from it.');
        }
        return $this->place($fw, $ip, $hours, $user, $alert, $comment);
    }

    /** 3.3: the block itself, from an alert or for a group or the fleet (FleetBlocker) */
    public function place(Firewall $fw, string $ip, int $hours, User $user, ?FirewallAlert $alert = null, ?string $comment = null, ?\App\Models\FleetBlock $fleet = null): FirewallIpBlock
    {
        if ($fw->isMonitorTier()) {
            throw new \RuntimeException('This unit is enrolled in the read-only monitor tier; DURG-CMS cannot change it.');
        }
        if ($why = $this->refusal($fw, $ip)) {
            throw new \RuntimeException($why);
        }
        $hours = max(1, min((int) config('durg-security.ip_block.max_hours', 720), $hours));

        $active = FirewallIpBlock::active()->where('firewall_id', $fw->id)->where('ip', $ip)->first();
        if (!$active && FirewallIpBlock::active()->where('firewall_id', $fw->id)->count() >= (int) config('durg-security.ip_block.max_per_unit', 200)) {
            throw new \RuntimeException('Too many active blocks on this unit; remove some first.');
        }

        // a longer block stays as long as it was
        $end = now()->addHours($hours);
        if ($fleet && $active && $active->expires_at->gt($end)) {
            return $active;
        }
        if ($fw->offers('block')) {
            $this->onUnit($fw, 'add', ['address' => $ip, 'seconds' => $hours * 3600]);
        } else {
            $this->syncUnit($fw, extra: $ip);
        }

        $data = ['alert_id' => $alert?->id, 'fleet_block_id' => $fleet?->id, 'hours' => $hours, 'comment' => $comment, 'created_by' => $user->id,
            'expires_at' => $end, 'last_error' => null];
        $block = $active
            ? tap($active)->update($data)
            : FirewallIpBlock::create($data + ['firewall_id' => $fw->id, 'ip' => $ip]);

        DurgAudit::log($active ? 'ip.block.extend' : 'ip.block', ['firewall' => $fw->name, 'ip' => $ip, 'hours' => $hours,
            'expires' => $block->expires_at->toIso8601String(), 'alert' => $alert?->id, 'fleet_block' => $fleet?->id, 'comment' => $comment]);
        return $block;
    }

    /** remove a block now (operator) or because it expired; the address leaves the unit's alias */
    public function remove(FirewallIpBlock $block, string $reason, ?User $user = null): void
    {
        if ($block->removed_at) {
            return;
        }
        $fw = $block->firewall;
        try {
            if ($fw && !$fw->isMonitorTier()) {
                if ($fw->blocks_on_unit || $fw->offers('block')) {
                    // an expired block has already ended there
                    $reason === 'expired' || $this->onUnit($fw, 'remove', ['address' => $block->ip]);
                } else {
                    $this->syncUnit($fw, without: $block->id);
                }
            }
        } catch (\Throwable $e) {
            $block->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
            DurgAudit::log('ip.unblock.failed', ['firewall' => $fw->name, 'ip' => $block->ip, 'reason' => $reason, 'error' => mb_substr($e->getMessage(), 0, 200)]);
            throw $e;
        }
        $block->update(['removed_at' => now(), 'removed_by' => $user?->id, 'removed_reason' => $reason, 'last_error' => null]);
        DurgAudit::log($reason === 'expired' ? 'ip.unblock.expired' : 'ip.unblock', ['firewall' => $fw?->name, 'ip' => $block->ip]);
    }

    private function onUnit(Firewall $fw, string $action, array $data): void
    {
        $res = ($this->api)($fw)->post("/api/durgcms/block/{$action}", $data);
        if (($res['status'] ?? '') !== 'ok') {
            throw new \RuntimeException('The unit refused the block: ' . mb_substr((string) ($res['message'] ?? 'no reason given'), 0, 200));
        }
    }

    /** once per unit after its update to build 144: the active blocks go to the unit, then the old rule and alias go away */
    public function move(Firewall $fw): bool
    {
        if ($fw->blocks_on_unit || $fw->isMonitorTier() || !$fw->offers('block')) {
            return false;
        }
        foreach (FirewallIpBlock::active()->where('firewall_id', $fw->id)->where('expires_at', '>', now()->addMinutes(2))->get() as $b) {
            $this->onUnit($fw, 'add', ['address' => $b->ip, 'seconds' => (int) now()->diffInSeconds($b->expires_at)]);
        }
        $api = ($this->api)($fw);
        $gone = false;
        foreach ($api->post('/api/firewall/filter/searchRule', ['searchPhrase' => self::ALIAS])['rows'] ?? [] as $row) {
            if (($row['description'] ?? '') === self::RULE_DESCR) {
                DurgFwApiService::assertSaved($api->post("/api/firewall/filter/delRule/{$row['uuid']}"), 'the old block rule was not deleted');
                $gone = true;
            }
        }
        foreach ($api->post('/api/firewall/alias/searchItem', ['searchPhrase' => self::ALIAS])['rows'] ?? [] as $row) {
            if (($row['name'] ?? '') === self::ALIAS) {
                DurgFwApiService::assertSaved($api->post("/api/firewall/alias/delItem/{$row['uuid']}"), 'the old block alias was not deleted');
                $gone = true;
            }
        }
        if ($gone) {
            $api->post('/api/firewall/alias/reconfigure');      // reloads the rules too
        }
        $fw->update(['blocks_on_unit' => true]);
        DurgAudit::log('ip.block.moved', ['firewall' => $fw->name]);
        return true;
    }

    /** remove every expired block; a unit that cannot be reached is retried on the next run */
    public function expire(): array
    {
        $done = 0;
        $failed = 0;
        foreach (FirewallIpBlock::active()->where('expires_at', '<=', now())->with('firewall')->get() as $b) {
            try {
                // released by a person while the unit did not answer: it has to be told, its own end is later
                $this->remove($b, $b->removed_reason ?? 'expired');
                $done++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }
        return ['removed' => $done, 'failed' => $failed];
    }

    /**
     * Make the unit's alias hold exactly the addresses of the active blocks (+ $extra, - block $without),
     * and make sure the block rule exists. The alias is the single source on the unit; DURG-CMS is the
     * record of why and until when.
     */
    private function syncUnit(Firewall $fw, ?string $extra = null, ?int $without = null): void
    {
        $api = ($this->api)($fw);
        $ips = FirewallIpBlock::active()->where('firewall_id', $fw->id)
            ->when($without, fn ($q) => $q->where('id', '!=', $without))->pluck('ip')->all();
        if ($extra) {
            $ips[] = $extra;
        }
        $ips = array_values(array_unique($ips));

        $uuid = null;
        foreach ($api->post('/api/firewall/alias/searchItem', ['searchPhrase' => self::ALIAS])['rows'] ?? [] as $row) {
            if (($row['name'] ?? '') === self::ALIAS) {
                $uuid = $row['uuid'] ?? null;
            }
        }
        $alias = ['alias' => ['enabled' => '1', 'name' => self::ALIAS, 'type' => 'host', 'content' => implode("\n", $ips),
            'description' => 'DURG-CMS: addresses blocked from alerts (managed by DURG-CMS, do not edit)']];
        $res = $uuid ? $api->post("/api/firewall/alias/setItem/{$uuid}", $alias) : $api->post('/api/firewall/alias/addItem', $alias);
        if (($res['result'] ?? '') !== 'saved') {
            throw new \RuntimeException('The unit refused the block list: ' . json_encode($res['validations'] ?? $res));
        }
        $api->post('/api/firewall/alias/reconfigure');

        $hasRule = false;
        foreach ($api->post('/api/firewall/filter/searchRule', ['searchPhrase' => self::ALIAS])['rows'] ?? [] as $row) {
            if (($row['description'] ?? '') === self::RULE_DESCR) {
                $hasRule = true;
            }
        }
        if (!$hasRule) {
            $r = $api->post('/api/firewall/filter/addRule', ['rule' => [
                'enabled' => '1', 'action' => 'block', 'quick' => '1', 'interface' => '', 'direction' => 'in',
                'ipprotocol' => 'inet46', 'protocol' => 'any', 'source_net' => self::ALIAS, 'source_not' => '0',
                'destination_net' => 'any', 'destination_not' => '0', 'log' => '1', 'sequence' => '1',
                'description' => self::RULE_DESCR,
            ]]);
            if (($r['result'] ?? '') !== 'saved') {
                throw new \RuntimeException('The unit refused the block rule: ' . json_encode($r['validations'] ?? $r));
            }
            $api->post('/api/firewall/filter/apply');
        }
    }
}
