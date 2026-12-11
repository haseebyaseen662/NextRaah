<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\PaymentTransaction;
use App\Models\Subscriber;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RapidGatewayWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['subscriptions.rapid_gateway.webhook_secret' => 'whsec']);
    }

    public function test_invalid_signature_is_rejected_without_writes(): void
    {
        $transaction = $this->transaction();

        $this->call('POST', '/api/v1/webhooks/rapidgateway', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RG_SIGNATURE' => 'not-the-signature',
        ], $this->body($transaction->idempotency_key))->assertStatus(401);

        $this->assertSame(PaymentStatus::Initiated, $transaction->fresh()->status);
        $this->assertSame(SubscriptionStatus::Pending, $transaction->subscription->fresh()->status);
    }

    public function test_successful_payment_activates_subscription_and_duplicate_is_ignored(): void
    {
        $transaction = $this->transaction();
        $body = $this->body($transaction->idempotency_key, 'gw_1');

        $first = $this->signed($body)->assertOk();
        $first->assertJsonPath('duplicate', false);

        $subscription = $transaction->subscription->fresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(PaymentStatus::Paid, $transaction->fresh()->status);
        $this->assertNotNull($subscription->ends_at);
        $this->assertTrue($subscription->ends_at->greaterThan(now()->addDays(119)));
        $endsAt = $subscription->ends_at->toISOString();

        $second = $this->signed($body)->assertOk();
        $second->assertJsonPath('duplicate', true);
        $this->assertSame($endsAt, $subscription->fresh()->ends_at->toISOString());
    }

    private function transaction(): PaymentTransaction
    {
        $subscriber = Subscriber::query()->create([
            'device_token' => 'webhook-device',
            'platform' => 'ios',
        ]);
        $plan = SubscriptionPlan::query()->where('code', 'admission_season_pass')->firstOrFail();
        $subscription = UserSubscription::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Pending,
            'provider' => 'rapid_gateway',
        ]);

        return PaymentTransaction::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'subscription_id' => $subscription->id,
            'amount_pkr' => 1499,
            'status' => PaymentStatus::Initiated,
            'idempotency_key' => 'pay-1',
        ]);
    }

    private function body(string $key, string $gatewayId = 'gw_1'): string
    {
        return json_encode([
            'event' => 'payment.succeeded',
            'idempotency_key' => $key,
            'gateway_txn_id' => $gatewayId,
        ], JSON_THROW_ON_ERROR);
    }

    private function signed(string $body)
    {
        $signature = hash_hmac('sha256', $body, 'whsec');

        return $this->call('POST', '/api/v1/webhooks/rapidgateway', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RG_SIGNATURE' => $signature,
        ], $body);
    }
}
