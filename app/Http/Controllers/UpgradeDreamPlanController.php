<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UpgradeDreamPlanController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'plan_code' => ['required', 'string', 'in:monthly_alert,admission_season_pass'],
        ]);

        $plan = SubscriptionPlan::query()
            ->where('code', $validated['plan_code'])
            ->where('is_active', true)
            ->firstOrFail();

        if ($user->activeWebSubscriptions()->exists()) {
            throw ValidationException::withMessages([
                'plan_code' => 'You already have an active plan.',
            ]);
        }

        UserSubscription::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'subscriber_id' => null,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active,
                'starts_at' => now(),
                'ends_at' => now()->addDays($plan->duration_days),
                'provider' => 'web_stub',
                'provider_reference' => 'web-upgrade-'.$user->id.'-'.now()->timestamp,
            ],
        );

        return redirect()->route('dreams')
            ->with('status', 'Plan activated. You can now change or expand your dream universities.');
    }
}
