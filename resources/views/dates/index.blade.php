<x-layouts.app :title="'Dates'" subtitle="All upcoming milestones from your dream university watchlist">
    <section class="w-full space-y-5">
        @if ($events->isEmpty())
            <article class="rounded-3xl border border-border bg-card px-6 py-10 text-center shadow-sm">
                <p class="text-sm font-medium text-foreground">No upcoming dates yet</p>
                <p class="mt-1 text-xs text-muted-foreground">When official schedules are scraped, dated milestones appear here.</p>
            </article>
        @else
            <ul class="grid w-full grid-cols-1 items-stretch gap-5 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($events as $event)
                    @php
                        $university = $universities->get($event->university_id) ?? $event->university;
                        $typeLabel = str_replace('_', ' ', $event->event_type->value);
                    @endphp
                    <li class="min-w-0">
                        <article class="flex h-full min-h-[18rem] flex-col rounded-3xl border border-border bg-card p-6 shadow-sm sm:p-7">
                            <span class="inline-flex w-fit rounded-full bg-orange-50 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#FC5C01]">
                                {{ $event->status->value }}
                            </span>

                            <p class="mt-4 text-base font-semibold leading-relaxed break-words text-pretty text-foreground">
                                {{ $event->displayTitle($university) }}
                            </p>

                            <p class="mt-3 font-poppins text-3xl font-extrabold leading-tight break-words tracking-tight text-foreground tabular-nums sm:text-4xl" style="font-family: Poppins, sans-serif; font-weight: 800;">
                                {{ $event->event_date?->format('d F Y') ?? 'Date TBA' }}
                            </p>

                            <p class="mt-3 text-sm leading-relaxed break-words text-muted-foreground">
                                {{ $university?->name }}
                                @if ($event->resolvedCampusLabel($university))
                                    · {{ $event->resolvedCampusLabel($university) }}
                                @endif
                                @if ($event->admissionLevelLabel())
                                    · {{ $event->admissionLevelLabel() }}
                                @endif
                            </p>

                            <p class="mt-2 text-xs font-medium capitalize text-muted-foreground">
                                {{ $typeLabel }}
                            </p>

                            <div class="mt-auto pt-8">
                                @if ($event->source_url)
                                    <a
                                        href="{{ $event->source_url }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex h-12 w-full items-center justify-center rounded-full bg-[#FC5C01] px-5 font-monolight text-base font-black italic text-white transition duration-300 ease-out hover:scale-105 hover:bg-[#E35201]"
                                        style="font-family: Monolight, sans-serif; font-weight: 900; font-style: italic;"
                                    >
                                        Source
                                    </a>
                                @else
                                    <span class="inline-flex h-12 w-full items-center justify-center rounded-full bg-orange-50 px-5 font-monolight text-base font-black italic text-[#FC5C01]" style="font-family: Monolight, sans-serif; font-weight: 900; font-style: italic;">
                                        No source
                                    </span>
                                @endif
                            </div>
                        </article>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
