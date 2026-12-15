<link rel="stylesheet" href="{{ asset('css/global-loader.css') }}?v={{ file_exists(public_path('css/global-loader.css')) ? substr(hash_file('sha256', public_path('css/global-loader.css')), 0, 12) : '1' }}">
@unless (request()->routeIs('home'))
<link rel="stylesheet" href="{{ asset('css/rubber-band.css') }}?v={{ file_exists(public_path('css/rubber-band.css')) ? substr(hash_file('sha256', public_path('css/rubber-band.css')), 0, 12) : '1' }}">
<script src="{{ asset('js/rubber-band.js') }}?v={{ file_exists(public_path('js/rubber-band.js')) ? substr(hash_file('sha256', public_path('js/rubber-band.js')), 0, 12) : '1' }}" defer></script>
@endunless
<link rel="stylesheet" href="{{ asset('css/mask-reveal.css') }}?v={{ file_exists(public_path('css/mask-reveal.css')) ? substr(hash_file('sha256', public_path('css/mask-reveal.css')), 0, 12) : '1' }}">
<script src="{{ asset('js/mask-reveal.js') }}?v={{ file_exists(public_path('js/mask-reveal.js')) ? substr(hash_file('sha256', public_path('js/mask-reveal.js')), 0, 12) : '1' }}" defer></script>
