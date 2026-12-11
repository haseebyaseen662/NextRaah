@props(['as' => 'h3'])

<{{ $as }} {{ $attributes->merge(['class' => 'text-sm font-semibold leading-none tracking-tight text-foreground']) }}>
    {{ $slot }}
</{{ $as }}>
