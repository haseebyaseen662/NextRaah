<?php

namespace Tests\Feature;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Models\AdmissionEvent;
use App\Models\University;
use App\Models\User;
use App\Support\EventFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppShellNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_locked_user_can_open_shell_pages_and_sees_sidebar_labels(): void
    {
        $user = User::factory()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $user->dreamUniversities()->sync([$nust->id]);

        foreach (['dashboard', 'dates', 'announcements', 'help', 'account.edit'] as $routeName) {
            $this->actingAs($user)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('Dashboard')
                ->assertSee('Dates')
                ->assertSee('Announcement')
                ->assertSee('Account')
                ->assertSee('Help Center')
                ->assertSee('Log out');
        }
    }

    public function test_guests_are_redirected_from_new_shell_routes(): void
    {
        $this->get(route('dates'))->assertRedirect(route('login'));
        $this->get(route('announcements'))->assertRedirect(route('login'));
        $this->get(route('help'))->assertRedirect(route('login'));
    }

    public function test_dates_page_shows_all_upcoming_actionable_dates_like_dashboard(): void
    {
        $user = User::factory()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $user->dreamUniversities()->sync([$nust->id]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'NET Series shell date',
            'event_date' => now()->addDays(4)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'entry_test',
                'NET Series shell date',
                now()->addDays(4)->toDateString(),
                $nust->official_url,
                null,
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::MeritList,
            'title' => 'Merit list shell announce',
            'event_date' => now()->addDays(8)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'merit_list',
                'Merit list shell announce',
                now()->addDays(8)->toDateString(),
                $nust->official_url,
                null,
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::RegistrationDeadline,
            'title' => 'Past registration deadline',
            'event_date' => now()->subDays(3)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'registration_deadline',
                'Past registration deadline',
                now()->subDays(3)->toDateString(),
                $nust->official_url,
                null,
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        $this->actingAs($user)
            ->get(route('dates'))
            ->assertOk()
            ->assertSee('Dates')
            ->assertSee('NET Series shell date')
            ->assertSee('Merit list shell announce')
            ->assertSee('entry test')
            ->assertDontSee('Past registration deadline');
    }

    public function test_announcements_page_shows_merit_lists_not_entry_tests(): void
    {
        $user = User::factory()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $user->dreamUniversities()->sync([$nust->id]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::EntryTest,
            'title' => 'NET Series shell date',
            'event_date' => now()->addDays(4)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'entry_test',
                'NET Series shell date',
                now()->addDays(4)->toDateString(),
                $nust->official_url,
                null,
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        AdmissionEvent::query()->create([
            'university_id' => $nust->id,
            'event_type' => AdmissionEventType::MeritList,
            'title' => 'Merit list shell announce',
            'event_date' => now()->addDays(8)->toDateString(),
            'status' => AdmissionEventStatus::Upcoming,
            'source_url' => $nust->official_url,
            'campus_city' => 'Islamabad',
            'campus_name' => 'H-12 Main Campus',
            'fingerprint' => EventFingerprint::make(
                $nust->id,
                'merit_list',
                'Merit list shell announce',
                now()->addDays(8)->toDateString(),
                $nust->official_url,
                null,
                'Islamabad',
                'H-12 Main Campus',
            ),
        ]);

        $this->actingAs($user)
            ->get(route('announcements'))
            ->assertOk()
            ->assertSee('Announcement')
            ->assertSee('Merit list shell announce')
            ->assertSee('merit list');
    }

    public function test_account_links_to_dream_university_management(): void
    {
        $user = User::factory()->withLockedDreams()->create();

        $this->actingAs($user)
            ->get(route('account.edit'))
            ->assertOk()
            ->assertSee('Manage dream university')
            ->assertSee(route('dreams'), false);
    }
}
