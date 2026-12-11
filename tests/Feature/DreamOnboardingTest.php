<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\SubscriptionStatus;
use App\Models\AdmissionEvent;
use App\Models\SubscriptionPlan;
use App\Models\University;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\EventFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DreamOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_user_can_lock_one_dream_university_once_on_free_plan(): void
    {
        $user = User::factory()->withEducation()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();

        $this->actingAs($user)
            ->post(route('onboarding.store'), ['university_ids' => [$nust->id]])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertNotNull($user->dream_selection_locked_at);
        $this->assertCount(1, $user->dreamUniversities);

        $this->actingAs($user)
            ->post(route('onboarding.store'), ['university_ids' => [$nust->id]])
            ->assertRedirect(route('dashboard'));

        $this->assertCount(1, $user->fresh()->dreamUniversities);
    }

    public function test_dashboard_shows_only_locked_universities_events(): void
    {
        $user = User::factory()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $lums = University::query()->where('slug', 'lums')->firstOrFail();

        $user->dreamUniversities()->sync([$nust->id]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'NUST NET visible event Islamabad',
            'event_date' => now()->addDays(5)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'fingerprint' => EventFingerprint::make($nust->id, 'entry_test', 'NUST NET visible event Islamabad', now()->addDays(5)->toDateString(), $nust->official_url),
        ]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'Entry test - All campuses',
            'event_date' => now()->addDays(6)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'fingerprint' => EventFingerprint::make($nust->id, 'entry_test', 'Entry test - All campuses', now()->addDays(6)->toDateString(), $nust->official_url),
        ]);

        AdmissionEvent::query()->create([
            'university_id' => $lums->id,
            'event_type' => AdmissionEventType::MeritList,
            'title' => 'LUMS hidden event',
            'event_date' => now()->addDays(7)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $lums->official_url,
            'fingerprint' => EventFingerprint::make($lums->id, 'merit_list', 'LUMS hidden event', now()->addDays(7)->toDateString(), $lums->official_url),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('NUST NET visible event Islamabad')
            ->assertSee('Islamabad')
            ->assertDontSee('All campuses')
            ->assertDontSee('LUMS hidden event');
    }

    public function test_onboarding_rejects_more_than_one_university_on_free_plan(): void
    {
        $user = User::factory()->withEducation()->create();
        $ids = University::query()
            ->whereIn('slug', ['nust', 'giki'])
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->actingAs($user)
            ->from(route('onboarding'))
            ->post(route('onboarding.store'), ['university_ids' => $ids])
            ->assertRedirect(route('onboarding'))
            ->assertSessionHasErrors('university_ids');

        $this->assertNull($user->fresh()->dream_selection_locked_at);
    }

    public function test_paid_user_can_change_dream_universities(): void
    {
        $user = User::factory()->withEducation()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $giki = University::query()->where('slug', 'giki')->firstOrFail();
        $user->dreamUniversities()->sync([$nust->id]);

        $plan = SubscriptionPlan::query()->where('code', 'admission_season_pass')->firstOrFail();
        UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscriber_id' => null,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
            'provider' => 'web_stub',
        ]);

        $this->actingAs($user)
            ->put(route('dreams.update'), ['university_ids' => [$giki->id]])
            ->assertRedirect(route('dreams'));

        $this->assertEqualsCanonicalizing([$giki->id], $user->fresh()->dreamUniversityIds());
    }

    public function test_account_can_toggle_notification_preferences(): void
    {
        $user = User::factory()->withLockedDreams()->create([
            'email_alerts_enabled' => true,
            'in_app_alerts_enabled' => true,
        ]);

        $this->actingAs($user)
            ->put(route('account.update'), [
                'name' => 'Updated Name',
                'email_alerts_enabled' => '0',
                'in_app_alerts_enabled' => '0',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame('Updated Name', $user->name);
        $this->assertFalse($user->email_alerts_enabled);
        $this->assertFalse($user->in_app_alerts_enabled);
    }

    public function test_account_shows_notifications_section(): void
    {
        $user = User::factory()->withLockedDreams()->create();

        $this->actingAs($user)
            ->get(route('account.edit'))
            ->assertOk()
            ->assertSee('Notifications')
            ->assertSee('In-app notifications')
            ->assertSee('Email notifications')
            ->assertSee('Profile photo')
            ->assertSee('Update')
            ->assertSee('Remove');
    }

    public function test_account_can_upload_and_remove_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->withLockedDreams()->create();

        $this->actingAs($user)
            ->put(route('account.update'), [
                'name' => $user->name,
                'avatar' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
                'email_alerts_enabled' => '1',
                'in_app_alerts_enabled' => '1',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);

        $previousPath = $user->avatar_path;

        $this->actingAs($user)
            ->put(route('account.update'), [
                'name' => $user->name,
                'remove_avatar' => '1',
                'email_alerts_enabled' => '1',
                'in_app_alerts_enabled' => '1',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertNull($user->avatar_path);
        Storage::disk('public')->assertMissing($previousPath);
    }

    public function test_account_shows_dream_university(): void
    {
        $user = User::factory()->withEducation()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $user->dreamUniversities()->sync([$nust->id]);

        $this->actingAs($user)
            ->get(route('account.edit'))
            ->assertOk()
            ->assertSee($nust->fullName() ?? $nust->name)
            ->assertSee($nust->test_name);
    }
}
