@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ filled($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background text-foreground antialiased">
    <div class="relative overflow-hidden">
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top,_rgba(234,88,12,0.16),_transparent_55%)]"></div>

        <header class="relative mx-auto flex h-16 max-w-lg items-center justify-between px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/logo-mark.jpg') }}" alt="" class="h-9 w-9 rounded-lg object-cover shadow-sm ring-1 ring-orange-200">
                <span class="text-sm font-semibold text-foreground">{{ config('app.name') }}</span>
            </a>
            <a href="{{ route('admissions.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground transition hover:text-foreground">
                <x-icon name="compass" class="text-sm" /> Browse admissions
            </a>
        </header>

        <main class="relative mx-auto w-full max-w-lg px-4 pb-16 pt-6 sm:px-6">
            {{ $slot }}
        </main>
    </div>
</body>
</html>
