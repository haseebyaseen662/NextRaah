<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NextRaah · Admission dates you can trust</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background text-foreground antialiased">
    <div class="relative min-h-screen overflow-hidden">
        <img
            src="{{ asset('images/hero-campus.jpg') }}"
            alt=""
            class="absolute inset-0 h-full w-full object-cover hero-float"
        >
        <div class="absolute inset-0 bg-gradient-to-r from-stone-950/80 via-stone-950/55 to-orange-900/35"></div>
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_bottom_right,_rgba(249,115,22,0.35),_transparent_50%)]"></div>

        <header class="relative z-10 mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/logo-mark.jpg') }}" alt="" class="h-10 w-10 rounded-xl object-cover shadow-lg ring-2 ring-white/30">
                <span class="text-lg font-semibold tracking-tight text-white">NextRaah</span>
            </div>
            <div class="flex items-center gap-2 text-xs font-medium">
                <a href="{{ route('admissions.index') }}" class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-white/85 transition hover:bg-white/10 hover:text-white">
                    <x-icon name="compass" /> Browse
                </a>
                @auth
                    <a href="{{ auth()->user()->hasLockedDreamSelection() ? route('dashboard') : route('onboarding') }}" class="inline-flex items-center gap-1 rounded-lg bg-primary px-3 py-1.5 text-primary-foreground shadow-lg shadow-orange-900/40 transition hover:bg-orange-500 btn-lift">
                        <x-icon name="grid-alt" /> Open app
                    </a>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg px-3 py-1.5 text-white/85 transition hover:bg-white/10 hover:text-white">Log in</a>
                    <a href="{{ route('register') }}" class="inline-flex items-center gap-1 rounded-lg bg-primary px-3 py-1.5 text-primary-foreground shadow-lg shadow-orange-900/40 transition hover:bg-orange-500 btn-lift">
                        <x-icon name="user-plus" /> Create account
                    </a>
                @endauth
            </div>
        </header>

        <main class="relative z-10 mx-auto flex min-h-[calc(100vh-4rem)] max-w-6xl flex-col justify-center px-4 pb-20 pt-10 sm:px-6 lg:px-8">
            <section class="max-w-xl">
                <p class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-orange-100 backdrop-blur">
                    <x-icon name="shield-quarter" /> Official sources only
                </p>
                <h1 class="mt-6 text-5xl font-semibold tracking-tight text-white sm:text-6xl">
                    NextRaah
                </h1>
                <p class="mt-4 text-lg leading-relaxed text-orange-50/90">
                    Lock one dream university free. We surface registration dates, entry tests, and merit lists — from official sites only.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    @guest
                        <a href="{{ route('register') }}" class="inline-flex items-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-semibold text-primary-foreground shadow-lg shadow-orange-950/40 transition hover:bg-orange-500 btn-lift">
                            <x-icon name="rocket" /> Start free · 5 universities
                        </a>
                        <a href="{{ route('admissions.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/30 bg-white/10 px-5 py-3 text-sm font-semibold text-white backdrop-blur transition hover:bg-white/20">
                            <x-icon name="calendar" /> Preview admissions
                        </a>
                    @else
                        <a href="{{ auth()->user()->hasLockedDreamSelection() ? route('dashboard') : route('onboarding') }}" class="inline-flex items-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-semibold text-primary-foreground shadow-lg shadow-orange-950/40 transition hover:bg-orange-500 btn-lift">
                            <x-icon name="right-arrow-alt" /> Continue to your feed
                        </a>
                    @endguest
                </div>
            </section>
        </main>
    </div>

    <section class="border-t border-border bg-card px-4 py-14 sm:px-6 lg:px-8">
        <div class="mx-auto grid max-w-6xl gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-border bg-background p-5 shadow-sm">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-orange-100 text-primary"><x-icon name="user-plus" class="text-xl" /></span>
                <p class="mt-4 text-sm font-semibold text-foreground">Create account</p>
                <p class="mt-2 text-sm text-muted-foreground">Register with email — your watchlist stays tied to you, not a device token.</p>
            </div>
            <div class="rounded-2xl border border-border bg-background p-5 shadow-sm">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-orange-100 text-primary"><x-icon name="heart" class="text-xl" /></span>
                <p class="mt-4 text-sm font-semibold text-foreground">Lock 1 dream free</p>
                <p class="mt-2 text-sm text-muted-foreground">Free selections are permanent. Upgrade later if you need to change them.</p>
            </div>
            <div class="rounded-2xl border border-border bg-background p-5 shadow-sm">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-orange-100 text-primary"><x-icon name="dashboard" class="text-xl" /></span>
                <p class="mt-4 text-sm font-semibold text-foreground">Personal dashboard</p>
                <p class="mt-2 text-sm text-muted-foreground">Only your universities’ scraped dates and announcements — no noise.</p>
            </div>
        </div>
    </section>

    <footer class="border-t border-border bg-background px-4 py-8 text-center text-xs text-muted-foreground sm:px-6">
        <p>
            <a href="{{ route('terms') }}" class="hover:text-foreground">Terms of Service</a>
            <span class="mx-2">·</span>
            <a href="{{ route('privacy') }}" class="hover:text-foreground">Privacy Policy</a>
            <span class="mx-2">·</span>
            <a href="mailto:support@nextraah.com" class="hover:text-foreground">support@nextraah.com</a>
        </p>
        <p class="mt-2">&copy; {{ now()->year }} NextRaah</p>
    </footer>
</body>
</html>
