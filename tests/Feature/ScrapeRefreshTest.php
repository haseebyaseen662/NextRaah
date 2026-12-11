<?php

namespace Tests\Feature;

use App\Jobs\DispatchScrapeBatchJob;
use App\Jobs\ScrapeUniversityJob;
use App\Models\ScrapeBatch;
use App\Models\ScrapeBatchItem;
use App\Models\University;
use App\Models\User;
use App\Services\BuildScrapeSnapshot;
use App\Services\PythonScraperRunner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScrapeRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_scrape_batch_is_scheduled_twice_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => $event->description === DispatchScrapeBatchJob::class)
            ->values();

        $this->assertCount(2, $events);
        $expressions = $events->map(fn ($event) => $event->expression)->sort()->values()->all();
        $this->assertSame(['0 19 * * *', '0 7 * * *'], $expressions);
    }

    public function test_catch_up_command_is_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'scraper:catch-up'))
            ->values();

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events->first()->expression);
    }

    public function test_v1_seeder_activates_only_easy_scrape_universities(): void
    {
        $active = University::query()->where('is_active', true)->orderBy('slug')->pluck('slug')->all();
        $inactive = University::query()->where('is_active', false)->orderBy('slug')->pluck('slug')->all();

        $this->assertSame([
            'fast-nuces',
            'giki',
            'iba',
            'lums',
            'nust',
            'pieas',
        ], $active);
        $this->assertSame([], $inactive);
        $this->assertSame(
            'https://nust.edu.pk/admissions/undergraduates/dates-to-remember/',
            University::query()->where('slug', 'nust')->value('official_url'),
        );
        $this->assertSame(
            'https://admission.lums.edu.pk/critical-dates-all-programmes',
            University::query()->where('slug', 'lums')->value('official_url'),
        );
        $this->assertSame(
            'https://admissions.iba.edu.pk/admission-schedule-fall2026.php',
            University::query()->where('slug', 'iba')->value('official_url'),
        );
        $this->assertSame(
            'https://giki.edu.pk/admissions/admissions-undergraduates/',
            University::query()->where('slug', 'giki')->value('official_url'),
        );
    }

    public function test_dispatch_scrape_batch_queues_one_job_per_active_university(): void
    {
        Bus::fake();

        (new DispatchScrapeBatchJob)->handle();

        $activeCount = University::query()->where('is_active', true)->count();
        $this->assertSame(6, $activeCount);

        $this->assertDatabaseCount('scrape_batches', 1);
        $this->assertDatabaseCount('scrape_batch_items', $activeCount);
        $this->assertNotNull(ScrapeBatch::query()->first()->deadline_at);

        Bus::assertBatched(function ($batch) use ($activeCount) {
            return $batch->jobs->count() === $activeCount
                && $batch->jobs->every(fn ($job) => $job instanceof ScrapeUniversityJob);
        });
    }

    public function test_scrape_job_defers_on_groq_tpd_meta(): void
    {
        $university = University::query()->where('slug', 'nust')->firstOrFail();
        $batch = ScrapeBatch::query()->create([
            'status' => ScrapeBatch::STATUS_RUNNING,
            'trigger' => ScrapeBatch::TRIGGER_SCHEDULED,
            'total_items' => 1,
            'started_at' => now(),
            'deadline_at' => now()->addHours(6),
        ]);
        $item = ScrapeBatchItem::query()->create([
            'scrape_batch_id' => $batch->id,
            'university_id' => $university->id,
            'status' => ScrapeBatchItem::STATUS_PENDING,
        ]);

        Storage::fake('local');
        $artifactDir = Storage::disk('local')->path('scrape-artifacts/'.$batch->id.'/'.$university->slug);
        File::ensureDirectoryExists($artifactDir);
        file_put_contents($artifactDir.DIRECTORY_SEPARATOR.'meta.json', json_encode([
            'pages' => [],
            'error' => 'Groq daily token quota exhausted',
            'error_code' => 'groq_tpd',
            'retry_after' => 120,
        ]));

        $this->mock(PythonScraperRunner::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->andReturn([
                    'exit_code' => 1,
                    'output' => '',
                    'error_output' => 'quota',
                    'successful' => false,
                ]);
        });

        $job = new ScrapeUniversityJob($batch->id, $item->id, $university->id, $university->slug);
        $job->handle(app(PythonScraperRunner::class));

        $item->refresh();
        $this->assertSame(ScrapeBatchItem::STATUS_DEFERRED, $item->status);
        $this->assertNotNull($item->deferred_until);
        $this->assertStringContainsString('quota', (string) $item->error);
        $this->assertNull($university->fresh()->last_scrape_status);
    }

    public function test_catch_up_dispatches_ready_deferred_items(): void
    {
        Bus::fake();

        $university = University::query()->where('slug', 'nust')->firstOrFail();
        $batch = ScrapeBatch::query()->create([
            'status' => ScrapeBatch::STATUS_RUNNING,
            'trigger' => ScrapeBatch::TRIGGER_SCHEDULED,
            'total_items' => 1,
            'started_at' => now()->subHour(),
            'deadline_at' => now()->addHours(5),
        ]);
        ScrapeBatchItem::query()->create([
            'scrape_batch_id' => $batch->id,
            'university_id' => $university->id,
            'status' => ScrapeBatchItem::STATUS_DEFERRED,
            'deferred_until' => now()->subMinute(),
            'error' => 'Groq daily token quota exhausted',
        ]);

        $this->artisan('scraper:catch-up')->assertSuccessful();

        Bus::assertDispatched(ScrapeUniversityJob::class);
        $this->assertSame(
            ScrapeBatchItem::STATUS_PENDING,
            ScrapeBatchItem::query()->first()->status,
        );
    }

    public function test_catch_up_expires_past_deadline_batch(): void
    {
        $university = University::query()->where('slug', 'nust')->firstOrFail();
        $batch = ScrapeBatch::query()->create([
            'status' => ScrapeBatch::STATUS_RUNNING,
            'trigger' => ScrapeBatch::TRIGGER_SCHEDULED,
            'total_items' => 1,
            'started_at' => now()->subHours(7),
            'deadline_at' => now()->subMinute(),
        ]);
        ScrapeBatchItem::query()->create([
            'scrape_batch_id' => $batch->id,
            'university_id' => $university->id,
            'status' => ScrapeBatchItem::STATUS_DEFERRED,
            'deferred_until' => now()->addHour(),
            'error' => 'still waiting',
        ]);

        $this->artisan('scraper:catch-up')->assertSuccessful();

        $batch->refresh();
        $this->assertSame(ScrapeBatch::STATUS_FAILED, $batch->status);
        $this->assertSame(
            ScrapeBatchItem::STATUS_FAILED,
            ScrapeBatchItem::query()->first()->status,
        );
    }

    public function test_dashboard_refresh_redirects_guests(): void
    {
        $this->getJson(route('dashboard.refresh'))
            ->assertUnauthorized();
    }

    public function test_dashboard_refresh_returns_snapshot_without_dispatching_scrapes(): void
    {
        Bus::fake();

        $user = User::factory()->withLockedDreams()->create();
        $snapshot = app(BuildScrapeSnapshot::class)->store();

        $response = $this->actingAs($user)
            ->getJson(route('dashboard.refresh'))
            ->assertOk()
            ->assertJsonPath('source', 'cache')
            ->assertJsonStructure([
                'generated_at',
                'next_scheduled_at',
                'summary' => ['dream_count', 'events_count', 'upcoming_count'],
                'universities',
                'message',
            ]);

        $this->assertSame($snapshot['generated_at'], $response->json('generated_at'));
        Bus::assertNothingDispatched();
    }

    public function test_dashboard_refresh_builds_from_database_on_cache_miss(): void
    {
        Bus::fake();

        $user = User::factory()->withLockedDreams()->create();
        app(BuildScrapeSnapshot::class)->forget();
        Cache::flush();

        $this->actingAs($user)
            ->getJson(route('dashboard.refresh'))
            ->assertOk()
            ->assertJsonPath('source', 'database')
            ->assertJsonStructure(['universities', 'summary', 'next_scheduled_at']);

        Bus::assertNothingDispatched();
        $this->assertNotNull(app(BuildScrapeSnapshot::class)->get());
    }

    public function test_scrape_failure_increments_consecutive_failures_and_success_resets(): void
    {
        $university = University::query()->where('slug', 'nust')->firstOrFail();
        $batch = ScrapeBatch::query()->create([
            'status' => ScrapeBatch::STATUS_RUNNING,
            'trigger' => ScrapeBatch::TRIGGER_SCHEDULED,
            'total_items' => 1,
            'started_at' => now(),
        ]);
        $item = ScrapeBatchItem::query()->create([
            'scrape_batch_id' => $batch->id,
            'university_id' => $university->id,
            'status' => ScrapeBatchItem::STATUS_PENDING,
        ]);

        Storage::fake('local');

        $this->mock(PythonScraperRunner::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->andReturn([
                    'exit_code' => 1,
                    'output' => '',
                    'error_output' => 'host unreachable',
                    'successful' => false,
                ]);
        });

        (new ScrapeUniversityJob($batch->id, $item->id, $university->id, $university->slug))
            ->handle(app(PythonScraperRunner::class));

        $university->refresh();
        $this->assertSame(ScrapeBatchItem::STATUS_FAILED, $university->last_scrape_status);
        $this->assertSame(1, $university->consecutive_scrape_failures);
        $this->assertSame('host unreachable', $university->last_scrape_error);

        $batch2 = ScrapeBatch::query()->create([
            'status' => ScrapeBatch::STATUS_RUNNING,
            'trigger' => ScrapeBatch::TRIGGER_SCHEDULED,
            'total_items' => 1,
            'started_at' => now(),
        ]);
        $item2 = ScrapeBatchItem::query()->create([
            'scrape_batch_id' => $batch2->id,
            'university_id' => $university->id,
            'status' => ScrapeBatchItem::STATUS_PENDING,
        ]);

        $artifactDir = Storage::disk('local')->path('scrape-artifacts/'.$batch2->id.'/'.$university->slug);
        File::ensureDirectoryExists($artifactDir);
        file_put_contents($artifactDir.DIRECTORY_SEPARATOR.'meta.json', json_encode([
            'pages' => ['https://nust.edu.pk/admissions/'],
            'error' => null,
        ]));

        $this->mock(PythonScraperRunner::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->andReturn([
                    'exit_code' => 0,
                    'output' => 'ok',
                    'error_output' => '',
                    'successful' => true,
                ]);
        });

        (new ScrapeUniversityJob($batch2->id, $item2->id, $university->id, $university->slug))
            ->handle(app(PythonScraperRunner::class));

        $university->refresh();
        $this->assertSame(ScrapeBatchItem::STATUS_SUCCEEDED, $university->last_scrape_status);
        $this->assertSame(0, $university->consecutive_scrape_failures);
        $this->assertNull($university->last_scrape_error);
        $this->assertNotNull($university->last_scrape_succeeded_at);
    }

    public function test_manual_dispatch_passes_force_to_university_jobs(): void
    {
        Bus::fake();

        (new DispatchScrapeBatchJob(
            trigger: ScrapeBatch::TRIGGER_MANUAL,
            force: true,
        ))->handle();

        $this->assertSame(ScrapeBatch::TRIGGER_MANUAL, ScrapeBatch::query()->first()->trigger);

        Bus::assertBatched(function ($batch) {
            return $batch->jobs->every(
                fn ($job) => $job instanceof ScrapeUniversityJob && $job->force === true,
            );
        });
    }
}
