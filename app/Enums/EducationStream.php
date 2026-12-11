<?php

namespace App\Enums;

enum EducationStream: string
{
    case ALevel = 'a_level';
    case Fsc = 'fsc';
    /** @deprecated Kept for existing profiles; not shown in stream picker. */
    case FscPreMedical = 'fsc_pre_medical';
    /** @deprecated Kept for existing profiles; not shown in stream picker. */
    case FscPreEngineering = 'fsc_pre_engineering';
    case Ics = 'ics';
    case Icom = 'icom';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ALevel => 'A Level',
            self::Fsc, self::FscPreEngineering, self::FscPreMedical => 'FSC',
            self::Ics => 'ICS',
            self::Icom => 'ICOM',
            self::Other => 'Other',
        };
    }

    public function needsInterestTrackChoice(): bool
    {
        return match ($this) {
            self::ALevel, self::Other => true,
            default => false,
        };
    }

    /**
     * Streams offered on the onboarding picker (legacy FSC splits are hidden).
     *
     * @return list<self>
     */
    public static function selectableCases(): array
    {
        return [
            self::Fsc,
            self::Ics,
            self::Icom,
            self::ALevel,
            self::Other,
        ];
    }
}
