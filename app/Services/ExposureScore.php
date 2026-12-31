<?php

namespace App\Services;

/**
 * DURG-CMS 3.3: how much a unit offers to the outside, from its configuration only: 0 (nothing found) to 100. The
 * same configuration and the same VERSION always give the same score, and every point has a reason and a remedy.
 *
 * A change of a weight or a rule needs a new VERSION. Not evaluated: whether an earlier rule already blocks the traffic, and
 * the content of aliases, so a rule that names an alias as its source does not count as open to everyone.
 */
class ExposureScore
{
    public const VERSION = 1;

    private const F = 'DurgFW/Firewall/Filter/rules/rule';

    /** ports of services that should never face the Internet */
    private const RISKY = [23 => 'Telnet', 135 => 'RPC', 139 => 'NetBIOS', 445 => 'SMB', 1433 => 'SQL Server', 3306 => 'MySQL', 3389 => 'Remote Desktop', 5432 => 'PostgreSQL', 5900 => 'VNC', 6379 => 'Redis', 9200 => 'Elasticsearch', 27017 => 'MongoDB'];

    private array $i = [];

    /** @return array{score: int, version: int, findings: list<array{key: string, points: int, title: string, reason: string, remedy: string}>} */
    public function score(array $config): array
    {
        $this->i = $config['items'];
        $f = [];
        $add = function (string $key, int $points, string $title, array $why, string $remedy) use (&$f) {
            $why = array_values(array_unique($why));
            sort($why);
            $f[] = ['key' => $key, 'points' => $points, 'title' => $title, 'reason' => implode(', ', array_slice($why, 0, 5)).(count($why) > 5 ? ' and '.(count($why) - 5).' more' : ''), 'remedy' => $remedy];
        };

        $out = $this->outside();
        $gui = (int) ($this->set('system', 'webgui/port') ?: ($this->set('system', 'webgui/protocol') === 'http' ? 80 : 443));
        $ssh = (int) ($this->set('system', 'ssh/port') ?: 22);
        $sshOn = in_array($this->set('system', 'ssh/enabled'), ['1', 'enabled'], true);
        $any = $manage = $nolog = [];
        foreach ($this->openRules($out) as [$label, $dst, $port, $log]) {
            if ($dst === 'any' && $port === '') {
                $any[] = $label;
            }
            if (in_array($dst, ['any', '(self)', ...array_map(fn ($x) => $x.'ip', $out)], true) && ($this->covers($port, $gui) || ($sshOn && $this->covers($port, $ssh)))) {
                $manage[] = $label;
            }
            if (! $log) {
                $nolog[] = $label;
            }
        }
        if ($any) {
            $add('any-any', 25, 'A rule lets everything in from the Internet', $any, 'Replace the rule by one that names the destination and the port.');
        }
        if ($manage) {
            $add('management', 25, 'The web interface or SSH can be reached from the Internet', $manage, 'Allow management only from the DURG-CMS address, an alias of administrators or a VPN.');
        }
        $risky = $forwards = [];
        foreach ($this->of('nat/rule') as $x) {
            $v = $x['fields'];
            if (($v['disabled'] ?? '0') === '1' || ($v['nordr'] ?? '0') === '1' || ! array_intersect(explode(',', $v['interface'] ?? 'wan'), $out) || ! $this->isAny($v['source/network'] ?? $v['source/address'] ?? '') || ! empty($v['source/not'])) {
                continue;
            }
            $label = $x['label'] !== '' ? $x['label'] : 'port forward to '.($v['target'] ?? '?');
            $forwards[] = $label;
            foreach (self::RISKY as $p => $name) {
                if ($this->covers($v['local-port'] ?? '', $p) || $this->covers($v['destination/port'] ?? '-', $p)) {
                    $risky[] = "{$label} ({$name})";
                    break;
                }
            }
        }
        if ($risky) {
            $add('risky-forward', 15, 'An internal service that attackers look for is open to everyone', $risky, 'Close the port forward and give access through a VPN.');
        }
        if ($forwards) {
            $add('forwards', min(5, count($forwards)), 'Port forwards that accept every source', $forwards, 'Limit the source to the partners that need it, or remove what is no longer used.');
        }
        if ($this->set('system', 'webgui/protocol') === 'http') {
            $add('gui-http', 10, 'The web interface is not encrypted', ['protocol http'], 'Set System: Settings: Administration to HTTPS.');
        }
        if ($sshOn && $this->set('system', 'ssh/passwordauth') === '1') {
            $add('ssh-password', 6, 'SSH accepts passwords', ['password login is on'], 'Use keys only: switch off password login for SSH.');
        }
        if ($sshOn && $this->set('system', 'ssh/permitrootlogin') === '1') {
            $add('ssh-root', 4, 'SSH accepts root', ['root login is on'], 'Use a personal administrator account.');
        }
        $upnp = $this->set('installedpackages', 'miniupnpd/config/enable') ?: $this->set('DurgFW/miniupnpd', 'general/enabled');
        if (in_array($upnp, ['1', 'on'], true)) {
            $add('upnp', 8, 'Devices can open ports by themselves (UPnP)', ['UPnP is on'], 'Switch off UPnP and define the ports that are needed.');
        }
        $ids = $this->set('DurgFW/IDS', 'general/enabled');
        if ($ids !== '1') {
            $add('ids-off', 8, 'Intrusion detection is off', ['IDS is not enabled'], 'Switch on intrusion detection on the outside interface.');
        }
        $noOtp = [];
        $admins = [];
        foreach ($this->of('system/group') as $g) {
            if (in_array('page-all', preg_split('/[\s,]+/', $g['fields']['priv'] ?? '') ?: [], true)) {
                $admins = array_merge($admins, preg_split('/[\s,]+/', $g['fields']['member'] ?? '') ?: []);
            }
        }
        foreach ($this->of('system/user') as $u) {
            $v = $u['fields'];
            if (($v['disabled'] ?? '0') !== '1' && ($v['otp_seed'] ?? '') === '' && in_array($v['uid'] ?? '-', $admins, true)) {
                $noOtp[] = $u['label'];
            }
        }
        if ($noOtp) {
            $add('admin-otp', 6, 'Administrators without a second factor', $noOtp, 'Set up a one-time password for each administrator.');
        }
        $logs = array_filter($this->of('DurgFW/Syslog/destinations/destination'), fn ($d) => ($d['fields']['enabled'] ?? '1') !== '0');
        if (! $logs) {
            $add('no-remote-log', 4, 'Logs are kept only on the firewall', ['no active remote destination'], 'Send the logs to a second system; an intruder can delete local ones.');
        }
        $open = [];
        foreach ($this->of('interfaces') as $x) {
            if (in_array($x['natural'], $out, true) && ($x['fields']['blockbogons'] ?? '') !== '1') {
                $open[] = $x['label'];
            }
        }
        if ($open) {
            $add('bogons', 2, 'Forged source addresses are accepted', $open, 'Switch on "Block bogon networks" on the outside interface.');
        }
        if ($nolog) {
            $add('no-rule-log', 2, 'Traffic from the Internet is accepted without a log entry', $nolog, 'Switch on logging for these rules.');
        }
        usort($f, fn ($a, $b) => [$b['points'], $a['key']] <=> [$a['points'], $b['key']]);

        return ['score' => min(100, array_sum(array_column($f, 'points'))), 'version' => self::VERSION, 'findings' => $f];
    }

    /** @return list<array> */
    private function of(string $list): array
    {
        return array_values(array_filter($this->i, fn ($x) => $x['list'] === $list));
    }

    private function set(string $area, string $field): string
    {
        return $this->i['settings|'.$area]['fields'][$field] ?? '';
    }

    /** @return list<string> interfaces that face the Internet: wan, and those with a gateway or an address from the provider */
    private function outside(): array
    {
        $r = [];
        foreach ($this->of('interfaces') as $x) {
            $v = $x['fields'];
            if (($v['enable'] ?? '') === '1' && ($x['natural'] === 'wan' || ($v['gateway'] ?? '') !== '' || in_array($v['ipaddr'] ?? '', ['dhcp', 'pppoe', 'l2tp', 'pptp'], true))) {
                $r[] = $x['natural'];
            }
        }

        return $r;
    }

    /** pass rules on an outside interface (or on all) that accept every source: [label, destination, port, logged] */
    private function openRules(array $out): array
    {
        $r = [];
        foreach ($this->of(self::F) as $x) {
            $v = $x['fields'];
            $if = array_filter(explode(',', $v['interface'] ?? ''));
            $on = $if === [] || (($v['interfacenot'] ?? '0') === '1' ? array_diff($out, $if) : array_intersect($if, $out));
            if (($v['enabled'] ?? '1') === '0' || ($v['action'] ?? 'pass') !== 'pass' || ($v['direction'] ?? 'in') === 'out' || ! $on || ! $this->isAny($v['source_net'] ?? '') || ($v['source_not'] ?? '0') === '1') {
                continue;
            }
            $icmp = str_contains(strtolower($v['protocol'] ?? ''), 'icmp');
            if ($icmp) {
                continue;
            }
            $dst = $this->isAny($v['destination_net'] ?? '') && ($v['destination_not'] ?? '0') !== '1' ? 'any' : (string) ($v['destination_net'] ?? '');
            $r[] = [$x['label'] !== '' ? $x['label'] : 'rule without a name', $dst, $this->isAny($v['destination_port'] ?? '') ? '' : (string) $v['destination_port'], ($v['log'] ?? '0') === '1'];
        }
        foreach ($this->of('filter/rule') as $x) {      // rules of the older rule page
            $v = $x['fields'];
            if (isset($v['disabled']) || ($v['type'] ?? '') !== 'pass' || ($v['direction'] ?? 'in') === 'out' || ! isset($v['source/any']) || ! array_intersect(explode(',', $v['interface'] ?? ''), $out) || str_contains($v['protocol'] ?? '', 'icmp')) {
                continue;
            }
            $r[] = [$x['label'] !== '' ? $x['label'] : 'rule without a name', isset($v['destination/any']) ? 'any' : ($v['destination/network'] ?? $v['destination/address'] ?? ''), $v['destination/port'] ?? '', isset($v['log'])];
        }

        return $r;
    }

    private function isAny(string $s): bool
    {
        return in_array(trim($s), ['', 'any', '0.0.0.0/0', '::/0'], true);
    }

    private function covers(string $spec, int $port): bool
    {
        if ($spec === '' || $spec === 'any') {
            return true;
        }
        $names = ['http' => 80, 'https' => 443, 'ssh' => 22, 'telnet' => 23, 'ms-wbt-server' => 3389];
        if (preg_match('/\A(\d+)(?:[-:](\d+))?\z/', $spec, $m)) {
            return $port >= (int) $m[1] && $port <= (int) ($m[2] ?? $m[1]);
        }

        return ($names[strtolower($spec)] ?? 0) === $port;
    }
}
