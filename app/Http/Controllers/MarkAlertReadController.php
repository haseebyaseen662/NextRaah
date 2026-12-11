<?php

namespace App\Http\Controllers;

use App\Models\AdmissionEvent;
use App\Models\UserAlertRead;
use App\Support\HeaderAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarkAlertReadController extends Controller
{
    public function __invoke(Request $request, AdmissionEvent $event): JsonResponse
    {
        $user = $request->user();

        if (! in_array((int) $event->university_id, $user->dreamUniversityIds(), true)) {
            abort(404);
        }

        UserAlertRead::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'admission_event_id' => $event->id,
            ],
            [
                'read_at' => now(),
            ],
        );

        return response()->json([
            'ok' => true,
            'unread_count' => HeaderAlerts::unreadCount($user),
        ]);
    }
}
