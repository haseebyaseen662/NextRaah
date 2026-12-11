<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\AdmissionLevel;
use App\Enums\EducationStream;
use App\Models\AdmissionEvent;
use App\Models\University;
use App\Models\User;
use App\Models\UserAlertRead;
use App\Support\EventFingerprint;
use App\Support\HeaderAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertReadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_user_can_mark_dream_university_alert_as_read(): void
    {
        $user = User::factory()
            ->withEducation(EducationStream::Ics)
            ->withLockedDreams()
            ->create();

        $lums = University::query()->where('slug', 'lums')->firstOrFail();
        $user->dreamUniversities()->sync([$lums->id]);

        $event = AdmissionEvent::query()->create([
            'university_id' => $lums->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'UG · LCAT alert read sentinel',
            'event_date' => now()->addDays(10)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $lums->official_url,
            'campus_city' => 'Lahore',
            'campus_name' => 'DHA Campus',
            'admission_level' => AdmissionLevel::Undergraduate,
            'fingerprint' => EventFingerprint::make(
                $lums->id,
                'entry_test',
                'UG · LCAT alert read sentinel',
                now()->addDays(10)->toDateString(),
                $lums->official_url,
                'undergraduate',
                'Lahore',
                'DHA Campus',
            ),
        ]);

        $this->actingAs($user)
            ->postJson(route('alerts.read', $event))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['unread_count']);

        $this->assertDatabaseHas('user_alert_reads', [
            'user_id' => $user->id,
            'admission_event_id' => $event->id,
        ]);
    }

    public function test_user_cannot_mark_alert_for_university_outside_dreams(): void
    {
        $user = User::factory()
            ->withEducation(EducationStream::Ics)
            ->withLockedDreams()
            ->create();

        $lums = University::query()->where('slug', 'lums')->firstOrFail();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $user->dreamUniversities()->sync([$lums->id]);

        $event = AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'NET outside dream alert',
            'event_date' => now()->addDays(5)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'admission_level' => AdmissionLevel::Undergraduate,
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'entry_test',
                'NET outside dream alert',
                now()->addDays(5)->toDateString(),
                $nust->official_url,
                'undergraduate',
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        $this->actingAs($user)
            ->postJson(route('alerts.read', $event))
            ->assertNotFound();

        $this->assertSame(0, UserAlertRead::query()->count());
    }

    public function test_unread_count_hides_when_visible_alerts_are_read(): void
    {
        $user = User::factory()
            ->withEducation(EducationStream::Ics)
            ->withLockedDreams()
            ->create();

        $lums = University::query()->where('slug', 'lums')->firstOrFail();
        $user->dreamUniversities()->sync([$lums->id]);

        for ($offset = 1; $offset <= 6; $offset++) {
            $title = "UG · LCAT badge sentinel {$offset}";
            $date = now()->addDays($offset)->toDateString();

            AdmissionEvent::query()->create([
                'university_id' => $lums->id,
                'event_type' => AdmissionEventType::EntryTest,
                'title' => $title,
                'event_date' => $date,
                'status' => AdmissionEventStatus::Upcoming,
                'source_url' => $lums->official_url,
                'campus_city' => 'Lahore',
                'campus_name' => 'DHA Campus',
                'admission_level' => AdmissionLevel::Undergraduate,
                'fingerprint' => EventFingerprint::make(
                    $lums->id,
                    'entry_test',
                    $title,
                    $date,
                    $lums->official_url,
                    'undergraduate',
                    'Lahore',
                    'DHA Campus',
                ),
            ]);
        }

        $visible = HeaderAlerts::forUser($user);
        $this->assertCount(5, $visible);
        $this->assertSame(5, HeaderAlerts::unreadCount($user));

        $lastResponse = null;

        foreach ($visible as $alert) {
            $event = AdmissionEvent::query()->findOrFail($alert['id']);

            $lastResponse = $this->actingAs($user)
                ->postJson(route('alerts.read', $event))
                ->assertOk();
        }

        $lastResponse->assertJsonPath('unread_count', 0);
        $this->assertSame(0, HeaderAlerts::unreadCount($user));
    }

    public function test_header_alerts_are_empty_when_in_app_notifications_disabled(): void
    {
        $user = User::factory()
            ->withEducation(EducationStream::Ics)
            ->withLockedDreams()
            ->create([
                'in_app_alerts_enabled' => false,
            ]);

        $lums = University::query()->where('slug', 'lums')->firstOrFail();
        $user->dreamUniversities()->sync([$lums->id]);

        AdmissionEvent::query()->create([
            'university_id' => $lums->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'UG · LCAT muted in-app sentinel',
            'event_date' => now()->addDays(3)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $lums->official_url,
            'campus_city' => 'Lahore',
            'campus_name' => 'DHA Campus',
            'admission_level' => AdmissionLevel::Undergraduate,
            'fingerprint' => EventFingerprint::make(
                $lums->id,
                'entry_test',
                'UG · LCAT muted in-app sentinel',
                now()->addDays(3)->toDateString(),
                $lums->official_url,
                'undergraduate',
                'Lahore',
                'DHA Campus',
            ),
        ]);

        $this->assertCount(0, HeaderAlerts::forUser($user));
        $this->assertSame(0, HeaderAlerts::unreadCount($user));
    }
}
