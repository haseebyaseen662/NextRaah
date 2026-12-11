<x-layouts.app :title="'Help Center'" subtitle="FAQ and product basics">
    <section class="mx-auto max-w-3xl space-y-4">
        <div>
            <h2 class="text-xl font-semibold text-foreground">Help Center</h2>
            <p class="mt-1 text-sm text-muted-foreground">Quick answers about how NextRaah works.</p>
        </div>

        <x-ui.card>
            <x-ui.card-header>
                <x-ui.card-title>Where do dates come from?</x-ui.card-title>
            </x-ui.card-header>
            <x-ui.card-content class="px-6 pb-6 text-sm text-muted-foreground">
                We scrape public official university admission and schedule pages, then extract registration, entry-test, and merit milestones. Every event keeps a source link back to the official page.
            </x-ui.card-content>
        </x-ui.card>

        <x-ui.card>
            <x-ui.card-header>
                <x-ui.card-title>What is a dream university?</x-ui.card-title>
            </x-ui.card-header>
            <x-ui.card-content class="px-6 pb-6 text-sm text-muted-foreground">
                You lock one dream university on the free plan. Dashboard, Dates, and Announcement only show events for that watchlist. Change it from Account → Manage dream university after upgrading.
            </x-ui.card-content>
        </x-ui.card>

        <x-ui.card>
            <x-ui.card-header>
                <x-ui.card-title>How do I refresh my results?</x-ui.card-title>
            </x-ui.card-header>
            <x-ui.card-content class="px-6 pb-6 text-sm text-muted-foreground">
                Open your dashboard and click Refresh to load the latest results for your dream universities.
            </x-ui.card-content>
        </x-ui.card>

        <x-ui.card>
            <x-ui.card-header>
                <x-ui.card-title>Need more help?</x-ui.card-title>
            </x-ui.card-header>
            <x-ui.card-content class="px-6 pb-6 text-sm text-muted-foreground">
                Email <a href="mailto:support@nextraah.com" class="font-medium text-primary hover:underline">support@nextraah.com</a>.
                For legal details, see our
                <a href="{{ route('terms') }}" class="font-medium text-primary hover:underline">Terms</a>
                and
                <a href="{{ route('privacy') }}" class="font-medium text-primary hover:underline">Privacy Policy</a>.
                Always verify important deadlines on the university’s official admissions page using the Source links in Dates and Announcement.
            </x-ui.card-content>
        </x-ui.card>
    </section>
</x-layouts.app>
