<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscriber;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscriptionAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_paywall_is_hidden_when_subscriptions_are_disabled(): void
    {
        config(['subscriptions.enabled' => false, 'subscriptions.gate_enforced' => true]);
        $subscriber = $this->subscriber();

        $this->getJson('/api/v1/subscriptions/status?device_token='.$subscriber->device_token)
            ->assertOk()
            ->assertExactJson([
                'paywall_enabled' => false,
                'has_access' => true,
                'can_use_dream_reminders' => true,
            ]);
    }

    public function test_open_gate_grants_access_without_a_subscription(): void
    {
        config(['subscriptions.enabled' => true, 'subscriptions.gate_enforced' => false]);
        $subscriber = $this->subscriber();

        $response = $this->getJson('/api/v1/subscriptions/status?device_token='.$subscriber->device_token)->assertOk();
        $response->assertJsonPath('paywall_enabled', true);
        $response->assertJsonPath('has_access', true);
        $response->assertJsonPath('can_use_dream_reminders', true);
        $response->assertJsonFragment(['code' => 'monthly_alert', 'price_pkr' => 499]);
        $response->assertJsonFragment(['code' => 'admission_season_pass', 'price_pkr' => 1499]);
    }

    public function test_enforced_gate_requires_an_active_plan_with_the_right_feature(): void
    {
        config(['subscriptions.enabled' => true, 'subscriptions.gate_enforced' => true]);
        $subscriber = $this->subscriber();

        $this->getJson('/api/v1/subscriptions/status?device_token='.$subscriber->device_token)
            ->assertOk()
            ->assertJsonPath('has_access', false)
            ->assertJsonPath('can_use_dream_reminders', false);

        $monthly = SubscriptionPlan::query()->where('code', 'monthly_alert')->firstOrFail();
        UserSubscription::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $monthly->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'provider' => 'placeholder',
        ]);

        $this->getJson('/api/v1/subscriptions/status?device_token='.$subscriber->device_token)
            ->assertOk()
            ->assertJsonPath('has_access', true)
            ->assertJsonPath('can_use_dream_reminders', false);

        $subscriber->subscriptions()->delete();
        $season = SubscriptionPlan::query()->where('code', 'admission_season_pass')->firstOrFail();
        UserSubscription::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $season->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'provider' => 'placeholder',
        ]);

        $this->getJson('/api/v1/subscriptions/status?device_token='.$subscriber->device_token)
            ->assertOk()
            ->assertJsonPath('has_access', true)
            ->assertJsonPath('can_use_dream_reminders', true);
    }

    public function test_placeholder_checkout_is_idempotent(): void
    {
        $subscriber = $this->subscriber();

        $first = $this->postJson('/api/v1/subscriptions/checkout', [
            'device_token' => $subscriber->device_token,
            'plan_code' => 'monthly_alert',
        ], ['Idempotency-Key' => 'checkout-1'])->assertOk();

        $this->assertNotNull($first->json('transaction_id'));
        $this->assertStringContainsString('/checkout/placeholder/placeholder_checkout-1', $first->json('checkout_url'));

        $second = $this->postJson('/api/v1/subscriptions/checkout', [
            'device_token' => $subscriber->device_token,
            'plan_code' => 'monthly_alert',
        ], ['Idempotency-Key' => 'checkout-1'])->assertOk();

        $second->assertJsonPath('transaction_id', $first->json('transaction_id'));
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->assertDatabaseCount('user_subscriptions', 1);
        $this->assertDatabaseHas('payment_transactions', [
            'idempotency_key' => 'checkout-1',
            'status' => PaymentStatus::Initiated->value,
            'amount_pkr' => 499,
        ]);
    }

    public function test_rapid_gateway_driver_sends_bearer_auth_and_idempotency_key(): void
    {
        config([
            'subscriptions.payment_driver' => 'rapid_gateway',
            'subscriptions.rapid_gateway.base_url' => 'https://rg.test',
            'subscriptions.rapid_gateway.secret_key' => 'secret-key',
            'subscriptions.rapid_gateway.return_url' => 'https://app.test/return',
            'subscriptions.rapid_gateway.webhook_url' => 'https://app.test/hook',
        ]);

        Http::fake([
            'https://rg.test/v1/checkouts' => Http::response([
                'gateway_reference' => 'rg_123',
                'checkout_url' => 'https://rg.test/pay/rg_123',
            ]),
        ]);

        $subscriber = $this->subscriber();

        $this->postJson('/api/v1/subscriptions/checkout', [
            'device_token' => $subscriber->device_token,
            'plan_code' => 'admission_season_pass',
        ], ['Idempotency-Key' => 'rg-key'])->assertOk()
            ->assertJsonPath('checkout_url', 'https://rg.test/pay/rg_123');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://rg.test/v1/checkouts'
                && $request->hasHeader('Authorization', 'Bearer secret-key')
                && $request->hasHeader('Idempotency-Key', 'rg-key')
                && $request['amount_pkr'] === 1499
                && $request['plan_code'] === 'admission_season_pass'
                && $request['reference'] === 'rg-key';
        });
    }

    public function test_status_requires_a_known_device_token(): void
    {
        $this->getJson('/api/v1/subscriptions/status')->assertStatus(422);
        $this->getJson('/api/v1/subscriptions/status?device_token=missing')->assertNotFound();
    }

    private function subscriber(): Subscriber
    {
        return Subscriber::query()->create([
            'device_token' => 'pay-device',
            'platform' => 'android',
        ]);
    }
}
