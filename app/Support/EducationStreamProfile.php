<?php

namespace App\Support;

use App\Enums\EducationStream;
use App\Enums\InterestTrack;
use InvalidArgumentException;

final class EducationStreamProfile
{
    /**
     * @return array{interest_track: InterestTrack, preferred_test_names: list<string>, university_slugs: list<string>, clarification: string}
     */
    public static function resolve(EducationStream $stream, ?InterestTrack $interestTrack = null): array
    {
        $track = self::resolveTrack($stream, $interestTrack);

        return [
            'interest_track' => $track,
            'preferred_test_names' => self::testsForTrack($track),
            'university_slugs' => self::slugsForTrack($track),
            'clarification' => $track->clarification(),
        ];
    }

    public static function resolveTrack(EducationStream $stream, ?InterestTrack $interestTrack = null): InterestTrack
    {
        if ($stream->needsInterestTrackChoice()) {
            if ($interestTrack === null) {
                throw new InvalidArgumentException('Interest track is required for '.$stream->value);
            }

            return $interestTrack;
        }

        return match ($stream) {
            EducationStream::Fsc,
            EducationStream::FscPreEngineering => InterestTrack::Engineering,
            // Legacy Pre-Medical profiles keep the medical track (empty coverage in v1).
            EducationStream::FscPreMedical => InterestTrack::Medical,
            EducationStream::Ics => InterestTrack::Computing,
            EducationStream::Icom => InterestTrack::Business,
            default => throw new InvalidArgumentException('Interest track is required for '.$stream->value),
        };
    }

    /**
     * @return list<string>
     */
    public static function testsForTrack(InterestTrack $track): array
    {
        return match ($track) {
            InterestTrack::Engineering => [
                'NET',
                'GIKI Entry Test',
                'FAST-NUCES Entry Test',
                'PIEAS Admission Test',
            ],
            InterestTrack::Medical => [],
            InterestTrack::Computing => [
                'NET',
                'FAST-NUCES Entry Test',
                'LCAT',
                'SAT',
                'ACT',
                'IBA Aptitude Test',
            ],
            InterestTrack::Business => [
                'LCAT',
                'SAT',
                'ACT',
                'IBA Aptitude Test',
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function slugsForTrack(InterestTrack $track): array
    {
        return match ($track) {
            InterestTrack::Engineering => ['nust', 'giki', 'fast-nuces', 'pieas'],
            InterestTrack::Medical => [],
            InterestTrack::Computing => ['nust', 'fast-nuces', 'lums', 'iba'],
            InterestTrack::Business => ['lums', 'iba'],
        };
    }
}
