<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account | HopeHaven</title>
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
            <div class="story-copy"><h2>Join the team<br>caring for every child.</h2><p>Create your account to access child welfare, shifts, supplies, donations, and community programs.</p></div>
            <div class="story-footer">HopeHaven Operations</div>
        </aside>
        <section class="login-panel" aria-labelledby="register-title">
            <div class="panel-top"><span class="eyebrow">NEW HOPEHAVEN ACCOUNT</span></div>
            <h1 id="register-title">Create account<span>.</span></h1>
            <p class="login-intro">Register to sign in to your HopeHaven workspace.</p>
            <ul class="login-roles" aria-label="For all HopeHaven users"><li>Admin</li><li>Director</li><li>Staff</li><li>Volunteer</li></ul>
            @if (! $accountsReady)
                <p class="login-notice" role="status">Account registration is not available yet. Please contact your administrator.</p>
            @endif
            @if ($errors->any())
                <div class="login-error" role="alert">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ url('/register') }}" id="register-form">
                @csrf
                <label for="register-name">Full name</label>
                <input id="register-name" name="name" type="text" autocomplete="name" value="{{ old('name') }}" placeholder="e.g. Nurse Mary" maxlength="255" required @error('name') aria-invalid="true" @enderror>

                <label for="register-email">Email address</label>
                <input id="register-email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" placeholder="you@example.com" maxlength="254" required @error('email') aria-invalid="true" @enderror>

                <label for="register-role">Account role</label>
                @php $selectedRole = old('role', 'volunteer'); @endphp
                <select id="register-role" name="role" required @error('role') aria-invalid="true" @enderror>
                    <option value="volunteer" @selected($selectedRole === 'volunteer')>Volunteer</option>
                    <option value="staff" @selected($selectedRole === 'staff')>Staff</option>
                    <option value="director" @selected($selectedRole === 'director')>Director</option>
                    <option value="admin" @selected($selectedRole === 'admin')>Admin</option>
                </select>

                <label for="register-password">Password</label>
                <div class="password-field"><input id="register-password" name="password" type="password" autocomplete="new-password" placeholder="Create a password (min 8 characters)" required @error('password') aria-invalid="true" @enderror><button class="password-toggle" type="button" aria-label="Show password" aria-controls="register-password" aria-pressed="false" hidden>Show</button></div>

                <label for="register-password-confirm">Confirm password</label>
                <div class="password-field"><input id="register-password-confirm" name="password_confirmation" type="password" autocomplete="new-password" placeholder="Re-enter your password" required><button class="password-toggle" type="button" aria-label="Show password" aria-controls="register-password-confirm" aria-pressed="false" hidden>Show</button></div>

                <div class="login-options"><span>Already registered with HopeHaven?</span><a href="{{ route('home') }}#contact">Need help?</a></div>
                <button class="login-submit" type="submit" @disabled(! $accountsReady)>Create account <span aria-hidden="true">→</span></button>
            </form>
            <p class="login-join">Already have an account? <a href="{{ route('login') }}">Log in <span aria-hidden="true">→</span></a></p>
            <p class="login-caption">One account. A shared purpose.</p>
        </section>
    </main>
    <footer class="login-footer">HopeHaven <span aria-hidden="true">·</span> Here for brighter days.</footer>
</body>
</html>
