<?php

namespace App\Payments;

use App\Models\PaymentTransaction;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RapidGatewayDriver implements PaymentGatewayInterface
{
    public function createCheckout(PaymentTransaction $txn, SubscriptionPlan $plan): array
    {
        $baseUrl = rtrim((string) config('subscriptions.rapid_gateway.base_url'), '/');

        $response = Http::withToken((string) config('subscriptions.rapid_gateway.secret_key'))
            ->withHeaders(['Idempotency-Key' => $txn->idempotency_key])
            ->acceptJson()
            ->post($baseUrl.'/v1/checkouts', [
                'amount_pkr' => $txn->amount_pkr,
                'currency' => $txn->currency,
                'plan_code' => $plan->code,
                'return_url' => config('subscriptions.rapid_gateway.return_url'),
                'webhook_url' => config('subscriptions.rapid_gateway.webhook_url'),
                'reference' => $txn->idempotency_key,
            ])
            ->throw();

        $payload = $response->json();
        $reference = $payload['gateway_reference'] ?? null;
        $checkoutUrl = $payload['checkout_url'] ?? null;

        if (! is_string($reference) || $reference === '' || ! is_string($checkoutUrl) || $checkoutUrl === '') {
            throw new RuntimeException('Rapid Gateway checkout response is incomplete.');
        }

        return [
            'gateway_reference' => $reference,
            'checkout_url' => $checkoutUrl,
        ];
    }
}
