<?php

namespace Tests\Unit;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\AdmissionLevel;
use App\Models\AdmissionEvent;
use App\Models\Campus;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdmissionEventDisplayTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('titles')]
    public function test_display_title_strips_all_campuses_entity_phrasing(string $raw, string $expected): void
    {
        $event = new AdmissionEvent([
            'event_type' => AdmissionEventType::EntryTest,
            'title' => $raw,
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => 'https://example.test',
            'fingerprint' => 'x',
        ]);

        $this->assertSame($expected, $event->displayTitle());
    }

    public function test_multi_city_events_without_city_are_hidden(): void
    {
        $university = University::query()->create([
            'name' => 'Demo Uni',
            'slug' => 'demo-uni',
            'tier' => 1,
            'city' => 'Islamabad',
            'sector' => 'public',
            'test_name' => 'Demo',
            'official_url' => 'https://demo.test',
            'is_active' => true,
        ]);
        Campus::query()->create(['university_id' => $university->id, 'name' => 'Main', 'city' => 'Islamabad']);
        Campus::query()->create(['university_id' => $university->id, 'name' => 'Karachi', 'city' => 'Karachi']);
        $university->load('campuses');

        $generic = new AdmissionEvent([
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'Entry test - All campuses',
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => 'https://demo.test',
            'fingerprint' => 'a',
        ]);
        $named = new AdmissionEvent([
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'Entry test Karachi campus',
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => 'https://demo.test',
            'fingerprint' => 'b',
        ]);

        $this->assertFalse($generic->hasCampusCity($university));
        $this->assertFalse($generic->isStudentActionable($university));
        $this->assertTrue($named->hasCampusCity($university));
        $this->assertSame('Karachi', $named->resolvedCampusCity($university));
        $this->assertSame('Karachi', $named->resolvedCampusLabel($university));

        $gmat = new AdmissionEvent([
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'Deadline to take GMAT/GRE/HAT-II',
            'event_date' => '2027-04-18',
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => 'https://demo.test',
            'fingerprint' => 'c',
            'campus_city' => 'Lahore',
            'campus_name' => 'DHA Campus',
        ]);
        $gmat->event_date = now()->addYear()->startOfDay();

        $lahoreOnly = University::query()->create([
            'name' => 'LUMS Demo',
            'slug' => 'lums-demo',
            'tier' => 1,
            'city' => 'Lahore',
            'sector' => 'private',
            'test_name' => 'LCAT',
            'official_url' => 'https://lums.demo',
            'is_active' => true,
        ]);
        Campus::query()->create(['university_id' => $lahoreOnly->id, 'name' => 'DHA Campus', 'city' => 'Lahore']);
        $lahoreOnly->load('campuses');

        $this->assertTrue($gmat->isStudentActionable($lahoreOnly));
        $this->assertFalse($gmat->isStudentActionable($lahoreOnly, AdmissionLevel::Undergraduate));
        $this->assertSame('Masters', $gmat->admissionLevelLabel());
        $this->assertSame('DHA Campus · Lahore', $gmat->resolvedCampusLabel($lahoreOnly));
    }

    public function test_undergraduate_filter_keeps_ug_events_and_hides_masters(): void
    {
        $university = new University([
            'name' => 'LUMS Filter Demo',
            'slug' => 'lums-filter-demo',
            'city' => 'Lahore',
        ]);
        $university->setRelation('campuses', collect([
            new Campus(['name' => 'DHA Campus', 'city' => 'Lahore']),
        ]));

        $ug = new AdmissionEvent([
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'LGAT',
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => 'https://lums.filter.demo',
            'fingerprint' => 'ug1',
            'campus_city' => 'Lahore',
            'campus_name' => 'DHA Campus',
            'admission_level' => AdmissionLevel::Undergraduate,
        ]);
        $ug->event_date = now()->addMonth()->startOfDay();

        $mba = new AdmissionEvent([
            'event_type' => AdmissionEventType::RegistrationDeadline,
            'title' => 'Online Application Deadline MBA',
            'status' => AdmissionEventStatus::Closed,
            'source_url' => 'https://lums.filter.demo',
            'fingerprint' => 'mba1',
            'campus_city' => 'Lahore',
            'campus_name' => 'DHA Campus',
            'admission_level' => AdmissionLevel::Masters,
        ]);
        $mba->event_date = now()->addMonth()->startOfDay();

        $this->assertTrue($ug->isStudentActionable($university, AdmissionLevel::Undergraduate));
        $this->assertFalse($mba->isStudentActionable($university, AdmissionLevel::Undergraduate));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function titles(): array
    {
        return [
            'dash all campuses' => ['Entry test - All campuses', 'Entry test'],
            'em dash' => ['Merit list — All campuses', 'Merit list'],
            'parens' => ['Registration (All campuses)', 'Registration'],
            'plain phrase' => ['All campuses entry test', 'entry test'],
            'clean title untouched' => ['NUST NET Round 1', 'NUST NET Round 1'],
        ];
    }
}
