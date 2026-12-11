<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('account', [
            'user' => $user,
            'dreamUniversities' => $user->dreamUniversities()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['sometimes', 'boolean'],
            'email_alerts_enabled' => ['sometimes', 'boolean'],
            'in_app_alerts_enabled' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $avatarPath = $user->avatar_path;

        if ($request->boolean('remove_avatar')) {
            $this->deleteAvatarFile($avatarPath);
            $avatarPath = null;
        }

        if ($request->hasFile('avatar')) {
            $this->deleteAvatarFile($avatarPath);
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
        }

        $user->forceFill([
            'name' => $validated['name'],
            'avatar_path' => $avatarPath,
            'email_alerts_enabled' => $request->boolean('email_alerts_enabled'),
            'in_app_alerts_enabled' => $request->boolean('in_app_alerts_enabled'),
        ])->save();

        return back()->with('status', 'Account preferences saved.');
    }

    private function deleteAvatarFile(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
