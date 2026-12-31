<?php

// DURG-CMS 3.3: configuration history of the units and the capability matrix.

$int = fn (string $k, int $d, int $min, int $max) => max($min, min($max, (int) env($k, $d)));

return [

    // versions kept per unit, besides the approved baseline
    'keep' => $int('DURG_CONFIG_KEEP', 30, 5, 1000),

    // hours after which the version evidence of a unit is stale
    'stale_hours' => $int('DURG_PLATFORM_STALE_HOURS', 24, 1, 720),

    // seconds a unit (build 144+) waits for the confirmation of a pushed change before it takes the change back
    'safe_seconds' => $int('DURG_SAFE_APPLY_SECONDS', 300, 120, 900),

    // days after which the vulnerability pack is shown as old
    'intel_stale_days' => $int('DURG_INTEL_STALE_DAYS', 30, 1, 365),

    // what DURG-CMS can do with a unit. tier: the enrollment tier it needs; write: it changes the unit;
    // needs: evidence from the unit; paths: the pages below firewall/{firewall}/ whose changes it covers.
    'capabilities' => [
        'status' => ['label' => 'Status and dashboards', 'tier' => 'monitor', 'write' => false],
        'summary' => ['label' => 'Security summary and alerts', 'tier' => 'monitor', 'write' => false, 'needs' => 'summary'],
        'backup' => ['label' => 'Configuration history and drift', 'tier' => 'manage', 'write' => false],
        'aliases' => ['label' => 'Aliases and categories', 'tier' => 'manage', 'write' => true, 'paths' => ['firewall/aliases*', 'firewall/categories*']],
        'nat' => ['label' => 'NAT', 'tier' => 'manage', 'write' => true, 'paths' => ['firewall/nat*']],
        'rules' => ['label' => 'Firewall rules, limiters, virtual IPs', 'tier' => 'manage', 'write' => true, 'paths' => ['firewall/*']],
        'safeapply' => ['label' => 'Safe apply: the unit takes back a change that cuts it off', 'tier' => 'manage', 'write' => false, 'needs' => 'summary', 'feature' => 'safeapply'],
        'block' => ['label' => 'IP blocks that end on the unit itself', 'tier' => 'manage', 'write' => false, 'needs' => 'summary', 'feature' => 'block'],
        'interfaces' => ['label' => 'Interfaces', 'tier' => 'manage', 'write' => true, 'paths' => ['interfaces*']],
        'routing' => ['label' => 'Gateways and routes', 'tier' => 'manage', 'write' => true, 'paths' => ['system/routing*']],
        'vpn' => ['label' => 'VPN', 'tier' => 'manage', 'write' => true, 'paths' => ['vpn/*']],
        'services' => ['label' => 'Services', 'tier' => 'manage', 'write' => true, 'paths' => ['services/*']],
        'system' => ['label' => 'System, users and certificates', 'tier' => 'manage', 'write' => true, 'paths' => ['system/*', 'diagnostics/backup*', 'status/carp*']],
    ],

    // changes that are never refused for an untested or stale release: they are needed to get out of that state
    'always_allowed' => ['backup/*', 'configuration/*', 'capabilities*', 'system/update*', 'status/*', 'diagnostics/*'],
];
