<?php

namespace App\Http\Controllers;

use App\Models\University;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        $universities = University::query()
            ->with('campuses')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'city', 'tier', 'sector', 'test_name', 'is_active']);

        return view('onboarding', [
            'universities' => $universities,
            'limit' => $user->dreamUniversityLimit(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasLockedDreamSelection() && ! $user->canChangeDreamSelection()) {
            throw ValidationException::withMessages([
                'university_ids' => 'Your free dream university is locked. Upgrade your plan to change it.',
            ]);
        }

        $limit = $user->dreamUniversityLimit();

        $validated = $request->validate([
            'university_ids' => ['required', 'array', 'min:1', 'max:'.$limit],
            'university_ids.*' => ['integer', 'distinct', 'exists:universities,id'],
        ]);

        $activeIds = University::query()
            ->whereIn('id', $validated['university_ids'])
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($activeIds) !== count($validated['university_ids'])) {
            throw ValidationException::withMessages([
                'university_ids' => 'Choose universities from the active catalogue.',
            ]);
        }

        DB::transaction(function () use ($user, $activeIds) {
            $user->dreamUniversities()->sync($activeIds);
            $user->forceFill([
                'dream_selection_locked_at' => now(),
            ])->save();
        });

        $count = count($activeIds);

        return redirect()->route('dashboard')
            ->with(
                'status',
                $count === 1
                    ? 'Your dream university is locked. Free plan selections cannot be changed until you upgrade.'
                    : 'Your '.$count.' dream universities are locked.'
            );
    }
}
