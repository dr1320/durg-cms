<?php

namespace App\Console\Commands;

use App\Support\DurgAudit;
use Illuminate\Console\Command;

/**
 * Break-glass for the sign-in CAPTCHA, as DURG-FW's "durg-captcha off --for 2h --reason ...":
 *   durgctl captcha off --for 2h --reason "..."   (always time-limited, at most 12 h)
 *   durgctl captcha on | status
 */
class DurgCaptchaSwitch extends Command
{
    protected $signature = 'durg:captcha {action=status : on | off | status} {--for= : how long, e.g. 30m or 2h (max 12h)} {--reason=}';
    protected $description = 'Switch the sign-in CAPTCHA off for a limited time (break-glass), or back on';

    public function handle(): int
    {
        $until = (int) cache()->get('durg:captcha:off_until', 0);
        switch ($this->argument('action')) {
            case 'status':
                if (!config('durg-security.captcha.enabled')) {
                    $this->line('CAPTCHA: disabled in .env (DURG_LOGIN_CAPTCHA=0)');
                } elseif ($until > time()) {
                    $this->line('CAPTCHA: OFF (break-glass) for ' . (int) ceil(($until - time()) / 60) . ' more minute(s)');
                } else {
                    $this->line('CAPTCHA: on');
                }
                return 0;
            case 'on':
                cache()->forget('durg:captcha:off_until');
                DurgAudit::log('captcha_on', ['by' => 'console']);
                $this->info('CAPTCHA is on.');
                return 0;
            case 'off':
                $for = (string) $this->option('for');
                $reason = trim((string) $this->option('reason'));
                if (!preg_match('/\A(\d{1,3})(m|h)\z/', $for, $m) || $reason === '') {
                    $this->error('Usage: durgctl captcha off --for 2h --reason "why" (always time-limited)');
                    return 1;
                }
                $sec = (int) $m[1] * ($m[2] === 'h' ? 3600 : 60);
                if ($sec < 60 || $sec > 12 * 3600) {
                    $this->error('--for must be between 1m and 12h');
                    return 1;
                }
                cache()->put('durg:captcha:off_until', time() + $sec, $sec);
                DurgAudit::log('captcha_off', ['by' => 'console', 'seconds' => $sec, 'reason' => mb_substr($reason, 0, 200)]);
                $this->warn("CAPTCHA is OFF for {$for}. It switches itself back on.");
                return 0;
        }
        $this->error('on | off | status');
        return 1;
    }
}
