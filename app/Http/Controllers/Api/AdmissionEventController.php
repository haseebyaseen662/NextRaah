<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdmissionEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdmissionEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $events = AdmissionEvent::query()
            ->with('university')
            ->when($request->filled('university_id'), fn ($query) => $query->where('university_id', $request->integer('university_id')))
            ->when($request->filled('event_type'), fn ($query) => $query->where('event_type', $request->string('event_type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('city') || $request->filled('tier'), function ($query) use ($request) {
                $query->whereHas('university', function ($university) use ($request) {
                    $university
                        ->when(
                            $request->filled('city'),
                            fn ($inner) => $inner->withCampusInCity($request->string('city')->toString()),
                        )
                        ->when($request->filled('tier'), fn ($inner) => $inner->where('tier', $request->integer('tier')));
                });
            })
            ->orderByRaw('event_date IS NULL')
            ->orderBy('event_date')
            ->get();

        return response()->json($events);
    }
}
