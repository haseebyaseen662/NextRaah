<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    protected $fillable = [
        'subscriber_id',
        'plan_id',
        'subscription_id',
        'amount_pkr',
        'currency',
        'status',
        'idempotency_key',
        'gateway_txn_id',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount_pkr' => 'integer',
            'status' => PaymentStatus::class,
            'raw_payload' => 'array',
        ];
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(UserSubscription::class, 'subscription_id');
    }
}
