<?php

namespace App\Http\Controllers\Api;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Enums\AdmissionLevel;
use App\Http\Controllers\Controller;
use App\Jobs\SendAdmissionAlertJob;
use App\Models\AdmissionEvent;
use App\Models\University;
use App\Support\EventFingerprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InternalIngestController extends Controller
{
    public function targets(): JsonResponse
    {
        $universities = University::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'official_url', 'content_hash']);

        return response()->json($universities);
    }

    public function ingest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'university_id' => ['required', 'integer', 'exists:universities,id'],
            'new_content_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/i'],
            'events' => ['present', 'array'],
            'events.*.event_type' => ['required', Rule::enum(AdmissionEventType::class)],
            'events.*.admission_level' => ['nullable', Rule::enum(AdmissionLevel::class)],
            'events.*.campus_city' => ['nullable', 'string', 'max:120'],
            'events.*.campus_name' => ['nullable', 'string', 'max:120'],
            'events.*.title' => ['required', 'string', 'max:255'],
            'events.*.date' => ['nullable', 'date'],
            'events.*.status' => ['required', Rule::enum(AdmissionEventStatus::class)],
            'events.*.source_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $university = University::query()->findOrFail($validated['university_id']);
        $university->forceFill([
            'content_hash' => strtolower($validated['new_content_hash']),
            'last_checked_at' => now(),
        ])->save();

        $created = 0;
        foreach ($validated['events'] as $incoming) {
            $date = isset($incoming['date']) && $incoming['date'] !== null
                ? date('Y-m-d', strtotime((string) $incoming['date']))
                : null;
            $sourceUrl = $incoming['source_url'] ?? $university->official_url;
            $admissionLevel = $incoming['admission_level'] ?? null;
            $campusCity = isset($incoming['campus_city']) ? trim((string) $incoming['campus_city']) : null;
            $campusName = isset($incoming['campus_name']) ? trim((string) $incoming['campus_name']) : null;
            $campusCity = $campusCity !== '' ? $campusCity : null;
            $campusName = $campusName !== '' ? $campusName : null;
            $fingerprint = EventFingerprint::make(
                $university->id,
                $incoming['event_type'],
                $incoming['title'],
                $date,
                $sourceUrl,
                $admissionLevel,
                $campusCity,
                $campusName,
            );

            $event = AdmissionEvent::query()->updateOrCreate(
                ['fingerprint' => $fingerprint],
                [
                    'university_id' => $university->id,
                    'event_type' => $incoming['event_type'],
                    'admission_level' => $admissionLevel,
                    'campus_city' => $campusCity,
                    'campus_name' => $campusName,
                    'title' => $incoming['title'],
                    'event_date' => $date,
                    'status' => $incoming['status'],
                    'source_url' => $sourceUrl,
                ],
            );

            if ($event->wasRecentlyCreated) {
                SendAdmissionAlertJob::dispatch($event->id);
                $created++;
            }
        }

        return response()->json([
            'ok' => true,
            'created' => $created,
        ]);
    }
}
