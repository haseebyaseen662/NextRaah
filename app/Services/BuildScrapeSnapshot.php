<?php

namespace App\Services;

use App\Models\AdmissionEvent;
use App\Models\ScrapeBatch;
use App\Models\University;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class BuildScrapeSnapshot
{
    public const CACHE_KEY = 'scrape:snapshot:v1';

    public const CACHE_STORE = 'redis';

    /**
     * @return array<string, mixed>
     */
    public function build(?ScrapeBatch $batch = null): array
    {
        $batch ??= ScrapeBatch::query()
            ->whereNotNull('finished_at')
            ->latest('finished_at')
            ->first();

        $universities = University::query()
            ->where('is_active', true)
            ->withCount('events')
            ->orderBy('name')
            ->get();

        $perUniversity = $universities->map(function (University $university) {
            return [
                'id' => $university->id,
                'slug' => $university->slug,
                'name' => $university->name,
                'last_checked_at' => optional($university->last_checked_at)?->toIso8601String(),
                'last_scrape_status' => $university->last_scrape_status,
                'last_scrape_error' => $university->last_scrape_error,
                'consecutive_scrape_failures' => (int) $university->consecutive_scrape_failures,
                'last_scrape_succeeded_at' => optional($university->last_scrape_succeeded_at)?->toIso8601String(),
                'events_count' => (int) $university->events_count,
            ];
        })->values()->all();

        return [
            'generated_at' => now()->toIso8601String(),
            'batch_id' => $batch?->id,
            'batch_status' => $batch?->status,
            'batch_finished_at' => optional($batch?->finished_at)?->toIso8601String(),
            'next_scheduled_at' => $this->nextScheduledAt()->toIso8601String(),
            'totals' => [
                'universities' => count($perUniversity),
                'events' => (int) AdmissionEvent::query()->count(),
                'succeeded_items' => (int) ($batch?->succeeded_items ?? 0),
                'failed_items' => (int) ($batch?->failed_items ?? 0),
            ],
            'universities' => $perUniversity,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function store(?ScrapeBatch $batch = null): array
    {
        $snapshot = $this->build($batch);

        try {
            $this->cache()->forever(self::CACHE_KEY, $snapshot);
        } catch (\Throwable) {
            Cache::store()->forever(self::CACHE_KEY, $snapshot);
        }

        return $snapshot;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(): ?array
    {
        try {
            $snapshot = $this->cache()->get(self::CACHE_KEY);
        } catch (\Throwable) {
            $snapshot = Cache::store()->get(self::CACHE_KEY);
        }

        return is_array($snapshot) ? $snapshot : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOrBuild(): array
    {
        return $this->get() ?? $this->store();
    }

    public function forget(): void
    {
        try {
            $this->cache()->forget(self::CACHE_KEY);
        } catch (\Throwable) {
            //
        }

        Cache::store()->forget(self::CACHE_KEY);
    }

    public function nextScheduledAt(?Carbon $from = null): Carbon
    {
        $from = ($from ?? now())->copy();
        $todayMorning = $from->copy()->setTime(7, 0);
        $todayEvening = $from->copy()->setTime(19, 0);

        if ($from->lt($todayMorning)) {
            return $todayMorning;
        }

        if ($from->lt($todayEvening)) {
            return $todayEvening;
        }

        return $from->copy()->addDay()->setTime(7, 0);
    }

    private function cache()
    {
        try {
            return Cache::store(self::CACHE_STORE);
        } catch (\Throwable) {
            return Cache::store();
        }
    }
}
