<?php

namespace App\Jobs;

use App\Models\AdmissionEvent;
use App\Models\Subscriber;
use App\Models\University;
use App\Services\FcmClient;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAdmissionAlertJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $admissionEventId) {}

    public function handle(FcmClient $fcm, SubscriptionEntitlementService $entitlements): void
    {
        $event = AdmissionEvent::query()->with('university')->find($this->admissionEventId);
        if ($event === null || $event->university === null) {
            return;
        }

        $university = $event->university;
        $title = $event->title;
        $body = $university->name.': '.$event->title;

        Subscriber::query()->orderBy('id')->get()->each(function (Subscriber $subscriber) use ($fcm, $entitlements, $university, $title, $body) {
            if (! $this->matches($subscriber, $university) || ! $entitlements->hasActiveSubscription($subscriber)) {
                return;
            }

            $fcm->send($subscriber, $title, $body);
        });

        $event->forceFill(['notified_at' => now()])->save();
    }

    private function matches(Subscriber $subscriber, University $university): bool
    {
        $ids = array_map('intval', $subscriber->university_ids ?? []);
        if ($ids !== []) {
            return in_array($university->id, $ids, true);
        }

        $cities = $subscriber->cities ?? [];
        $tiers = array_map('intval', $subscriber->tiers ?? []);
        $campusCities = $university->relationLoaded('campuses')
            ? $university->campusCities()
            : $university->campuses()->pluck('city')->unique()->all();
        if ($campusCities === []) {
            $campusCities = [$university->city];
        }
        $cityMatches = $cities === [] || count(array_intersect($cities, $campusCities)) > 0;
        $tierMatches = $tiers === [] || in_array($university->tier->value, $tiers, true);

        return $cityMatches && $tierMatches;
    }
}
