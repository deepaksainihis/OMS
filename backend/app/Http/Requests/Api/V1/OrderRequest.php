<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\DiscountType;
use App\Enums\OnlineChannel;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cart / order input. Shape validation only — existence within the tenant,
 * stock, discount limits and money are validated by OrderService /
 * PricingService on the server. Any price or total sent by the client is ignored.
 */
class OrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isOrder = $this->routeIs('api.orders.store');

        return [
            'customer_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'items.*.discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'order_discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'order_discount_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'guest_name' => ['nullable', 'string', 'max:100'],
            'payments' => $isOrder ? ['nullable', 'array', 'max:10'] : ['prohibited'],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.channel' => ['nullable', Rule::enum(OnlineChannel::class)],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'payments.*.cheque_bank' => ['nullable', 'string', 'max:100'],
            'payments.*.cheque_date' => ['nullable', 'date'],
        ];
    }

    /** Only whitelisted keys reach the service (tenant_id, prices, totals are dropped). */
    public function orderInput(): array
    {
        return $this->safe()->only([
            'customer_id', 'items', 'order_discount_type', 'order_discount_value', 'notes', 'guest_name', 'payments',
        ]);
    }
}
