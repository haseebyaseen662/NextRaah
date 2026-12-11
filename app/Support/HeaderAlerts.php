<?php

namespace App\Support;

use App\Enums\AdmissionEventStatus;
use App\Enums\AdmissionEventType;
use App\Models\AdmissionEvent;
use App\Models\User;
use App\Models\UserAlertRead;
use Illuminate\Support\Collection;

final class HeaderAlerts
{
    /**
     * @return Collection<int, array{id: int, title: string, university: string, date_label: string|null, href: string, unread: bool}>
     */
    public static function forUser(User $user, int $limit = 5): Collection
    {
        if (! $user->in_app_alerts_enabled) {
            return collect();
        }

        $universities = DashboardRequestCache::dreamUniversities($user)->keyBy('id');
        $today = today()->startOfDay();

        if ($universities->isEmpty()) {
            return collect();
        }

        $readIds = UserAlertRead::query()
            ->where('user_id', $user->id)
            ->pluck('admission_event_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return AdmissionEvent::query()
            ->with('university:id,name')
            ->whereIn('university_id', $universities->keys())
            ->whereNotNull('event_date')
            ->whereDate('event_date', '>=', $today)
            ->orderBy('event_date')
            ->limit(20)
            ->get()
            ->filter(function (AdmissionEvent $event) use ($universities, $user) {
                $university = $universities->get($event->university_id);

                return $university !== null
                    && $event->isStudentActionable($university, $user->targetAdmissionLevel());
            })
            ->take($limit)
            ->values()
            ->map(function (AdmissionEvent $event) use ($readIds) {
                $isAnnouncement = $event->event_type === AdmissionEventType::MeritList
                    || $event->event_type === AdmissionEventType::Other
                    || $event->status === AdmissionEventStatus::Live;

                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'university' => $event->university?->name ?? 'University',
                    'date_label' => $event->event_date?->format('d M Y'),
                    'href' => $isAnnouncement ? route('announcements') : route('dates'),
                    'unread' => ! in_array((int) $event->id, $readIds, true),
                ];
            });
    }

    public static function unreadCount(User $user): int
    {
        return self::forUser($user)->where('unread', true)->count();
    }
}
