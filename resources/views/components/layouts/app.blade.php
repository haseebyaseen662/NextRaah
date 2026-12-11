@props([
    'title' => 'Dashboard',
    'subtitle' => null,
    'showPageHeader' => true,
])

@php
    $navItems = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'grid-alt', 'match' => 'dashboard'],
        ['label' => 'Dates', 'route' => 'dates', 'icon' => 'calendar', 'match' => 'dates'],
        ['label' => 'Announcement', 'route' => 'announcements', 'icon' => 'news', 'match' => 'announcements'],
        ['label' => 'Account', 'route' => 'account.edit', 'icon' => 'user', 'match' => 'account.*'],
        ['label' => 'Help Center', 'route' => 'help', 'icon' => 'help-circle', 'match' => 'help'],
    ];
    $dashboardUrl = route('dashboard');
    $appShellData = [
        'dashboardUrl' => $dashboardUrl,
        'markReadUrlTemplate' => route('alerts.read', ['event' => '__ID__']),
        'alerts' => ($headerAlerts ?? collect())->values(),
        'unreadCount' => (int) ($headerUnreadCount ?? 0),
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background text-foreground antialiased">
    <script type="application/json" id="app-shell-data">{!! json_encode($appShellData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <div
        class="min-h-screen lg:flex"
        x-data="appShell"
        @keydown.escape.window="sidebarOpen = false; alertsOpen = false; profileOpen = false"
    >
        {{-- Mobile overlay --}}
        <div
            x-show="sidebarOpen"
            x-transition.opacity
            x-cloak
            class="fixed inset-0 z-40 bg-zinc-900/40 lg:hidden"
            @click="closeSidebar()"
        ></div>

        {{-- Sidebar --}}
        <aside
            class="fixed inset-y-0 left-0 z-50 flex h-dvh max-h-dvh w-64 flex-col overflow-hidden border-r border-border bg-card transition-transform duration-200 lg:sticky lg:top-0 lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
        >
            <div class="flex h-[4.5rem] shrink-0 items-center gap-2.5 border-b border-border px-4">
                <a href="{{ route('dashboard') }}" class="min-w-0">
                    <img src="{{ asset('images/Web-Logo.png') }}" alt="NextRaah" class="h-14 w-auto object-contain">
                </a>
                <button
                    type="button"
                    class="ml-auto inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-muted lg:hidden"
                    @click="closeSidebar()"
                    aria-label="Close menu"
                >
                    <x-icon name="x" class="text-lg" />
                </button>
            </div>

            <nav class="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto p-2.5">
                @foreach ($navItems as $item)
                    <a
                        href="{{ route($item['route']) }}"
                        @click="closeSidebar()"
                        @class([
                            'group inline-flex min-h-10 items-center gap-3 rounded-xl px-3 py-2.5 text-[15px] font-semibold transition',
                            request()->routeIs($item['match'])
                                ? 'bg-orange-50 text-orange-700'
                                : 'text-zinc-500 hover:text-foreground',
                        ])
                    >
                        <x-icon :name="$item['icon']" @class([
                            'text-xl transition',
                            request()->routeIs($item['match'])
                                ? 'text-orange-600'
                                : 'text-zinc-400 group-hover:text-foreground',
                        ]) />
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="shrink-0 border-t border-border p-2.5">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="group inline-flex min-h-10 w-full items-center gap-3 rounded-xl px-3 py-2.5 text-[15px] font-semibold text-zinc-500 transition hover:text-foreground"
                    >
                        <x-icon name="log-out" class="text-xl text-zinc-400 transition group-hover:text-foreground" />
                        Log out
                    </button>
                </form>
            </div>
        </aside>

        {{-- Main column --}}
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-30 border-b border-border bg-card">
                <div class="flex h-16 items-center gap-3 px-4 sm:px-6">
                    <button
                        type="button"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-border text-muted-foreground hover:bg-muted lg:hidden"
                        @click="sidebarOpen = true"
                        aria-label="Open menu"
                    >
                        <x-icon name="menu" class="text-lg" />
                    </button>

                    <label class="relative min-w-0 flex-1">
                        <span class="sr-only">Search universities or dates</span>
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-base text-zinc-400" />
                        <input
                            type="search"
                            :value="$store.shell.query"
                            @input="$store.shell.setQuery($event.target.value)"
                            @keydown.enter.prevent="submitSearch()"
                            placeholder="Search universities or dates"
                            class="h-10 w-full rounded-md border border-border bg-zinc-50 pl-9 pr-3 text-sm text-foreground placeholder:text-zinc-400 focus:border-orange-300 focus:bg-card focus:outline-none focus:ring-2 focus:ring-orange-200"
                        >
                    </label>

                    <div class="relative shrink-0">
                        <button
                            type="button"
                            class="relative inline-flex h-9 w-9 items-center justify-center rounded-md text-zinc-500 transition hover:text-foreground"
                            @click="toggleAlerts()"
                            aria-label="Notifications"
                        >
                            <x-icon name="bell" class="text-lg" />
                            <span
                                x-show="unreadCount > 0"
                                x-cloak
                                class="absolute -right-0.5 -top-0.5 inline-flex min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-bold leading-4 text-primary-foreground ring-2 ring-card"
                                x-text="unreadCount > 9 ? '9+' : unreadCount"
                            >{{ ($headerUnreadCount ?? 0) > 9 ? '9+' : (int) ($headerUnreadCount ?? 0) }}</span>
                        </button>

                        <div
                            x-show="alertsOpen"
                            x-cloak
                            x-transition
                            @click.outside="alertsOpen = false"
                            class="absolute right-0 mt-2 w-[22rem] overflow-hidden rounded-xl border border-zinc-200/80 bg-card shadow-[0_12px_40px_-12px_rgba(24,24,27,0.28)] ring-1 ring-black/5"
                        >
                            <div class="flex items-center justify-between gap-3 border-b border-border bg-zinc-50/80 px-4 py-3.5">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-foreground">Notification</p>
                                    <p class="mt-0.5 text-xs text-muted-foreground">From your dream university watchlist</p>
                                </div>
                                <template x-if="unreadCount > 0">
                                    <span
                                        class="rounded-full bg-orange-100 px-2 py-0.5 text-[10px] font-semibold tabular-nums text-orange-800"
                                        x-text="`${unreadCount} unread`"
                                    ></span>
                                </template>
                            </div>
                            <ul class="max-h-80 overflow-y-auto p-1.5">
                                <template x-if="alerts.length === 0">
                                    <li class="flex flex-col items-center gap-2 px-4 py-8 text-center">
                                        <p class="text-sm font-medium text-foreground">No notifications</p>
                                        <p class="text-xs text-muted-foreground">New dates from your watchlist will show up here.</p>
                                    </li>
                                </template>
                                <template x-for="alert in alerts" :key="alert.id">
                                    <li>
                                        <div
                                            class="flex items-start gap-2 rounded-lg px-2 py-2 transition"
                                            :class="alert.unread ? 'bg-orange-50/40' : ''"
                                        >
                                            <button
                                                type="button"
                                                class="min-w-0 flex-1 rounded-lg px-1 py-0.5 text-left transition hover:bg-orange-50/70"
                                                @click="openAlert(alert)"
                                            >
                                                <div class="flex items-start gap-3">
                                                    <span
                                                        class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full"
                                                        :class="alert.unread ? 'bg-primary' : 'bg-zinc-300'"
                                                    ></span>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-sm font-medium leading-snug text-foreground" x-text="alert.title"></p>
                                                        <p class="mt-1 text-xs text-muted-foreground" x-text="alert.university"></p>
                                                    </div>
                                                    <template x-if="alert.date_label">
                                                        <span
                                                            class="shrink-0 rounded-md border border-border bg-zinc-50 px-1.5 py-0.5 text-[10px] font-medium tabular-nums text-zinc-600"
                                                            x-text="alert.date_label"
                                                        ></span>
                                                    </template>
                                                </div>
                                            </button>
                                            <template x-if="alert.unread">
                                                <button
                                                    type="button"
                                                    class="shrink-0 rounded-md px-2 py-1 text-[11px] font-semibold text-orange-700 transition hover:bg-orange-100"
                                                    @click="markAlertRead(alert)"
                                                >
                                                    Mark read
                                                </button>
                                            </template>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>

                    <div class="relative shrink-0">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-md py-1 pl-1 pr-1.5 transition hover:bg-zinc-50 sm:pr-2.5"
                            @click="toggleProfile()"
                            :aria-expanded="profileOpen.toString()"
                            aria-label="Open profile menu"
                        >
                            @if (! empty($userAvatarUrl))
                                <img src="{{ $userAvatarUrl }}" alt="" class="h-8 w-8 rounded-full object-cover ring-1 ring-border">
                            @else
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-orange-100 text-xs font-bold text-orange-800">
                                    {{ $userInitials ?? 'U' }}
                                </span>
                            @endif
                            <span class="hidden max-w-[8rem] truncate text-xs font-medium text-foreground sm:inline">{{ auth()->user()?->name }}</span>
                            <x-icon
                                name="chevron-down"
                                class="hidden text-sm text-zinc-400 transition sm:inline"
                                x-bind:class="profileOpen && 'rotate-180'"
                            />
                        </button>

                        <div
                            x-show="profileOpen"
                            x-cloak
                            x-transition
                            @click.outside="profileOpen = false"
                            class="absolute right-0 mt-2 w-56 overflow-hidden rounded-lg border border-border bg-card shadow-lg"
                        >
                            <div class="border-b border-border px-4 py-3">
                                <p class="truncate text-sm font-semibold text-foreground">{{ auth()->user()?->name }}</p>
                                <p class="truncate text-xs text-muted-foreground">{{ auth()->user()?->email }}</p>
                            </div>
                            <div class="p-1.5">
                                <a
                                    href="{{ route('account.edit') }}"
                                    class="group flex items-center gap-2.5 rounded-md px-3 py-2.5 text-sm font-medium text-zinc-600 transition hover:text-foreground"
                                    @click="profileOpen = false"
                                >
                                    <x-icon name="user" class="text-base text-zinc-400 transition group-hover:text-foreground" />
                                    Profile
                                </a>
                                <a
                                    href="{{ route('help') }}"
                                    class="group flex items-center gap-2.5 rounded-md px-3 py-2.5 text-sm font-medium text-zinc-600 transition hover:text-foreground"
                                    @click="profileOpen = false"
                                >
                                    <x-icon name="help-circle" class="text-base text-zinc-400 transition group-hover:text-foreground" />
                                    Help Center
                                </a>
                            </div>
                            <div class="border-t border-border p-1.5">
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="group flex w-full items-center gap-2.5 rounded-md px-3 py-2.5 text-sm font-medium text-zinc-600 transition hover:text-foreground"
                                    >
                                        <x-icon name="log-out" class="text-base text-zinc-400 transition group-hover:text-foreground" />
                                        Log out
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-7xl flex-1 space-y-5 px-4 py-6 sm:px-6">
                @if ($showPageHeader)
                    <div class="leading-tight">
                        <h1 class="text-lg font-semibold tracking-tight text-foreground">{{ $title }}</h1>
                        @if ($subtitle)
                            <p class="mt-0.5 text-sm text-muted-foreground">{{ $subtitle }}</p>
                        @endif
                    </div>
                @endif

                @if (session('status'))
                    <x-ui.alert variant="success">{{ session('status') }}</x-ui.alert>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>
