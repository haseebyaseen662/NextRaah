@props(['variant' => 'default'])

@php
    $variants = [
        'default' => 'border-border bg-card text-foreground',
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
        'info' => 'border-sky-200 bg-sky-50 text-sky-900',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
        'destructive' => 'border-rose-200 bg-rose-50 text-rose-900',
    ];
@endphp

<div role="status" {{ $attributes->merge(['class' => 'relative w-full rounded-xl border px-4 py-3 text-sm '.($variants[$variant] ?? $variants['default'])]) }}>
    {{ $slot }}
</div>
