@props([])

<div {{ $attributes->merge(['class' => 'p-5 pt-0']) }}>
    {{ $slot }}
</div>
