<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UniversityApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_universities_can_be_filtered(): void
    {
        $lahore = $this->getJson('/api/v1/universities?city=Lahore')->assertOk()->json();
        $this->assertContains('lums', array_column($lahore, 'slug'));
        $this->assertNotContains('nust', array_column($lahore, 'slug'));

        $tierOne = $this->getJson('/api/v1/universities?tier=1')->assertOk()->json();
        $this->assertContains('nust', array_column($tierOne, 'slug'));
        $this->assertNotContains('ucp', array_column($tierOne, 'slug'));

        $privateKarachi = $this->getJson('/api/v1/universities?sector=private&city=Karachi')->assertOk()->json();
        $this->assertContains('fast-nuces', array_column($privateKarachi, 'slug'));
        $this->assertNotContains('iba', array_column($privateKarachi, 'slug'));
    }

    public function test_events_can_be_filtered_and_null_dates_sort_last(): void
    {
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $lums = University::query()->where('slug', 'lums')->firstOrFail();

        $nust->events()->create([
            'event_type' => AdmissionEventType::MeritList,
            'title' => 'Undated merit list',
            'event_date' => null,
            'status' => AdmissionEventStatus::Live,
            'source_url' => $nust->official_url,
            'fingerprint' => str_repeat('1', 64),
        ]);
        $dated = $lums->events()->create([
            'event_type' => AdmissionEventType::RegistrationDeadline,
            'title' => 'LUMS deadline',
            'event_date' => '2026-07-15',
            'status' => AdmissionEventStatus::Open,
            'source_url' => $lums->official_url,
            'fingerprint' => str_repeat('2', 64),
        ]);

        $events = $this->getJson('/api/v1/events')->assertOk()->json();
        $this->assertSame('LUMS deadline', $events[0]['title']);
        $this->assertSame('Undated merit list', $events[1]['title']);

        $filtered = $this->getJson('/api/v1/events?city=Lahore&tier=1&event_type=registration_deadline&status=open')->assertOk()->json();
        $this->assertCount(1, $filtered);
        $this->assertSame($dated->id, $filtered[0]['id']);

        $byUniversity = $this->getJson('/api/v1/events?university_id='.$nust->id)->assertOk()->json();
        $this->assertCount(1, $byUniversity);
        $this->assertSame('Undated merit list', $byUniversity[0]['title']);
    }
}
