<?php

namespace App\Models;

use App\Enums\SubscriberPlatform;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscriber extends Model
{
    protected $fillable = [
        'device_token',
        'platform',
        'university_ids',
        'cities',
        'tiers',
        'dream_university_ids',
        'reminder_lead_days',
    ];

    protected $attributes = [
        'reminder_lead_days' => '[7,2,1]',
    ];

    protected function casts(): array
    {
        return [
            'platform' => SubscriberPlatform::class,
            'university_ids' => 'array',
            'cities' => 'array',
            'tiers' => 'array',
            'dream_university_ids' => 'array',
            'reminder_lead_days' => 'array',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function sentReminders(): HasMany
    {
        return $this->hasMany(SentReminder::class);
    }

    public function activeSubscriptions(): HasMany
    {
        return $this->subscriptions()
            ->where('status', SubscriptionStatus::Active)
            ->where(function ($query) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            });
    }
}
