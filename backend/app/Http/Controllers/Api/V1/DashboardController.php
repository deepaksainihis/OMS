<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Api\ApiResponse;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\AppRelease;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController
{
    /** Today's orders and sales (own or all, by permission) + recent orders. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $timezone = TenantContext::tenant()->timezone ?? PlatformSetting::get('platform_timezone', 'UTC');
        $startOfDay = now($timezone)->startOfDay()->utc();

        $base = fn () => Order::query()
            ->when(! $user->can('orders.view_all'), fn ($q) => $q->where('created_by', $user->id));

        $today = $base()->where('created_at', '>=', $startOfDay)->whereNot('order_status', OrderStatus::Cancelled);

        return ApiResponse::ok([
            'today_orders' => (clone $today)->count(),
            'today_sales' => (string) ((clone $today)->selectRaw('COALESCE(SUM(total_amount - returned_total), 0) AS s')->value('s') ?? '0'),
            'scope' => $user->can('orders.view_all') ? 'all' : 'own',
            'recent_orders' => OrderResource::collection($base()->with('creator')->latest('id')->limit(5)->get())->resolve($request),
        ]);
    }

    /** Public: latest app version for the in-app update prompt. */
    public function appVersion(): JsonResponse
    {
        $release = AppRelease::latestActive();

        return ApiResponse::ok($release ? [
            'version_name' => $release->version_name,
            'version_code' => $release->version_code,
            'is_mandatory' => $release->is_mandatory,
            'release_notes' => $release->release_notes,
        ] : null);
    }
}
