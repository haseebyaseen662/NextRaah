<?php

namespace App\Models;

use App\Enums\UniversitySector;
use App\Enums\UniversityTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class University extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'tier',
        'city',
        'sector',
        'test_name',
        'official_url',
        'content_hash',
        'last_checked_at',
        'last_scrape_status',
        'last_scrape_error',
        'consecutive_scrape_failures',
        'last_scrape_succeeded_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'tier' => UniversityTier::class,
            'sector' => UniversitySector::class,
            'last_checked_at' => 'datetime',
            'last_scrape_succeeded_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(AdmissionEvent::class);
    }

    public function scrapeBatchItems(): HasMany
    {
        return $this->hasMany(ScrapeBatchItem::class);
    }

    public function recordScrapeSuccess(): void
    {
        $this->forceFill([
            'last_scrape_status' => ScrapeBatchItem::STATUS_SUCCEEDED,
            'last_scrape_error' => null,
            'consecutive_scrape_failures' => 0,
            'last_scrape_succeeded_at' => now(),
        ])->save();
    }

    public function recordScrapeFailure(?string $error): void
    {
        $this->forceFill([
            'last_scrape_status' => ScrapeBatchItem::STATUS_FAILED,
            'last_scrape_error' => $error,
            'consecutive_scrape_failures' => $this->consecutive_scrape_failures + 1,
        ])->save();
    }

    public function campuses(): HasMany
    {
        return $this->hasMany(Campus::class)->orderBy('city')->orderBy('name');
    }

    /**
     * Filter universities that have at least one campus in the given city.
     * Campuses are never separate entities — city is only a filter dimension.
     */
    public function scopeWithCampusInCity(Builder $query, string $city): Builder
    {
        return $query->whereHas('campuses', fn (Builder $campuses) => $campuses->where('city', $city));
    }

    /**
     * @return list<string>
     */
    public function campusCities(): array
    {
        return $this->campuses
            ->pluck('city')
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function campusesSummary(): string
    {
        if ($this->campuses->isEmpty()) {
            return $this->city;
        }

        return $this->campuses
            ->map(fn (Campus $campus) => $campus->name.' ('.$campus->city.')')
            ->implode(' · ');
    }

    public function fullName(): ?string
    {
        return match ($this->slug) {
            'lums' => 'Lahore University of Management Sciences',
            'nust' => 'National University of Sciences and Technology',
            'fast-nuces' => 'National University of Computer and Emerging Sciences',
            'iba' => 'Institute of Business Administration',
            'giki' => 'Ghulam Ishaq Khan Institute of Engineering Sciences and Technology',
            'pieas' => 'Pakistan Institute of Engineering and Applied Sciences',
            default => null,
        };
    }

    public function logoUrl(): ?string
    {
        $relative = 'images/uni-logos/'.$this->slug.'.png';

        return is_file(public_path($relative)) ? asset($relative) : null;
    }

    public function initials(): string
    {
        $letters = preg_replace('/[^A-Za-z]/', '', $this->name) ?: 'UN';

        return mb_strtoupper(mb_substr($letters, 0, 2));
    }
}
