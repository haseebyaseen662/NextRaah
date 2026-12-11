<?php

namespace Database\Factories;

use App\Enums\EducationStream;
use App\Enums\InterestTrack;
use App\Models\User;
use App\Support\EducationStreamProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'dream_selection_locked_at' => null,
            'email_alerts_enabled' => true,
            'in_app_alerts_enabled' => true,
            'education_stream' => null,
            'interest_track' => null,
            'preferred_test_names' => null,
        ];
    }

    public function withEducation(EducationStream $stream = EducationStream::Fsc, ?InterestTrack $track = null): static
    {
        return $this->state(function () use ($stream, $track) {
            $profile = EducationStreamProfile::resolve($stream, $track);

            return [
                'education_stream' => $stream,
                'interest_track' => $profile['interest_track'],
                'preferred_test_names' => $profile['preferred_test_names'],
            ];
        });
    }

    public function withLockedDreams(): static
    {
        return $this->state(function (array $attributes) {
            $state = [
                'dream_selection_locked_at' => now(),
            ];

            if (($attributes['education_stream'] ?? null) === null) {
                $profile = EducationStreamProfile::resolve(EducationStream::Fsc);
                $state['education_stream'] = EducationStream::Fsc;
                $state['interest_track'] = $profile['interest_track'];
                $state['preferred_test_names'] = $profile['preferred_test_names'];
            }

            return $state;
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
