<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Models\University;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DreamUniversitiesController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $canEdit = $user->canEditDreamSelection();
        $suggested = collect();

        if ($canEdit) {
            $suggested = University::query()
                ->with('campuses')
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        }

        return view('dreams', [
            'universities' => $user->dreamUniversities()->with('campuses')->get(),
            'suggested' => $suggested,
            'lockedAt' => $user->dream_selection_locked_at,
            'limit' => $user->dreamUniversityLimit(),
            'canEdit' => $canEdit,
            'hasPaidPlan' => $user->activeWebSubscriptions()->exists(),
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('price_pkr')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->canChangeDreamSelection()) {
            throw ValidationException::withMessages([
                'university_ids' => 'Upgrade your plan to change dream universities.',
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

        return redirect()->route('dreams')
            ->with('status', 'Dream universities updated.');
    }
}
