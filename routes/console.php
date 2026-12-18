<?php

use App\Services\CacheService;
use App\Services\Instance\ScheduleGate;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Commands — OeParts
|--------------------------------------------------------------------------
|
| All scheduled commands for OeParts. These run via the Laravel scheduler
| which should be triggered by a system cron job every minute:
|
|   * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
|
*/

// Sitemap generation — daily at 2 AM.
// withoutOverlapping(): guards this SCHEDULED entry against itself (cheap
// insurance in case a previous run somehow ran long); it can't by itself
// guard against the SEO Control Center's "Regenerate Sitemap" admin
// button racing this at the same moment, since that's an entirely
// separate trigger path (a queued RegenerateSitemap job) — that cross-
// trigger race is what SitemapService::generateAll()'s own Cache::lock()
// actually closes, both writing the exact same fixed set of files.
// The long ones below run as their own background process: on a host with no cron the web fallback
// (TriggerDueScheduledTasks) runs schedule:run inside a visitor's request, and a sitemap build, an audit or
// a link check that holds that worker for minutes makes the admin panel hang on the next page.
Schedule::command('sitemap:generate')->dailyAt('02:00')->withoutOverlapping()->runInBackground();

// A post or page scheduled for later goes public without anyone saving it — add it to the small sitemap files
// within minutes (cheap: one indexed existence check per content type, a rebuild only when something went public).
// The catalogue-wide figures of the SEO Health and Manufacturers pages are counted in the background, so opening those
// pages never waits for the counting (it takes a couple of minutes on a million-product catalogue).
Schedule::command('oeparts:cache:warm-admin')->hourlyAt(25)->withoutOverlapping(90)->runInBackground();

// ...and again within a minute of someone clearing the application cache (the clear leaves a one-off request behind).
Schedule::command('oeparts:cache:warm-admin')
    ->everyMinute()
    ->when(fn (): bool => (bool) Cache::pull(CacheService::ADMIN_WARM_FLAG))
    ->withoutOverlapping(90)
    ->runInBackground();

Schedule::command('sitemap:publish-scheduled')->everyFiveMinutes()->withoutOverlapping();

// Clean expired OTPs — hourly
Schedule::command('otp:clean')->hourly();

// Chase overdue custom invoices — daily at 9 AM (no-op unless switched on in Settings → Invoice)
Schedule::command('oeparts:invoices:remind')->dailyAt('09:00')->withoutOverlapping();

// Clean expired carts — daily at 3 AM
Schedule::command('cart:clean')->dailyAt('03:00');

// Clean old logs for GDPR compliance — daily at 4 AM (90-day retention).
// Steps aside once the Cleanup Engine's automatic cleanup is switched on (System → Cleanup):
// the engine covers the same six tables (plus many more) with per-table retention, verified
// results and a run history, and running both would just delete the same rows twice.
Schedule::command('logs:clean')->dailyAt('04:00')
    ->skip(fn () => filter_var(settings('cleanup.auto_enabled', config('cleanup.auto_enabled', false)), FILTER_VALIDATE_BOOLEAN));

// Process abandoned carts — hourly at minute 5
// withoutOverlapping(): a slow run (large cart backlog) still in progress
// when the next hourly tick fires used to let two runs process the same
// stale carts concurrently — the dedup check above closes the "was it
// already handled" race, but there's no reason to let two runs overlap at
// all when one is still working.
Schedule::command('abandoned-cart:process')->hourlyAt(5)->withoutOverlapping();

// Dispatch newsletter campaigns whose scheduled send time has arrived —
// this is what makes the admin's "Scheduled Send Date" actually fire.
// withoutOverlapping(): the command's own atomic per-campaign claim already
// prevents a double-dispatch of the same campaign, but this still avoids a
// second run doing pointless duplicate work while the first is still going.
Schedule::command('oeparts:newsletter:send-due')->everyFiveMinutes()->withoutOverlapping();

// Auto-complete shipped orders after the operator-configured window —
// this is what makes OrdersSettings' "Auto-Complete Fulfillment" real.
// withoutOverlapping(): the command's own query re-selects every order
// still in Shipped status with no per-order claim — two concurrent runs
// racing the same SELECT before either had updated a row could both
// transition (and both notify the customer about) the same order.
Schedule::command('oeparts:orders:auto-complete')->dailyAt('02:30')->withoutOverlapping();

// Cancel bank-transfer orders that were never paid within the limit set in
// Settings → Orders Policy (default 48 h), so they stop holding stock and
// cluttering the queue. Hourly: the limit is in hours. withoutOverlapping() so
// a slow sweep cannot race the next one into a double-cancel.
Schedule::command('oeparts:orders:expire-unpaid')->hourly()->withoutOverlapping();

// One payment reminder per unpaid order, a few hours (Settings → Orders Policy) before the sweep above would
// cancel it: a "Pay now" button for card/Paysera orders, the bank details for bank-transfer ones. Hourly, like
// the sweep; each order is claimed before it is emailed, so a run can never remind twice.
Schedule::command('oeparts:orders:remind-unpaid')->hourlyAt(30)->withoutOverlapping();

// Backup Engine (Module 21) — daily full encrypted backup + GFS prune.
// Supersedes the old db:backup / mysqldump command (kept for now, no longer scheduled).
Schedule::command('oeparts:backup --trigger=scheduled')
    ->dailyAt(settings('backup.schedule_time', config('backup.schedule.time', '01:00')))
    ->when(fn () => filter_var(settings('backup.schedule_enabled', config('backup.schedule.enabled', true)), FILTER_VALIDATE_BOOLEAN)
        && (bool) config('backup.enabled', true));

// Reclaim backup runs abandoned mid-progress (e.g. an admin navigates away
// while "Run backup now" is still polling) and release the stale shared
// lock they hold — otherwise it blocks every future backup AND update
// indefinitely with nothing to auto-recover it. Matches
// config('backup.stale_after_seconds')'s default 1-hour threshold.
Schedule::command('oeparts:backup:cleanup-stale')->hourly();

// Same reclaim, for UpdateHistory rows abandoned mid-apply (e.g. a tab closed
// while the poll-driven apply FSM was still in progress) — see
// config('updates.stale_after_seconds').
Schedule::command('oeparts:update:cleanup-stale')->hourly();

// Cleanup Engine (System → Cleanup). The 15-minute tick is cheap when idle: it continues a
// run nobody is driving (closed browser tab) and, only when automatic cleanup is switched on,
// the window is open and the system is idle, starts the targets that are due. First auto run of
// a target is always a dry run. withoutOverlapping: a tick can take up to its time budget.
Schedule::command('oeparts:cleanup:auto')->everyFifteenMinutes()->withoutOverlapping(30);

// Re-drive / close cleanup runs whose driver disappeared (sibling of the two reclaims above).
Schedule::command('oeparts:cleanup:cleanup-stale')->hourly();

// Refresh the cached sizes on the Cleanup page and record a disk sample (growth trend). Time-budgeted per
// target/folder, so it cannot run away on a catalog with millions of files; withoutOverlapping because of that.
Schedule::command('oeparts:cleanup:measure')->dailyAt('05:15')->withoutOverlapping(60);

// Check for available updates — daily at 6 AM (warms the update-check cache)
Schedule::command('oeparts:update:check')->dailyAt('06:00');

// Unattended SECURITY-update auto-apply — opt-in only (OE_UPDATE_AUTO_SECURITY),
// off by default. Runs after the check above so its own admin-notification
// email lands separately, not racing the "update available" one.
Schedule::command('oeparts:update:auto-apply')
    ->dailyAt('06:15')
    ->when(fn () => (bool) settings('updates.auto_apply_security', config('updates.auto_apply_security', false)));

// Scheduler heartbeat — every minute (for health monitoring)
Schedule::command('scheduler:heartbeat')->everyMinute();

// Health check history — every 5 minutes, independent of admin viewing. The
// Health Check page's widget also triggers HealthCheckService::snapshot() on
// a shorter throttle while being watched; both share its internal lock, so
// this is a floor, not a duplicate.
Schedule::command('health:snapshot')->everyFiveMinutes();

// Cache metrics history — same floor-not-duplicate reasoning as health:snapshot
// above; the Cache Dashboard's own polling also triggers CacheMetricsService::
// snapshot() on a shorter throttle while being watched.
Schedule::command('cache:snapshot')->everyFiveMinutes();

// Core Web Vitals history — weekly, not every-five-minutes like the two
// above: CrUX's own 28-day rolling window barely moves day to day, so a
// tighter cadence would just record near-duplicate rows.
Schedule::command('cwv:snapshot')->weekly();

// SEO audit — daily. Alerts the admins (bell + email) only when a CRITICAL problem
// appears, plus a reminder if one stays open for a week. Skips the catalog-wide counts.
Schedule::command('seo:audit')->dailyAt('06:30')->withoutOverlapping()->runInBackground();

// Links to other websites in pages and posts — once a week, politely (the result shows in the SEO audit).
Schedule::command('seo:check-external-links')->weeklyOn(0, '03:30')->withoutOverlapping()->runInBackground();

// Search Console daily totals — once a day. Re-fetches the last 7 days each
// time (Google revises recent days as data settles), one row per date, so it is
// safe to run twice. No-ops when Search Console is not configured.
Schedule::command('gsc:snapshot')->dailyAt('05:45')->withoutOverlapping()->runInBackground();

// Unresolved-404 count history — weekly, matching the CWV cadence above;
// a dead-link count doesn't need every-five-minutes resolution to show a
// meaningful trend.
Schedule::command('notfound:snapshot')->weekly();

// Purge customer refund evidence photos long after the refund was resolved —
// GDPR data minimization (default 180 days after processed_at).
Schedule::command('oeparts:refunds:clean-images')->dailyAt('04:15');

// Purge the (disposable, regenerate-on-demand) invoice PDF cache — default 30 days.
Schedule::command('oeparts:invoices:clean-cache')->dailyAt('04:20');

// Resync the products FULLTEXT (ngram) search index — InnoDB buffers
// FULLTEXT updates internally, so the on-disk index can silently drift
// out of sync with real product data (existing products become
// unfindable by OEM number, on both the admin panel and the storefront)
// until something forces a flush. withoutOverlapping(): OPTIMIZE TABLE
// rebuilds the whole table, which can run long on a large catalog.
Schedule::command('oeparts:products:optimize-search-index')->dailyAt('03:45')->withoutOverlapping();

// Admin push: deliver quiet-hours digests + prune push bookkeeping — every minute.
Schedule::command('oeparts:admin-push:flush')->everyMinute()->withoutOverlapping();

// Site migration. Both keep the installation healthy and so run even while an export holds the site still (class
// `always`, config/instance.php): the watchdog lifts an expired freeze and gives an undriven export a step; the
// janitor closes dead exports and removes expired packages, old keys and old counters.
Schedule::command('oeparts:migrate:watchdog')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('oeparts:migrate:janitor')->hourly()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| The gate in front of every scheduled command
|--------------------------------------------------------------------------
|
| Must stay LAST: it wraps every event declared above. While something holds the installation still (an
| export freeze, later an import or a staging copy) only the commands classified `always` in
| config/instance.php run. With nothing holding it, the gate lets everything through and the schedule
| behaves exactly as if these lines were not here.
*/
app(ScheduleGate::class)->apply(Schedule::getFacadeRoot());
