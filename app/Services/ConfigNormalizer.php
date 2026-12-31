<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * DURG-CMS 3.3: turns a DURG-FW configuration (root <durgfw>) into comparable items.
 *
 * The whole document is read, not a list of known settings: what no rule below recognises ends up in the section
 * "Other", so an unknown plugin cannot change unnoticed. An item is an element with a uuid (every list of the unit's
 * models has them), a known list entry of the older part of the configuration, or an interface; everything else
 * becomes one item of settings per area.
 *
 * Left out: the revision, the time and user of the last save, model version attributes and per-user screen layouts.
 * Secrets are replaced by a keyed fingerprint here, so no caller ever sees one: they compare, but cannot be shown.
 */
class ConfigNormalizer
{
    public const HIDDEN = "\0hidden:";

    public const MAX_BYTES = 32 * 1024 * 1024;

    /** longest matching path wins */
    private const SECTIONS = [
        'system' => 'System',
        'system/user' => 'Users & groups',
        'system/group' => 'Users & groups',
        'system/authserver' => 'Users & groups',
        'sysctl' => 'System',
        'DurgFW/cron' => 'System',
        'interfaces' => 'Interfaces',
        'vlans' => 'Interfaces',
        'laggs' => 'Interfaces',
        'gifs' => 'Interfaces',
        'gres' => 'Interfaces',
        'bridges' => 'Interfaces',
        'wireless' => 'Interfaces',
        'ifgroups' => 'Interfaces',
        'DurgFW/Interfaces' => 'Interfaces',
        'aliases' => 'Aliases',
        'DurgFW/Firewall/Alias' => 'Aliases',
        'DurgFW/Firewall' => 'Firewall rules',
        'filter' => 'Firewall rules',
        'DurgFW/Firewall/Filter/snatrules' => 'NAT',
        'DurgFW/Firewall/Filter/npt' => 'NAT',
        'DurgFW/Firewall/Filter/onetoone' => 'NAT',
        'nat' => 'NAT',
        'staticroutes' => 'Routes',
        'gateways' => 'Gateways',
        'DurgFW/Gateways' => 'Gateways',
        'openvpn' => 'VPN',
        'ipsec' => 'VPN',
        'DurgFW/OpenVPN' => 'VPN',
        'DurgFW/OpenVPNExport' => 'VPN',
        'DurgFW/wireguard' => 'VPN',
        'DurgFW/Swanctl' => 'VPN',
        'DurgFW/IPsec' => 'VPN',
        'hasync' => 'HA & virtual IPs',
        'virtualip' => 'HA & virtual IPs',
        'syslog' => 'Logging',
        'DurgFW/Syslog' => 'Logging',
        'ca' => 'Certificates',
        'cert' => 'Certificates',
        'crl' => 'Certificates',
        'DurgFW/trust' => 'Certificates',
    ];

    public const OTHER = 'Other';

    /** list entries that may have no uuid (older units, or never saved since) */
    private const LISTS = ['system/user', 'system/group', 'system/authserver', 'ca', 'cert', 'crl', 'virtualip/vip', 'vlans/vlan',
        'laggs/lagg', 'gifs/gif', 'gres/gre', 'bridges/bridged', 'wireless/clone', 'ifgroups/ifgroupentry', 'staticroutes/route',
        'gateways/gateway_item', 'gateways/gateway_group', 'DurgFW/Gateways/gateway_item', 'nat/rule', 'nat/outbound/rule', 'nat/onetoone',
        'filter/rule', 'openvpn/openvpn-server', 'openvpn/openvpn-client', 'openvpn/openvpn-csc', 'ipsec/phase1', 'ipsec/phase2', 'sysctl/item',
        'DurgFW/Firewall/Alias/aliases/alias', 'DurgFW/Firewall/Filter/rules/rule', 'DurgFW/Firewall/Filter/snatrules/rule',
        'DurgFW/Firewall/Filter/npt/rule', 'DurgFW/Firewall/Filter/onetoone/rule', 'DurgFW/Syslog/destinations/destination', 'DurgFW/cron/jobs/job'];

    /** lists whose order decides which entry applies and that have no sequence number */
    private const ORDERED = ['filter/rule', 'nat/outbound/rule', 'nat/onetoone'];

    /** older parts of the configuration that the unit's models write like the DurgFW part */
    private const MODEL_AREAS = ['DurgFW', 'hasync', 'staticroutes', 'sysctl', 'dnsmasq', 'virtualip', 'vlans', 'laggs', 'bridges', 'gifs', 'gres', 'ifgroups'];

    private const IGNORED = ['revision', 'trigger_initial_wizard', 'system/user/dashboard', 'system/user/menu_favorites', 'system/user/pwd_changed_at'];

    /** names that look like a secret but are not */
    private const NOT_SECRET = ['pubkey', 'publickey', 'pubkeys', 'key_type', 'keytype', 'keysize', 'keyid', 'keyingtries', 'keylen', 'tls_key',
        'bypass', 'pass', 'in_pass_p', 'in_pass_b', 'out_pass_p', 'out_pass_b', 'passthrough_networks', 'auth-gen-token', 'auth-gen-token-renewal',
        'private_key_location', 'keyfingerprint', 'rekey_time', 'wpa_key_mgmt', 'wpa_group_rekey', 'wpa_gmk_rekey', 'wpa_strict_rekey',
        'prefetchkey', 'ddns_domain_key_name', 'ddns_domain_key_algorithm', 'passwordauth', 'mmonitregistercredentials', 'authorizedkeys',
        'passive', 'passive_interfaces', 'password_policy_enabled', 'password_policy_length', 'password_policy_complexity',
        'password_policy_duration', 'password_policy_compliance', 'enable_password_policy_constraints'];

    /** @return array{items: array<string, array>, order: array<string, list<string>>} */
    public function normalize(string $xml): array
    {
        if (strlen($xml) > self::MAX_BYTES) {
            throw new RuntimeException('the configuration is too large');
        }
        // a unit never writes a document type; refusing it rules out entity expansion and external files
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new RuntimeException('the configuration contains a document type');
        }
        $doc = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        if (! $ok || ! $doc->documentElement) {
            throw new RuntimeException('the configuration is not valid XML');
        }
        if ($doc->documentElement->nodeName !== 'durgfw') {
            throw new RuntimeException('no DURG-FW configuration root');
        }
        $out = ['items' => [], 'order' => []];
        foreach ($this->children($doc->documentElement) as $c) {
            $this->walk($c, $c->nodeName, null, '', $out);
        }

        return $out;
    }

    /** @return list<DOMElement> */
    private function children(DOMElement $e): array
    {
        $r = [];
        foreach ($e->childNodes as $n) {
            if ($n instanceof DOMElement) {
                $r[] = $n;
            }
        }

        return $r;
    }

    private function walk(DOMElement $e, string $path, ?string $item, string $field, array &$out): void
    {
        if (in_array($path, self::IGNORED, true)) {
            return;
        }
        $kids = $this->children($e);
        $uuid = $e->getAttribute('uuid');
        $isItem = $uuid !== '' || in_array($path, self::LISTS, true) || preg_match('#^interfaces/[^/]+$#', $path);
        if ($isItem && ($kids || $item === null)) {
            $item = $this->open($e, $path, $uuid, $out);
            $field = '';
        }
        if (! $kids) {
            if ($item === null) {
                [$item, $field] = $this->settings($path, $out);
            }
            $this->put($out['items'][$item], $field !== '' ? $field : $e->nodeName, $e->nodeName, trim($e->textContent));

            return;
        }
        $names = array_count_values(array_map(fn ($k) => $k->nodeName, $kids));
        $seen = [];
        foreach ($kids as $k) {
            $n = $k->nodeName;
            if ($item !== null && $field === '' && in_array($n, ['created', 'updated', 'audit'], true)) {
                continue;   // who saved the entry and when
            }
            $sub = $path.'/'.$n;
            $leaf = ! $this->children($k);
            $f = $field === '' ? $n : $field.'/'.$n;
            if ($names[$n] > 1 && ! $leaf) {
                $seen[$n] = ($seen[$n] ?? 0) + 1;
                if ($item === null && $k->getAttribute('uuid') === '' && ! in_array($sub, self::LISTS, true)) {
                    // an unknown list without ids: every entry is an item
                    $this->walk($k, $sub, $this->open($k, $sub, '', $out), '', $out);

                    continue;
                }
                $f .= '['.$seen[$n].']';
            }
            $this->walk($k, $sub, $item, $item === null ? '' : $f, $out);
        }
    }

    private function open(DOMElement $e, string $path, string $uuid, array &$out): string
    {
        $v = [];
        foreach ($this->children($e) as $k) {
            $v[$k->nodeName] ??= trim($k->textContent);
        }
        $first = function (array $names) use ($v) {
            foreach ($names as $n) {
                if (($v[$n] ?? '') !== '') {
                    return $v[$n];
                }
            }

            return '';
        };
        $list = $path;
        $natural = $first(['refid', 'uid', 'gid', 'vlanif', 'laggif', 'gifif', 'greif', 'bridgeif', 'vpnid', 'ikeid', 'uniqid', 'name', 'tunable']);
        $label = $first(['name', 'tunable', 'descr', 'description', 'hostname', 'ident', 'subnet', 'network']);
        if (preg_match('#^interfaces/([^/]+)$#', $path, $m)) {
            [$list, $natural, $label] = ['interfaces', $m[1], $m[1].($first(['descr']) !== '' ? ' ('.$first(['descr']).')' : '')];
        }
        $id = $list.'|'.($uuid !== '' ? $uuid : ($natural !== '' ? '='.$natural : '#'.$this->key($e->C14N() ?: '')));
        for ($n = 2, $base = $id; isset($out['items'][$id]); $n++) {
            $id = $base.'~'.$n;
        }
        $out['items'][$id] = ['section' => $this->section($path), 'list' => $list, 'label' => mb_substr($label, 0, 120), 'natural' => $natural,
            'settings' => false, 'model' => $uuid !== '' || $this->isModel($path), 'fields' => []];
        if (in_array($path, self::ORDERED, true)) {
            $out['order'][$list][] = $id;
        }

        return $id;
    }

    /** the settings item of an area: [item id, field name] */
    private function settings(string $path, array &$out): array
    {
        $p = explode('/', $path);
        $depth = $p[0] === 'DurgFW' ? (in_array($p[1] ?? '', ['Firewall', 'wireguard', 'Kea', 'Interfaces', 'trust'], true) ? 3 : 2) : 1;
        $area = implode('/', array_slice($p, 0, max(1, min($depth, count($p) - 1))));
        $id = 'settings|'.$area;
        $out['items'][$id] ??= ['section' => $this->section($path), 'list' => $area, 'label' => 'settings', 'natural' => '',
            'settings' => true, 'model' => $this->isModel($path), 'fields' => []];

        return [$id, count($p) > 1 ? implode('/', array_slice($p, count(explode('/', $area)))) : $path];
    }

    private function put(array &$item, string $field, string $name, string $value): void
    {
        if ($value !== '' && $this->isSecret($name, $value)) {
            $value = self::HIDDEN.$this->key($value);
        } else {
            $value = (string) preg_replace_callback('#(://[^/\s:@]+:)([^/\s@]+)@#', fn ($m) => $m[1].self::HIDDEN.$this->key($m[2]).'@', $value);
        }
        if (isset($item['fields'][$field])) {
            // a repeated simple entry (members, privileges): a set
            $set = explode("\n", $item['fields'][$field]);
            $set[] = $value;
            sort($set);
            $value = implode("\n", $set);
        }
        $item['fields'][$field] = $value;
    }

    private function isSecret(string $name, string $value): bool
    {
        $n = strtolower($name);
        if (! in_array($n, self::NOT_SECRET, true)
            && preg_match('/pass|secret|psk|^prv|key|token|otp|seed|credential|communit|crypt|authcode|^pin$/', $n)) {
            return true;
        }
        if (preg_match('/PRIVATE KEY|OpenVPN Static key|^LS0tLS1CRUdJTi/', $value) && $n !== 'crt') {
            return true;
        }

        // free text such as advanced options can carry a password
        return (bool) preg_match('/(pass(word|phrase|wd)?|secret|psk)\s*[=:\s]\s*\S/i', $value) && ! in_array($n, ['descr', 'description', 'name'], true);
    }

    /** keyed, so that a short secret cannot be found by trying values */
    private function key(string $value): string
    {
        return substr(hash_hmac('sha256', $value, 'config-normalizer|'.config('app.key')), 0, 20);
    }

    private function section(string $path): string
    {
        for ($p = $path; $p !== ''; $p = str_contains($p, '/') ? substr($p, 0, strrpos($p, '/')) : '') {
            if (isset(self::SECTIONS[$p])) {
                return self::SECTIONS[$p];
            }
        }

        return self::OTHER;
    }

    private function isModel(string $path): bool
    {
        return in_array(explode('/', $path)[0], self::MODEL_AREAS, true);
    }
}
