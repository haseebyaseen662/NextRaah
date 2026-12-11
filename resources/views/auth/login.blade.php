<x-layouts.guest :title="'Log in'">
    <x-ui.card>
        <x-ui.card-header>
            <x-ui.card-title as="h1" class="inline-flex items-center gap-2 text-xl">
                <x-icon name="log-in" class="text-primary" /> Welcome back
            </x-ui.card-title>
            <x-ui.card-description>Log in to see dates for your dream universities.</x-ui.card-description>
        </x-ui.card-header>
        <x-ui.card-content>
            @if (session('status'))
                <x-ui.alert variant="success" class="mb-4">{{ session('status') }}</x-ui.alert>
            @endif

            <form method="POST" action="{{ route('login') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="email" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                        <x-icon name="envelope" class="text-sm text-primary" /> Email
                    </label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <x-input-error class="mt-2" :messages="$errors->get('email')" />
                </div>

                <div>
                    <div class="flex items-center justify-between gap-3">
                        <label for="password" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                            <x-icon name="lock-alt" class="text-sm text-primary" /> Password
                        </label>
                        <a href="{{ route('password.request') }}" class="text-xs font-medium text-primary hover:underline">Forgot password?</a>
                    </div>
                    <input id="password" type="password" name="password" required autocomplete="current-password"
                        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <x-input-error class="mt-2" :messages="$errors->get('password')" />
                </div>

                <label class="flex items-center gap-2 text-sm text-muted-foreground">
                    <input type="checkbox" name="remember" class="rounded border-input text-primary focus:ring-ring">
                    Remember me
                </label>

                <x-ui.button type="submit" class="w-full">
                    <x-icon name="log-in" /> Log in
                </x-ui.button>
            </form>
        </x-ui.card-content>
        <x-ui.card-footer class="justify-center">
            <p class="text-sm text-muted-foreground">
                No account?
                <a href="{{ route('register') }}" class="font-semibold text-primary hover:underline">Create one</a>
            </p>
        </x-ui.card-footer>
    </x-ui.card>
</x-layouts.guest>
