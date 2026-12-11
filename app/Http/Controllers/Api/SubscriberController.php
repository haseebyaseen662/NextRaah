<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriberController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'in:android,ios'],
            'university_ids' => ['nullable', 'array'],
            'university_ids.*' => ['integer'],
            'cities' => ['nullable', 'array'],
            'cities.*' => ['string', 'max:100'],
            'tiers' => ['nullable', 'array'],
            'tiers.*' => ['integer', 'in:1,2,3'],
            'dream_university_ids' => ['nullable', 'array'],
            'dream_university_ids.*' => ['integer'],
            'reminder_lead_days' => ['nullable', 'array'],
            'reminder_lead_days.*' => ['integer', 'min:1'],
        ]);

        $attributes = $validated;
        if (! $request->exists('reminder_lead_days')) {
            unset($attributes['reminder_lead_days']);
        }

        $subscriber = Subscriber::query()->updateOrCreate(
            ['device_token' => $validated['device_token']],
            $attributes,
        );

        return response()->json($subscriber, $subscriber->wasRecentlyCreated ? 201 : 200);
    }
}
