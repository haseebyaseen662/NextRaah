<?php

namespace App\Support;

use App\Models\University;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Per-request memo for dream universities shared by dashboard payload and layout composer.
 */
class DashboardRequestCache
{
    /**
     * @return Collection<int, University>
     */
    public static function dreamUniversities(User $user): Collection
    {
        $key = 'dashboard.dream_universities.'.$user->id;

        if (! request()->attributes->has($key)) {
            request()->attributes->set(
                $key,
                $user->dreamUniversities()
                    ->with('campuses')
                    ->orderBy('name')
                    ->get(),
            );
        }

        /** @var Collection<int, University> $universities */
        $universities = request()->attributes->get($key);

        return $universities;
    }
}
