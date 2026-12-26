<?php

// DURG-CMS security settings: the DURG-CMS counterparts of the DURG-FW kit .46
// hardening switches (durg-fw.conf). Every value comes from .env so it can be
// changed without rebuilding the image ("durgctl restart" after editing .env).
// See SECURITY-DURG.md for the DURG-FW setting each one mirrors.

$int = fn (string $k, int $d, int $min, int $max) => max($min, min($max, (int) env($k, $d)));
$bool = fn (string $k, bool $d) => filter_var(env($k, $d), FILTER_VALIDATE_BOOLEAN);

return [

    // 3.1 (CC FTA_TAB.1): advisory warning shown before sign-in; empty DURG_LOGIN_BANNER switches it off.
    'banner' => (string) env('DURG_LOGIN_BANNER', 'Authorized use only. All activity is monitored and logged. Unauthorized access is prohibited and will be prosecuted.'),

    // GUI_LOGIN_CAPTCHA=1: local image CAPTCHA on the sign-in page, checked before the password.
    'captcha' => [
        'enabled'     => $bool('DURG_LOGIN_CAPTCHA', true),
        'length'      => 6,
        'ttl_seconds' => 300,            // valid 5 minutes, single use
    ],

    // MGMT_BLOCK_MINUTES / DURG-FW sshlockout: failed sign-ins per source address.
    'lockout' => [
        'max_failures'  => $int('DURG_LOGIN_MAX_FAILURES', 5, 3, 50),
        'window_minutes' => $int('DURG_LOGIN_WINDOW_MINUTES', 10, 1, 1440),
        'block_minutes' => $int('DURG_LOGIN_BLOCK_MINUTES', 10, 1, 1440),
    ],

    // GUI_PW_MIN_LENGTH=12, GUI_PW_COMPLEXITY=1, GUI_FORCE_PW_CHANGE=1
    'password' => [
        'min_length'     => $int('DURG_PW_MIN_LENGTH', 12, 8, 128),
        'complexity'     => $bool('DURG_PW_COMPLEXITY', true),   // 3 of 4 classes, name/e-mail not in it
        'force_change'   => $bool('DURG_PW_FORCE_CHANGE', true), // non-compliant password -> change it first
    ],

    // GUI_MFA_TOTP: offered, not forced by default (forcing it before enrolment locks users out).
    // off | admins | all
    'require_2fa' => in_array(env('DURG_REQUIRE_2FA', 'off'), ['off', 'admins', 'all'], true)
        ? env('DURG_REQUIRE_2FA', 'off') : 'off',

    // GUI_SESSION_TIMEOUT=20 is applied through SESSION_LIFETIME (config/session.php default).

    // GUI_SECURITY_HEADERS=1, GUI_CSP, GUI_HSTS=0
    'headers' => [
        'hsts' => $bool('DURG_HSTS', false),   // only with a CA-issued certificate
    ],

    // GUI_HARDEN_PICTURE / GUI_UPLOAD_GUARDS / GUI_LOGO_MAX_KB / GUI_LOGO_MAX_PIXELS
    'uploads' => [
        'logo_max_kb'     => $int('DURG_LOGO_MAX_KB', 512, 16, 4096),
        'logo_max_pixels' => $int('DURG_LOGO_MAX_PIXELS', 1000, 16, 4096),
        'restore_max_mb'  => $int('DURG_RESTORE_MAX_MB', 16, 1, 200),
    ],

    // 2.8.0: the optional upstream features (e-mailed sign-in links, /ws/device agent endpoints, in-app
    // updater from GitHub) are removed from the code, not only switched off.

    // DURG_DEFAULT_PASSWORD + GUI_FORCE_PW_CHANGE: a fresh installation cannot be claimed
    // by whoever reaches /setup first; the installer prints this token (durgctl setup-token).
    'setup_token' => (string) env('DURG_SETUP_TOKEN', ''),

    // AUDITD=1 / SYSLOG_TLS_HOST: audit trail of sign-ins and every change
    'audit' => [
        'enabled'   => $bool('DURG_AUDIT', true),
        'days'      => $int('DURG_AUDIT_DAYS', 365, 7, 3650),
        'stderr'    => $bool('DURG_AUDIT_STDERR', false),   // also to the container log (durgctl syslog)
    ],

    // 3.2: time-limited IP blocks from an alert. DURG-CMS never blocks its own address (APP_URL host),
    // the unit's management address, or anything in DURG_NEVER_BLOCK (addresses or CIDR, space or comma separated).
    'ip_block' => [
        'enabled'      => $bool('DURG_IP_BLOCK', true),
        'never'        => preg_split('/[\s,]+/', trim((string) env('DURG_NEVER_BLOCK', '')), -1, PREG_SPLIT_NO_EMPTY),
        'max_hours'    => $int('DURG_IP_BLOCK_MAX_HOURS', 720, 1, 720),
        'max_per_unit' => $int('DURG_IP_BLOCK_MAX_PER_UNIT', 200, 1, 2000),
    ],
];
