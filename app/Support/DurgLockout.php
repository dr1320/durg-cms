<?php

namespace App\Support;

/**
 * Per-source sign-in lockout, the counterpart of DURG-FW's sshlockout table:
 * DURG_LOGIN_MAX_FAILURES failed sign-ins (password, CAPTCHA or second factor, any
 * account) from one address within DURG_LOGIN_WINDOW_MINUTES block that address
 * from signing in for DURG_LOGIN_BLOCK_MINUTES (default 5 / 10 / 10, as on DURG-FW).
 * Early release on the host: durgctl unlock <address>   (or durgctl unlock --all).
 *
 * The address is the one nginx resolved (it only trusts X-Forwarded-For from the
 * DURG-CMS HTTPS proxy), so a client cannot dodge the count with a forged header.
 */
class DurgLockout
{
    private static function key(string $ip, string $what): string
    {
        return 'durg:lockout:' . $what . ':' . hash('sha256', $ip);
    }

    public static function blockedFor(string $ip): int
    {
        $until = (int) cache()->get(self::key($ip, 'until'), 0);
        return max(0, $until - time());
    }

    public static function fail(string $ip, string $reason): void
    {
        $cfg = config('durg-security.lockout');
        $window = 60 * (int) $cfg['window_minutes'];
        $k = self::key($ip, 'count');
        cache()->add($k, 0, $window);
        $n = (int) cache()->increment($k);
        if ($n >= (int) $cfg['max_failures']) {
            $block = 60 * (int) $cfg['block_minutes'];
            cache()->put(self::key($ip, 'until'), time() + $block, $block);
            cache()->forget($k);
            // remembered so "durgctl unlock --all" and the security audit can list blocks
            $list = (array) cache()->get('durg:lockout:list', []);
            $list[$ip] = time() + $block;
            cache()->put('durg:lockout:list', array_filter($list, fn ($t) => $t > time()), 86400);
            DurgAudit::log('lockout', ['ip' => $ip, 'reason' => $reason, 'failures' => $n, 'minutes' => $cfg['block_minutes']]);
        }
    }

    public static function clear(string $ip): void
    {
        cache()->forget(self::key($ip, 'count'));
    }

    public static function unlock(?string $ip): array
    {
        $list = (array) cache()->get('durg:lockout:list', []);
        $targets = $ip === null ? array_keys($list) : [$ip];
        foreach ($targets as $t) {
            cache()->forget(self::key($t, 'until'));
            cache()->forget(self::key($t, 'count'));
            unset($list[$t]);
        }
        cache()->put('durg:lockout:list', $list, 86400);
        return $targets;
    }

    public static function blocked(): array
    {
        return array_filter((array) cache()->get('durg:lockout:list', []), fn ($t) => $t > time());
    }
}
