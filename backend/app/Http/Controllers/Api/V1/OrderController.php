<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Api\ApiResponse;
use App\Http\Requests\Api\V1\OrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController
{
    public function __construct(private readonly OrderService $orders) {}

    /** Server-side pricing of the cart (nothing is saved). */
    public function quote(OrderRequest $request): JsonResponse
    {
        $quote = $this->orders->quote($request->orderInput(), $request->user());

        return ApiResponse::ok($quote->toArray());
    }

    /** Places the order. Send an Idempotency-Key header so retries never create duplicates. */
    public function store(OrderRequest $request): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if ($key !== null && ! preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $key)) {
            return ApiResponse::error('Invalid Idempotency-Key header.', 'VALIDATION_FAILED', 422);
        }

        $order = $this->orders->place($request->orderInput(), $request->user(), $key);

        return ApiResponse::ok(new OrderResource($order->load(['items', 'payments', 'creator'])), 'Order placed', 201);
    }

    /** Orders the user may see: all (orders.view_all) or only their own. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'status' => ['nullable', 'string', 'max:30'],
            'search' => ['nullable', 'string', 'max:50'],
        ]);

        $orders = $this->visible($request->user())
            ->with('creator')
            ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('order_status', OrderStatus::tryFrom($s)?->value ?? '-'))
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where('order_number', 'like', "%{$s}%"))
            ->latest('id')
            ->paginate(20);

        return ApiResponse::ok(OrderResource::collection($orders));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $order = $this->visible($request->user())->with(['items', 'payments', 'returns', 'creator'])->findOrFail($id);

        return ApiResponse::ok(new OrderResource($order));
    }

    private function visible(User $user): Builder
    {
        abort_unless($user->can('orders.view_all') || $user->can('orders.view_own'), 403, 'You are not allowed to view orders.');

        return Order::query()->when(! $user->can('orders.view_all'), fn ($q) => $q->where('created_by', $user->id));
    }
}
