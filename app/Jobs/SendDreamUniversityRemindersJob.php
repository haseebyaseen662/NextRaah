<?php

namespace App\Jobs;

use App\Enums\AdmissionEventType;
use App\Models\AdmissionEvent;
use App\Models\SentReminder;
use App\Models\Subscriber;
use App\Services\FcmClient;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

class SendDreamUniversityRemindersJob
{
    use Queueable;

    public function handle(FcmClient $fcm, SubscriptionEntitlementService $entitlements): void
    {
        $events = AdmissionEvent::query()
            ->with('university')
            ->whereIn('event_type', [
                AdmissionEventType::RegistrationDeadline,
                AdmissionEventType::EntryTest,
                AdmissionEventType::MeritList,
            ])
            ->whereNotNull('event_date')
            ->whereDate('event_date', '>=', today()->toDateString())
            ->get();

        Subscriber::query()->orderBy('id')->get()->each(function (Subscriber $subscriber) use ($events, $fcm, $entitlements) {
            if (! $entitlements->canUseDreamReminders($subscriber)) {
                return;
            }

            $dreamIds = array_map('intval', $subscriber->dream_university_ids ?? []);
            if ($dreamIds === []) {
                return;
            }

            $leadDays = $subscriber->reminder_lead_days ?: [7, 2, 1];
            $leadDays = array_map('intval', $leadDays);

            foreach ($events as $event) {
                if (! in_array($event->university_id, $dreamIds, true)) {
                    continue;
                }

                $daysUntil = $this->daysUntil($event);
                if (! in_array($daysUntil, $leadDays, true)) {
                    continue;
                }

                $reminder = SentReminder::query()->firstOrCreate(
                    [
                        'subscriber_id' => $subscriber->id,
                        'admission_event_id' => $event->id,
                        'lead_days' => $daysUntil,
                    ],
                    ['sent_at' => now()],
                );

                if (! $reminder->wasRecentlyCreated) {
                    continue;
                }

                $fcm->send(
                    $subscriber,
                    'Dream university reminder',
                    $event->university->name.': '.$event->title.' in '.$daysUntil.' days',
                );
            }
        });
    }

    private function daysUntil(AdmissionEvent $event): int
    {
        return (int) today()->diffInDays(Carbon::parse($event->event_date)->startOfDay(), false);
    }
}
