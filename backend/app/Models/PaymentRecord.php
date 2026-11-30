<?php

namespace App\Models;

use App\Enums\OnlineChannel;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentRecordType;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Customer payment or refund against an order (cash / cheque / online). */
class PaymentRecord extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'type' => PaymentRecordType::class,
            'amount' => 'decimal:3',
            'payment_method' => PaymentMethod::class,
            'online_channel' => OnlineChannel::class,
            'payment_status' => PaymentRecordStatus::class,
            'cheque_date' => 'date',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }
}
