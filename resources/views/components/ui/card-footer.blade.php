@props([])

<div {{ $attributes->merge(['class' => 'flex items-center p-5 pt-0']) }}>
    {{ $slot }}
</div>
