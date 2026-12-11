<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Admission Dashboard · NextRaah</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background text-foreground antialiased">

    @php
        $typeStyles = [
            'registration_open' => 'bg-sky-50 text-sky-700 ring-sky-200',
            'registration_deadline' => 'bg-rose-50 text-rose-700 ring-rose-200',
            'entry_test' => 'bg-orange-50 text-orange-700 ring-orange-200',
            'merit_list' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
            'other' => 'bg-slate-100 text-muted-foreground ring-slate-200',
        ];
        $statusStyles = [
            'live' => 'bg-emerald-100 text-emerald-700 ring-emerald-200',
            'open' => 'bg-blue-50 text-blue-700 ring-blue-200',
            'upcoming' => 'bg-amber-50 text-amber-700 ring-amber-200',
            'closed' => 'bg-slate-100 text-muted-foreground ring-slate-200',
        ];
        $tierLabels = [1 => 'Tier 1', 2 => 'Tier 2', 3 => 'Tier 3'];
        $tierStyles = [
            1 => 'bg-amber-50 text-amber-700 ring-amber-200',
            2 => 'bg-sky-50 text-sky-700 ring-sky-200',
            3 => 'bg-slate-100 text-muted-foreground ring-slate-200',
        ];
        $datedEvents = $events->whereNotNull('event_date')->count();
    @endphp

    <div id="admissions-dashboard" data-today="{{ $today->toDateString() }}">

        {{-- ── Header ────────────────────────────────────────────────────── --}}
        <header class="sticky top-0 z-30 border-b border-border bg-card/90 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3">
                    <img src="{{ asset('images/logo-mark.jpg') }}" alt="" class="h-9 w-9 rounded-xl object-cover shadow-sm ring-1 ring-orange-200">
                    <div class="leading-tight">
                        <h1 class="text-sm font-semibold text-foreground sm:text-base">Admission Dashboard</h1>
                        <p class="hidden text-xs text-muted-foreground sm:block">Scraped live from official university websites</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 text-xs text-muted-foreground sm:gap-3">
                    @if ($lastCheckedAt !== null)
                        <span class="hidden items-center gap-1.5 sm:flex">
                            <span class="relative flex h-2 w-2">
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                            </span>
                            Last scraped {{ $lastCheckedAt->diffForHumans() }}
                        </span>
                    @endif
                    @auth
                        <a href="{{ auth()->user()->hasLockedDreamSelection() ? route('dashboard') : route('onboarding') }}" class="inline-flex items-center gap-1 rounded-lg bg-primary px-3 py-1.5 font-medium text-white transition hover:bg-orange-500">
                            My feed
                        </a>
                    @else
                        <a href="{{ route('register') }}" class="inline-flex items-center gap-1 rounded-lg bg-primary px-3 py-1.5 font-medium text-white transition hover:bg-orange-500">
                            Track 5 free
                        </a>
                        <a href="{{ route('login') }}" class="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-3 py-1.5 font-medium text-muted-foreground transition hover:border-orange-300 hover:text-foreground">
                            Log in
                        </a>
                    @endauth
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-3 py-1.5 font-medium text-muted-foreground transition hover:border-orange-300 hover:text-foreground">
                        Home
                    </a>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">

            <section class="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
                <div class="relative h-36 sm:h-44">
                    <img src="{{ asset('images/admissions-hero.jpg') }}" alt="" class="h-full w-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-r from-stone-950/70 via-orange-950/40 to-transparent"></div>
                    <div class="absolute inset-0 flex flex-col justify-end p-5 sm:p-6">
                        <p class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-orange-100">
                            <i class="bx bx-broadcast text-sm" aria-hidden="true"></i> Live admissions board
                        </p>
                        <p class="mt-1 text-lg font-semibold text-white sm:text-xl">Browse every monitored university</p>
                    </div>
                </div>
            </section>

            {{-- ── Stats ─────────────────────────────────────────────────── --}}
            <section aria-label="Summary statistics" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Universities</span>
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-orange-100 text-primary">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10.394 2.083a1 1 0 0 0-.788 0l-7 3a1 1 0 0 0 0 1.838L3.25 8.045a1 1 0 0 0 .623.928l5.684 1.894a1 1 0 0 0 .623 0l5.684-1.894a1 1 0 0 0 .623-.928l1.644-3.129a1 1 0 0 0 0-1.838l-7-3Z"/><path d="M3.5 12.715v3.048c0 .69.353 1.317.935 1.676l4.5 2.664a1.5 1.5 0 0 0 1.53 0l4.5-2.664A1.999 1.999 0 0 0 16.5 15.76v-3.048l-6 2-6-2Z"/></svg>
                        </span>
                    </div>
                    <p class="mt-2 text-2xl font-semibold tabular-nums text-foreground">{{ $universities->count() }}</p>
                    <p class="mt-0.5 text-xs text-muted-foreground">official sources monitored</p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Events tracked</span>
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-orange-100 text-primary">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M6 2a1 1 0 0 0-1 1v1H4a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-1V3a1 1 0 0 0-1-1H6Zm2 5a1 1 0 0 0 0 2h4a1 1 0 1 0 0-2H8Z" clip-rule="evenodd"/></svg>
                        </span>
                    </div>
                    <p class="mt-2 text-2xl font-semibold tabular-nums text-foreground">{{ $events->count() }}</p>
                    <p class="mt-0.5 text-xs text-muted-foreground">{{ $datedEvents }} with confirmed dates</p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Upcoming</span>
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-11.25a.75.75 0 0 0-1.5 0v2.5H7a.75.75 0 0 0 0 1.5h2.25v2.5a.75.75 0 0 0 1.5 0v-2.5H13a.75.75 0 0 0 0-1.5h-2.25V6.75Z" clip-rule="evenodd"/></svg>
                        </span>
                    </div>
                    <p class="mt-2 text-2xl font-semibold tabular-nums text-foreground">{{ $upcomingCount }}</p>
                    <p class="mt-0.5 text-xs text-muted-foreground">dates from today onward</p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Next deadline</span>
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-rose-50 text-rose-600">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-12a1 1 0 1 0-2 0v4a1 1 0 0 0 .293.707l2.828 2.829a1 1 0 1 0 1.415-1.415L11 9.586V6Z" clip-rule="evenodd"/></svg>
                        </span>
                    </div>
                    @if ($nextEvent !== null)
                        <p class="mt-2 text-2xl font-semibold tabular-nums text-foreground">
                            {{ $nextEvent->event_date->format('d M') }}
                        </p>
                        <p class="mt-0.5 truncate text-xs text-muted-foreground" title="{{ $nextEvent->title }}">
                            {{ $nextEvent->university->name }} · {{ $nextEvent->title }}
                        </p>
                    @else
                        <p class="mt-2 text-2xl font-semibold text-muted-foreground">—</p>
                        <p class="mt-0.5 text-xs text-muted-foreground">no future dates yet</p>
                    @endif
                </div>
            </section>

            {{-- ── Filter bar ────────────────────────────────────────────── --}}
            <section aria-label="Filters" class="rounded-2xl border border-border bg-card p-4 shadow-sm">
                <noscript>
                    <p class="mb-3 rounded-xl bg-amber-50 px-3 py-2 text-xs font-medium text-amber-700 ring-1 ring-amber-200">
                                                JavaScript is disabled — every event is shown below, without filters.
                    </p>
                </noscript>

                {{-- Row 1: search, sort, upcoming toggle, clear --}}
                <div class="flex flex-col gap-3 md:flex-row md:items-center">
                    <div class="relative flex-1">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 3.47 9.82l2.83 2.83a1 1 0 0 0 1.41-1.41l-2.83-2.83A5.5 5.5 0 0 0 9 3.5Zm-3.5 5.5a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0Z" clip-rule="evenodd"/></svg>
                        <input
                            type="search"
                            id="filter-search"
                            placeholder="Search universities, cities, tests or events…"
                            class="w-full rounded-xl border border-border bg-muted py-2.5 pl-9 pr-16 text-sm text-foreground placeholder:text-muted-foreground transition focus:border-orange-400 focus:bg-card focus:outline-none focus:ring-4 focus:ring-orange-100"
                        >
                        <kbd class="pointer-events-none absolute right-3 top-1/2 hidden -translate-y-1/2 rounded border border-border bg-card px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground sm:block">/</kbd>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <label for="filter-sort" class="sr-only">Sort</label>
                        <select id="filter-sort" class="rounded-xl border border-border bg-muted px-3 py-2.5 text-sm font-medium text-foreground transition focus:border-orange-400 focus:outline-none focus:ring-4 focus:ring-orange-100">
                            <option value="smart">Soonest first</option>
                            <option value="oldest">Chronological</option>
                            <option value="name">University A–Z</option>
                            <option value="events">Most events</option>
                        </select>

                        <label class="flex cursor-pointer items-center gap-2 select-none">
                            <input type="checkbox" id="filter-upcoming" class="peer sr-only">
                            <span class="relative h-5 w-9 rounded-full bg-slate-200 transition after:absolute after:left-0.5 after:top-0.5 after:h-4 after:w-4 after:rounded-full after:bg-card after:shadow-sm after:transition peer-checked:bg-primary peer-checked:after:translate-x-4"></span>
                            <span class="text-xs font-medium text-muted-foreground">Upcoming only</span>
                        </label>

                        <button type="button" id="clear-filters" class="rounded-xl px-3 py-2 text-xs font-semibold text-muted-foreground transition hover:bg-slate-100 hover:text-foreground" hidden>
                            Reset filters
                        </button>
                    </div>
                </div>

                {{-- Row 2: type + status chips --}}
                <div class="mt-4 flex flex-col gap-3 border-t border-slate-100 pt-4 xl:flex-row xl:items-center">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="mr-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Type</span>
                        <button type="button" data-type-chip="all" data-group="type" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">All</button>
                        <button type="button" data-type-chip="registration_open" data-group="type" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Registration open</button>
                        <button type="button" data-type-chip="registration_deadline" data-group="type" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Registration deadline</button>
                        <button type="button" data-type-chip="entry_test" data-group="type" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Entry test</button>
                        <button type="button" data-type-chip="merit_list" data-group="type" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Merit list</button>
                        <button type="button" data-type-chip="other" data-group="type" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Other</button>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 xl:ml-auto">
                        <span class="mr-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Status</span>
                        <button type="button" data-status-chip="all" data-group="status" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">All</button>
                        <button type="button" data-status-chip="open" data-group="status" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Open</button>
                        <button type="button" data-status-chip="upcoming" data-group="status" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Upcoming</button>
                        <button type="button" data-status-chip="live" data-group="status" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Live</button>
                        <button type="button" data-status-chip="closed" data-group="status" class="chip rounded-full border px-3 py-1.5 text-xs font-medium transition">Closed</button>
                    </div>
                </div>

                {{-- Row 3: city / tier selects + live result count --}}
                <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-3">
                    <label for="filter-city" class="sr-only">Campus city</label>
                    <select id="filter-city" class="rounded-xl border border-border bg-muted px-3 py-2 text-sm font-medium text-foreground transition focus:border-orange-400 focus:outline-none focus:ring-4 focus:ring-orange-100">
                        <option value="all">All campus cities</option>
                        @foreach ($campusCities as $city)
                            <option value="{{ $city }}">{{ $city }}</option>
                        @endforeach
                    </select>

                    <label for="filter-tier" class="sr-only">Tier</label>
                    <select id="filter-tier" class="rounded-xl border border-border bg-muted px-3 py-2 text-sm font-medium text-foreground transition focus:border-orange-400 focus:outline-none focus:ring-4 focus:ring-orange-100">
                        <option value="all">All tiers</option>
                        <option value="1">Tier 1</option>
                        <option value="2">Tier 2</option>
                        <option value="3">Tier 3</option>
                    </select>

                    <p id="result-count" role="status" aria-live="polite" class="text-xs font-medium text-muted-foreground"></p>
                </div>
            </section>

            {{-- ── University cards ──────────────────────────────────────── --}}
            <section aria-label="Universities and their admission events">
                <div id="university-grid" class="grid gap-5 lg:grid-cols-2">

                    @foreach ($universities as $university)
                        @php
                            $uniEvents = ($eventsByUniversity[$university->id] ?? collect())
                                ->filter(fn ($event) => $event->isStudentActionable($university))
                                ->values();
                            $initials = mb_strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', $university->name), 0, 2));
                            $campusCitiesList = $university->campusCities();
                            $campusSearch = $university->campuses->map(fn ($c) => $c->name.' '.$c->city)->implode(' ');
                            $searchBase = mb_strtolower(trim($university->name.' '.$campusSearch.' '.($university->test_name ?? '')));
                        @endphp

                        <article
                            class="uni-card flex flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-sm transition hover:shadow-md"
                            data-uni-id="{{ $university->id }}"
                            data-name="{{ $university->name }}"
                            data-cities="{{ implode(',', $campusCitiesList) }}"
                            data-tier="{{ $university->tier->value }}"
                            data-total="{{ $uniEvents->count() }}"
                        >
                            {{-- Card header --}}
                            <div class="flex items-start gap-3 border-b border-slate-100 bg-gradient-to-r from-slate-50/80 to-white p-4">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-orange-500 via-orange-600 to-orange-700 text-sm font-bold text-white shadow-sm shadow-orange-500/25">
                                    {{ $initials }}
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <h2 class="text-sm font-semibold text-foreground">{{ $university->name }}</h2>
                                        <span class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold ring-1 {{ $tierStyles[$university->tier->value] }}">
                                            {{ $tierLabels[$university->tier->value] }}
                                        </span>
                                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold capitalize text-muted-foreground ring-1 ring-slate-200">
                                            {{ $university->sector->value }}
                                        </span>
                                    </div>

                                    <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                        @if ($university->test_name !== null)
                                            <span class="inline-flex items-center gap-1">
                                                <svg class="h-3 w-3 text-muted-foreground" viewBox="0 0 20 20" fill="currentColor"><path d="M3.5 2A1.5 1.5 0 0 0 2 3.5v13A1.5 1.5 0 0 0 3.5 18h13a1.5 1.5 0 0 0 1.5-1.5V4.5A1.5 1.5 0 0 0 16.5 3h-5.25v12.25a.75.75 0 0 1-1.5 0V3H3.5Z"/></svg>
                                                {{ $university->test_name }}
                                            </span>
                                        @endif
                                        <span class="font-medium text-muted-foreground">{{ $uniEvents->count() > 0 ? $uniEvents->count().' events' : 'no dates yet' }}</span>
                                        @if ($university->last_checked_at !== null)
                                            <span class="text-muted-foreground">checked {{ $university->last_checked_at->diffForHumans() }}</span>
                                        @endif
                                    </p>
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($university->campuses as $campus)
                                            <span class="rounded-md bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground ring-1 ring-slate-200">
                                                {{ $campus->name }} · {{ $campus->city }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>

                                <a
                                    href="{{ preg_match('#^https?://#i', $university->official_url ?? '') ? $university->official_url : '#' }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Open official website"
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground transition hover:border-orange-300 hover:text-orange-600"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M12.233 6.286a.75.75 0 0 1 .98-.24l4.5 3.5a.75.75 0 0 1 0 1.192l-4.5 3.5a.75.75 0 0 1-1.22-.582V12H9.25a.75.75 0 0 1 0-1.5h3.983V6.846a.75.75 0 0 1 .24-.56ZM4.5 4.5A1.5 1.5 0 0 0 3 6v8a1.5 1.5 0 0 0 1.5 1.5H7a.75.75 0 0 0 0-1.5H4.5V6a.25.25 0 0 1 .25-.25H8a.75.75 0 0 0 0-1.5H4.75A.25.25 0 0 0 4.5 4.5Z"/></svg>
                                    <span class="sr-only">Official website</span>
                                </a>
                            </div>

                            {{-- Events --}}
                            @if ($uniEvents->isEmpty())
                                <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-6 py-8 text-center">
                                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-muted-foreground">
                                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-11.25a.75.75 0 0 0-1.5 0v2.5H7a.75.75 0 0 0 0 1.5h2.25v2.5a.75.75 0 0 0 1.5 0v-2.5H13a.75.75 0 0 0 0-1.5h-2.25V6.75Z" clip-rule="evenodd"/></svg>
                                    </span>
                                    <p class="text-xs font-medium text-muted-foreground">No admission dates available yet</p>
                                    <p class="max-w-[34ch] text-[11px] leading-relaxed text-muted-foreground">
                                        This source hasn’t published any dates we could verify
                                        @if ($university->last_checked_at !== null) — last checked {{ $university->last_checked_at->diffForHumans() }}@endif.
                                        We re-check it every day.
                                    </p>
                                </div>
                            @else
                                <ul class="flex-1 divide-y divide-slate-100">
                                    @foreach ($uniEvents as $event)
                                        @php
                                            $eventCity = $event->resolvedCampusCity($university);
                                            $campusLabel = $event->resolvedCampusLabel($university);
                                            $levelLabel = $event->admissionLevelLabel();
                                            $typeLabel = str_replace('_', ' ', ucfirst($event->event_type->value));
                                            $sourceUrl = preg_match('#^https?://#i', $event->source_url ?? '') ? $event->source_url : null;

                                            if ($event->event_date !== null) {
                                                $days = (int) round(($event->event_date->timestamp - $today->timestamp) / 86400);
                                                if ($days === 0) {
                                                    $dayLabel = 'Today';
                                                } elseif ($days >= 60) {
                                                    $dayLabel = ($days > 0 ? 'in ' : '').round($days / 30).' months'.($days < 0 ? ' ago' : '');
                                                } else {
                                                    $dayLabel = $days > 0 ? 'in '.$days.' day'.($days === 1 ? '' : 's') : abs($days).' day'.(abs($days) === 1 ? '' : 's').' ago';
                                                }
                                                $dayClass = $days >= 0
                                                    ? ($days <= 7 ? 'bg-rose-50 text-rose-600 ring-rose-200' : 'bg-orange-100 text-primary ring-orange-200')
                                                    : 'bg-muted text-muted-foreground ring-slate-200';
                                            } else {
                                                $dayLabel = 'Date TBA';
                                                $dayClass = 'bg-muted text-muted-foreground ring-slate-200';
                                            }
                                        @endphp

                                        <li
                                            class="event-row flex items-start gap-3 px-4 py-3 transition hover:bg-muted/70"
                                            data-type="{{ $event->event_type->value }}"
                                            data-status="{{ $event->status->value }}"
                                            data-date="{{ $event->event_date?->toDateString() ?? '' }}"
                                            data-search="{{ $searchBase.' '.mb_strtolower($event->title).' '.mb_strtolower($typeLabel) }}"
                                        >
                                            {{-- Date chip --}}
                                            @if ($event->event_date !== null)
                                                <div class="flex w-16 shrink-0 flex-col items-center justify-center rounded-xl bg-primary px-2 py-2 text-center text-primary-foreground shadow-sm">
                                                    <p class="text-2xl font-bold leading-none tabular-nums">{{ $event->event_date->format('d') }}</p>
                                                    <p class="mt-1 text-[11px] font-semibold uppercase tracking-wide opacity-95">{{ $event->event_date->format('M') }}</p>
                                                    <p class="text-[10px] font-medium opacity-80">{{ $event->event_date->format('Y') }}</p>
                                                </div>
                                            @else
                                                <div class="flex w-16 shrink-0 items-center justify-center rounded-xl border border-dashed border-border bg-muted py-3 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                                                    TBA
                                                </div>
                                            @endif

                                            <div class="min-w-0 flex-1">
                                                <p class="text-sm font-semibold leading-snug text-foreground">
                                                    {{ $event->displayTitle($university) }}
                                                    @if ($sourceUrl !== null)
                                                        <a href="{{ $sourceUrl }}" target="_blank" rel="noopener noreferrer" class="ml-1 inline-block align-middle text-muted-foreground transition hover:text-orange-500" title="View source">
                                                            <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor"><path d="M12.233 6.286a.75.75 0 0 1 .98-.24l4.5 3.5a.75.75 0 0 1 0 1.192l-4.5 3.5a.75.75 0 0 1-1.22-.582V12H9.25a.75.75 0 0 1 0-1.5h3.983V6.846a.75.75 0 0 1 .24-.56ZM4.5 4.5A1.5 1.5 0 0 0 3 6v8a1.5 1.5 0 0 0 1.5 1.5H7a.75.75 0 0 0 0-1.5H4.5V6a.25.25 0 0 1 .25-.25H8a.75.75 0 0 0 0-1.5H4.75A.25.25 0 0 0 4.5 4.5Z"/></svg>
                                                            <span class="sr-only">source</span>
                                                        </a>
                                                    @endif
                                                </p>

                                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                                    @if ($levelLabel)
                                                        <span class="inline-flex rounded-md bg-stone-900 px-2 py-0.5 text-[11px] font-semibold text-white">{{ $levelLabel }}</span>
                                                    @endif
                                                    <span class="inline-flex rounded-md border border-orange-200 bg-orange-50 px-2 py-0.5 text-[11px] font-semibold text-orange-800">{{ $campusLabel ?? $eventCity }}</span>
                                                    <span class="text-xs text-muted-foreground">{{ $dayLabel }}</span>
                                                </div>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>

                                @if ($uniEvents->count() > 6)
                                    <button
                                        type="button"
                                        data-show-more="{{ $university->id }}"
                                        class="m-3 mt-0 hidden rounded-xl border border-dashed border-border py-2 text-xs font-semibold text-muted-foreground transition hover:border-orange-300 hover:bg-orange-50/50 hover:text-orange-600"
                                    >
                                        Show more
                                    </button>
                                @endif
                            @endif
                        </article>
                    @endforeach
                </div>

                {{-- Global empty state --}}
                <div id="empty-state" class="hidden rounded-2xl border border-dashed border-border bg-card px-6 py-16 text-center">
                    <svg class="mx-auto h-10 w-10 text-muted-foreground" viewBox="0 0 24 24" fill="currentColor"><path d="M11.48 3.5a.56.56 0 0 1 .84.53l-1.4 5.06a.56.56 0 0 1-.54.4H5.6a.56.56 0 0 1-.5-.8l1.4-5.06a.56.56 0 0 1 .54-.4h4.44Zm5.92 6.4a.56.56 0 0 1 .84.53l-1.4 5.06a.56.56 0 0 1-.54.4h-4.64a.56.56 0 0 1-.5-.8l1.4-5.06a.56.56 0 0 1 .54-.4h4.64ZM4 17.5A1.5 1.5 0 0 1 5.5 16h13a1.5 1.5 0 0 1 0 3h-13A1.5 1.5 0 0 1 4 17.5Z"/></svg>
                    <h2 id="empty-title" class="mt-3 text-sm font-semibold text-foreground">No events match your filters</h2>
                    <p id="empty-desc" class="mt-1 text-xs text-muted-foreground">Try a different search term, or reset the filters to see everything.</p>
                    <button type="button" data-clear-inline class="mt-4 rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-orange-500/30 transition hover:bg-orange-500">
                        Reset filters
                    </button>
                </div>
            </section>

            <footer class="pb-4 pt-2 text-center text-xs text-muted-foreground">
                NextRaah · dates sourced from official university admission pages · {{ $today->format('d M Y') }}<br class="sm:hidden">
                <span class="hidden sm:inline">· </span>Cards without dates mean the official page hasn’t published any we could verify yet
                <span class="mx-1">·</span>
                <a href="{{ route('terms') }}" class="hover:text-foreground">Terms</a>
                <span class="mx-1">·</span>
                <a href="{{ route('privacy') }}" class="hover:text-foreground">Privacy</a>
            </footer>
        </main>
    </div>

</body>
</html>
