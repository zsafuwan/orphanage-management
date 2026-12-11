{{--
From Uiverse.io by barisdogansutcu - https://uiverse.io/barisdogansutcu/little-penguin-13
MIT License, Copyright (c) barisdogansutcu (Barış Doğan Sütçü)
--}}
@props(['size' => 'md'])
@php
    $sizeClass = $size === 'sm' ? 'hh-download-btn-sm' : '';
    $iconSize = $size === 'sm' ? 16 : 20;
    $trayIconSize = $size === 'sm' ? 18 : 24;
@endphp
<button {{ $attributes->merge(['type' => 'button', 'class' => trim("hh-download-btn {$sizeClass}")]) }}>
    <span class="hh-download-docs">
        <svg viewBox="0 0 24 24" width="{{ $iconSize }}" height="{{ $iconSize }}" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
            <polyline points="14 2 14 8 20 8"></polyline>
            <line x1="16" y1="13" x2="8" y2="13"></line>
            <line x1="16" y1="17" x2="8" y2="17"></line>
            <polyline points="10 9 9 9 8 9"></polyline>
        </svg>
        <span>{{ $slot }}</span>
    </span>
    <span class="hh-download-tray" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="{{ $trayIconSize }}" height="{{ $trayIconSize }}" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
            <polyline points="7 10 12 15 17 10"></polyline>
            <line x1="12" y1="15" x2="12" y2="3"></line>
        </svg>
    </span>
</button>
