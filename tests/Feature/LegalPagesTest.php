<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_terms_page_is_public(): void
    {
        $this->get(route('terms'))
            ->assertOk()
            ->assertSee('Terms of Service', false)
            ->assertSee('support@nextraah.com', false)
            ->assertSee('https://nextraat.techsops.com', false);
    }

    public function test_privacy_page_is_public(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Privacy Policy', false)
            ->assertSee('support@nextraah.com', false)
            ->assertSee('knowingly sell your personal information', false);
    }

    public function test_landing_links_to_legal_pages(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('terms'), false)
            ->assertSee(route('privacy'), false);
    }
}
