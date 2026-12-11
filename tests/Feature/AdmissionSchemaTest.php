<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\AdmissionEvent;
use App\Models\PaymentTransaction;
use App\Models\Subscriber;
use App\Models\SubscriptionPlan;
use App\Models\University;
use App\Models\UserSubscription;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdmissionSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_core_tables_and_columns_exist(): void
    {
        $this->assertTrue(Schema::hasTable('universities'));
        $this->assertTrue(Schema::hasTable('admission_events'));
        $this->assertTrue(Schema::hasTable('subscribers'));
        $this->assertTrue(Schema::hasTable('subscription_plans'));
        $this->assertTrue(Schema::hasTable('user_subscriptions'));
        $this->assertTrue(Schema::hasTable('payment_transactions'));
        $this->assertTrue(Schema::hasTable('sent_reminders'));

        $this->assertTrue(Schema::hasColumns('universities', ['slug', 'tier', 'official_url', 'content_hash']));
        $this->assertTrue(Schema::hasTable('university_campuses'));
        $this->assertTrue(Schema::hasColumns('university_campuses', ['university_id', 'name', 'city']));
        $this->assertTrue(Schema::hasColumns('admission_events', ['fingerprint', 'event_type', 'event_date']));
        $this->assertTrue(Schema::hasColumns('subscribers', ['device_token', 'university_ids', 'cities', 'tiers', 'dream_university_ids', 'reminder_lead_days']));
        $this->assertTrue(Schema::hasColumns('payment_transactions', ['idempotency_key', 'gateway_txn_id', 'subscription_id']));
    }

    public function test_seeded_universities_and_plans_are_present(): void
    {
        $slugs = [
            'nust', 'lums', 'fast-nuces', 'iba', 'giki', 'pieas',
        ];

        $this->assertSame(6, University::query()->count());
        $this->assertEqualsCanonicalizing($slugs, University::query()->pluck('slug')->all());
        $this->assertSame(0, University::query()->where('is_active', false)->count());

        University::query()->with('campuses')->each(function (University $university) {
            $this->assertStringContainsString('.edu.pk', $university->official_url);
            $this->assertGreaterThan(0, $university->campuses->count());
        });

        $this->assertTrue(
            University::query()->where('slug', 'fast-nuces')->firstOrFail()
                ->campuses()->where('city', 'Karachi')->exists()
        );

        $monthly = SubscriptionPlan::query()->where('code', 'monthly_alert')->firstOrFail();
        $season = SubscriptionPlan::query()->where('code', 'admission_season_pass')->firstOrFail();

        $this->assertSame(499, $monthly->price_pkr);
        $this->assertSame(30, $monthly->duration_days);
        $this->assertSame(5, $monthly->max_universities);
        $this->assertFalse($monthly->includes_dream_reminders);

        $this->assertSame(1499, $season->price_pkr);
        $this->assertSame(120, $season->duration_days);
        $this->assertNull($season->max_universities);
        $this->assertTrue($season->includes_dream_reminders);
    }

    public function test_duplicate_slug_is_rejected(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        University::query()->create([
            'name' => 'NUST copy',
            'slug' => 'nust',
            'tier' => 1,
            'city' => 'Islamabad',
            'sector' => 'public',
            'test_name' => 'NET',
            'official_url' => 'https://nust.edu.pk/admissions/',
        ]);
    }

    public function test_duplicate_fingerprint_is_rejected(): void
    {
        $university = University::query()->where('slug', 'nust')->firstOrFail();
        AdmissionEvent::query()->create([
            'university_id' => $university->id,
            'event_type' => AdmissionEventType::MeritList,
            'title' => 'First merit list',
            'event_date' => '2026-09-01',
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $university->official_url,
            'fingerprint' => str_repeat('a', 64),
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        AdmissionEvent::query()->create([
            'university_id' => $university->id,
            'event_type' => AdmissionEventType::MeritList,
            'title' => 'Duplicate fingerprint',
            'status' => AdmissionEventStatus::Live,
            'source_url' => $university->official_url,
            'fingerprint' => str_repeat('a', 64),
        ]);
    }

    public function test_duplicate_plan_code_is_rejected(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        SubscriptionPlan::query()->create([
            'code' => 'monthly_alert',
            'name' => 'Duplicate',
            'price_pkr' => 1,
            'duration_days' => 1,
            'includes_dream_reminders' => false,
            'is_active' => true,
        ]);
    }

    public function test_duplicate_idempotency_key_is_rejected(): void
    {
        $subscriber = Subscriber::query()->create([
            'device_token' => 'schema-token',
            'platform' => 'android',
        ]);
        $plan = SubscriptionPlan::query()->where('code', 'monthly_alert')->firstOrFail();
        $subscription = UserSubscription::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Pending,
            'provider' => 'placeholder',
        ]);
        PaymentTransaction::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'subscription_id' => $subscription->id,
            'amount_pkr' => 499,
            'status' => PaymentStatus::Initiated,
            'idempotency_key' => 'same-key',
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        PaymentTransaction::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'subscription_id' => $subscription->id,
            'amount_pkr' => 499,
            'status' => PaymentStatus::Initiated,
            'idempotency_key' => 'same-key',
        ]);
    }

    public function test_deleting_a_university_removes_its_events(): void
    {
        $university = University::query()->where('slug', 'nust')->firstOrFail();
        $event = $university->events()->create([
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'NET',
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $university->official_url,
            'fingerprint' => str_repeat('b', 64),
        ]);

        $this->assertNotNull($event->university);
        $university->delete();

        $this->assertDatabaseMissing('admission_events', ['id' => $event->id]);
    }
}
