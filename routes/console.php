<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\Firewall;
use App\Jobs\CheckFirewallStatusJob;
use App\Jobs\CollectSecuritySummaryJob;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backend firewall status scheduler.
//
// Dispatches CheckFirewallStatusJob for every firewall every minute,
// decoupling status production from browser activity.
//
// Protection layers:
//   withoutOverlapping(120) — prevents concurrent dispatch closures (edge case).
//   ShouldBeUnique on job  — prevents duplicate pending queue entries per firewall.
//   Cache::lock in handle()— prevents concurrent the generic API API calls per firewall.
//
// Burst: N LPUSH operations at minute boundary (~0.1ms each, negligible).
// Workers drain N api-call jobs in seconds. Safe for fleets under ~400 firewalls.
//
// Firewall::all() is correct here — the scheduler has no user context.
// Private channel authorization ensures subscribers only receive updates
// for firewalls they are permitted to see.
Schedule::call(function () {
    Firewall::all()->each(fn (Firewall $fw) => CheckFirewallStatusJob::dispatch($fw));
})->everyMinute()
  ->name('firewall-status-poll')
  ->withoutOverlapping(120);

// DURG-CMS 2.9.0: security summary and alert rules of the fleet dashboard, every 5 minutes per unit
// (one API call per unit on DURG-FW 4.0.21+, cached there for 4 minutes).
Schedule::call(function () {
    Firewall::all()->each(fn (Firewall $fw) => CollectSecuritySummaryJob::dispatch($fw));
})->everyFiveMinutes()
  ->name('firewall-security-summary')
  ->withoutOverlapping(10);

// DURG-CMS 3.2.0-rc10: Security reports made on the units (archive of DURG-FW 4.0.42+), hourly per unit
Schedule::call(function () {
    Firewall::all()->each(fn (Firewall $fw) => \App\Jobs\CollectUnitReportsJob::dispatch($fw));
})->hourlyAt(17)
  ->name('firewall-unit-reports')
  ->withoutOverlapping(55);

// DURG-CMS 3.1: alert mails - critical at once and high grouped, warnings daily at 08:00
// (rc11: every minute, so a critical alert such as "Unit offline" is mailed within a minute; was every 5 minutes)
Schedule::command('durg:alert-mail')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('durg:alert-mail --digest')->dailyAt('08:00')->withoutOverlapping()->onOneServer();

// DURG-CMS 3.2: take expired IP blocks off the units (unreachable units are retried every minute)
Schedule::command('durg:ip-blocks')->everyMinute()->withoutOverlapping(5)->onOneServer();

// DURG-CMS 3.3: old unencrypted copies and files of deleted firewalls (also at every container start)
Schedule::command('durg:exposure')->dailyAt('02:40')->withoutOverlapping()->onOneServer();
Schedule::command('durg:config-history')->dailyAt('01:40')->withoutOverlapping()->onOneServer();

Schedule::command('firewalls:backup-stale-configs')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer();
