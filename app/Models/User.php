<?php

namespace App\Models;

use App\Enums\AdmissionLevel;
use App\Enums\EducationStream;
use App\Enums\InterestTrack;
use App\Enums\SubscriptionStatus;
use App\Services\SubscriptionEntitlementService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'avatar_path',
    'password',
    'email_alerts_enabled',
    'in_app_alerts_enabled',
    'education_stream',
    'interest_track',
    'preferred_test_names',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const FREE_DREAM_UNIVERSITY_LIMIT = 1;

    public const PAID_DREAM_UNIVERSITY_FALLBACK_LIMIT = 99;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'dream_selection_locked_at' => 'datetime',
            'email_alerts_enabled' => 'boolean',
            'in_app_alerts_enabled' => 'boolean',
            'education_stream' => EducationStream::class,
            'interest_track' => InterestTrack::class,
            'preferred_test_names' => 'array',
        ];
    }

    public function dreamUniversities(): BelongsToMany
    {
        return $this->belongsToMany(University::class, 'user_dream_university')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    public function alertReads(): HasMany
    {
        return $this->hasMany(UserAlertRead::class);
    }

    public function hasEducationProfile(): bool
    {
        // Stream selection was removed; dream onboarding no longer depends on it.
        return true;
    }

    public function avatarUrl(): ?string
    {
        if ($this->avatar_path === null || $this->avatar_path === '') {
            return null;
        }

        return asset('storage/'.$this->avatar_path);
    }

    /**
     * All onboarding streams are pre-university, so students only care about undergrad dates.
     */
    public function targetAdmissionLevel(): AdmissionLevel
    {
        return AdmissionLevel::Undergraduate;
    }

    public function hasLockedDreamSelection(): bool
    {
        return $this->dream_selection_locked_at !== null;
    }

    public function dreamUniversityLimit(): int
    {
        return app(SubscriptionEntitlementService::class)->dreamLimitForUser($this);
    }

    public function canEditDreamSelection(): bool
    {
        if (! $this->hasLockedDreamSelection()) {
            return true;
        }

        return app(SubscriptionEntitlementService::class)->canChangeDreams($this);
    }

    public function canChangeDreamSelection(): bool
    {
        return $this->canEditDreamSelection();
    }

    public function homeRouteName(): string
    {
        if (! $this->hasLockedDreamSelection()) {
            return 'onboarding';
        }

        return 'dashboard';
    }

    /**
     * @return list<int>
     */
    public function dreamUniversityIds(): array
    {
        return $this->dreamUniversities()->pluck('universities.id')->map(fn ($id) => (int) $id)->all();
    }

    public function activeWebSubscriptions(): HasMany
    {
        return $this->subscriptions()
            ->where('status', SubscriptionStatus::Active)
            ->where(function ($query) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            });
    }
}
