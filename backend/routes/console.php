<?php

use Illuminate\Support\Facades\Schedule;

// Subscription expiry / grace / scheduled renewals. Access checks also use
// dates directly, so a late run never extends access.
Schedule::command('subscriptions:process')->hourly()->withoutOverlapping();
