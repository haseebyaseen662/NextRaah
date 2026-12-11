<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\SubscriptionStatus;
use App\Jobs\SendDreamUniversityRemindersJob;
use App\Models\SentReminder;
use App\Models\Subscriber;
use App\Models\SubscriptionPlan;
use App\Models\University;
use App\Models\UserSubscription;
use App\Services\FcmClient;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class DreamReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_reminders_are_scheduled_daily_at_eight(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => $event->description === SendDreamUniversityRemindersJob::class);

        $this->assertNotNull($event);
        $this->assertSame('0 8 * * *', $event->expression);
    }

    public function test_a_matching_deadline_is_sent_once(): void
    {
        [$subscriber] = $this->deadlineScenario();

        $fcm = Mockery::mock(FcmClient::class);
        $fcm->shouldReceive('send')
            ->once()
            ->withArgs(function (Subscriber $target, string $title, string $body) use ($subscriber) {
                return $target->is($subscriber)
                    && $title === 'Dream university reminder'
                    && str_contains($body, 'LUMS')
                    && str_contains($body, '7 days');
            });

        $job = app(SendDreamUniversityRemindersJob::class);
        $job->handle($fcm, app(SubscriptionEntitlementService::class));

        $this->assertSame(1, SentReminder::query()->count());
        $this->assertSame(7, SentReminder::query()->first()->lead_days);

        $job->handle($fcm, app(SubscriptionEntitlementService::class));

        $this->assertSame(1, SentReminder::query()->count());
    }

    public function test_subscribers_outside_the_dream_list_or_blocked_by_the_gate_are_skipped(): void
    {
        [$subscriber, $lums] = $this->deadlineScenario();
        Subscriber::query()->create([
            'device_token' => 'other-device',
            'platform' => 'android',
            'dream_university_ids' => [University::query()->where('slug', 'nust')->value('id')],
            'reminder_lead_days' => [7, 2, 1],
        ]);

        $fcm = Mockery::mock(FcmClient::class);
        $fcm->shouldReceive('send')->once()->withArgs(fn (Subscriber $target) => $target->is($subscriber));

        app(SendDreamUniversityRemindersJob::class)->handle(
            $fcm,
            app(SubscriptionEntitlementService::class),
        );
        $this->assertSame(1, SentReminder::query()->where('subscriber_id', $subscriber->id)->count());
        $this->assertSame(0, SentReminder::query()->where('subscriber_id', '!=', $subscriber->id)->count());

        SentReminder::query()->delete();
        config(['subscriptions.gate_enforced' => true]);

        $blocked = Mockery::mock(FcmClient::class);
        $blocked->shouldReceive('send')->never();
        app(SendDreamUniversityRemindersJob::class)->handle(
            $blocked,
            app(SubscriptionEntitlementService::class),
        );
        $this->assertSame(0, SentReminder::query()->count());

        $plan = SubscriptionPlan::query()->where('code', 'admission_season_pass')->firstOrFail();
        UserSubscription::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'provider' => 'placeholder',
        ]);

        $allowed = Mockery::mock(FcmClient::class);
        $allowed->shouldReceive('send')->once()->withArgs(fn (Subscriber $target) => $target->is($subscriber));
        app(SendDreamUniversityRemindersJob::class)->handle(
            $allowed,
            app(SubscriptionEntitlementService::class),
        );
        $this->assertSame(1, SentReminder::query()->where('subscriber_id', $subscriber->id)->count());
        $this->assertSame($lums->id, $lums->id);
    }

    /**
     * @return array{0: Subscriber, 1: University}
     */
    private function deadlineScenario(): array
    {
        $lums = University::query()->where('slug', 'lums')->firstOrFail();
        $lums->events()->create([
            'event_type' => AdmissionEventType::RegistrationDeadline,
            'title' => 'Application deadline',
            'event_date' => today()->addDays(7)->toDateString(),
            'status' => AdmissionEventStatus::Open,
            'source_url' => $lums->official_url,
            'fingerprint' => str_repeat('d', 64),
        ]);

        $subscriber = Subscriber::query()->create([
            'device_token' => 'dream-device',
            'platform' => 'android',
            'dream_university_ids' => [$lums->id],
            'reminder_lead_days' => [7, 2, 1],
        ]);

        return [$subscriber, $lums];
    }
}
