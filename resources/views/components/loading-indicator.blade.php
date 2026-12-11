{{--
From Uiverse.io by SchawnnahJ - https://uiverse.io/SchawnnahJ/tough-baboon-87
MIT License, Copyright (c) SchawnnahJ
--}}
@props(['label' => 'Loading…', 'compact' => false])
<div {{ $attributes->merge(['class' => 'hh-table-loader' . ($compact ? ' is-compact' : ''), 'role' => 'status', 'aria-live' => 'polite']) }}>
    <div class="hh-loader-stage" aria-hidden="true">
        <div class="hh-uiverse-loader"></div>
    </div>
    <span>{{ $label }}</span>
</div>
