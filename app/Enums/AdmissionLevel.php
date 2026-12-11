<?php

namespace App\Enums;

enum AdmissionLevel: string
{
    case Undergraduate = 'undergraduate';
    case Masters = 'masters';
    case Phd = 'phd';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Undergraduate => 'Undergraduate',
            self::Masters => 'Masters',
            self::Phd => 'PhD',
            self::Other => 'Other programme',
        };
    }
}
