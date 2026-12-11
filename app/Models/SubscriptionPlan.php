<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'price_pkr',
        'duration_days',
        'max_universities',
        'includes_dream_reminders',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_pkr' => 'integer',
            'duration_days' => 'integer',
            'max_universities' => 'integer',
            'includes_dream_reminders' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class, 'plan_id');
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'plan_id');
    }
}
