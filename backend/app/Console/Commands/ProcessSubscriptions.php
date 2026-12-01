<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

/** Moves subscriptions to grace / expired and starts scheduled renewals. */
class ProcessSubscriptions extends Command
{
    protected $signature = 'subscriptions:process';

    protected $description = 'Apply subscription expiry, grace period and scheduled renewals';

    public function handle(SubscriptionService $subscriptions): int
    {
        $counts = $subscriptions->processExpirations();

        $this->info("Activated: {$counts['activated']} · Grace started: {$counts['grace']} · Expired: {$counts['expired']}");

        return self::SUCCESS;
    }
}
