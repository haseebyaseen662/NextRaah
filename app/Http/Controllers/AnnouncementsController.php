<?php

namespace App\Http\Controllers;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Models\AdmissionEvent;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $universities = $user->dreamUniversities()->with('campuses')->get()->keyBy('id');

        $events = AdmissionEvent::query()
            ->with('university.campuses')
            ->whereIn('university_id', $universities->keys())
            ->where(function ($query) {
                $query->whereIn('event_type', [
                    AdmissionEventType::MeritList,
                    AdmissionEventType::Other,
                ])->orWhere('status', AdmissionEventStatus::Live);
            })
            ->orderByRaw('event_date IS NULL')
            ->orderByDesc('event_date')
            ->get()
            ->filter(function (AdmissionEvent $event) use ($universities, $user) {
                $university = $universities->get($event->university_id);

                return $university !== null
                    && $event->isStudentActionable($university, $user->targetAdmissionLevel());
            })
            ->values();

        return view('announcements.index', [
            'events' => $events,
            'universities' => $universities,
        ]);
    }
}
