<?php

namespace App\Services\Access;

use App\Models\Subscription;
use Carbon\CarbonInterface;

/**
 * Result of checking whether a business may operate right now.
 * Codes are stable and shared by the portal and the API.
 */
final class AccessDecision
{
    public const OK = 'OK';

    public const GRACE = 'SUBSCRIPTION_GRACE';

    public const TENANT_SUSPENDED = 'TENANT_SUSPENDED';

    public const PENDING_PAYMENT = 'SUBSCRIPTION_PENDING_PAYMENT';

    public const SUBSCRIPTION_SUSPENDED = 'SUBSCRIPTION_SUSPENDED';

    public const EXPIRED = 'SUBSCRIPTION_EXPIRED';

    public function __construct(
        public readonly bool $allowed,
        public readonly string $code,
        public readonly string $message,
        public readonly ?Subscription $subscription = null,
        public readonly ?CarbonInterface $graceEndsAt = null,
    ) {}

    public function label(): string
    {
        return match ($this->code) {
            self::OK => 'Active',
            self::GRACE => 'Grace period',
            self::TENANT_SUSPENDED => 'Business suspended',
            self::PENDING_PAYMENT => 'Pending payment',
            self::SUBSCRIPTION_SUSPENDED => 'Subscription suspended',
            self::EXPIRED => 'Expired',
            default => $this->code,
        };
    }

    public function color(): string
    {
        return match ($this->code) {
            self::OK => 'success',
            self::GRACE, self::PENDING_PAYMENT => 'warning',
            default => 'danger',
        };
    }

    public function inGrace(): bool
    {
        return $this->code === self::GRACE;
    }

    public function graceDaysLeft(): ?int
    {
        return $this->graceEndsAt ? max(0, (int) ceil(now()->diffInDays($this->graceEndsAt, false))) : null;
    }
}
