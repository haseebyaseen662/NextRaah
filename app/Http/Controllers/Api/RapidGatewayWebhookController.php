<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RapidGatewayWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $secret = (string) config('subscriptions.rapid_gateway.webhook_secret');
        $provided = (string) $request->header('X-RG-Signature', '');
        $expected = hash_hmac('sha256', $rawBody, $secret);

        if ($provided === '' || strlen($provided) !== strlen($expected) || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || ! is_string($payload['idempotency_key'] ?? null) || $payload['idempotency_key'] === '') {
            return response()->json(['message' => 'Invalid payload'], 422);
        }

        return DB::transaction(function () use ($payload, $rawBody) {
            $transaction = PaymentTransaction::query()
                ->where('idempotency_key', $payload['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($transaction === null) {
                return response()->json(['message' => 'Transaction not found.'], 404);
            }

            $event = (string) ($payload['event'] ?? '');
            if ($transaction->status === PaymentStatus::Paid && $event === 'payment.succeeded') {
                return response()->json(['ok' => true, 'duplicate' => true]);
            }

            if ($event !== 'payment.succeeded') {
                $transaction->forceFill(['raw_payload' => json_decode($rawBody, true)])->save();

                return response()->json(['ok' => true]);
            }

            $gatewayTxnId = $payload['gateway_txn_id'] ?? null;
            $transaction->forceFill([
                'status' => PaymentStatus::Paid,
                'gateway_txn_id' => is_string($gatewayTxnId) && $gatewayTxnId !== '' ? $gatewayTxnId : $transaction->gateway_txn_id,
                'raw_payload' => json_decode($rawBody, true),
            ])->save();

            $subscription = $transaction->subscription()->lockForUpdate()->first();
            $plan = $transaction->plan;
            $base = $subscription->ends_at !== null && $subscription->ends_at->greaterThan(now())
                ? $subscription->ends_at->copy()
                : now();

            $subscription->forceFill([
                'status' => SubscriptionStatus::Active,
                'starts_at' => $subscription->starts_at ?? now(),
                'ends_at' => Carbon::parse($base)->addDays($plan->duration_days),
                'provider_reference' => $transaction->gateway_txn_id,
            ])->save();

            return response()->json(['ok' => true, 'duplicate' => false]);
        });
    }
}
