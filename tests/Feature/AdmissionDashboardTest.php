<?php

namespace Tests\Feature;

use App\Models\AdmissionEvent;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdmissionDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_dashboard_renders_with_stats_and_scraped_events(): void
    {
        $nust = University::query()->where('slug', 'nust')->firstOrFail();

        $event = AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => 'merit_list',
            'title' => 'Dashboard sentinel merit list',
            'event_date' => now()->addDays(10)->toDateString(),
            'status' => 'open',
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'admission_level' => 'undergraduate',
            'source_url' => 'https://nust.edu.pk/admissions/',
            'fingerprint' => str_repeat('d', 64),
        ]);

        $response = $this->get('/admissions');

        $response->assertOk();
        $response->assertViewIs('admissions.index');

        // Page chrome and interactive hooks.
        $response->assertSee('Admission Dashboard');
        $response->assertSee('admissions-dashboard');
        $response->assertSee('filter-search');

        // Scraped data from the database is on the page.
        $response->assertSee($nust->name);
        $response->assertSee('Dashboard sentinel merit list');
        $response->assertSee('Universities');
        $response->assertSee('Events tracked');

        // The next-deadline stat points at the soonest future event.
        $response->assertViewHas('nextEvent', fn (AdmissionEvent $next) => $next->id === $event->id);
        $response->assertViewHas('upcomingCount', 1);
    }

    public function test_dashboard_counts_upcoming_events_and_shows_fallback_for_empty_sources(): void
    {
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $empty = University::query()->where('slug', 'pieas')->firstOrFail();

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => 'registration_deadline',
            'title' => 'Expired deadline',
            'event_date' => now()->subDays(3)->toDateString(),
            'status' => 'closed',
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'admission_level' => 'undergraduate',
            'source_url' => 'https://nust.edu.pk/admissions/',
            'fingerprint' => str_repeat('e', 64),
        ]);
        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => 'entry_test',
            'title' => 'NET test date one',
            'event_date' => now()->addDays(5)->toDateString(),
            'status' => 'upcoming',
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'admission_level' => 'undergraduate',
            'source_url' => 'https://nust.edu.pk/admissions/',
            'fingerprint' => str_repeat('f', 64),
        ]);
        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => 'entry_test',
            'title' => 'NET test date two',
            'event_date' => now()->addDays(30)->toDateString(),
            'status' => 'upcoming',
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'admission_level' => 'undergraduate',
            'source_url' => 'https://nust.edu.pk/admissions/',
            'fingerprint' => str_repeat('a', 64),
        ]);

        $response = $this->get('/admissions');

        $response->assertOk();
        // Only the two future events count as upcoming; the past one still renders.
        $response->assertViewHas('upcomingCount', 2);
        $response->assertSee('NET test date one');
        $response->assertSee('NET test date two');
        $response->assertSee('Expired deadline');

        // Universities whose official pages yielded nothing still get a card
        // with an in-card fallback message — a dark source is visible, not
        // silently dropped from the dashboard.
        $response->assertSee($empty->name);
        $response->assertSee('No admission dates available yet');
        $response->assertDontSee('No events scraped yet');
        $response->assertViewHas(
            'universities',
            fn ($universities) => $universities->count() === University::query()->count(),
        );
    }
}
