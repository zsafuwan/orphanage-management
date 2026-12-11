{{--
From Uiverse.io by SchawnnahJ - https://uiverse.io/SchawnnahJ/tough-baboon-87
MIT License, Copyright (c) SchawnnahJ
--}}
<div id="hh_global_loader" class="hh-loader-overlay" role="status" aria-live="polite" aria-label="Loading" aria-hidden="true">
    <div class="hh-loader-stage">
        <div class="hh-uiverse-loader" aria-hidden="true"></div>
    </div>
</div>
<script src="{{ asset('js/global-loader.js') }}?v={{ file_exists(public_path('js/global-loader.js')) ? substr(hash_file('sha256', public_path('js/global-loader.js')), 0, 12) : '1' }}"></script>
