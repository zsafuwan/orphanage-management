<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Volunteer Hub | HopeHaven</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/volunteer-home.css') }}?v={{ file_exists(public_path('css/volunteer-home.css')) ? substr(hash_file('sha256', public_path('css/volunteer-home.css')), 0, 12) : '1' }}">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" defer></script>
    @include('partials.global-loader-head')
</head>
<body>
    @include('partials.global-loader')
    <header class="vh-header">
        <div class="vh-header-inner">
            <a href="{{ route('volunteer.home') }}" class="vh-brand">
                <span>HopeHaven<span class="dot">.</span></span>
                <span class="vh-brand-tag">Volunteer Hub</span>
            </a>

            <nav class="vh-nav" aria-label="Volunteer sections">
                <a href="#donation-stats">Donation Stats</a>
                <a href="#nearby-orphanages">Nearby Orphanages</a>
                <a href="#upcoming-events">Events</a>
                <a href="#event-history">Event History</a>
                <a href="{{ route('home') }}">Main Home</a>
            </nav>

            <div class="vh-actions">
                <a href="{{ route('donate') }}" class="vh-btn-outline">
                    <i class="fas fa-heart" aria-hidden="true"></i> Donate Online
                </a>
                <a href="{{ route('volunteer.register') }}" class="vh-btn-primary">
                    <i class="fas fa-user-plus" aria-hidden="true"></i> Register
                </a>
            </div>
        </div>
    </header>

    <main class="vh-main">
        <!-- Hero Overview -->
        <section class="vh-hero" aria-labelledby="vh-hero-heading">
            <div>
                <span class="vh-eyebrow">VOLUNTEER &amp; COMMUNITY HOMEPAGE</span>
                <h1 id="vh-hero-heading">Find nearby homes, join events, and track giving.</h1>
                <p>Explore Malaysian children's homes close to you, view how many volunteers and supporters have donated, sign up for campus activities, and browse past event records.</p>
                <div class="vh-hero-cta">
                    <a href="{{ route('volunteer.register') }}" class="vh-btn-light">
                        <i class="fas fa-calendar-check" aria-hidden="true"></i> Join as Volunteer
                    </a>
                    <a href="{{ route('donate') }}" class="vh-btn-ghost">
                        <i class="fas fa-hand-holding-heart" aria-hidden="true"></i> Donate via Billplz
                    </a>
                </div>
            </div>

            <div class="vh-hero-summary" aria-label="Live community snapshot">
                <div class="vh-hero-summary-row">
                    <span>Supporters who donated</span>
                    <strong id="vh_hero_donors">0</strong>
                </div>
                <div class="vh-hero-summary-row">
                    <span>Total contributions logged</span>
                    <strong id="vh_hero_raised">RM 0.00</strong>
                </div>
                <div class="vh-hero-summary-row">
                    <span>Active volunteer events</span>
                    <strong id="vh_hero_events">0</strong>
                </div>
            </div>
        </section>

        <!-- 4 KPI Cards -->
        <section class="vh-stats-grid" aria-label="Volunteer homepage statistics">
            <article class="vh-stat-card">
                <div class="vh-stat-head">
                    <span>Volunteers &amp; Donors Donated</span>
                    <span class="vh-stat-icon is-lavender"><i class="fas fa-users" aria-hidden="true"></i></span>
                </div>
                <div class="vh-stat-value" id="vh_kpi_donors_count">0</div>
                <div class="vh-stat-sub">Unique supporters who contributed</div>
            </article>

            <article class="vh-stat-card">
                <div class="vh-stat-head">
                    <span>Total Donations Raised</span>
                    <span class="vh-stat-icon is-green"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i></span>
                </div>
                <div class="vh-stat-value" id="vh_kpi_donated_total">RM 0.00</div>
                <div class="vh-stat-sub">Recorded across online &amp; direct gifts</div>
            </article>

            <article class="vh-stat-card">
                <div class="vh-stat-head">
                    <span>Upcoming Events</span>
                    <span class="vh-stat-icon is-amber"><i class="fas fa-calendar-alt" aria-hidden="true"></i></span>
                </div>
                <div class="vh-stat-value" id="vh_kpi_upcoming_count">0</div>
                <div class="vh-stat-sub">Open sessions accepting volunteers</div>
            </article>

            <article class="vh-stat-card">
                <div class="vh-stat-head">
                    <span>Event History Logs</span>
                    <span class="vh-stat-icon is-slate"><i class="fas fa-history" aria-hidden="true"></i></span>
                </div>
                <div class="vh-stat-value" id="vh_kpi_history_count">0</div>
                <div class="vh-stat-sub">Completed events &amp; attendance entries</div>
            </article>
        </section>

        <!-- Volunteer & Donation Statistics -->
        <section id="donation-stats" class="vh-section" aria-labelledby="donation-stats-heading">
            <div class="vh-section-head">
                <div>
                    <span class="vh-section-eyebrow">GIVING STATISTICS</span>
                    <h2 id="donation-stats-heading">Volunteer &amp; supporter donations</h2>
                    <p>Monthly giving chart, total RM donated, and which orphanages received contributions.</p>
                </div>
                <div class="vh-donation-controls">
                    <select id="vh_donor_filter" class="vh-select" aria-label="Filter by volunteer or supporter">
                        <option value="all">All Volunteers &amp; Supporters</option>
                    </select>
                    <select id="vh_donation_year_select" class="vh-select" aria-label="Filter by year">
                        <option value="">Current Year</option>
                    </select>
                    <a href="{{ route('donate') }}" class="vh-btn-primary">
                        <i class="fas fa-heart" aria-hidden="true"></i> Contribute Now
                    </a>
                </div>
            </div>

            <div class="vh-donation-highlights">
                <div class="vh-highlight-box is-primary">
                    <span class="vh-highlight-label">Total Money Donated</span>
                    <strong class="vh-highlight-value" id="vh_donation_total_highlight">RM 0.00</strong>
                    <span class="vh-highlight-sub" id="vh_stat_tx_count">0 Recorded Gifts</span>
                </div>
                <div class="vh-highlight-box">
                    <span class="vh-highlight-label">Orphanages Donated To</span>
                    <strong class="vh-highlight-value" id="vh_stat_orphanages_supported">0 Homes</strong>
                    <span class="vh-highlight-sub" id="vh_stat_billplz_count">0 Billplz Online Payments</span>
                </div>
                <div class="vh-highlight-box">
                    <span class="vh-highlight-label">Supporters Who Donated</span>
                    <strong class="vh-highlight-value" id="vh_stat_donor_total">0 Supporters</strong>
                    <span class="vh-highlight-sub" id="vh_stat_volunteers_count">0 Registered Volunteers</span>
                </div>
            </div>

            <div class="vh-donation-visuals">
                <div class="vh-chart-card">
                    <div class="vh-subcard-head">
                        <div>
                            <h3>Monthly Donations (RM)</h3>
                            <p id="vh_chart_subtitle">Monthly total received across Jan - Dec</p>
                        </div>
                    </div>
                    <div class="vh-chart-wrap">
                        <canvas id="vh_monthly_donation_chart" aria-label="Monthly donations chart in RM"></canvas>
                    </div>
                </div>

                <div class="vh-orphanages-donated-card">
                    <div class="vh-subcard-head">
                        <div>
                            <h3>Orphanages Donated To</h3>
                            <p>Homes receiving funds from selected contributions</p>
                        </div>
                    </div>
                    <div id="vh_orphanage_donations_list" class="vh-donated-home-list">
                        <x-loading-indicator compact label="Loading orphanage allocations…" />
                    </div>
                </div>
            </div>

            <div style="margin-top: 24px;">
                <h3 style="margin: 0 0 12px; font-family: 'Manrope', sans-serif; font-size: 18px; color: #1c3c32;">Recent Donations</h3>
                <div id="vh_recent_donations_list" class="vh-donor-list">
                    <x-loading-indicator compact label="Loading donation records…" />
                </div>
            </div>
        </section>

        <!-- Nearby Orphanages -->
        <section id="nearby-orphanages" class="vh-section" aria-labelledby="nearby-orphanages-heading">
            <div class="vh-section-head">
                <div>
                    <span class="vh-section-eyebrow">CARE LOCATIONS</span>
                    <h2 id="nearby-orphanages-heading">Nearby orphanages in Malaysia</h2>
                    <p>Filter by state or share your GPS location to sort children's homes from nearest to farthest.</p>
                </div>
                <button type="button" id="vh_btn_locate" class="vh-btn-secondary">
                    <i class="fas fa-crosshairs" aria-hidden="true"></i> Locate Near Me
                </button>
            </div>

            <div class="vh-filter-row">
                <div class="vh-state-tabs" id="vh_state_tabs" role="group" aria-label="Filter orphanages by state">
                    <button type="button" class="vh-state-tab active" data-region="all">All States</button>
                    <button type="button" class="vh-state-tab" data-region="Selangor">Selangor</button>
                    <button type="button" class="vh-state-tab" data-region="Kuala Lumpur">Kuala Lumpur</button>
                    <button type="button" class="vh-state-tab" data-region="Melaka">Melaka</button>
                    <button type="button" class="vh-state-tab" data-region="Penang">Penang</button>
                    <button type="button" class="vh-state-tab" data-region="Johor">Johor</button>
                </div>
            </div>

            <p id="vh_map_status_text" class="vh-map-status" role="status">Select any home below to preview directions, or click Locate Near Me to sort by distance.</p>

            <div class="vh-nearby-layout">
                <div id="vh_orphanage_list" class="vh-home-list" aria-label="Nearby orphanages list"></div>

                <div class="vh-map-box">
                    <iframe id="vh_map_iframe" class="vh-map-frame" title="Google Maps orphanage preview" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://www.google.com/maps?q=Rumah+Aman+Saujana+Utama+Sungai+Buloh&output=embed"></iframe>
                    <div class="vh-map-bar">
                        <div>
                            <strong id="vh_map_selected_name">Rumah Aman Children's Home</strong>
                            <span id="vh_map_selected_address">Saujana Utama, Sungai Buloh, Selangor</span>
                        </div>
                        <a id="vh_map_directions_link" href="https://www.google.com/maps/search/?api=1&query=Rumah+Aman+Saujana+Utama+Selangor" target="_blank" rel="noopener noreferrer" class="vh-btn-outline" style="padding: 8px 12px; font-size: 12.5px;">
                            <i class="fas fa-directions" aria-hidden="true"></i> Directions
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Upcoming Events -->
        <section id="upcoming-events" class="vh-section" aria-labelledby="upcoming-events-heading">
            <div class="vh-section-head">
                <div>
                    <span class="vh-section-eyebrow">CAMPUS ACTIVITIES</span>
                    <h2 id="upcoming-events-heading">Upcoming volunteer events</h2>
                    <p>Select any active program to sign up directly as an event volunteer.</p>
                </div>
                <a href="{{ route('volunteer.register') }}" class="vh-btn-outline">
                    General Volunteer Sign-Up <i class="fas fa-arrow-right" aria-hidden="true"></i>
                </a>
            </div>

            <div id="vh_upcoming_events_grid" class="vh-events-grid">
                <x-loading-indicator compact label="Loading upcoming events…" style="grid-column: 1 / -1;" />
            </div>
        </section>

        <!-- Event History -->
        <section id="event-history" class="vh-section" aria-labelledby="event-history-heading">
            <div class="vh-section-head">
                <div>
                    <span class="vh-section-eyebrow">ACTIVITY ARCHIVE</span>
                    <h2 id="event-history-heading">Event history &amp; attendance log</h2>
                    <p>Past community programs, completed volunteer sessions, and recorded participation.</p>
                </div>
            </div>

            <div class="vh-history-toolbar">
                <div class="vh-history-tabs" id="vh_history_tabs" role="group" aria-label="Filter event history">
                    <button type="button" class="vh-history-tab active" data-history-tab="all">All Records</button>
                    <button type="button" class="vh-history-tab" data-history-tab="events">Past Events</button>
                    <button type="button" class="vh-history-tab" data-history-tab="attendance">Volunteer Attendance</button>
                </div>
                <input type="search" id="vh_history_search" class="vh-search-input" aria-label="Search event history" placeholder="Search event, activity, or volunteer...">
            </div>

            <div id="vh_history_container">
                <x-loading-indicator compact label="Loading event history…" />
            </div>
        </section>
    </main>

    <script src="{{ asset('js/volunteer-home.js') }}?v={{ file_exists(public_path('js/volunteer-home.js')) ? substr(hash_file('sha256', public_path('js/volunteer-home.js')), 0, 12) : '1' }}" defer></script>
</body>
</html>
