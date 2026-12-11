<?php

namespace App\Models;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\AdmissionLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionEvent extends Model
{
    protected $fillable = [
        'university_id',
        'event_type',
        'admission_level',
        'campus_city',
        'campus_name',
        'title',
        'event_date',
        'status',
        'source_url',
        'fingerprint',
        'notified_at',
    ];

    /**
     * Titles too vague for a student to act on (no test/programme identity).
     *
     * @var list<string>
     */
    private const GENERIC_TITLES = [
        'entry test',
        'admission event',
        'admission test',
        'registration',
        'registration open',
        'registration deadline',
        'merit list',
        'deadline',
        'test',
        'exam',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => AdmissionEventType::class,
            'admission_level' => AdmissionLevel::class,
            'status' => AdmissionEventStatus::class,
            'event_date' => 'date',
            'notified_at' => 'datetime',
        ];
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function sentReminders(): HasMany
    {
        return $this->hasMany(SentReminder::class);
    }

    /**
     * Title for UI: campuses are filters under a university, never event entities.
     * Strip scraped phrases like "All campuses" and city suffixes (city is a badge).
     */
    public function displayTitle(?University $university = null): string
    {
        $title = trim((string) $this->title);
        $title = preg_replace(
            '/\s*[-–—|:]\s*all\s+campuses?\b/iu',
            '',
            $title,
        ) ?? $title;
        $title = preg_replace(
            '/\s*\(\s*all\s+campuses?\s*\)/iu',
            '',
            $title,
        ) ?? $title;
        $title = preg_replace(
            '/\ball\s+campuses?\b/iu',
            '',
            $title,
        ) ?? $title;

        $campus = $this->resolvedCampus($university);
        foreach (array_filter([$campus['name'] ?? null, $campus['city'] ?? null]) as $piece) {
            $quoted = preg_quote($piece, '/');
            $title = preg_replace('/\s*[-–—|:]\s*'.$quoted.'\b/iu', '', $title) ?? $title;
            $title = preg_replace('/\s*\(\s*'.$quoted.'\s*\)/iu', '', $title) ?? $title;
            $title = preg_replace('/\b'.$quoted.'\b/iu', '', $title) ?? $title;
        }

        $title = preg_replace('/\s{2,}/', ' ', $title) ?? $title;
        $title = trim($title, " \t\n\r\0\x0B-–—|:");

        return $title !== '' ? $title : 'Admission event';
    }

    public function admissionLevelLabel(): ?string
    {
        return $this->effectiveAdmissionLevel()?->label();
    }

    /**
     * Prefer stored level; otherwise infer from common Pakistani test/programme cues in the title.
     */
    public function effectiveAdmissionLevel(): ?AdmissionLevel
    {
        if ($this->admission_level !== null) {
            return $this->admission_level;
        }

        $title = mb_strtolower((string) $this->title);

        if (preg_match('/\b(phd|doctoral|doctorate)\b/u', $title) === 1) {
            return AdmissionLevel::Phd;
        }

        if (preg_match('/\b(gmat|gre|gat|hat|mba|mphil|msc|m\.?s\.?|masters?|postgraduate|pg)\b/u', $title) === 1) {
            return AdmissionLevel::Masters;
        }

        if (preg_match('/\b(net|ecat|lcat|nat|mdcat|bs\b|bsc|bba|undergrad|undergraduate|bachelor)\b/u', $title) === 1) {
            return AdmissionLevel::Undergraduate;
        }

        return null;
    }

    /**
     * @return array{day: string, month: string, year: string}|null
     */
    public function dateParts(): ?array
    {
        if ($this->event_date === null) {
            return null;
        }

        return [
            'day' => $this->event_date->format('d'),
            'month' => $this->event_date->format('M'),
            'year' => $this->event_date->format('Y'),
        ];
    }

    /**
     * @return array{name: ?string, city: string}|null
     */
    public function resolvedCampus(?University $university = null): ?array
    {
        $university ??= $this->relationLoaded('university')
            ? $this->university
            : $this->university()->with('campuses')->first();

        if ($university === null) {
            return null;
        }

        if (! $university->relationLoaded('campuses')) {
            $university->load('campuses');
        }

        $storedCity = trim((string) ($this->campus_city ?? ''));
        $storedName = trim((string) ($this->campus_name ?? ''));
        if ($storedCity !== '') {
            if ($storedName === '') {
                $storedName = $this->campusNameForCity($university, $storedCity) ?? '';
            }

            return [
                'name' => $storedName !== '' ? $storedName : null,
                'city' => $storedCity,
            ];
        }

        $haystack = mb_strtolower(trim($this->title.' '.$storedName.' '.$storedCity));

        foreach ($university->campuses as $campus) {
            $city = trim((string) $campus->city);
            $name = trim((string) $campus->name);

            if ($name !== '' && mb_strlen($name) >= 3 && str_contains($haystack, mb_strtolower($name))) {
                return ['name' => $name, 'city' => $city !== '' ? $city : $name];
            }

            if ($city !== '' && str_contains($haystack, mb_strtolower($city))) {
                return [
                    'name' => $this->campusNameForCity($university, $city),
                    'city' => $city,
                ];
            }
        }

        if (preg_match('/\ball\s+campuses?\b/iu', (string) $this->title) === 1) {
            return null;
        }

        $cities = $university->campusCities();
        if (count($cities) === 1) {
            $city = $cities[0];

            return [
                'name' => $this->campusNameForCity($university, $city),
                'city' => $city,
            ];
        }

        return null;
    }

    public function resolvedCampusCity(?University $university = null): ?string
    {
        return $this->resolvedCampus($university)['city'] ?? null;
    }

    public function resolvedCampusLabel(?University $university = null): ?string
    {
        $campus = $this->resolvedCampus($university);
        if ($campus === null) {
            return null;
        }

        if (! empty($campus['name']) && mb_strtolower($campus['name']) !== mb_strtolower($campus['city'])) {
            return $campus['name'].' · '.$campus['city'];
        }

        return $campus['city'];
    }

    public function hasCampusCity(?University $university = null): bool
    {
        return $this->resolvedCampusCity($university) !== null;
    }

    /**
     * Show only dated events a student can place: specific test/programme + campus/city.
     * When $forLevel is set (ICS / FSC / A Level → undergraduate), hide other programme levels.
     */
    public function isStudentActionable(?University $university = null, ?AdmissionLevel $forLevel = null): bool
    {
        if ($this->event_date === null || ! $this->hasCampusCity($university)) {
            return false;
        }

        $title = mb_strtolower($this->displayTitle($university));
        $generic = in_array($title, self::GENERIC_TITLES, true);
        $eventLevel = $this->effectiveAdmissionLevel();

        if ($generic && $eventLevel === null) {
            return false;
        }

        if ($forLevel !== null && $eventLevel !== null && $eventLevel !== $forLevel) {
            return false;
        }

        return true;
    }

    private function campusNameForCity(University $university, string $city): ?string
    {
        $matches = $university->campuses
            ->filter(fn (Campus $campus) => strcasecmp((string) $campus->city, $city) === 0)
            ->values();

        if ($matches->count() === 1) {
            return $matches->first()->name;
        }

        return null;
    }
}
