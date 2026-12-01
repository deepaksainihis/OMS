<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user, their business and the rules the app needs to build
 * the UI (currency, units, discount limits, permissions). The app uses these
 * only for display — the server enforces every rule again.
 */
class SessionResource extends JsonResource
{
    public function __construct(private readonly User $user, private readonly Tenant $tenant)
    {
        parent::__construct($user);
    }

    public function toArray(Request $request): array
    {
        return TenantContext::runAs($this->tenant, function (): array {
            $decision = app(TenantAccessService::class)->check($this->tenant);
            $currency = config("oms.currencies.{$this->tenant->currency_code}");

            return [
                'user' => [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'username' => $this->user->username,
                    'mobile' => $this->user->mobile,
                    'email' => $this->user->email,
                    'is_owner' => (bool) $this->user->is_owner,
                    'is_guest' => (bool) $this->user->is_guest,
                    'role' => $this->user->getRoleNames()->first(),
                    'permissions' => $this->user->getAllPermissions()->pluck('name')->values()->all(),
                ],
                'business' => [
                    'name' => $this->tenant->business_name,
                    'code' => $this->tenant->business_code,
                    'currency_code' => $this->tenant->currency_code,
                    'currency_symbol' => $currency['symbol'] ?? $this->tenant->currency_code,
                    'currency_decimals' => $this->tenant->currencyDecimals(),
                    'tax_mode' => $this->tenant->tax_mode->value,
                    'state' => $this->tenant->state,
                ],
                'settings' => [
                    'prices_include_tax' => TenantSetting::bool('prices_include_tax'),
                    'round_off' => TenantSetting::bool('round_off'),
                    'max_line_discount_pct' => (string) TenantSetting::get('max_line_discount_pct'),
                    'max_order_discount_pct' => (string) TenantSetting::get('max_order_discount_pct'),
                    'units' => config('oms.units'),
                ],
                'access' => [
                    'code' => $decision->code,
                    'message' => $decision->message,
                    'grace_days_left' => $decision->graceDaysLeft(),
                ],
                // Plan features of the current subscription (UI hints only; enforced server-side).
                'features' => (object) ($decision->subscription?->plan_snapshot['features'] ?? []),
            ];
        });
    }
}
