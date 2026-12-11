@php
    $monthly = $plans->firstWhere('code', 'monthly_alert') ?? $plans->first();
    $season = $plans->firstWhere('code', 'admission_season_pass') ?? $plans->skip(1)->first() ?? $monthly;
@endphp

<x-layouts.app :title="'Pricing'" subtitle="Upgrade your dream university watchlist">
    <section class="w-full space-y-6">
        <x-input-error :messages="$errors->get('plan_code')" />

        @if ($hasPaidPlan)
            <x-ui.card class="w-full px-5 py-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm font-medium text-foreground">You already have an active plan.</p>
                    <a href="{{ route('dreams') }}" class="inline-flex text-sm font-semibold text-orange-700 hover:text-primary">
                        Back to dream universities
                    </a>
                </div>
            </x-ui.card>
        @endif

        <div class="mx-auto grid w-full max-w-6xl grid-cols-1 items-stretch gap-5 md:grid-cols-3 md:items-center md:gap-4 md:py-6">
            {{-- Free --}}
            <article class="flex h-full min-h-[32rem] flex-col rounded-3xl border border-border bg-card p-6 shadow-sm sm:p-7 md:my-4">
                <span class="inline-flex w-fit rounded-full bg-orange-50 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#FC5C01]">
                    Free watchlist
                </span>
                <p class="mt-4 font-poppins text-4xl font-extrabold tracking-tight text-foreground tabular-nums" style="font-family: Poppins, sans-serif; font-weight: 800;">
                    PKR 0<span class="text-lg font-semibold text-muted-foreground">/month</span>
                </p>
                <p class="mt-3 text-sm leading-relaxed text-muted-foreground">
                    Lock one dream university and track official dates on your personal dashboard.
                </p>
                <ul class="mt-6 space-y-3 text-sm text-foreground">
                    @foreach ([
                        '1 dream university',
                        'Locked after you confirm',
                        'Dashboard, Dates & Announcements',
                        'Official source links only',
                    ] as $feature)
                        <li>{{ $feature }}</li>
                    @endforeach
                </ul>
                <div class="mt-auto pt-8">
                    <a
                        href="#"
                        class="inline-flex h-12 w-full items-center justify-center rounded-full bg-[#FC5C01] px-5 font-monolight text-base font-black italic text-white transition duration-300 ease-out hover:scale-105 hover:bg-[#E35201]"
                        style="font-family: Monolight, sans-serif; font-weight: 900; font-style: italic;"
                    >
                        Current plan
                    </a>
                </div>
            </article>

            {{-- Season Pass (featured) --}}
            <article class="relative z-10 flex h-full min-h-[34rem] flex-col rounded-3xl bg-gradient-to-b from-[#FC5C01] to-[#A73F04] p-6 text-white shadow-xl shadow-orange-900/25 sm:p-8 md:-my-2 md:scale-105">
                <span class="inline-flex w-fit rounded-full bg-white px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#A73F04]">
                    Recommended · {{ $season?->name ?? 'Admission Season Pass' }}
                </span>
                @php
                    $seasonMonths = max(1, (int) ceil(($season?->duration_days ?? 120) / 30));
                    $seasonMonthly = (int) round(($season?->price_pkr ?? 1499) / $seasonMonths);
                @endphp
                <p class="mt-4 font-poppins text-4xl font-extrabold tracking-tight tabular-nums sm:text-5xl" style="font-family: Poppins, sans-serif; font-weight: 800;">
                    PKR {{ number_format($seasonMonthly) }}<span class="text-lg font-semibold text-white/80">/month</span>
                </p>
                <p class="mt-1 text-xs text-white/70">PKR {{ number_format($season?->price_pkr ?? 1499) }} billed for {{ $seasonMonths }} months</p>
                <p class="mt-3 text-sm leading-relaxed text-white/85">
                    Full admission-season coverage with unlimited dream universities and reminder alerts.
                </p>
                <ul class="mt-6 space-y-3 text-sm text-white">
                    @foreach ([
                        'Unlimited dream universities',
                        'Change your locked watchlist',
                        ($season?->duration_days ?? 120).' days of access',
                        'Dream reminder alerts included',
                    ] as $feature)
                        <li>{{ $feature }}</li>
                    @endforeach
                </ul>
                <div class="mt-auto pt-8">
                    <a
                        href="#"
                        class="inline-flex h-12 w-full items-center justify-center rounded-full bg-white px-5 font-monolight text-base font-black italic text-[#FC5C01] shadow-sm transition duration-300 ease-out hover:scale-105 hover:bg-orange-50"
                        style="font-family: Monolight, sans-serif; font-weight: 900; font-style: italic;"
                    >
                        Get started
                    </a>
                </div>
            </article>

            {{-- Monthly Alert --}}
            <article class="flex h-full min-h-[32rem] flex-col rounded-3xl border border-border bg-card p-6 shadow-sm sm:p-7 md:my-4">
                <span class="inline-flex w-fit rounded-full bg-orange-50 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#FC5C01]">
                    {{ $monthly?->name ?? 'Monthly Alert' }}
                </span>
                <p class="mt-4 font-poppins text-4xl font-extrabold tracking-tight text-foreground tabular-nums" style="font-family: Poppins, sans-serif; font-weight: 800;">
                    PKR {{ number_format($monthly?->price_pkr ?? 499) }}<span class="text-lg font-semibold text-muted-foreground">/month</span>
                </p>
                <p class="mt-3 text-sm leading-relaxed text-muted-foreground">
                    Expand your watchlist for a month and unlock changes to your dream universities.
                </p>
                <ul class="mt-6 space-y-3 text-sm text-foreground">
                    @foreach ([
                        'Up to '.($monthly?->max_universities ?? 5).' dream universities',
                        'Change your locked watchlist',
                        ($monthly?->duration_days ?? 30).' days of access',
                        'Dashboard alerts for your picks',
                    ] as $feature)
                        <li>{{ $feature }}</li>
                    @endforeach
                </ul>
                <div class="mt-auto pt-8">
                    <a
                        href="#"
                        class="inline-flex h-12 w-full items-center justify-center rounded-full bg-[#FC5C01] px-5 font-monolight text-base font-black italic text-white transition duration-300 ease-out hover:scale-105 hover:bg-[#E35201]"
                        style="font-family: Monolight, sans-serif; font-weight: 900; font-style: italic;"
                    >
                        Get started
                    </a>
                </div>
            </article>
        </div>

        <p class="text-center text-xs text-muted-foreground">
            Payment gateway is stubbed — activation grants entitlement immediately for this phase.
        </p>
    </section>
</x-layouts.app>
