<x-layouts.guest :title="'Create account'">
    <x-ui.card>
        <x-ui.card-header>
            <x-ui.card-title as="h1" class="inline-flex items-center gap-2 text-xl">
                <x-icon name="user-plus" class="text-primary" /> Create your account
            </x-ui.card-title>
            <x-ui.card-description>Free plan: pick your class, then lock one dream university for alerts and your personal dashboard.</x-ui.card-description>
        </x-ui.card-header>
        <x-ui.card-content>
            <form method="POST" action="{{ route('register') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="name" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                        <x-icon name="user" class="text-sm text-primary" /> Name
                    </label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name"
                        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>

                <div>
                    <label for="email" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                        <x-icon name="envelope" class="text-sm text-primary" /> Email
                    </label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"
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

                <p class="text-xs leading-relaxed text-muted-foreground">
                    By creating an account, you agree to our
                    <a href="{{ route('terms') }}" class="font-medium text-primary hover:underline" target="_blank" rel="noopener">Terms of Service</a>
                    and
                    <a href="{{ route('privacy') }}" class="font-medium text-primary hover:underline" target="_blank" rel="noopener">Privacy Policy</a>.
                </p>

                <x-ui.button type="submit" class="w-full">
                    <x-icon name="user-plus" /> Create account
                </x-ui.button>
            </form>
        </x-ui.card-content>
        <x-ui.card-footer class="justify-center">
            <p class="text-sm text-muted-foreground">
                Already registered?
                <a href="{{ route('login') }}" class="font-semibold text-primary hover:underline">Log in</a>
            </p>
        </x-ui.card-footer>
    </x-ui.card>
</x-layouts.guest>
