<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in | HopeHaven</title>
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ substr(hash_file('sha256', public_path('css/login.css')), 0, 12) }}">
    <script src="{{ asset('js/login.js') }}?v={{ substr(hash_file('sha256', public_path('js/login.js')), 0, 12) }}" defer></script>
    @include('partials.global-loader-head')
</head>
<body>
    @include('partials.global-loader')
    <header class="login-header"><a class="login-brand" href="{{ route('home') }}"><span class="brand-heart" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg></span>HopeHaven<span class="brand-dot">.</span></a><a class="home-link" href="{{ route('home') }}">Back to home <span aria-hidden="true">&rarr;</span></a></header>
    <main class="login-shell">
        <aside class="login-story" aria-label="Welcome to HopeHaven">
            <span class="eyebrow">HOPEHAVEN CARE PORTAL</span>
            <div class="care-art" aria-hidden="true"><div class="art-orbit"></div><div class="art-house"><span><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/><path d="M9.5 20v-6h5v6"/></svg></span></div><span class="art-note">Daily care<br>and clear records.</span><span class="art-dot"></span></div>
            <div class="story-copy"><h2>One workspace for<br>staff and volunteers.</h2><p>Manage child welfare, shifts, inventory, and donations in one place.</p></div>
            <div class="story-footer">HopeHaven Operations</div>
        </aside>
        <section class="login-panel" aria-labelledby="login-title">
            <div class="panel-top"><span class="eyebrow">YOUR HOPEHAVEN ACCOUNT</span></div>
            <h1 id="login-title">Welcome back<span>.</span></h1>
            <p class="login-intro">A new day to make a difference.</p>
            <ul class="login-roles" aria-label="For all HopeHaven users"><li>Admin</li><li>Director</li><li>Staff</li><li>Volunteer</li></ul>
            @if (! $accountsReady)
                <p class="login-notice" role="status">Account sign-in is not available yet. Please contact your administrator.</p>
            @endif
            @if ($errors->any())
                <div class="login-error" role="alert">{{ $errors->first() }}</div>
            @endif
            @if (session('status'))<p class="login-notice" role="status">{{ session('status') }}</p>@endif
            <form method="POST" action="{{ url('/login') }}" id="login-form">
                @csrf
                <label for="login-email">Email address</label>
                <input id="login-email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" placeholder="you@example.com" maxlength="254" required @error('email') aria-invalid="true" @enderror>
                <label for="login-password">Password</label>
                <div class="password-field"><input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required><button class="password-toggle" type="button" aria-label="Show password" aria-controls="login-password" aria-pressed="false" hidden>Show</button></div>
                <div class="login-options"><label class="remember-label"><input name="remember" type="checkbox" value="1" @checked(old('remember'))> Remember me</label><a href="{{ route('home') }}#contact">Need help?</a></div>
                <button class="login-submit" type="submit" @disabled(! $accountsReady)>Log in <span aria-hidden="true">→</span></button>
            </form>
            <p class="login-join">New to HopeHaven? <a href="{{ route('register') }}">Create an account <span aria-hidden="true">→</span></a><br>Or <a href="{{ route('volunteer.register') }}">register as a community volunteer <span aria-hidden="true">↗</span></a></p>
            <p class="login-caption">One login. A shared purpose.</p>
        </section>
    </main>
    <footer class="login-footer">HopeHaven <span aria-hidden="true">·</span> Here for brighter days.</footer>
</body>
</html>
