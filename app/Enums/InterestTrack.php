<?php

namespace App\Enums;

enum InterestTrack: string
{
    case Engineering = 'engineering';
    case Medical = 'medical';
    case Computing = 'computing';
    case Business = 'business';

    public function label(): string
    {
        return match ($this) {
            self::Engineering => 'Engineering',
            self::Medical => 'Medical',
            self::Computing => 'Computing / IT',
            self::Business => 'Business / Commerce',
        };
    }

    public function clarification(): string
    {
        return match ($this) {
            self::Engineering => 'Undergraduate engineering programmes — we prioritise NET and peer engineering entry tests we cover.',
            self::Medical => 'Medical and dental admissions — no medical universities are covered in v1 yet.',
            self::Computing => 'Computing and IT programmes — we prioritise NET, FAST, LCAT, and IBA aptitude dates.',
            self::Business => 'Business and commerce programmes — we prioritise LCAT and IBA aptitude dates.',
        };
    }

    /**
     * Tracks offered when A Level / Other need a choice (medical has no v1 coverage).
     *
     * @return list<self>
     */
    public static function selectableCases(): array
    {
        return [
            self::Engineering,
            self::Computing,
            self::Business,
        ];
    }
}
