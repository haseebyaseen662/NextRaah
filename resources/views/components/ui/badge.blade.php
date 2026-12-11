@props([
    'variant' => 'default',
    'size' => 'sm',
])

@php
    $variants = [
        'default' => 'border-transparent bg-primary text-primary-foreground',
        'secondary' => 'border-transparent bg-secondary text-secondary-foreground',
        'outline' => 'border-border text-foreground',
        'success' => 'border-transparent bg-emerald-100 text-emerald-800',
        'warning' => 'border-transparent bg-amber-100 text-amber-800',
        'info' => 'border-transparent bg-orange-100 text-orange-800',
        'danger' => 'border-transparent bg-rose-100 text-rose-800',
        'muted' => 'border-transparent bg-muted text-muted-foreground',
    ];

    $sizes = [
        'sm' => 'rounded-md px-2 py-0.5 text-[10px]',
        'md' => 'rounded-lg px-2.5 py-1 text-xs',
        'lg' => 'rounded-lg px-3 py-1.5 text-sm',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center border font-semibold transition-colors '.($sizes[$size] ?? $sizes['sm']).' '.($variants[$variant] ?? $variants['default'])]) }}>
    {{ $slot }}
</span>
