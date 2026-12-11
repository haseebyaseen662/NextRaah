<?php

namespace App\Payments;

use App\Models\PaymentTransaction;
use App\Models\SubscriptionPlan;

class PlaceholderRapidGatewayDriver implements PaymentGatewayInterface
{
    public function createCheckout(PaymentTransaction $txn, SubscriptionPlan $plan): array
    {
        $reference = 'placeholder_'.$txn->idempotency_key;
        $base = rtrim((string) (config('subscriptions.rapid_gateway.return_url') ?: config('app.url')), '/');

        return [
            'gateway_reference' => $reference,
            'checkout_url' => $base.'/checkout/placeholder/'.$reference,
        ];
    }
}
