@props(['value' => 0])

@php
    $value = max(0, min(100, (int) $value));
@endphp

<div {{ $attributes->merge(['class' => 'relative h-2 w-full overflow-hidden rounded-full bg-secondary', 'role' => 'progressbar', 'aria-valuenow' => $value, 'aria-valuemin' => 0, 'aria-valuemax' => 100]) }}>
    <div class="h-full bg-primary transition-all duration-300 ease-out" style="width: {{ $value }}%"></div>
</div>
