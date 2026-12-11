<x-mail::message>
# New admission update

Hi {{ $user->name }},

**{{ $event->university?->name }}** published an update:

**{{ $event->title }}**

@if ($event->event_date)
Date: {{ $event->event_date->format('d M Y') }}
@endif

Status: {{ $event->status->value }}

@if ($event->source_url)
<x-mail::button :url="$event->source_url">
View source
</x-mail::button>
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
