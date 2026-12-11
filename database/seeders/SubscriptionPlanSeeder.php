<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'monthly_alert',
                'name' => 'Monthly Alert',
                'price_pkr' => 499,
                'duration_days' => 30,
                'max_universities' => 5,
                'includes_dream_reminders' => false,
                'is_active' => true,
            ],
            [
                'code' => 'admission_season_pass',
                'name' => 'Admission Season Pass',
                'price_pkr' => 1499,
                'duration_days' => 120,
                'max_universities' => null,
                'includes_dream_reminders' => true,
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(
                ['code' => $plan['code']],
                $plan,
            );
        }
    }
}
