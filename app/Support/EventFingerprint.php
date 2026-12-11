<?php

namespace App\Support;

use Illuminate\Support\Str;

class EventFingerprint
{
    public static function make(
        int $universityId,
        string $eventType,
        string $title,
        ?string $date,
        string $sourceUrl,
        ?string $admissionLevel = null,
        ?string $campusCity = null,
        ?string $campusName = null,
    ): string {
        return hash('sha256', implode('|', [
            $universityId,
            $eventType,
            Str::lower(trim($title)),
            $date ?? '',
            $sourceUrl,
            $admissionLevel ?? '',
            Str::lower(trim((string) $campusCity)),
            Str::lower(trim((string) $campusName)),
        ]));
    }
}
