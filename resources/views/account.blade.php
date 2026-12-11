<x-layouts.app :title="'Account'" subtitle="Manage your profile and alert preferences">
    <section class="w-full">
        <x-ui.card class="w-full">
            <x-ui.card-content class="p-6 sm:p-8">
                <form
                    method="POST"
                    action="{{ route('account.update') }}"
                    enctype="multipart/form-data"
                    class="space-y-8"
                    x-data="{
                        previewUrl: @js($user->avatarUrl()),
                        removeAvatar: false,
                        initials: @js($userInitials ?? 'U'),
                        pickAvatar() {
                            this.$refs.avatarInput.click();
                        },
                        onAvatarSelected(event) {
                            const file = event.target.files?.[0];
                            if (! file) {
                                return;
                            }
                            this.removeAvatar = false;
                            if (this.previewUrl && this.previewUrl.startsWith('blob:')) {
                                URL.revokeObjectURL(this.previewUrl);
                            }
                            this.previewUrl = URL.createObjectURL(file);
                        },
                        clearAvatar() {
                            this.removeAvatar = true;
                            if (this.previewUrl && this.previewUrl.startsWith('blob:')) {
                                URL.revokeObjectURL(this.previewUrl);
                            }
                            this.previewUrl = null;
                            if (this.$refs.avatarInput) {
                                this.$refs.avatarInput.value = '';
                            }
                        },
                    }"
                >
                    @csrf
                    @method('PUT')

                    <div class="space-y-4">
                        <h2 class="text-sm font-semibold tracking-wide text-muted-foreground uppercase">Profile</h2>

                        <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                            <div class="relative h-20 w-20 shrink-0">
                                <template x-if="previewUrl">
                                    <img :src="previewUrl" alt="" class="h-20 w-20 rounded-full object-cover ring-1 ring-border">
                                </template>
                                <template x-if="! previewUrl">
                                    <span class="flex h-20 w-20 items-center justify-center rounded-full bg-orange-100 text-lg font-bold text-orange-800 ring-1 ring-border" x-text="initials"></span>
                                </template>
                            </div>

                            <div class="min-w-0 space-y-2">
                                <p class="text-sm font-semibold text-foreground">Profile photo</p>
                                <p class="text-sm text-muted-foreground">JPG, PNG, or WebP up to 2 MB.</p>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex h-9 items-center justify-center rounded-lg border border-input bg-background px-3 text-sm font-semibold text-foreground transition hover:bg-muted"
                                        @click="pickAvatar()"
                                    >
                                        Update
                                    </button>
                                    <button
                                        type="button"
                                        class="inline-flex h-9 items-center justify-center rounded-lg border border-input bg-background px-3 text-sm font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-50"
                                        @click="clearAvatar()"
                                        :disabled="! previewUrl && ! removeAvatar"
                                    >
                                        Remove
                                    </button>
                                </div>
                                <input
                                    x-ref="avatarInput"
                                    id="avatar"
                                    type="file"
                                    name="avatar"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="sr-only"
                                    @change="onAvatarSelected($event)"
                                >
                                <input type="hidden" name="remove_avatar" :value="removeAvatar ? '1' : '0'">
                                <x-input-error :messages="$errors->get('avatar')" />
                            </div>
                        </div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div class="min-w-0">
                                <label for="name" class="block text-sm font-semibold text-foreground">Name</label>
                                <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required
                                    class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                <x-input-error :messages="$errors->get('name')" />
                            </div>

                            <div class="min-w-0">
                                <label for="email" class="block text-sm font-semibold text-foreground">Email</label>
                                <input id="email" type="email" value="{{ $user->email }}" disabled
                                    class="mt-1.5 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 py-2.5 text-sm text-muted-foreground">
                                <p class="mt-1 text-xs text-muted-foreground">Email changes are not available in this phase.</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4 border-t border-border pt-8">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                            <h2 class="text-sm font-semibold tracking-wide text-muted-foreground uppercase">Watchlist</h2>
                        </div>

                        <div class="rounded-xl border border-primary bg-primary p-5 text-primary-foreground sm:p-6">
                            <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-primary-foreground">Dream university</p>
                                    @if ($dreamUniversities->isNotEmpty())
                                        <ul class="mt-3 space-y-4">
                                            @foreach ($dreamUniversities as $university)
                                                <li class="min-w-0">
                                                    <p class="text-base font-semibold leading-snug text-primary-foreground">{{ $university->fullName() ?? $university->name }}</p>
                                                    @if ($university->test_name)
                                                        <div class="mt-2 flex flex-wrap gap-2">
                                                            <span class="rounded-md border border-white/35 bg-white/15 px-2.5 py-1 text-xs font-semibold text-primary-foreground">{{ $university->test_name }}</span>
                                                        </div>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if ($user->dream_selection_locked_at)
                                            <p class="mt-3 text-xs text-primary-foreground/80">
                                                Locked {{ $user->dream_selection_locked_at->toFormattedDateString() }}
                                            </p>
                                        @endif
                                    @else
                                        <p class="mt-2 text-sm text-primary-foreground/80">No dream university selected yet.</p>
                                    @endif
                                </div>

                                <a href="{{ route('dreams') }}" class="inline-flex h-9 shrink-0 items-center justify-center rounded-lg bg-white px-3.5 text-sm font-semibold text-primary shadow-sm transition hover:bg-orange-50 sm:pt-0">
                                    Manage dream university
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4 border-t border-border pt-8">
                        <h2 class="text-sm font-semibold tracking-wide text-muted-foreground uppercase">Notifications</h2>

                        <div class="space-y-3">
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-muted/40 p-4 sm:p-5">
                                <input type="hidden" name="in_app_alerts_enabled" value="0">
                                <input type="checkbox" name="in_app_alerts_enabled" value="1" class="mt-1 size-4 shrink-0 rounded border-input text-primary focus:ring-ring"
                                    @checked(old('in_app_alerts_enabled', $user->in_app_alerts_enabled))>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-foreground">In-app notifications</span>
                                    <span class="mt-1 block text-sm leading-relaxed text-muted-foreground">Show new admission updates in the header notification panel.</span>
                                </span>
                            </label>

                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-muted/40 p-4 sm:p-5">
                                <input type="hidden" name="email_alerts_enabled" value="0">
                                <input type="checkbox" name="email_alerts_enabled" value="1" class="mt-1 size-4 shrink-0 rounded border-input text-primary focus:ring-ring"
                                    @checked(old('email_alerts_enabled', $user->email_alerts_enabled))>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-foreground">Email notifications</span>
                                    <span class="mt-1 block text-sm leading-relaxed text-muted-foreground">Send new admission updates to your inbox when email delivery is connected.</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="flex justify-end border-t border-border pt-8">
                        <x-ui.button type="submit" class="w-full sm:w-auto">
                            <x-icon name="save" /> Save preferences
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card-content>
        </x-ui.card>
    </section>
</x-layouts.app>
