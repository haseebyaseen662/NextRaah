@php
    $statusStyles = [
        'live' => 'bg-emerald-100 text-emerald-800',
        'open' => 'bg-orange-100 text-orange-800',
        'upcoming' => 'bg-amber-100 text-amber-800',
        'closed' => 'bg-muted text-muted-foreground',
    ];
    $dashboardJson = [
        'refreshUrl' => route('dashboard.refresh'),
        'datesUrl' => route('dates'),
        'today' => $today,
        'universities' => $universities,
        'upcoming' => $upcoming,
        'summary' => $summary,
        'limit' => $limit,
    ];
@endphp

<x-layouts.app :title="'Overview'" :subtitle="'Free · '.$summary['dream_count'].' / '.$limit.' locked'" :show-page-header="false">
    <script type="application/json" id="dashboard-data">{!! json_encode($dashboardJson, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    <div x-data="dashboardRefresh()" class="space-y-5">
        <section class="rounded-2xl border border-border bg-card p-5 sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">Overview</h1>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-800">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            <span x-text="summary.last_checked_human ? `Updated ${summary.last_checked_human}` : 'Not updated yet'">
                                @if ($summary['last_checked_human'] ?? null)
                                    Updated {{ $summary['last_checked_human'] }}
                                @else
                                    Not updated yet
                                @endif
                            </span>
                        </span>
                        <span class="inline-flex items-center rounded-full bg-orange-50 px-2.5 py-1 text-xs font-medium text-orange-800">
                            Free · {{ $summary['dream_count'] }} / {{ $limit }} locked
                        </span>
                    </div>
                </div>

                <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
                    <x-ui.button
                        type="button"
                        class="w-full shrink-0 sm:w-auto"
                        x-on:click="refresh()"
                        x-bind:disabled="refreshing"
                    >
                        <x-icon name="refresh" class="text-base" x-bind:class="refreshing && 'bx-spin'" />
                        <span x-text="refreshing ? 'Refreshing…' : 'Refresh'">Refresh</span>
                    </x-ui.button>
                </div>
            </div>
        </section>

        <template x-if="alertMessage">
            <div role="status" class="rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900" x-text="alertMessage"></div>
        </template>

        <template x-if="refreshing">
            <div class="rounded-md border border-border bg-card px-4 py-3 text-xs text-muted-foreground" x-text="statusLine || 'Refreshing…'"></div>
        </template>

        <section aria-label="Summary statistics" class="grid grid-cols-3 gap-3">
            <div class="rounded-md border border-border bg-card p-4">
                <p class="text-xs font-medium text-muted-foreground">Dream universities</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-foreground" x-text="summary.dream_count">{{ $summary['dream_count'] }}</p>
            </div>
            <div class="rounded-md border border-border bg-card p-4">
                <p class="text-xs font-medium text-muted-foreground">Upcoming</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-foreground" x-text="summary.upcoming_count">{{ $summary['upcoming_count'] }}</p>
            </div>
            <div class="rounded-md border border-border bg-card p-4">
                <p class="text-xs font-medium text-muted-foreground">Next deadline</p>
                @if ($summary['next_deadline_label'] ?? null)
                    <div>
                        <p class="mt-2 text-2xl font-semibold tabular-nums text-foreground" x-text="summary.next_deadline_label || '—'">{{ $summary['next_deadline_label'] }}</p>
                        <p class="mt-0.5 truncate text-xs text-muted-foreground" x-text="summary.next_deadline_detail">{{ $summary['next_deadline_detail'] }}</p>
                    </div>
                @else
                    <p class="mt-2 text-2xl font-semibold text-muted-foreground" x-text="summary.next_deadline_label || '—'">—</p>
                @endif
            </div>
        </section>

        {{-- SSR first paint --}}
        <div id="dashboard-ssr" class="grid gap-5 lg:grid-cols-12">
            <div class="space-y-4 lg:col-span-7">
                @forelse ($universities as $university)
                    <article class="overflow-hidden rounded-md border border-border bg-card">
                        <div class="flex items-start gap-3 border-b border-border px-4 py-3">
                            @if ($university['logo_url'] ?? null)
                                <img src="{{ $university['logo_url'] }}" alt="" class="h-10 w-10 shrink-0 rounded-full bg-white object-contain ring-1 ring-border">
                            @else
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-orange-100 text-xs font-bold text-orange-800">{{ $university['initials'] }}</span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-semibold text-foreground">
                                        {{ $university['name'] }}
                                        @if ($university['full_name'] ?? null)
                                            <span class="font-normal text-muted-foreground">· {{ $university['full_name'] }}</span>
                                        @endif
                                    </h3>
                                    <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] font-medium text-zinc-600">{{ $university['events_count'] }} events</span>
                                </div>
                                @if ($university['test_name'] ?? null)
                                    <p class="mt-0.5 text-xs text-muted-foreground">{{ $university['test_name'] }}</p>
                                @endif
                                @if (! empty($university['cities']))
                                    <div class="mt-2 flex flex-wrap gap-1">
                                        @foreach ($university['cities'] as $city)
                                            <span class="rounded border border-border bg-zinc-50 px-1.5 py-0.5 text-[10px] font-medium text-zinc-600">{{ $city }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="px-4 py-3">
                            @if (empty($university['events']))
                                <p class="py-4 text-center text-xs text-muted-foreground">
                                    No scraped events yet. Check back after the next scrape.
                                </p>
                            @else
                                <ol class="relative ml-2 space-y-0 border-l border-border">
                                    @foreach ($university['events'] as $event)
                                        <li class="relative pb-4 pl-4 last:pb-0">
                                            <span class="absolute -left-[5px] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-card bg-orange-400"></span>
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <p class="text-sm font-medium text-foreground">{{ $event['title'] }}</p>
                                                    <p class="mt-0.5 text-xs text-muted-foreground">
                                                        {{ $event['campus_label'] ?? $event['city'] ?? 'Campus TBA' }}{{ ($event['admission_level_label'] ?? null) ? ' · '.$event['admission_level_label'] : '' }}
                                                    </p>
                                                </div>
                                                <div class="flex shrink-0 flex-col items-end gap-1">
                                                    <span @class(['inline-flex rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide', $statusStyles[$event['status']] ?? 'bg-muted text-muted-foreground'])>
                                                        {{ $event['status'] }}
                                                    </span>
                                                    <span class="text-[11px] tabular-nums text-muted-foreground">
                                                        @if ($event['date_day'] ?? null)
                                                            {{ $event['date_day'] }} {{ $event['date_month'] }} {{ $event['date_year'] }}
                                                        @elseif ($event['event_date'] ?? null)
                                                            {{ $event['event_date'] }}
                                                        @else
                                                            Date TBA
                                                        @endif
                                                    </span>
                                                </div>
                                            </div>
                                            @if ($event['source_url'] ?? null)
                                                <a href="{{ $event['source_url'] }}" target="_blank" rel="noopener" class="mt-1 inline-flex text-xs font-medium text-primary hover:underline">Source</a>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="rounded-md border border-dashed border-border bg-card px-4 py-10 text-center text-sm text-muted-foreground">
                        No dream universities locked yet.
                    </p>
                @endforelse
            </div>

            <div class="lg:col-span-5">
                <div class="rounded-md border border-border bg-card">
                    <div class="flex items-center justify-between gap-2 border-b border-border px-4 py-3">
                        <h2 class="text-sm font-semibold text-foreground">Upcoming</h2>
                        <a href="{{ route('dates') }}" class="text-xs font-medium text-primary hover:underline">View all dates</a>
                    </div>
                    <div class="space-y-3 p-4">
                        @forelse ($upcoming as $event)
                            <div class="flex gap-3 rounded-md border border-border bg-card p-3">
                                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-zinc-300 text-zinc-300">
                                    <x-icon name="check" class="text-xs" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="text-sm font-medium text-foreground">{{ $event['title'] }}</p>
                                        @if (($event['event_type'] ?? '') === 'registration_deadline')
                                            <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">Important</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-xs text-muted-foreground">{{ $event['university_name'] ?? '' }}</p>
                                    <p class="mt-1 text-xs font-medium text-zinc-600">
                                        @if ($event['date_day'] ?? null)
                                            {{ $event['date_day'] }} {{ $event['date_month'] }} {{ $event['date_year'] }}
                                        @else
                                            {{ $event['event_date'] ?? 'Date TBA' }}
                                        @endif
                                    </p>
                                </div>
                            </div>
                        @empty
                            <p class="py-8 text-center text-sm text-muted-foreground">No upcoming dates</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- Alpine live lists (shown after init removes SSR) --}}
        <section class="grid gap-5 lg:grid-cols-12" x-show="live" x-cloak>
            <div class="space-y-4 lg:col-span-7">
                <template x-if="visibleUniversities.length === 0 && universities.length === 0">
                    <p class="rounded-md border border-dashed border-border bg-card px-4 py-10 text-center text-sm text-muted-foreground">
                        No dream universities locked yet.
                    </p>
                </template>

                <template x-if="visibleUniversities.length === 0 && universities.length > 0">
                    <p class="rounded-md border border-dashed border-border bg-card px-4 py-10 text-center text-sm text-muted-foreground">
                        No universities match your search.
                    </p>
                </template>

                <template x-for="university in visibleUniversities" :key="university.id">
                    <article class="overflow-hidden rounded-md border border-border bg-card">
                        <div class="flex items-start gap-3 border-b border-border px-4 py-3">
                            <template x-if="university.logo_url">
                                <img :src="university.logo_url" alt="" class="h-10 w-10 shrink-0 rounded-full bg-white object-contain ring-1 ring-border">
                            </template>
                            <template x-if="!university.logo_url">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-orange-100 text-xs font-bold text-orange-800" x-text="university.initials"></span>
                            </template>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-semibold text-foreground">
                                        <span x-text="university.name"></span>
                                        <template x-if="university.full_name">
                                            <span class="font-normal text-muted-foreground" x-text="' · ' + university.full_name"></span>
                                        </template>
                                    </h3>
                                    <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] font-medium text-zinc-600" x-text="`${university.events_count} events`"></span>
                                </div>
                                <p class="mt-0.5 text-xs text-muted-foreground" x-show="university.test_name" x-text="university.test_name"></p>
                                <div class="mt-2 flex flex-wrap gap-1" x-show="university.cities && university.cities.length">
                                    <template x-for="city in university.cities" :key="city">
                                        <span class="rounded border border-border bg-zinc-50 px-1.5 py-0.5 text-[10px] font-medium text-zinc-600" x-text="city"></span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <div class="px-4 py-3">
                            <template x-if="university.events.length === 0">
                                <p class="py-4 text-center text-xs text-muted-foreground">
                                    No scraped events yet. Check back after the next scrape.
                                </p>
                            </template>

                            <template x-if="university.events.length > 0">
                                <ol class="relative ml-2 space-y-0 border-l border-border">
                                    <template x-for="event in university.events" :key="event.id">
                                        <li class="relative pb-4 pl-4 last:pb-0">
                                            <span class="absolute -left-[5px] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-card bg-orange-400"></span>
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <p class="text-sm font-medium text-foreground" x-text="event.title"></p>
                                                    <p class="mt-0.5 text-xs text-muted-foreground" x-text="(event.campus_label || event.city || 'Campus TBA') + (event.admission_level_label ? ' · ' + event.admission_level_label : '')"></p>
                                                </div>
                                                <div class="flex shrink-0 flex-col items-end gap-1">
                                                    <span
                                                        class="inline-flex rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide"
                                                        :class="statusBadge(event.status)"
                                                        x-text="event.status"
                                                    ></span>
                                                    <span class="text-[11px] tabular-nums text-muted-foreground" x-text="formatDueLabel(event)"></span>
                                                </div>
                                            </div>
                                            <template x-if="event.source_url">
                                                <a x-bind:href="event.source_url" target="_blank" rel="noopener" class="mt-1 inline-flex text-xs font-medium text-primary hover:underline">
                                                    Source
                                                </a>
                                            </template>
                                        </li>
                                    </template>
                                </ol>
                            </template>
                        </div>
                    </article>
                </template>
            </div>

            <div class="lg:col-span-5">
                <div class="rounded-md border border-border bg-card">
                    <div class="flex items-center justify-between gap-2 border-b border-border px-4 py-3">
                        <h2 class="text-sm font-semibold text-foreground">Upcoming</h2>
                        <a :href="datesUrl" class="text-xs font-medium text-primary hover:underline">View all dates</a>
                    </div>

                    <div class="space-y-3 p-4">
                        <template x-if="upcomingEvents.length === 0">
                            <p class="py-8 text-center text-sm text-muted-foreground">No upcoming dates</p>
                        </template>

                        <template x-for="event in upcomingEvents" :key="event.id">
                            <div class="flex gap-3 rounded-md border border-border bg-card p-3">
                                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-zinc-300 text-zinc-300">
                                    <x-icon name="check" class="text-xs" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="text-sm font-medium text-foreground" x-text="event.title"></p>
                                        <template x-if="event.event_type === 'registration_deadline'">
                                            <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">Important</span>
                                        </template>
                                    </div>
                                    <p class="mt-1 text-xs text-muted-foreground" x-text="event.university_name"></p>
                                    <p class="mt-1 text-xs font-medium text-zinc-600" x-text="formatDueLabel(event)"></p>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-layouts.app>
