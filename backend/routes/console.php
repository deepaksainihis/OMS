<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
| Production schedule — requires ONE cron entry on the server:
|   * * * * * cd /var/www/oms/backend && php artisan schedule:run >> /dev/null 2>&1
| Times are in the app timezone (UTC).
*/

// Subscription expiry / grace / scheduled renewals. Access checks also use
// dates directly, so a late run never extends access.
Schedule::command('subscriptions:process')->hourly()->withoutOverlapping();

// Backups (spatie/laravel-backup): clean old ones, create today's, check health,
// and prove once a week that the latest backup really restores.
Schedule::command('backup:clean')->dailyAt('20:00')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('20:30')->withoutOverlapping();       // ≈ 02:00 IST
Schedule::command('backup:monitor')->dailyAt('02:30');                         // emails if no fresh backup
Schedule::command('oms:backup-verify-restore')->weeklyOn(0, '21:30')->withoutOverlapping();

// Housekeeping
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune')->daily();

// Heartbeat for the System health page (shows whether cron is running).
Schedule::call(fn () => Cache::forever('oms:scheduler_heartbeat', now()->toIso8601String()))->everyMinute()->name('scheduler-heartbeat');
