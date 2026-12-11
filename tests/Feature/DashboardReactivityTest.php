<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Models\AdmissionEvent;
use App\Models\University;
use App\Models\User;
use App\Services\BuildScrapeSnapshot;
use App\Support\EventFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class DashboardReactivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_dashboard_ssr_shows_overview_and_dream_university(): void
    {
        $user = User::factory()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $user->dreamUniversities()->sync([$nust->id]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'NET Series reactivity date',
            'event_date' => now()->addDays(5)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'entry_test',
                'NET Series reactivity date',
                now()->addDays(5)->toDateString(),
                $nust->official_url,
                null,
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Overview')
            ->assertSee('Dream universities')
            ->assertSee($nust->name)
            ->assertSee('NET Series reactivity date')
            ->assertSee('id="dashboard-data"', false)
            ->assertSee('id="dashboard-ssr"', false);
    }

    public function test_dashboard_refresh_includes_upcoming_payload(): void
    {
        Bus::fake();

        $user = User::factory()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $user->dreamUniversities()->sync([$nust->id]);
        app(BuildScrapeSnapshot::class)->store();

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::RegistrationDeadline,
            'title' => 'Registration deadline reactivity',
            'event_date' => now()->addDays(3)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'registration_deadline',
                'Registration deadline reactivity',
                now()->addDays(3)->toDateString(),
                $nust->official_url,
                null,
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        $this->actingAs($user)
            ->getJson(route('dashboard.refresh'))
            ->assertOk()
            ->assertJsonStructure([
                'universities',
                'summary' => ['dream_count', 'events_count', 'upcoming_count'],
                'upcoming',
                'today',
                'message',
            ])
            ->assertJsonPath('summary.dream_count', 1)
            ->assertJsonFragment(['title' => 'Registration deadline reactivity']);
    }
}
