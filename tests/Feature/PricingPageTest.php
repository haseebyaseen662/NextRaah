<?php

namespace Tests\Feature;

use App\Enums\EducationStream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_locked_dreams_banner_links_to_pricing_without_copy(): void
    {
        $user = User::factory()
            ->withEducation(EducationStream::Ics)
            ->withLockedDreams()
            ->create();

        $this->actingAs($user)
            ->get(route('dreams'))
            ->assertOk()
            ->assertSee('Upgrade Plan')
            ->assertSee(route('pricing'), false)
            ->assertDontSee('Watchlist locked on free')
            ->assertDontSee('Payment gateway is stubbed');
    }

    public function test_pricing_page_lists_active_plans(): void
    {
        $user = User::factory()
            ->withEducation(EducationStream::Ics)
            ->withLockedDreams()
            ->create();

        $this->actingAs($user)
            ->get(route('pricing'))
            ->assertOk()
            ->assertSee('Free watchlist')
            ->assertSee('Monthly Alert')
            ->assertSee('Admission Season Pass')
            ->assertSee('Current plan')
            ->assertSee('Get started');
    }
}
