<?php

namespace App\Services;

use App\Models\AdmissionEvent;
use App\Models\User;
use App\Support\DashboardRequestCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class BuildDashboardPayload
{
    /**
     * @return array{
     *     today: string,
     *     limit: int,
     *     locked_at: string|null,
     *     universities: list<array<string, mixed>>,
     *     summary: array<string, mixed>,
     *     upcoming: list<array<string, mixed>>
     * }
     */
    public function forUser(User $user, ?Collection $snapshotById = null): array
    {
        $today = today()->startOfDay();
        $universities = DashboardRequestCache::dreamUniversities($user);
        $universityIds = $universities->pluck('id')->all();

        $events = AdmissionEvent::query()
            ->with('university:id,name,slug')
            ->whereIn('university_id', $universityIds)
            ->orderByRaw('event_date IS NULL')
            ->orderBy('event_date')
            ->get();

        $eventsByUniversity = $events->groupBy('university_id');

        $forLevel = $user->targetAdmissionLevel();

        $mappedUniversities = $universities->map(function ($university) use ($eventsByUniversity, $snapshotById, $forLevel) {
            $snap = $snapshotById?->get($university->id, []) ?? [];
            $uniEvents = ($eventsByUniversity[$university->id] ?? collect())
                ->filter(fn (AdmissionEvent $event) => $event->isStudentActionable($university, $forLevel))
                ->values()
                ->map(fn (AdmissionEvent $event) => $this->mapEvent($event, $university))
                ->all();

            return [
                'id' => $university->id,
                'slug' => $university->slug,
                'name' => $university->name,
                'full_name' => $university->fullName(),
                'test_name' => $university->test_name,
                'logo_url' => $university->logoUrl(),
                'initials' => $university->initials(),
                'cities' => $university->campusCities(),
                'last_checked_at' => $snap['last_checked_at']
                    ?? optional($university->last_checked_at)?->toIso8601String(),
                'last_scrape_status' => $snap['last_scrape_status']
                    ?? $university->last_scrape_status,
                'events_count' => count($uniEvents),
                'events' => $uniEvents,
            ];
        })->values();

        $actionable = $mappedUniversities->flatMap(fn (array $university) => collect($university['events'])->map(
            fn (array $event) => $event + [
                'university_name' => $university['name'],
                'university_initials' => $university['initials'],
            ],
        ));

        $upcoming = $actionable
            ->filter(fn (array $event) => ($event['event_date'] ?? null) !== null && $event['event_date'] >= $today->toDateString())
            ->sortBy('event_date')
            ->values();

        $nextEvent = $upcoming->first();
        $lastCheckedAt = $mappedUniversities
            ->pluck('last_checked_at')
            ->filter()
            ->sortDesc()
            ->first();

        return [
            'today' => $today->toDateString(),
            'limit' => $user->dreamUniversityLimit(),
            'locked_at' => optional($user->dream_selection_locked_at)?->toIso8601String(),
            'universities' => $mappedUniversities->all(),
            'upcoming' => $upcoming->all(),
            'summary' => [
                'dream_count' => $mappedUniversities->count(),
                'events_count' => $actionable->count(),
                'dated_events_count' => $actionable->whereNotNull('event_date')->count(),
                'upcoming_count' => $upcoming->count(),
                'next_deadline_label' => isset($nextEvent['event_date'])
                    ? Carbon::parse($nextEvent['event_date'])->format('d M')
                    : null,
                'next_deadline_detail' => $nextEvent
                    ? ($nextEvent['university_name'].' · '.$nextEvent['title'])
                    : null,
                'last_checked_at' => $lastCheckedAt,
                'last_checked_human' => $lastCheckedAt
                    ? Carbon::parse($lastCheckedAt)->diffForHumans()
                    : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEvent(AdmissionEvent $event, mixed $university): array
    {
        $parts = $event->dateParts();

        return [
            'id' => $event->id,
            'event_type' => $event->event_type->value,
            'title' => $event->displayTitle($university),
            'city' => $event->resolvedCampusCity($university),
            'campus_label' => $event->resolvedCampusLabel($university),
            'admission_level_label' => $event->admissionLevelLabel(),
            'event_date' => optional($event->event_date)?->toDateString(),
            'date_day' => $parts['day'] ?? null,
            'date_month' => $parts['month'] ?? null,
            'date_year' => $parts['year'] ?? null,
            'status' => $event->status->value,
            'source_url' => $event->source_url,
        ];
    }
}
