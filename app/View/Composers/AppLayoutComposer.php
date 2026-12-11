<?php

namespace App\View\Composers;

use App\Models\User;
use App\Support\HeaderAlerts;
use Illuminate\View\View;

class AppLayoutComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->hasLockedDreamSelection()) {
            $view->with([
                'headerAlerts' => collect(),
                'headerUnreadCount' => 0,
                'userInitials' => 'U',
                'userAvatarUrl' => $user instanceof User ? $user->avatarUrl() : null,
            ]);

            return;
        }

        $alerts = HeaderAlerts::forUser($user);

        $view->with([
            'headerAlerts' => $alerts,
            'headerUnreadCount' => $alerts->where('unread', true)->count(),
            'userInitials' => $this->initials($user->name),
            'userAvatarUrl' => $user->avatarUrl(),
        ]);
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = collect($parts)
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        return $letters !== '' ? $letters : 'U';
    }
}
