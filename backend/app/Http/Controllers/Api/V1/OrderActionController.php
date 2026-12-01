<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OnlineChannel;
use App\Enums\PaymentMethod;
use App\Http\Api\ApiResponse;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Models\PaymentRecord;
use App\Models\User;
use App\Services\Orders\OrderService;
use App\Services\Orders\PaymentService;
use App\Services\Orders\ReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * After-sale actions from the app: collect payment, return (with refund),
 * cancel, settle a cheque. Orders are looked up through the tenant-scoped
 * model and the user's own-orders restriction; the services enforce the
 * permissions (payments.create, returns.create, orders.cancel) and all rules.
 */
class OrderActionController
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly ReturnService $returns,
        private readonly OrderService $orders,
    ) {}

    public function pay(Request $request, int $id): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('payments.create'), 403, 'You are not allowed to take payments.');
        $order = $this->order($user, $id);

        $this->payments->record($order, $request->validate($this->paymentRules(withAmount: true)), $user);

        return $this->fresh($order, 'Payment recorded');
    }

    public function returnPreview(Request $request, int $id): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('returns.create'), 403, 'You are not allowed to process returns.');
        $order = $this->order($user, $id);

        return ApiResponse::ok($this->returns->preview($order, $request->validate($this->itemRules())['items']));
    }

    public function return(Request $request, int $id): JsonResponse
    {
        $user = $this->user($request);
        $order = $this->order($user, $id);
        $data = $request->validate([
            ...$this->itemRules(),
            'reason' => ['nullable', 'string', 'max:500'],
            'refund' => ['nullable', 'array'],
            ...collect($this->paymentRules(withAmount: false))->mapWithKeys(fn ($rules, $key) => ["refund.{$key}" => $rules])->all(),
            'refund.method' => ['required_with:refund', Rule::enum(PaymentMethod::class)],
        ]);

        $this->returns->create($order, $data['items'], $user, $data['reason'] ?? null, $data['refund'] ?? null);

        return $this->fresh($order, 'Return recorded');
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $user = $this->user($request);
        $order = $this->order($user, $id);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'refund' => ['nullable', 'array'],
            ...collect($this->paymentRules(withAmount: false))->mapWithKeys(fn ($rules, $key) => ["refund.{$key}" => $rules])->all(),
            'refund.method' => ['required_with:refund', Rule::enum(PaymentMethod::class)],
        ]);

        $this->orders->cancel($order, $user, $data['reason'], $data['refund'] ?? ['method' => 'cash']);

        return $this->fresh($order, 'Order cancelled');
    }

    /** Cheque cleared (counts as paid) or bounced. */
    public function settleCheque(Request $request, int $paymentId): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('payments.create'), 403, 'You are not allowed to manage payments.');
        $cleared = $request->validate(['cleared' => ['required', 'boolean']])['cleared'];

        $payment = PaymentRecord::query()->findOrFail($paymentId); // tenant-scoped
        $order = $this->order($user, $payment->order_id);          // and own-orders scope
        $this->payments->settleCheque($payment, (bool) $cleared);

        return $this->fresh($order, $cleared ? 'Cheque cleared' : 'Cheque marked as bounced');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** Order the user may see: tenant-scoped, and only their own without orders.view_all. */
    private function order(User $user, int $id): Order
    {
        abort_unless($user->can('orders.view_all') || $user->can('orders.view_own'), 403, 'You are not allowed to view orders.');

        return Order::query()
            ->when(! $user->can('orders.view_all'), fn ($q) => $q->where('created_by', $user->id))
            ->findOrFail($id);
    }

    private function fresh(Order $order, string $message): JsonResponse
    {
        return ApiResponse::ok(new OrderResource($order->fresh()->load(['items', 'payments', 'returns.items', 'creator'])), $message);
    }

    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.restock' => ['sometimes', 'boolean'],
        ];
    }

    private function paymentRules(bool $withAmount): array
    {
        return array_filter([
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount' => $withAmount ? ['required', 'numeric', 'gt:0'] : ['nullable', 'numeric', 'gt:0'],
            'channel' => ['nullable', Rule::enum(OnlineChannel::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'cheque_bank' => ['nullable', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
