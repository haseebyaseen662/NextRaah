<?php

namespace Tests\Feature;

use App\Jobs\SendAdmissionAlertJob;
use App\Models\AdmissionEvent;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class IngestApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ingest_requires_the_bearer_secret(): void
    {
        $this->postJson('/api/v1/internal/ingest', [])->assertUnauthorized();
    }

    public function test_ingest_creates_events_once_and_dispatches_alerts_only_for_new_rows(): void
    {
        Bus::fake();
        $university = University::query()->where('slug', 'nust')->firstOrFail();
        $payload = [
            'university_id' => $university->id,
            'new_content_hash' => str_repeat('c', 64),
            'events' => [[
                'event_type' => 'merit_list',
                'admission_level' => 'undergraduate',
                'title' => 'First merit list',
                'date' => '2026-08-01',
                'status' => 'upcoming',
                'source_url' => 'https://nust.edu.pk/admissions/',
            ]],
        ];

        $this->postJson('/api/v1/internal/ingest', $payload, [
            'Authorization' => 'Bearer test-ingest-secret',
        ])->assertOk()->assertJsonPath('created', 1);

        $this->assertSame(1, AdmissionEvent::query()->count());
        $this->assertSame('undergraduate', AdmissionEvent::query()->first()->admission_level->value);
        Bus::assertDispatchedTimes(SendAdmissionAlertJob::class, 1);
        $this->assertSame(str_repeat('c', 64), $university->fresh()->content_hash);

        $this->postJson('/api/v1/internal/ingest', $payload, [
            'Authorization' => 'Bearer test-ingest-secret',
        ])->assertOk()->assertJsonPath('created', 0);

        $this->assertSame(1, AdmissionEvent::query()->count());
        Bus::assertDispatchedTimes(SendAdmissionAlertJob::class, 1);
    }

    public function test_targets_lists_active_universities(): void
    {
        $response = $this->getJson('/api/v1/internal/targets', [
            'Authorization' => 'Bearer test-ingest-secret',
        ])->assertOk();

        $this->assertCount(6, $response->json());
        $this->assertSame(
            University::query()->where('is_active', true)->orderBy('id')->pluck('id')->all(),
            collect($response->json())->pluck('id')->all(),
        );
        $this->assertArrayHasKey('official_url', $response->json()[0]);
        $this->assertArrayHasKey('content_hash', $response->json()[0]);
    }

    public function test_ingest_rejects_unparseable_dates_with_422(): void
    {
        // This is the contract the Python sanitizer (_normalize_date) exists
        // for: one "TBA" where a date belongs would otherwise 422 the whole
        // university and lose every event in the run.
        Bus::fake();
        $university = University::query()->where('slug', 'nust')->firstOrFail();
        $payload = [
            'university_id' => $university->id,
            'new_content_hash' => str_repeat('d', 64),
            'events' => [[
                'event_type' => 'entry_test',
                'title' => 'Entry test',
                'date' => 'TBA',
                'status' => 'upcoming',
                'source_url' => 'https://nust.edu.pk/admissions/',
            ]],
        ];

        $this->postJson('/api/v1/internal/ingest', $payload, [
            'Authorization' => 'Bearer test-ingest-secret',
        ])->assertUnprocessable()->assertJsonValidationErrors('events.0.date');

        $this->assertSame(0, AdmissionEvent::query()->count());
        Bus::assertNotDispatched(SendAdmissionAlertJob::class);
    }
}
