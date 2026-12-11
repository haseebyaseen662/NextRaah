<x-layouts.guest :title="'Reset password'">
    <x-ui.card>
        <x-ui.card-header>
            <x-ui.card-title as="h1" class="inline-flex items-center gap-2 text-xl">
                <x-icon name="lock-open" class="text-primary" /> Choose a new password
            </x-ui.card-title>
            <x-ui.card-description>Set a new password for your NextRaah account.</x-ui.card-description>
        </x-ui.card-header>
        <x-ui.card-content>
            <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $request->route('token') }}">

                <div>
                    <label for="email" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                        <x-icon name="envelope" class="text-sm text-primary" /> Email
                    </label>
                    <input id="email" type="email" name="email" value="{{ old('email', $request->email) }}" required autofocus autocomplete="username"
                        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <x-input-error class="mt-2" :messages="$errors->get('email')" />
                </div>

                <div>
                    <label for="password" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                        <x-icon name="lock-alt" class="text-sm text-primary" /> Password
                    </label>
                    <input id="password" type="password" name="password" required autocomplete="new-password"
                        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <x-input-error class="mt-2" :messages="$errors->get('password')" />
                </div>

                <div>
                    <label for="password_confirmation" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                        <x-icon name="check-shield" class="text-sm text-primary" /> Confirm password
                    </label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                </div>

                <x-ui.button type="submit" class="w-full">
                    <x-icon name="check" /> Reset password
                </x-ui.button>
            </form>
        </x-ui.card-content>
    </x-ui.card>
</x-layouts.guest>
