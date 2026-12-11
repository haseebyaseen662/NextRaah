<?php

namespace App\Http\Controllers;

use App\Models\AdmissionEvent;
use App\Models\University;
use Illuminate\View\View;

class AdmissionDashboardController extends Controller
{
    public function index(): View
    {
        $today = today()->startOfDay();

        // Every catalog university gets a card, even when inactive (v1 hard
        // sources) or the scraper came back empty. Cards show a fallback
        // instead of vanishing so missing dates stay visible.
        $universities = University::query()
            ->with('campuses')
            ->withCount('events')
            ->orderBy('name')
            ->get();

        $campusCities = $universities
            ->flatMap(fn (University $university) => $university->campuses->pluck('city'))
            ->unique()
            ->sort()
            ->values();

        $events = AdmissionEvent::query()
            ->with('university')
            ->orderByRaw('event_date IS NULL')
            ->orderBy('event_date')
            ->get();

        // Dates from today onward (matching the dashboard's "Upcoming only"
        // default filter), soonest first — the flat list is date-ordered with
        // null dates last, so the first match is the next real deadline.
        $upcoming = $events->filter(
            fn (AdmissionEvent $event) => $event->event_date !== null && $event->event_date->gte($today),
        );

        return view('admissions.index', [
            'universities' => $universities,
            'campusCities' => $campusCities,
            'events' => $events,
            'eventsByUniversity' => $events->groupBy('university_id'),
            'upcomingCount' => $upcoming->count(),
            'nextEvent' => $upcoming->first(),
            'lastCheckedAt' => $universities->max('last_checked_at'),
            'today' => $today,
        ]);
    }
}
