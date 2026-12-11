<?php

namespace App\Payments;

use App\Models\PaymentTransaction;
use App\Models\SubscriptionPlan;

interface PaymentGatewayInterface
{
    /**
     * @return array{gateway_reference: string, checkout_url: string}
     */
    public function createCheckout(PaymentTransaction $txn, SubscriptionPlan $plan): array;
}
