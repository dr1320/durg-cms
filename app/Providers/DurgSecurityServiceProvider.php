<?php

namespace App\Providers;

use App\Http\Controllers\DurgCaptchaController;
use App\Http\Middleware\DurgAccountPolicy;
use App\Http\Middleware\DurgAuditTrail;
use App\Http\Middleware\DurgLoginGuard;
use App\Http\Middleware\DurgSecurityHeaders;
use App\Rules\DurgPasswordPolicy;
use App\Support\DurgAudit;
use App\Support\DurgLockout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/**
 * DURG-CMS security layer: the DURG-CMS counterparts of the DURG-FW kit .46
 * hardening (see SECURITY-DURG.md in the DURG-CMS kit). Installed by
 * scripts/durg-security.sh; configured in config/durg-security.php from .env.
 */
class DurgSecurityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // config/durg-security.php is loaded (and cached) with the other config files
    }

    public function boot(): void
    {
        // ---- audit log channel (daily JSON lines; optionally also the container log)
        $days = (int) config('durg-security.audit.days', 365);
        $file = ['driver' => 'daily', 'path' => storage_path('logs/audit.log'), 'days' => $days, 'level' => 'info',
                 'formatter' => \Monolog\Formatter\JsonFormatter::class, 'permission' => 0640];
        $stderr = ['driver' => 'monolog', 'handler' => \Monolog\Handler\StreamHandler::class, 'level' => 'info',
                   'with' => ['stream' => 'php://stderr'], 'formatter' => \Monolog\Formatter\JsonFormatter::class];
        config([
            'logging.channels.durg_audit_file'   => $file,
            'logging.channels.durg_audit_stderr' => $stderr,
            'logging.channels.durg_audit'        => ['driver' => 'stack', 'ignore_exceptions' => true,
                'channels' => config('durg-security.audit.stderr') ? ['durg_audit_file', 'durg_audit_stderr'] : ['durg_audit_file']],
        ]);

        // ---- password policy for every form that uses Password::defaults()
        Password::defaults(fn () => Password::min((int) config('durg-security.password.min_length', 12))
            ->max(128)->rules([new DurgPasswordPolicy()]));

        // ---- middleware
        if (!$this->app->runningInConsole()) {
            $kernel = $this->app->make(Kernel::class);
            $kernel->pushMiddleware(DurgSecurityHeaders::class);
        }
        $router = $this->app->make(Router::class);
        foreach ([DurgLoginGuard::class, DurgAccountPolicy::class, DurgAuditTrail::class] as $mw) {
            $router->pushMiddlewareToGroup('web', $mw);
        }

        // ---- CAPTCHA image
        Route::middleware(['web', 'throttle:30,1'])->get('/durg/captcha', DurgCaptchaController::class)->name('durg.captcha');

        // ---- sign-in events: lockout counting, forced password change, audit
        Event::listen(Failed::class, function (Failed $e) {
            DurgLockout::fail((string) request()->ip(), 'password');
            DurgAudit::log('login_failed', ['email' => mb_substr((string) ($e->credentials['email'] ?? ''), 0, 120)]);
        });
        Event::listen(Login::class, function (Login $e) {
            DurgLockout::clear((string) request()->ip());
            $s = request()->hasSession() ? request()->session() : null;
            if ($s && config('durg-security.password.force_change', true) && $s->get('durg.pw_compliant') === false) {
                $s->put('durg.pw_change_required', true);
                $s->put('durg.pw_hash', hash('sha256', (string) $e->user->getAuthPassword()));
            }
            $s?->forget('durg.pw_compliant');
            DurgAudit::log('login', ['user' => $e->user->email, 'uid' => $e->user->getKey(), 'role' => $e->user->role ?? null,
                'password_policy' => $s?->get('durg.pw_change_required') ? 'change-required' : 'ok']);
        });
        Event::listen(Logout::class, fn (Logout $e) => DurgAudit::log('logout', ['user' => $e->user?->email]));
        Event::listen(Lockout::class, fn () => DurgAudit::log('throttled', ['path' => request()->path()]));
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => DurgAudit::log('password_reset', ['user' => $e->user->email]));
        foreach ([
            'Laravel\Fortify\Events\TwoFactorAuthenticationFailed'    => 'two_factor_failed',
            'Laravel\Fortify\Events\TwoFactorAuthenticationEnabled'   => 'two_factor_enabled',
            'Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed' => 'two_factor_confirmed',
            'Laravel\Fortify\Events\TwoFactorAuthenticationDisabled'  => 'two_factor_disabled',
            'Laravel\Fortify\Events\RecoveryCodeReplaced'             => 'two_factor_recovery_code_used',
        ] as $class => $name) {
            if (class_exists($class)) {
                Event::listen($class, function () use ($name) {
                    if ($name === 'two_factor_failed') {
                        DurgLockout::fail((string) request()->ip(), 'second-factor');
                    }
                    DurgAudit::log($name);
                });
            }
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Console\Commands\DurgUnlock::class,
                \App\Console\Commands\DurgCaptchaSwitch::class,
                \App\Console\Commands\DurgSecurityAudit::class,
            ]);
        }
    }
}
