<?php

namespace Tests\Feature;

use App\Models\Subscriber;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriberApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_subscriber_is_upserted_with_dream_universities(): void
    {
        $nust = University::query()->where('slug', 'nust')->firstOrFail();
        $lums = University::query()->where('slug', 'lums')->firstOrFail();

        $created = $this->postJson('/api/v1/subscribers', [
            'device_token' => 'device-1',
            'platform' => 'android',
            'university_ids' => [$nust->id],
            'cities' => ['Islamabad'],
            'tiers' => [1],
            'dream_university_ids' => [$lums->id],
        ])->assertCreated();

        $created->assertJsonPath('device_token', 'device-1');
        $created->assertJsonPath('reminder_lead_days', [7, 2, 1]);
        $created->assertJsonPath('dream_university_ids', [$lums->id]);

        $this->postJson('/api/v1/subscribers', [
            'device_token' => 'device-1',
            'platform' => 'ios',
            'dream_university_ids' => [$nust->id, $lums->id],
            'reminder_lead_days' => [7, 2, 1],
        ])->assertOk()
            ->assertJsonPath('platform', 'ios')
            ->assertJsonPath('dream_university_ids', [$nust->id, $lums->id]);

        $this->assertSame(1, Subscriber::query()->count());
    }
}
