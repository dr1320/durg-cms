<?php

namespace App\Support;

/**
 * The OpenVPN server form: which settings of a DURG-FW OpenVPN instance it shows, and the translation between the
 * instance as the unit's API returns it (api/openvpn/instances/get) and the form.
 *
 * Lists of choices (certificates, ciphers, ...) come from the unit, so the form offers exactly what that unit accepts.
 * Settings that are not listed here are never sent, and the unit keeps them unchanged.
 */
class OpenVpnServerForm
{
    public const TABS = ['general' => 'General', 'crypto' => 'Certificates & encryption', 'auth' => 'Authentication',
        'routing' => 'Routing & DNS', 'advanced' => 'Advanced'];

    /** API field => [tab, type, label, help]; types: bool, text, number, select, multi (choices), list (free entries) */
    public const FIELDS = [
        'enabled' => ['general', 'bool', 'Enabled', ''],
        'description' => ['general', 'text', 'Description', ''],
        'proto' => ['general', 'select', 'Protocol', ''],
        'port' => ['general', 'text', 'Port', 'For example 1194.'],
        'local' => ['general', 'text', 'Bind address', 'Empty: all addresses of the firewall.'],
        'dev_type' => ['general', 'select', 'Device type', 'TAP bridging (gateway and address pool) is set on the firewall itself.'],
        'server' => ['general', 'text', 'IPv4 tunnel network', 'For example 10.0.8.0/24.'],
        'server_ipv6' => ['general', 'text', 'IPv6 tunnel network', ''],
        'topology' => ['general', 'select', 'Topology', ''],
        'maxclients' => ['general', 'number', 'Concurrent connections', 'Empty: no limit.'],
        'cert' => ['crypto', 'select', 'Server certificate', ''],
        'ca' => ['crypto', 'select', 'Certificate authority', ''],
        'crl' => ['crypto', 'select', 'Certificate revocation list', ''],
        'verify_client_cert' => ['crypto', 'select', 'Verify client certificate', ''],
        'tls_key' => ['crypto', 'select', 'TLS static key', ''],
        'auth' => ['crypto', 'select', 'Auth digest', ''],
        'data-ciphers' => ['crypto', 'multi', 'Data ciphers', 'Nothing selected: the OpenVPN default.'],
        'data-ciphers-fallback' => ['crypto', 'select', 'Fallback data cipher', ''],
        'authmode' => ['auth', 'multi', 'User authentication', 'Nothing selected: certificates only.'],
        'username_as_common_name' => ['auth', 'bool', 'Use the user name as common name', ''],
        'strictusercn' => ['auth', 'select', 'User name must match the certificate', ''],
        'reneg-sec' => ['auth', 'number', 'Renegotiation time (seconds)', ''],
        'push_route' => ['routing', 'list', 'Local networks', 'Networks the clients can reach.'],
        'route' => ['routing', 'list', 'Remote networks', 'Networks behind the clients.'],
        'redirect_gateway' => ['routing', 'multi', 'Redirect gateway', 'Sends the clients\' internet traffic through the tunnel.'],
        'dns_domain' => ['routing', 'list', 'DNS domains', ''],
        'dns_servers' => ['routing', 'list', 'DNS servers', ''],
        'ntp_servers' => ['routing', 'list', 'NTP servers', ''],
        'register_dns' => ['routing', 'bool', 'Register DNS (Windows clients)', ''],
        'various_flags' => ['advanced', 'multi', 'Options', ''],
        'keepalive_interval' => ['advanced', 'number', 'Keep-alive interval (seconds)', ''],
        'keepalive_timeout' => ['advanced', 'number', 'Keep-alive timeout (seconds)', 'At least twice the interval.'],
        'verb' => ['advanced', 'select', 'Log verbosity', ''],
    ];

    /** the selected keys of a choice or list field as the API returns it ({key: {value, selected}}) */
    private static function selected($field): array
    {
        $keys = [];
        foreach (is_array($field) ? $field : [] as $key => $opt) {
            if (! empty($opt['selected']) && (string) $key !== '') {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /** the current value of one field: a string, or an array for multi and list */
    public static function value(array $instance, string $name): string|array
    {
        $raw = $instance[$name] ?? '';
        if (in_array(self::FIELDS[$name][1], ['multi', 'list'], true)) {
            return self::selected($raw);
        }

        return is_array($raw) ? (self::selected($raw)[0] ?? '') : (string) $raw;
    }

    /** the fields this unit has, for the view: tab, type, label, help, value, options (key => label) */
    public static function fields(array $instance): array
    {
        $out = [];
        foreach (self::FIELDS as $name => [$tab, $type, $label, $help]) {
            if (! array_key_exists($name, $instance)) {
                continue;
            }
            $options = [];
            if (in_array($type, ['select', 'multi'], true)) {
                foreach ((array) $instance[$name] as $key => $opt) {
                    $options[(string) $key] = (string) (is_array($opt) ? ($opt['value'] ?? $key) : $opt);
                }
            }
            $out[$name] = compact('tab', 'type', 'label', 'help', 'options') + ['value' => self::value($instance, $name)];
        }

        return $out;
    }

    /** what the form asks to change on $instance, as API values; a cleared box or list is a change too */
    public static function changes(array $instance, array $input): array
    {
        $out = [];
        foreach (self::fields($instance) as $name => $f) {
            $in = $input[$name] ?? null;
            if ($f['type'] === 'bool') {
                $new = empty($in) ? '0' : '1';
                $same = $new === ($f['value'] === '1' ? '1' : '0');
            } elseif (in_array($f['type'], ['multi', 'list'], true)) {
                $parts = is_array($in) ? array_filter($in, 'is_scalar') : ($f['type'] === 'list' ? preg_split('/[\s,]+/', (string) $in) : [(string) $in]);
                $parts = array_values(array_unique(array_filter(array_map(fn ($x) => trim((string) $x), $parts), fn ($x) => $x !== '')));
                $new = implode(',', $parts);
                $old = $f['value'];
                sort($parts);
                sort($old);
                $same = $parts === $old;
            } else {
                $new = is_scalar($in) ? trim((string) $in) : '';
                $same = $new === $f['value'];
            }
            if (! $same) {
                $out[$name] = $new;
            }
        }

        return $out;
    }
}
