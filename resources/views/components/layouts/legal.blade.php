@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ filled($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background text-foreground antialiased">
    <header class="border-b border-border bg-card/90 backdrop-blur-md">
        <div class="mx-auto flex h-16 max-w-3xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/logo-mark.jpg') }}" alt="" class="h-9 w-9 rounded-lg object-cover shadow-sm ring-1 ring-orange-200">
                <span class="text-sm font-semibold text-foreground">{{ config('app.name') }}</span>
            </a>
            <nav class="flex items-center gap-3 text-xs font-medium text-muted-foreground">
                <a href="{{ route('terms') }}" @class(['transition hover:text-foreground', 'text-foreground' => request()->routeIs('terms')])>Terms</a>
                <a href="{{ route('privacy') }}" @class(['transition hover:text-foreground', 'text-foreground' => request()->routeIs('privacy')])>Privacy</a>
                <a href="{{ route('home') }}" class="transition hover:text-foreground">Home</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6 sm:py-14">
        {{ $slot }}
    </main>

    <footer class="border-t border-border py-8 text-center text-xs text-muted-foreground">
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
