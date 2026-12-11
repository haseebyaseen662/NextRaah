<x-layouts.guest :title="'Forgot password'">
    <x-ui.card>
        <x-ui.card-header>
            <x-ui.card-title as="h1" class="inline-flex items-center gap-2 text-xl">
                <x-icon name="key" class="text-primary" /> Reset your password
            </x-ui.card-title>
            <x-ui.card-description>Enter your email and we will send a reset link (uses the configured mailer — currently log/array until Resend is wired).</x-ui.card-description>
        </x-ui.card-header>
        <x-ui.card-content>
            @if (session('status'))
                <x-ui.alert variant="success" class="mb-4">{{ session('status') }}</x-ui.alert>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="email" class="inline-flex items-center gap-1.5 text-sm font-medium text-foreground">
                        <x-icon name="envelope" class="text-sm text-primary" /> Email
                    </label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <x-input-error class="mt-2" :messages="$errors->get('email')" />
                </div>

                <x-ui.button type="submit" class="w-full">
                    <x-icon name="send" /> Email password reset link
                </x-ui.button>
            </form>
        </x-ui.card-content>
        <x-ui.card-footer class="justify-center">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                <x-icon name="arrow-back" /> Back to log in
            </a>
        </x-ui.card-footer>
    </x-ui.card>
</x-layouts.guest>
