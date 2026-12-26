<?php

namespace App\Console\Commands;

use App\Models\Firewall;
use App\Models\User;
use App\Support\DurgLockout;
use Illuminate\Console\Command;

/**
 * durgctl security-audit: the application half of the DURG-CMS security check,
 * the counterpart of DURG-FW's "durg-verify.sh --runtime" (least privilege,
 * accounts, TLS trust, session and sign-in settings). PASS / WARN / FAIL lines and
 * a summary; exit code 1 when anything FAILs. The host half (containers, nginx,
 * TLS, egress) is in durgctl security-audit itself.
 */
class DurgSecurityAudit extends Command
{
    protected $signature = 'durg:security-audit';
    protected $description = 'Audit DURG-CMS accounts and security settings';

    private array $n = ['PASS' => 0, 'WARN' => 0, 'FAIL' => 0];

    private function r(string $st, string $msg): void
    {
        $this->n[$st]++;
        $this->line(str_pad($st, 5) . ' ' . $msg);
    }

    public function handle(): int
    {
        $this->line('== Application settings');
        config('app.debug') ? $this->r('FAIL', 'APP_DEBUG is on: error pages show code and settings') : $this->r('PASS', 'APP_DEBUG off');
        config('app.env') === 'production' ? $this->r('PASS', 'APP_ENV=production') : $this->r('WARN', 'APP_ENV is ' . config('app.env'));
        $https = str_starts_with((string) config('app.url'), 'https://');
        if ($https) {
            config('session.secure') ? $this->r('PASS', 'session cookie Secure') : $this->r('FAIL', 'HTTPS address but SESSION_SECURE_COOKIE is not true');
        } else {
            $this->r('FAIL', 'APP_URL is plain HTTP: DURG-CMS is HTTPS only (sudo ./install.sh --upgrade converts the install)');
        }
        config('session.http_only') ? $this->r('PASS', 'session cookie HttpOnly') : $this->r('FAIL', 'session cookie readable by scripts');
        in_array(config('session.same_site'), ['strict', 'lax'], true) ? $this->r('PASS', 'session cookie SameSite=' . config('session.same_site')) : $this->r('FAIL', 'session cookie SameSite not set');
        config('session.encrypt') ? $this->r('PASS', 'session data encrypted') : $this->r('WARN', 'SESSION_ENCRYPT is off');
        $life = (int) config('session.lifetime');
        $life <= 30 ? $this->r('PASS', "idle sign-out after {$life} min") : $this->r('WARN', "idle sign-out after {$life} min (DURG-FW uses 20): SESSION_LIFETIME");

        $this->line('== Sign-in protection');
        $c = cache()->get('durg:captcha:off_until', 0);
        if (!config('durg-security.captcha.enabled')) $this->r('WARN', 'sign-in CAPTCHA disabled (DURG_LOGIN_CAPTCHA=0)');
        elseif ($c > time()) $this->r('WARN', 'sign-in CAPTCHA switched off (break-glass) for ' . ceil(($c - time()) / 60) . ' min');
        else $this->r('PASS', 'sign-in CAPTCHA on');
        $l = config('durg-security.lockout');
        $this->r('PASS', "lockout: {$l['max_failures']} failures in {$l['window_minutes']} min block an address for {$l['block_minutes']} min");
        foreach (DurgLockout::blocked() as $ip => $t) {
            $this->r('WARN', "address {$ip} is locked out now (durgctl unlock {$ip})");
        }
        $p = config('durg-security.password');
        $p['min_length'] >= 12 && $p['complexity'] ? $this->r('PASS', "password policy: {$p['min_length']}+ characters, 3 of 4 classes, no name")
            : $this->r('WARN', 'password policy weaker than DURG-FW (12 characters, 3 of 4 classes)');
        $p['force_change'] ? $this->r('PASS', 'non-compliant passwords must be changed at sign-in') : $this->r('WARN', 'DURG_PW_FORCE_CHANGE is off');
        config('durg-security.audit.enabled') ? $this->r('PASS', 'audit trail on (storage/logs/audit-*.log)') : $this->r('FAIL', 'audit trail off (DURG_AUDIT=0)');

        $this->line('== Accounts (least privilege)');
        $users = User::all();
        $admins = $users->filter(fn ($u) => $u->role === 'admin');
        $global = $admins->filter(fn ($u) => is_null($u->company_id));
        $this->r($global->count() <= 3 ? 'PASS' : 'WARN', $global->count() . ' global administrator(s): ' . $global->pluck('email')->implode(', '));
        $no2fa = $admins->filter(fn ($u) => empty($u->two_factor_confirmed_at));
        $no2fa->isEmpty() ? $this->r('PASS', 'every administrator uses two-factor sign-in')
            : $this->r(config('durg-security.require_2fa') === 'off' ? 'WARN' : 'FAIL', 'administrators without two-factor sign-in: ' . $no2fa->pluck('email')->implode(', ')
                . ' (then set DURG_REQUIRE_2FA=admins)');
        $stale = $users->filter(fn ($u) => $u->last_login_at && $u->last_login_at->lt(now()->subDays(90)));
        $stale->isEmpty() ? $this->r('PASS', 'no account unused for more than 90 days')
            : $this->r('WARN', 'not signed in for 90+ days (disable or delete): ' . $stale->pluck('email')->implode(', '));
        $never = $users->filter(fn ($u) => !$u->last_login_at && $u->created_at && $u->created_at->lt(now()->subDays(30)));
        if ($never->isNotEmpty()) $this->r('WARN', 'never signed in, created 30+ days ago: ' . $never->pluck('email')->implode(', '));

        $this->line('== Firewall connections');
        $fws = Firewall::all();
        $ca = (string) config('services.firewall.ca_bundle');
        foreach ($fws as $f) {
            $scheme = strtolower((string) parse_url((string) $f->url, PHP_URL_SCHEME));
            if ($scheme !== 'https') $this->r('FAIL', "{$f->name}: not HTTPS ({$f->url})");
            elseif (!empty($f->tls_public_key_pin)) $this->r('PASS', "{$f->name}: certificate key pinned");
            elseif ($ca !== '') $this->r('PASS', "{$f->name}: certificate checked against the fleet CA");
            else $this->r('PASS', "{$f->name}: certificate checked against the system CAs");
        }
        if ($fws->isEmpty()) $this->r('PASS', 'no firewalls yet');

        $this->line(sprintf('Summary: %d passed, %d failed, %d warnings', $this->n['PASS'], $this->n['FAIL'], $this->n['WARN']));
        return $this->n['FAIL'] ? 1 : 0;
    }
}
