<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Models\Subscriber;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use App\Payments\PaymentGatewayInterface;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubscriptionController extends Controller
{
    public function status(Request $request, SubscriptionEntitlementService $entitlements): JsonResponse
    {
        if (! $request->filled('device_token')) {
            return response()->json(['message' => 'device_token is required.'], 422);
        }

        $subscriber = Subscriber::query()->where('device_token', $request->string('device_token'))->first();
        if ($subscriber === null) {
            return response()->json(['message' => 'Subscriber not found.'], 404);
        }

        if (! config('subscriptions.enabled')) {
            return response()->json([
                'paywall_enabled' => false,
                'has_access' => true,
                'can_use_dream_reminders' => true,
            ]);
        }

        return response()->json([
            'paywall_enabled' => true,
            'has_access' => $entitlements->hasActiveSubscription($subscriber),
            'can_use_dream_reminders' => $entitlements->canUseDreamReminders($subscriber),
            'plans' => SubscriptionPlan::query()
                ->where('is_active', true)
                ->orderBy('price_pkr')
                ->get(['code', 'name', 'price_pkr', 'duration_days', 'max_universities', 'includes_dream_reminders']),
        ]);
    }

    public function checkout(Request $request, PaymentGatewayInterface $gateway): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string'],
            'plan_code' => ['required', 'string'],
        ]);

        $subscriber = Subscriber::query()->where('device_token', $validated['device_token'])->first();
        if ($subscriber === null) {
            return response()->json(['message' => 'Subscriber not found.'], 422);
        }

        $plan = SubscriptionPlan::query()
            ->where('code', $validated['plan_code'])
            ->where('is_active', true)
            ->first();
        if ($plan === null) {
            return response()->json(['message' => 'Plan is not available.'], 422);
        }

        $idempotencyKey = $request->header('Idempotency-Key') ?: (string) Str::uuid();

        $result = DB::transaction(function () use ($subscriber, $plan, $idempotencyKey, $gateway) {
            $existing = PaymentTransaction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->plan_id !== $plan->id || $existing->subscriber_id !== $subscriber->id) {
                    abort(409, 'Idempotency key already used.');
                }

                return [$existing, $gateway->createCheckout($existing, $plan)];
            }

            $subscription = UserSubscription::query()->create([
                'subscriber_id' => $subscriber->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Pending,
                'provider' => (string) config('subscriptions.payment_driver'),
            ]);

            $transaction = PaymentTransaction::query()->create([
                'subscriber_id' => $subscriber->id,
                'plan_id' => $plan->id,
                'subscription_id' => $subscription->id,
                'amount_pkr' => $plan->price_pkr,
                'currency' => 'PKR',
                'status' => PaymentStatus::Initiated,
                'idempotency_key' => $idempotencyKey,
            ]);

            $checkout = $gateway->createCheckout($transaction, $plan);
            $transaction->forceFill(['gateway_txn_id' => $checkout['gateway_reference']])->save();

            return [$transaction, $checkout];
        });

        return response()->json([
            'checkout_url' => $result[1]['checkout_url'],
            'transaction_id' => $result[0]->id,
        ]);
    }
}
