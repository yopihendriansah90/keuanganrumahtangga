@props(['name', 'size' => 20])
@php
    $icons = [
        'tag' => ['fa-solid', 'fa-tag'],
        'grid' => ['fa-solid', 'fa-gauge-high'],
        'book' => ['fa-solid', 'fa-book-open'],
        'wallet' => ['fa-solid', 'fa-wallet'],
        'goal' => ['fa-solid', 'fa-bullseye'],
        'bot' => ['fa-solid', 'fa-robot'],
        'telegram' => ['fa-brands', 'fa-telegram'],
        'users' => ['fa-solid', 'fa-users'],
        'plus' => ['fa-solid', 'fa-circle-plus'],
        'transfer' => ['fa-solid', 'fa-right-left'],
        'income' => ['fa-solid', 'fa-arrow-trend-up'],
        'expense' => ['fa-solid', 'fa-arrow-trend-down'],
        'calendar' => ['fa-solid', 'fa-calendar-days'],
        'download' => ['fa-solid', 'fa-file-arrow-down'],
        'lock' => ['fa-solid', 'fa-lock'],
        'arrow' => ['fa-solid', 'fa-arrow-right'],
    ];
    $iconClasses = $icons[$name] ?? ['fa-solid', 'fa-arrow-right'];
@endphp
<i {{ $attributes->class([...$iconClasses, 'app-icon'])->merge(['style' => "font-size: {$size}px", 'aria-hidden' => 'true']) }}></i>
