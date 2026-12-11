<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Volunteer Registration | HopeHaven</title>
    <link rel="stylesheet" href="{{ asset('css/volunteer-register.css') }}?v={{ substr(hash_file('sha256', public_path('css/volunteer-register.css')), 0, 12) }}">
    @include('partials.global-loader-head')
</head>
<body>
    @include('partials.global-loader')
    <header><a class="brand" href="{{ route('home') }}">HopeHaven<span>.</span></a><div style="display:flex;gap:18px;align-items:center;"><a class="back" href="{{ route('volunteer.home') }}">Volunteer Hub</a><a class="back" href="{{ route('home') }}">&larr; Back to home</a></div></header>
    <main>
        <aside><span class="eyebrow">VOLUNTEER REGISTRATION</span><div class="heart" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div><h1>Volunteer at<br>HopeHaven.</h1><p>Sign up to join weekend tutoring, clinic support, and campus activities.</p><span class="note">Local community support.</span></aside>
        <section aria-labelledby="registration-title">
            <span class="eyebrow">GET INVOLVED</span><h2 id="registration-title">Register as a volunteer</h2><p class="intro">Start with a few details about you.</p>
            <form id="volunteer-form">
                <label for="full-name">Full name <span>*</span></label><input id="full-name" name="name" autocomplete="name" maxlength="120" required placeholder="Your full name">
                <label for="email">Email <span>*</span></label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" required placeholder="you@example.com">
                <label for="phone">Phone number <span>*</span></label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="30" required placeholder="e.g. +60 12 345 6789">
                <!-- From Uiverse.io by MuhammadHasann - https://uiverse.io/MuhammadHasann/quick-goose-5
                     MIT License, Copyright (c) MuhammadHasann (Muhammad Hasan) -->
                <div class="uiverse-tilt-btn">
                    <div class="uiverse-tilt-zone uiverse-tilt-1" aria-hidden="true"></div>
                    <div class="uiverse-tilt-zone uiverse-tilt-2" aria-hidden="true"></div>
                    <div class="uiverse-tilt-zone uiverse-tilt-3" aria-hidden="true"></div>
                    <div class="uiverse-tilt-zone uiverse-tilt-4" aria-hidden="true"></div>
                    <div class="uiverse-tilt-zone uiverse-tilt-5" aria-hidden="true"></div>
                    <div class="uiverse-tilt-zone uiverse-tilt-6" aria-hidden="true"></div>
                    <button type="submit" class="uiverse-tilt-control" aria-label="Register as a volunteer"><span class="sr-only">Register as a volunteer</span></button>
                </div>
                <p id="registration-message" role="status" aria-live="polite"></p>
            </form>
        </section>
    </main>
    <script src="{{ asset('js/volunteer-register.js') }}?v={{ substr(hash_file('sha256', public_path('js/volunteer-register.js')), 0, 12) }}" defer></script>
</body>
</html>
