<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Choose your dream university · NextRaah</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background text-foreground antialiased">
    <div class="pointer-events-none fixed inset-0 -z-10 bg-[radial-gradient(ellipse_at_top,_rgba(249,115,22,0.12),_transparent_55%)]"></div>

    <header class="border-b border-border bg-card/90 backdrop-blur-md">
        <div class="mx-auto flex h-16 max-w-4xl items-center justify-between px-4 sm:px-6">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/logo-mark.jpg') }}" alt="" class="h-9 w-9 rounded-lg object-cover ring-1 ring-orange-200">
                <div>
                    <p class="text-sm font-semibold text-foreground">Choose your dream</p>
                    <p class="text-xs text-muted-foreground">Free plan locks {{ $limit }} university</p>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground">
                    <x-icon name="log-out" /> Log out
                </button>
            </form>
        </div>
    </header>

    <main
        class="mx-auto max-w-4xl px-4 py-8 sm:px-6"
        x-data="{
            selected: [],
            search: '',
            limit: {{ $limit }},
            toggle(id) {
                id = Number(id);
                if (this.selected.includes(id)) {
                    this.selected = this.selected.filter(v => v !== id);
                    return;
                }
                if (this.selected.length >= this.limit) return;
                this.selected.push(id);
            },
            matches(name, campuses, test) {
                const q = this.search.trim().toLowerCase();
                if (!q) return true;
                return (name + ' ' + campuses + ' ' + (test || '')).toLowerCase().includes(q);
            }
        }"
    >
        <div class="mb-6 flex items-center gap-4">
            <img src="{{ asset('images/dreams-lock.jpg') }}" alt="" class="hidden h-24 w-24 rounded-2xl object-cover shadow-sm ring-1 ring-orange-200 sm:block">
            <div class="flex-1 space-y-3">
                <x-ui.alert variant="warning">
                    Free plan: pick <strong>one</strong> dream university. After you confirm it is <strong>locked</strong> until you upgrade.
                </x-ui.alert>
            </div>
        </div>

        @if (session('status'))
            <x-ui.alert variant="info" class="mb-4">{{ session('status') }}</x-ui.alert>
        @endif

        <x-input-error class="mt-4" :messages="$errors->get('university_ids')" />

        <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
            <div class="relative w-full flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
                <input
                    type="search"
                    x-model="search"
                    placeholder="Search universities, cities, tests…"
                    class="w-full rounded-xl border border-input bg-card py-2.5 pl-9 pr-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
            </div>
            <p class="inline-flex items-center gap-1 text-sm font-semibold tabular-nums text-foreground">
                <x-icon name="check-circle" class="text-primary" />
                <span x-text="selected.length + ' / {{ $limit }} selected'"></span>
            </p>
        </div>

        <form method="POST" action="{{ route('onboarding.store') }}" class="mt-6 space-y-4">
            @csrf
            <template x-for="id in selected" :key="id">
                <input type="hidden" name="university_ids[]" :value="id">
            </template>

            @if ($universities->isEmpty())
                <x-ui.alert variant="warning" class="mb-4">
                    No universities are available yet. Ask an admin to seed the catalogue.
                </x-ui.alert>
            @endif

            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($universities as $university)
                    @php
                        $campusSearch = $university->campuses->map(fn ($c) => $c->name.' '.$c->city)->implode(' ');
                    @endphp
                    <button
                        type="button"
                        @click="toggle({{ $university->id }})"
                        x-show="matches(@js($university->name.' '.($university->fullName() ?? '')), @js($campusSearch), @js($university->test_name))"
                        :class="selected.includes({{ $university->id }})
                            ? 'border-primary bg-orange-50 ring-2 ring-orange-200'
                            : 'border-border bg-card hover:border-orange-300'"
                        class="rounded-2xl border p-4 text-left shadow-sm transition"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                @if ($university->logoUrl())
                                    <img src="{{ $university->logoUrl() }}" alt="" class="h-10 w-10 shrink-0 rounded-full bg-white object-contain ring-1 ring-border">
                                @else
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-orange-100 text-xs font-bold text-orange-800">{{ $university->initials() }}</span>
                                @endif
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-foreground">
                                        {{ $university->name }}
                                        @if ($university->fullName())
                                            <span class="font-normal text-muted-foreground">· {{ $university->fullName() }}</span>
                                        @endif
                                    </p>
                                    <p class="mt-1 text-xs text-muted-foreground">Tier {{ $university->tier->value }}@if($university->test_name) · {{ $university->test_name }}@endif</p>
                                    <div class="mt-2 flex flex-wrap gap-1">
                                        @foreach ($university->campuses as $campus)
                                            <span class="rounded-md bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground ring-1 ring-border">
                                                {{ $campus->name }} · {{ $campus->city }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <span
                                class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border text-[10px] font-bold"
                                :class="selected.includes({{ $university->id }}) ? 'border-primary bg-primary text-primary-foreground' : 'border-border text-transparent'"
                            >✓</span>
                        </div>
                    </button>
                @endforeach
            </div>

            <div class="sticky bottom-4 rounded-2xl border border-border bg-card/95 p-4 shadow-lg backdrop-blur">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-muted-foreground">
                        Confirm locks your free selection. Choose carefully.
                    </p>
                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
                        <button
                            type="submit"
                            :disabled="selected.length < 1 || selected.length > limit"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground shadow-sm transition hover:bg-orange-500 disabled:cursor-not-allowed disabled:bg-stone-300 disabled:shadow-none btn-lift"
                        >
                            <x-icon name="lock-alt" /> Confirm &amp; lock
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </main>
</body>
</html>
