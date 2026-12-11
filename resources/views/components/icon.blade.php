@props([
    'name',
    'class' => 'text-base',
])

@php
    $icon = str_starts_with($name, 'bx') ? $name : 'bx-'.$name;
@endphp

<i {{ $attributes->merge(['class' => 'bx '.$icon.' '.$class]) }} aria-hidden="true"></i>
