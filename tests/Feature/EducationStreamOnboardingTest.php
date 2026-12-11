<?php

namespace Tests\Feature;

use App\Models\University;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EducationStreamOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_new_user_is_sent_to_dream_onboarding_first(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('onboarding'))
            ->assertOk()
            ->assertSee('Choose your dream')
            ->assertSee('NUST')
            ->assertSee('LUMS')
            ->assertSee('GIKI')
            ->assertDontSee('What are you studying?');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('onboarding'));
    }

    public function test_user_can_lock_any_active_university(): void
    {
        $user = User::factory()->create();
        $lums = University::query()->where('slug', 'lums')->firstOrFail();

        $this->actingAs($user)
            ->post(route('onboarding.store'), ['university_ids' => [$lums->id]])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertTrue($user->hasLockedDreamSelection());
        $this->assertEqualsCanonicalizing([$lums->id], $user->dreamUniversityIds());
    }

    public function test_locked_user_cannot_return_to_onboarding(): void
    {
        $locked = User::factory()->withEducation()->withLockedDreams()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $locked->dreamUniversities()->sync([$nust->id]);

        $this->actingAs($locked)
            ->get(route('onboarding'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_onboarding_rejects_inactive_university_ids(): void
    {
        $user = User::factory()->create();
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $nust->forceFill(['is_active' => false])->save();

        $this->actingAs($user)
            ->from(route('onboarding'))
            ->post(route('onboarding.store'), ['university_ids' => [$nust->id]])
            ->assertRedirect(route('onboarding'))
            ->assertSessionHasErrors('university_ids');
    }
}
