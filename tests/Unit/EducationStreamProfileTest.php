<?php

namespace Tests\Unit;

use App\Enums\EducationStream;
use App\Enums\InterestTrack;
use App\Support\EducationStreamProfile;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EducationStreamProfileTest extends TestCase
{
    #[Test]
    public function it_maps_fsc_to_engineering_track(): void
    {
        $profile = EducationStreamProfile::resolve(EducationStream::Fsc);

        $this->assertSame(InterestTrack::Engineering, $profile['interest_track']);
        $this->assertSame(['nust', 'giki', 'fast-nuces', 'pieas'], $profile['university_slugs']);
        $this->assertContains('NET', $profile['preferred_test_names']);
        $this->assertNotContains('ECAT', $profile['preferred_test_names']);
    }

    #[Test]
    public function it_maps_legacy_pre_medical_to_empty_medical_coverage(): void
    {
        $profile = EducationStreamProfile::resolve(EducationStream::FscPreMedical);

        $this->assertSame(InterestTrack::Medical, $profile['interest_track']);
        $this->assertSame([], $profile['university_slugs']);
        $this->assertSame([], $profile['preferred_test_names']);
    }

    #[Test]
    public function a_level_requires_an_interest_track(): void
    {
        $this->expectException(InvalidArgumentException::class);

        EducationStreamProfile::resolve(EducationStream::ALevel);
    }
}
