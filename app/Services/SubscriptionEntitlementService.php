<?php

namespace App\Services;

use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionEntitlementService
{
    public function hasActiveSubscription(Subscriber $subscriber): bool
    {
        if (! config('subscriptions.gate_enforced')) {
            return true;
        }

        return $this->activeSubscriptions($subscriber)->isNotEmpty();
    }

    public function canUseDreamReminders(Subscriber $subscriber): bool
    {
        if (! config('subscriptions.gate_enforced')) {
            return true;
        }

        return $this->activeSubscriptions($subscriber)->contains(
            fn ($subscription) => (bool) $subscription->plan?->includes_dream_reminders
        );
    }

    public function dreamLimitForUser(User $user): int
    {
        $subscription = $user->activeWebSubscriptions()->with('plan')->first();

        if ($subscription === null) {
            return User::FREE_DREAM_UNIVERSITY_LIMIT;
        }

        $max = $subscription->plan?->max_universities;

        if ($max === null) {
            return User::PAID_DREAM_UNIVERSITY_FALLBACK_LIMIT;
        }

        return max(User::FREE_DREAM_UNIVERSITY_LIMIT, (int) $max);
    }

    public function canChangeDreams(User $user): bool
    {
        return $user->activeWebSubscriptions()->exists();
    }

    public function hasActiveWebSubscription(User $user): bool
    {
        return $user->activeWebSubscriptions()->exists();
    }

    private function activeSubscriptions(Subscriber $subscriber): Collection
    {
        return $subscriber->activeSubscriptions()->with('plan')->get();
    }
}
