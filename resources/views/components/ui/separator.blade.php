@props(['orientation' => 'horizontal'])

@if ($orientation === 'vertical')
    <div {{ $attributes->merge(['class' => 'mx-2 h-full w-px shrink-0 bg-border', 'role' => 'separator']) }}></div>
@else
    <div {{ $attributes->merge(['class' => 'my-2 h-px w-full shrink-0 bg-border', 'role' => 'separator']) }}></div>
@endif
