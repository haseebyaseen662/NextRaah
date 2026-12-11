<?php

namespace App\Http\Controllers;

use App\Models\AdmissionEvent;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DatesController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $universities = $user->dreamUniversities()->with('campuses')->get()->keyBy('id');
        $today = today()->toDateString();

        $events = AdmissionEvent::query()
            ->with('university.campuses')
            ->whereIn('university_id', $universities->keys())
            ->whereNotNull('event_date')
            ->whereDate('event_date', '>=', $today)
            ->orderBy('event_date')
            ->get()
            ->filter(function (AdmissionEvent $event) use ($universities, $user) {
                $university = $universities->get($event->university_id);

                return $university !== null
                    && $event->isStudentActionable($university, $user->targetAdmissionLevel());
            })
            ->values();

        return view('dates.index', [
            'events' => $events,
            'universities' => $universities,
        ]);
    }
}
