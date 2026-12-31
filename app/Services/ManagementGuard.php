<?php

namespace App\Services;

use App\Models\Firewall;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * DURG-CMS 3.3: does a planned change cut DURG-CMS off from the unit?
 *
 * An enrolled unit already has an automatic pass rule from alias durg_cms to its web GUI, ahead of all user rules, so
 * inbound blocks are only checked on units without that alias. Checked on every unit: the aliases DURG-CMS needs, block
 * rules that stop the unit's own management tunnel (durg-mgmt), and NAT that takes over the management address.
 *
 * refusals: certain; the plan cannot be pushed. warnings: not decidable from here (country lists, host names); a second
 * person has to approve.
 */
class ManagementGuard
{
    public const TUNNEL = 'durg-mgmt';

    private const OWN = ['durg_cms', DurgIpBlocker::ALIAS];

    private array $aliases = [];

    /**
     * @param  array<string, array>  $before  items of the configuration (ConfigNormalizer)
     * @param  array<string, array>  $after
     * @param  list<string>  $touched  item ids
     * @return array{refusals: list<string>, warnings: list<string>}
     */
    public function check(Firewall $fw, array $before, array $after, array $touched): array
    {
        $no = $maybe = [];
        $this->aliases = [];
        foreach ($after as $i) {
            if ($i['list'] === PlanRecorder::KINDS['alias'][0]) {
                $this->aliases[$i['fields']['name'] ?? ''] = $i['fields'];
            }
        }
        $names = [];
        foreach ($touched as $id) {
            foreach ([$before[$id] ?? null, $after[$id] ?? null] as $i) {
                if (! $i) {
                    continue;
                }
                $name = $i['fields']['name'] ?? '';
                if ($i['list'] === PlanRecorder::KINDS['alias'][0]) {
                    $names[] = $name;
                    if (in_array($name, self::OWN, true)) {
                        $no[] = "Alias {$name} belongs to DURG-CMS and keeps the firewall manageable.";
                    }
                } elseif (($i['fields']['description'] ?? '') === DurgIpBlocker::RULE_DESCR || array_intersect(self::OWN, [$i['fields']['source_net'] ?? '', $i['fields']['destination_net'] ?? ''])) {
                    $no[] = 'This rule belongs to DURG-CMS: '.$this->label($i).'.';
                }
            }
        }

        $url = parse_url((string) $fw->url);
        $unit = trim((string) ($url['host'] ?? ''), '[]');
        $port = (int) ($url['port'] ?? 443);
        $guarded = trim($this->aliases['durg_cms']['content'] ?? '') !== '';
        $cms = $this->cmsAddresses();
        $ends = $this->tunnelEndpoints($after);
        $mgmtIf = $this->managementInterfaces($after, $unit);

        foreach ($after as $id => $i) {
            $f = $i['fields'];
            $own = in_array($id, $touched, true);
            if ($i['list'] === PlanRecorder::KINDS['filter'][0]) {
                $uses = array_intersect($names, [$f['source_net'] ?? '', $f['destination_net'] ?? '', $f['source_port'] ?? '', $f['destination_port'] ?? '']);
                if ((! $own && ! $uses) || ($f['enabled'] ?? '1') === '0' || ! in_array($f['action'] ?? 'pass', ['block', 'reject'], true)) {
                    continue;
                }
                $dir = $f['direction'] ?? 'in';
                if ($dir !== 'in') {
                    foreach ($ends as [$addr, $p]) {
                        $this->verdict($this->all([$this->net($f['destination_net'] ?? '', $addr, ! empty($f['destination_not'])), $this->port($f['destination_port'] ?? '', $p), $this->proto($f['protocol'] ?? '', 'udp')]),
                            $this->label($i)." blocks the management tunnel to {$addr}:{$p}.", $this->label($i)." may block the management tunnel to {$addr}:{$p}.", $no, $maybe);
                    }
                }
                if ($dir !== 'out' && ! $guarded && $unit !== '') {
                    foreach ($cms ?: [null] as $c) {
                        $this->verdict($this->all([$this->net($f['source_net'] ?? '', $c, ! empty($f['source_not'])), $this->net($f['destination_net'] ?? '', $unit, ! empty($f['destination_not']), true),
                            $this->port($f['destination_port'] ?? '', $port), $this->proto($f['protocol'] ?? '', 'tcp')]),
                            $this->label($i).' blocks DURG-CMS from the management address of this firewall.', $this->label($i).' may block DURG-CMS from the management address of this firewall.', $no, $maybe);
                    }
                }
            } elseif ($own && $i['list'] === PlanRecorder::KINDS['d_nat'][0] && ($f['disabled'] ?? '0') !== '1' && $unit !== '') {
                $ifs = array_filter(explode(',', $f['interface'] ?? ''));
                if (! $ifs || $mgmtIf === [] || array_intersect($ifs, $mgmtIf)) {
                    $dst = $f['destination/network'] ?? ($f['destination/address'] ?? '');
                    $hit = $this->all([in_array($dst, array_map(fn ($x) => $x.'ip', $mgmtIf), true) ? true : $this->net($dst, $unit, ! empty($f['destination/not']), true),
                        $this->port($f['destination/port'] ?? '', $port), $this->proto($f['protocol'] ?? '', 'tcp')]);
                    $this->verdict($mgmtIf === [] && $hit ? null : $hit, $this->label($i)." redirects the management address {$unit}:{$port}.", $this->label($i).' may redirect the management address of this firewall.', $no, $maybe);
                }
            } elseif ($own && $i['list'] === PlanRecorder::KINDS['one_to_one'][0] && ($f['enabled'] ?? '1') !== '0' && $this->net($f['external'] ?? '-', $unit, false) === true) {
                $no[] = $this->label($i)." takes over the management address {$unit}.";
            }
        }

        return ['refusals' => array_values(array_unique($no)), 'warnings' => array_values(array_unique(array_diff($maybe, $no)))];
    }

    private function verdict(?bool $hit, string $sure, string $unsure, array &$no, array &$maybe): void
    {
        if ($hit === true) {
            $no[] = $sure;
        } elseif ($hit === null) {
            $maybe[] = $unsure;
        }
    }

    /** true, false, or null = not decidable */
    private function all(array $v): ?bool
    {
        return in_array(false, $v, true) ? false : (in_array(null, $v, true) ? null : true);
    }

    private function label(array $i): string
    {
        return 'Entry "'.($i['label'] !== '' ? $i['label'] : substr((string) strrchr($i['list'], '/'), 1)).'"';
    }

    private function net(string $spec, ?string $addr, bool $not, bool $self = false, int $depth = 0): ?bool
    {
        $r = $this->covers(trim($spec), $addr, $self, $depth);

        return $not && $r !== null ? ! $r : $r;
    }

    private function covers(string $s, ?string $addr, bool $self, int $depth): ?bool
    {
        if ($s === '' || $s === 'any') {
            return true;
        }
        if ($self && in_array($s, ['(self)', 'self'], true)) {
            return true;
        }
        if ($addr === null || $depth > 5) {
            return null;
        }
        if (filter_var(explode('/', $s)[0], FILTER_VALIDATE_IP)) {
            return filter_var($addr, FILTER_VALIDATE_IP) ? IpUtils::checkIp($addr, $s) : null;
        }
        if (! isset($this->aliases[$s])) {
            return strcasecmp($s, $addr) === 0 ? true : null;     // an interface network or a host name
        }
        $a = $this->aliases[$s];
        if (($a['enabled'] ?? '1') === '0') {
            return false;
        }
        if (! in_array($a['type'] ?? '', ['host', 'network', 'networkgroup'], true)) {
            return null;
        }
        $r = false;
        foreach (preg_split('/[\s,]+/', $a['content'] ?? '', -1, PREG_SPLIT_NO_EMPTY) as $e) {
            $x = $this->net(ltrim($e, '!'), $addr, str_starts_with($e, '!'), false, $depth + 1);
            if ($x === true) {
                return true;
            }
            $r = $x === null ? null : $r;
        }

        return $r;
    }

    private function port(string $spec, int $port, int $depth = 0): ?bool
    {
        $spec = trim($spec);
        if ($spec === '' || $spec === 'any') {
            return true;
        }
        if (preg_match('/^(\d+)(?:[-:](\d+))?$/', $spec, $m)) {
            return $port >= (int) $m[1] && $port <= (int) ($m[2] ?? $m[1]);
        }
        $known = ['http' => 80, 'https' => 443, 'ssh' => 22];
        if (isset($known[strtolower($spec)])) {
            return $known[strtolower($spec)] === $port;
        }
        if (! isset($this->aliases[$spec]) || $depth > 5) {
            return null;
        }
        foreach (preg_split('/[\s,]+/', $this->aliases[$spec]['content'] ?? '', -1, PREG_SPLIT_NO_EMPTY) as $e) {
            if ($this->port($e, $port, $depth + 1) !== false) {
                return $this->port($e, $port, $depth + 1);
            }
        }

        return false;
    }

    private function proto(string $spec, string $want): bool
    {
        $s = strtolower(trim($spec));

        return $s === '' || $s === 'any' || $s === $want || $s === 'tcp/udp';
    }

    /** addresses DURG-CMS may come from, as far as this host knows them */
    private function cmsAddresses(): array
    {
        $h = trim((string) parse_url((string) config('app.url'), PHP_URL_HOST), '[]');

        return array_values(array_filter(array_merge([$h], (array) config('durg-security.ip_block.never', [])), fn ($a) => filter_var($a, FILTER_VALIDATE_IP) && ! str_starts_with($a, '127.') && $a !== '::1'));
    }

    /** @return list<array{0: string, 1: int}> */
    private function tunnelEndpoints(array $items): array
    {
        $peers = [];
        foreach ($items as $i) {
            if (str_starts_with($i['list'], 'DurgFW/wireguard/server') && ($i['fields']['name'] ?? '') === self::TUNNEL) {
                $peers = array_merge($peers, preg_split('/[\s,]+/', $i['fields']['peers'] ?? '', -1, PREG_SPLIT_NO_EMPTY));
            }
        }
        $out = [];
        foreach ($items as $id => $i) {
            if (str_starts_with($i['list'], 'DurgFW/wireguard/client') && in_array(substr((string) strrchr($id, '|'), 1), $peers, true) && ($i['fields']['serveraddress'] ?? '') !== '') {
                $out[] = [$i['fields']['serveraddress'], (int) ($i['fields']['serverport'] ?? 51820) ?: 51820];
            }
        }

        return $out;
    }

    /** interfaces that hold the management address; empty when it cannot be found */
    private function managementInterfaces(array $items, string $unit): array
    {
        $out = [];
        $wg = [];
        foreach ($items as $i) {
            if (str_starts_with($i['list'], 'DurgFW/wireguard/server')) {
                foreach (preg_split('/[\s,]+/', $i['fields']['tunneladdress'] ?? '', -1, PREG_SPLIT_NO_EMPTY) as $a) {
                    if (explode('/', $a)[0] === $unit) {
                        $wg[] = 'wg'.($i['fields']['instance'] ?? '0');
                        $out[] = 'wireguard';
                    }
                }
            }
        }
        foreach ($items as $i) {
            if ($i['list'] === 'interfaces' && (($i['fields']['ipaddr'] ?? '') === $unit || in_array($i['fields']['if'] ?? '', $wg, true))) {
                $out[] = $i['natural'];
            }
        }

        return array_values(array_unique($out));
    }
}
