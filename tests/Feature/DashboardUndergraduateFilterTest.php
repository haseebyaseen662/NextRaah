<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\AdmissionLevel;
use App\Enums\EducationStream;
use App\Models\AdmissionEvent;
use App\Models\University;
use App\Models\User;
use App\Support\EventFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardUndergraduateFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ics_student_dashboard_hides_lums_masters_events(): void
    {
        $user = User::factory()
            ->withEducation(EducationStream::Ics)
            ->withLockedDreams()
            ->create();

        $lums = University::query()->where('slug', 'lums')->firstOrFail();
        $user->dreamUniversities()->sync([$lums->id]);

        $ugTitle = 'LGAT Undergraduate filter sentinel';
        $mbaTitle = 'Online Application Deadline MBA filter sentinel';

        AdmissionEvent::query()->create([
            'university_id' => $lums->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => $ugTitle,
            'event_date' => now()->addDays(12)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $lums->official_url,
            'campus_city' => 'Lahore',
            'campus_name' => 'DHA Campus',
            'admission_level' => AdmissionLevel::Undergraduate,
            'fingerprint' => EventFingerprint::make(
                $lums->id,
                'entry_test',
                $ugTitle,
                now()->addDays(12)->toDateString(),
                $lums->official_url,
                'undergraduate',
                'Lahore',
                'DHA Campus',
            ),
        ]);

        AdmissionEvent::query()->create([
            'university_id' => $lums->id,
            'event_type' => AdmissionEventType::RegistrationDeadline,
            'title' => $mbaTitle,
            'event_date' => now()->addDays(14)->toDateString(),
            'status' => AdmissionEventStatus::Closed,
            'source_url' => $lums->official_url,
            'campus_city' => 'Lahore',
            'campus_name' => 'DHA Campus',
            'admission_level' => AdmissionLevel::Masters,
            'fingerprint' => EventFingerprint::make(
                $lums->id,
                'registration_deadline',
                $mbaTitle,
                now()->addDays(14)->toDateString(),
                $lums->official_url,
                'masters',
                'Lahore',
                'DHA Campus',
            ),
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee($ugTitle);
        $response->assertDontSee($mbaTitle);

        $universities = $response->viewData('universities');
        $lumsPayload = collect($universities)->firstWhere('slug', 'lums');
        $this->assertNotNull($lumsPayload);
        $titles = collect($lumsPayload['events'])->pluck('title')->all();
        $this->assertContains($ugTitle, $titles);
        $this->assertNotContains($mbaTitle, $titles);
    }
}
