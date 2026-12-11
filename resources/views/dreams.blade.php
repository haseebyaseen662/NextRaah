<x-layouts.app :title="'Dream universities'" subtitle="Locked free watchlist">
    <section class="w-full space-y-5">
        <div>
            <h1 class="text-xl font-semibold text-foreground">Your dream universities</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ $universities->count() }} / {{ $limit }} selected
                @if ($lockedAt)
                    · confirmed {{ $lockedAt->toFormattedDateString() }}
                @endif
            </p>
        </div>

        @if (session('status'))
            <x-ui.alert variant="info">{{ session('status') }}</x-ui.alert>
        @endif

        <x-input-error :messages="$errors->get('university_ids')" />
        <x-input-error :messages="$errors->get('plan_code')" />

        @unless ($canEdit)
            <div class="relative w-full overflow-hidden rounded-xl border border-border shadow-sm">
                <img
                    src="{{ asset('images/banner.png') }}"
                    alt=""
                    class="absolute inset-0 h-full w-full object-cover"
                >
                <div class="relative flex min-h-52 items-center justify-end py-8 pr-16 pl-5 sm:min-h-64 sm:py-10 sm:pr-28 lg:pr-36">
                    <a
                        href="{{ route('pricing') }}"
                        class="inline-flex shrink-0 items-center justify-center rounded-lg border border-dotted border-[#FC5C01] bg-white px-5 py-2.5 font-monolight text-[28px] font-black italic leading-none text-[#FC5C01] transition hover:bg-white/90"
                        style="font-family: Monolight, sans-serif; font-weight: 900; font-style: italic;"
                    >
                        Upgrade Plan
                    </a>
                </div>
            </div>
        @endunless

        <ul class="grid w-full gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($universities as $university)
                @php
                    $logoUrl = $university->logoUrl();
                    $displayName = $university->fullName() ?? $university->name;
                @endphp
                <li class="min-w-0">
                    <x-ui.card class="flex h-full flex-col gap-4 p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                @if ($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="" class="h-14 w-14 shrink-0 rounded-xl bg-white object-contain p-1.5 ring-1 ring-border">
                                @else
                                    <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl border border-border text-sm font-semibold text-foreground">
                                        {{ $university->initials() }}
                                    </div>
                                @endif
                                <div class="min-w-0 space-y-1">
                                    <p class="text-base font-semibold leading-snug break-words text-foreground">{{ $displayName }}</p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ $university->name }}
                                        · Tier {{ $university->tier->value }}
                                        @if ($university->test_name)
                                            · {{ $university->test_name }}
                                        @endif
                                    </p>
                                </div>
                            </div>
                            @if ($lockedAt)
                                <span class="inline-flex shrink-0 items-center gap-1 rounded-md border border-border px-2 py-1 text-[11px] font-semibold text-muted-foreground">
                                    <x-icon name="lock-alt" class="text-sm" /> Locked
                                </span>
                            @endif
                        </div>

                        @if ($university->campuses->isNotEmpty())
                            <div class="flex flex-wrap gap-2">
                                @foreach ($university->campuses as $campus)
                                    <x-ui.badge variant="outline" size="md">{{ $campus->name }} · {{ $campus->city }}</x-ui.badge>
                                @endforeach
                            </div>
                        @endif

                        <div class="mt-auto flex items-center justify-end border-t border-border pt-3">
                            <a href="{{ $university->official_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-semibold text-orange-700 hover:text-primary">
                                Official site <x-icon name="link-external" class="text-sm" />
                            </a>
                        </div>
                    </x-ui.card>
                </li>
            @endforeach
        </ul>

        @if ($canEdit && $suggested->isNotEmpty())
            <x-ui.card class="w-full">
                <x-ui.card-header>
                    <x-ui.card-title>Update dream universities</x-ui.card-title>
                    <x-ui.card-description>Pick up to {{ $limit }} from your personalized list.</x-ui.card-description>
                </x-ui.card-header>
                <x-ui.card-content class="px-6 pb-6">
                    <form
                        method="POST"
                        action="{{ route('dreams.update') }}"
                        class="space-y-4"
                        x-data="{
                            selected: @js($universities->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
                            limit: {{ $limit }},
                            toggle(id) {
                                id = Number(id);
                                if (this.selected.includes(id)) {
                                    this.selected = this.selected.filter(v => v !== id);
                                    return;
                                }
                                if (this.selected.length >= this.limit) return;
                                this.selected.push(id);
                            }
                        }"
                    >
                        @csrf
                        @method('PUT')
                        <template x-for="id in selected" :key="id">
                            <input type="hidden" name="university_ids[]" :value="id">
                        </template>
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($suggested as $university)
                                <button
                                    type="button"
                                    @click="toggle({{ $university->id }})"
                                    :class="selected.includes({{ $university->id }})
                                        ? 'border-primary bg-orange-50 ring-2 ring-orange-200'
                                        : 'border-border bg-card hover:border-orange-300'"
                                    class="rounded-2xl border p-4 text-left shadow-sm transition"
                                >
                                    <div class="flex items-start gap-3">
                                        @if ($university->logoUrl())
                                            <img src="{{ $university->logoUrl() }}" alt="" class="h-10 w-10 shrink-0 rounded-full bg-white object-contain ring-1 ring-border">
                                        @endif
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-foreground">{{ $university->fullName() ?? $university->name }}</p>
                                            <p class="mt-1 text-xs text-muted-foreground">@if($university->test_name){{ $university->test_name }}@endif</p>
                                        </div>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                        <button
                            type="submit"
                            :disabled="selected.length < 1 || selected.length > limit"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground shadow-sm transition hover:bg-orange-500 disabled:cursor-not-allowed disabled:bg-stone-300"
                        >
                            Save dream universities
                        </button>
                    </form>
                </x-ui.card-content>
            </x-ui.card>
        @endif
    </section>
</x-layouts.app>
