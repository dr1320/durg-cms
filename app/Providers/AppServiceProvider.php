<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Auth\Events\Login;
use App\Listeners\RecordLastLogin;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\PlanRecorder::class);     // one per request or job
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // rc7: a firewall that does not answer must not show the request URL (API paths name the software behind
        // a service: /api/unbound/..., /api/monit/...) or the cURL text in the interface. The details go to the log.
        \Illuminate\Support\Facades\Http::globalMiddleware(function (callable $handler) {
            return function ($request, array $options) use ($handler) {
                return $handler($request, $options)->otherwise(function ($reason) use ($request) {
                    if ($reason instanceof \GuzzleHttp\Exception\ConnectException) {
                        \Illuminate\Support\Facades\Log::warning('Firewall connection failed', [
                            'host' => $request->getUri()->getHost(), 'path' => $request->getUri()->getPath(),
                            'error' => $reason->getMessage(),
                        ]);
                        throw new \GuzzleHttp\Exception\ConnectException(
                            'The firewall did not answer (connection failed or timed out).', $request, null,
                            $reason->getHandlerContext()
                        );
                    }
                    throw $reason;
                });
            };
        });

        // Authentication emails must use the configured origin, never a caller's Host header.
        \Illuminate\Support\Facades\URL::forceRootUrl(config('app.url'));
        \Illuminate\Support\Facades\URL::forceScheme(parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https');

        // Prevent DB access during installation/pre-setup
        if (!env('APP_INSTALLED', false)) {
            \Illuminate\Support\Facades\View::share('settings', []);
            \Illuminate\Support\Facades\View::share('currentVersion', '0.0.0');
            \Illuminate\Support\Facades\View::share('updateAvailable', false);
        } else {
            try {
                // Share system settings globally
                $settings = \App\Models\SystemSetting::pluck('value', 'key')->toArray();
                \Illuminate\Support\Facades\View::share('settings', $settings);

                // Share Version Info
                $versionFile = base_path('VERSION');
                $currentVersion = file_exists($versionFile) ? trim(file_get_contents($versionFile)) : '0.0.0';
                \Illuminate\Support\Facades\View::share('currentVersion', $currentVersion);

                // Share Update Status (optimize: maybe cache this or use a lightweight check)
                // For now, simple DB check is fine as it's typically cached or fast
                $hasUpdate = \App\Models\SystemUpdate::where('status', 'pending')
                    ->where('version', '!=', $currentVersion)
                    ->exists();
                \Illuminate\Support\Facades\View::share('updateAvailable', $hasUpdate);

            } catch (\Exception $e) {
                // Failsafe during migrations or if table doesn't exist
                \Illuminate\Support\Facades\View::share('settings', []);
                \Illuminate\Support\Facades\View::share('currentVersion', '0.0.0');
                \Illuminate\Support\Facades\View::share('updateAvailable', false);
            }
        }

        \Illuminate\Support\Facades\Gate::define('admin', function ($user) {
            return $user->role === 'admin';
        });

        \Illuminate\Support\Facades\Gate::define('global-admin', function ($user) {
            return $user->isGlobalAdmin();
        });

        \Illuminate\Support\Facades\Gate::policy(\App\Models\Firewall::class, \App\Policies\FirewallPolicy::class);

        Event::listen(Login::class, RecordLastLogin::class);
    }
}
