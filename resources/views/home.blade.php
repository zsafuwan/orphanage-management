<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script src="{{ asset('js/malaysia-orphanages.js') }}?v={{ substr(hash_file('sha256', public_path('js/malaysia-orphanages.js')), 0, 12) }}" defer></script>
    @env('local')
        <meta name="development-revision" content="{{ route('development.revision') }}">
    @endenv
    <title>IOWRMS</title>
    <meta name="description" content="IOWRMS provides housing, schooling, and medical care for children in our homes.">
    
    <link rel="stylesheet" href="{{ asset('css/design-utilities.css') }}?v={{ substr(hash_file('sha256', public_path('css/design-utilities.css')), 0, 12) }}">
    <!-- Animate.css for signature template 2 entrance animations -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/3.7.0/animate.min.css">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    
    <!-- Template 2 Stylesheet -->
    <link rel="stylesheet" href="{{ asset('css/template2.css') }}?v={{ substr(hash_file('sha256', public_path('css/template2.css')), 0, 12) }}">
    
    <!-- jQuery for template 2 smooth scroll and dynamic interactions -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link rel="stylesheet" href="{{ asset('css/care-home.css') }}?v={{ substr(hash_file('sha256', public_path('css/care-home.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/hopehaven-studio.css') }}?v={{ substr(hash_file('sha256', public_path('css/hopehaven-studio.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/floating-cards.css') }}?v={{ substr(hash_file('sha256', public_path('css/floating-cards.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/home-particles.css') }}?v={{ file_exists(public_path('css/home-particles.css')) ? substr(hash_file('sha256', public_path('css/home-particles.css')), 0, 12) : '1' }}">
    <link rel="stylesheet" href="{{ asset('css/home-page-transition.css') }}?v={{ file_exists(public_path('css/home-page-transition.css')) ? substr(hash_file('sha256', public_path('css/home-page-transition.css')), 0, 12) : '1' }}">
    <link rel="stylesheet" href="{{ asset('css/home-smooth-scroll.css') }}?v={{ file_exists(public_path('css/home-smooth-scroll.css')) ? substr(hash_file('sha256', public_path('css/home-smooth-scroll.css')), 0, 12) : '1' }}">
    <link rel="stylesheet" href="{{ asset('css/home-gallery-curve.css') }}?v={{ file_exists(public_path('css/home-gallery-curve.css')) ? substr(hash_file('sha256', public_path('css/home-gallery-curve.css')), 0, 12) : '1' }}">
    @include('partials.global-loader-head')
</head>
<body class="care-home" data-page="/">
    <div id="hh-page-transition" class="is-entering" aria-hidden="true">
        <div class="hh-pt-inner">
            <div class="hh-pt-brand">IOWRMS<span>.</span></div>
            <div class="hh-pt-scroll-hint">Scroll to enter</div>
        </div>
    </div>
    <div id="hh-scroll-progress" aria-hidden="true">
        <div id="hh-scroll-progress-bar"></div>
    </div>
    @include('partials.global-loader')
    <!-- Preloader Spinner matching template 2 -->
    <div id="loading">
        <div id="spinner"></div>
        <div id="loading-text">IOWRMS</div>
    </div>

    <!-- Image Magnify Card Lightbox -->
    <div id="magnify" onclick="if (event.target === this) closemagnify();">
        <div class="magnify-card" id="magnify_card" role="dialog" aria-modal="true" aria-labelledby="magnify_caption">
            <button type="button" class="magnify-close" onclick="closemagnify()" aria-label="Close preview">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
            <div class="magnify-media">
                <img id="img_here" class="magnify-img" src="" alt="">
            </div>
            <div class="magnify-footer">
                <span id="magnify_badge" class="magnify-badge">IOWRMS Activity</span>
                <div id="magnify_caption">IOWRMS</div>
            </div>
        </div>
    </div>

    <!-- Fixed Header matching template 2 with sticky scroll effect -->
    <header id="header" class="animated slideInDown" style="animation-delay: 1.2s;">
        <table id="header_table">
            <tr>
                <td id="logo">
                    <a href="{{ route('home') }}" aria-label="IOWRMS home" style="color: inherit; text-decoration: none;">
                        <span class="logo-name">IOWRMS</span><span class="logo-dot" aria-hidden="true">.</span>
                    </a>
                </td>
                <td id="mobile_toggle_cell">
                    <button id="mobile_nav_toggle" class="mobile-nav-toggle" aria-label="Toggle navigation" type="button">
                        <i class="fas fa-bars"></i>
                    </button>
                </td>
                <td id="navigation">
                    <a href="#programs">programs</a>
                    <a href="#events">events</a>
                    <a href="#work">gallery</a>
                    <a href="#bio">our story</a>
                    <a href="{{ route('volunteer.home') }}">volunteer</a>
                    <a href="{{ route('donate') }}">donate</a>
                    <a href="#contact">contact</a>

                    @if (config('fortify.login_page_enabled'))
                        @auth
                            <a href="{{ app(\App\Services\LoginAccounts::class)->destination(auth()->user()->role) ?? route('dashboard') }}" class="nav-portal-link">
                                <i class="fas fa-columns" aria-hidden="true"></i> Dashboard
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="nav-portal-link">
                                <i class="fas fa-right-to-bracket" aria-hidden="true"></i> Log in
                            </a>
                            <a href="{{ route('register') }}" class="nav-portal-link">
                                <i class="fas fa-user-plus" aria-hidden="true"></i> Register
                            </a>
                        @endauth
                    @else
                        <a href="{{ route('dashboard') }}" class="nav-portal-link">
                            <i class="fas fa-shield-alt" aria-hidden="true"></i> Staff &amp; Admin Portal
                        </a>
                    @endif
                </td>
            </tr>
        </table>
    </header>

    <!-- Particle Self Showcase ("IOWRMS") -->
    <section id="iowrms-particle-stage" aria-label="IOWRMS Interactive Hero">
        <div class="iowrms-stage-ambient" aria-hidden="true">
            <span class="iowrms-orb iowrms-orb-emerald"></span>
            <span class="iowrms-orb iowrms-orb-gold"></span>
            <span class="iowrms-stage-grid"></span>
        </div>
        <canvas id="hh-home-particles" aria-hidden="true"></canvas>
        <div class="iowrms-stage-top">
            <span class="iowrms-pill">
                <span class="iowrms-pill-dot" aria-hidden="true"></span>
                <span>IOWRMS &middot; Care Network</span>
            </span>
            <span class="iowrms-subtitle">Integrated Orphanage Welfare &amp; Resource Management</span>
        </div>
        <span class="iowrms-sr-fallback">WELCOME TO IOWRMS</span>
        <div class="iowrms-stage-bottom">
            <span class="iowrms-hint">Move cursor to interact &middot; Click to ripple</span>
            <a href="#top_part" class="iowrms-scroll-cue" aria-label="Scroll to overview">
                <span class="iowrms-scroll-label">Explore</span>
                <span class="iowrms-scroll-line" aria-hidden="true"></span>
            </a>
            <span class="iowrms-motto">Care &middot; Transparency &middot; Dignity</span>
        </div>
    </section>

    <!-- Top Hero Section matching template 2 -->
    <div id="top_part">
        <div id="about" class="animated slideInLeft" style="animation-delay: 1.4s;">
            <span class="hero-tag">
                <i class="fas fa-hand-holding-heart"></i> Community child care
            </span>
            <h1>Safe homes for<br><span>growing children</span></h1>
            <p class="hero-description">
                We give children stable housing, full-time schooling, and caregivers who stay through graduation.
            </p>
            <div class="hero-btn-group">
                <a href="#programs" class="btn_one">See our programs <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                <a href="{{ route('donate') }}" class="btn_two">Donate online <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </div>

            <table>
                <tr>
                    <td class="animated zoomIn" style="animation-delay: 1.6s;">
                        <a class="social" href="#contact" title="Facebook"><i class="fab fa-facebook"></i></a>
                    </td>
                    <td class="animated zoomIn" style="animation-delay: 1.8s;">
                        <a class="social" href="#contact" title="Twitter / X"><i class="fab fa-twitter"></i></a>
                    </td>
                    <td class="animated zoomIn" style="animation-delay: 2.0s;">
                        <a class="social" href="#contact" title="Instagram"><i class="fab fa-instagram"></i></a>
                    </td>
                    <td class="animated zoomIn" style="animation-delay: 2.2s;">
                        <a class="social" href="#contact" title="YouTube"><i class="fab fa-youtube"></i></a>
                    </td>
                    <td class="animated zoomIn" style="animation-delay: 2.4s;">
                        <a class="social" href="#contact" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                    </td>
                </tr>
            </table>
        </div>
        <div id="rightImage" class="animated jackInTheBox" style="animation-delay: 1.6s;">
            <span class="studio-photo-sticker" aria-hidden="true">Care you can<br>count on <i class="fas fa-asterisk"></i></span>
            <div class="hero-overlay-card">
                @php
                    $homeStats = $homeStats ?? ['children_count' => 0, 'orphanages_count' => 0, 'pass_rate' => '0%', 'health_records_count' => 0];
                @endphp
                <h3>{{ $homeStats['children_count'] }} {{ $homeStats['children_count'] === 1 ? 'Child' : 'Children' }} in Care</h3>
                <p>Public donations pay for medical visits, meals, and tuition. We publish spending records for each program.</p>
            </div>
        </div>
    </div>
    <section id="events" class="home-events" aria-labelledby="events-heading">
        <div class="home-event-card">
            <div class="home-event-header">
                <div class="home-event-copy">
                    <span class="home-event-eyebrow">EVENTS</span>
                    <h2 id="events-heading">Campus visits and events</h2>
                    <p>Explore upcoming activities organized by our staff. Select an event to view full details.</p>
                </div>
                <div class="home-event-header-actions">
                    <span id="home_events_counter" class="home-events-counter" hidden>1 / 1</span>
                </div>
            </div>
            <div id="home_events_empty" class="home-event-status"><span aria-hidden="true"></span> No staff events published yet</div>
            <div id="home_events_stage" class="home-events-stage" hidden>
                <button type="button" id="home_events_prev" class="home-event-nav-btn is-prev" aria-label="Previous event">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </button>
                <div id="home_events_viewport" class="home-events-viewport" aria-live="polite"></div>
                <button type="button" id="home_events_next" class="home-event-nav-btn is-next" aria-label="Next event">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </button>
            </div>
            <div id="home_events_dots" class="home-events-dots" role="tablist" aria-label="Select an event" hidden></div>
        </div>
    </section>
    <section id="rightMap" aria-labelledby="care-locations-heading">
            <div class="care-locations-intro">
                <span class="hero-tag"><i class="fas fa-location-dot" aria-hidden="true"></i> CARE LOCATIONS</span>
                <h2 id="care-locations-heading">Find a children's home<br>near you</h2>
                <p>Browse children's homes across Malaysia to find where you can volunteer or donate.</p>
            </div>
            <div class="malaysia-map-card">
                <div class="map-card-header">
                    <div class="map-title-wrap">
                        <span class="map-live-tag"><span class="pulse-glow"></span> EXPLORE GOOGLE MAPS RESULTS</span>
                        <h4 class="map-card-heading"><i class="fas fa-map-marked-alt"></i> Orphanages Around Malaysia</h4>
                    </div>
                    <button type="button" id="btn_locate_user" class="btn-locate-gps" title="Find nearest orphanage to your location">
                        <i class="fas fa-crosshairs"></i> <span id="locate_btn_text">Near Me</span>
                    </button>
                </div>

                <!-- Nationwide map reset -->
                <div class="malaysia-state-tabs" id="state_filter_tabs">
                    <button type="button" class="state-tab active" data-region="Malaysia" aria-pressed="true">All Malaysia</button>
                </div>

                <!-- Google Places map; search embed remains a clearly labelled fallback. -->
                @if(config('services.google_maps.browser_key'))
                    <div id="malaysia_places_map" class="live-map-canvas malaysia-map-height" data-api-key="{{ config('services.google_maps.browser_key') }}" style="width:100%;" aria-label="Orphanage locations across Malaysia"></div>
                @endif
                <iframe id="live_orphanage_map" @if(config('services.google_maps.browser_key')) hidden @endif class="live-map-canvas malaysia-map-height" title="Google Maps orphanage search in Malaysia" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen style="width:100%;border:0;" src="https://www.google.com/maps?q=orphanages%20in%20Malaysia&amp;output=embed&amp;ll=4.2,109.5&amp;z=5"></iframe>
                <p id="orphanage_map_status" role="status" style="font-size:12px;color:#65765d;margin:12px 0;">Showing a Google Maps search preview. We have not connected the nationwide home directory yet.</p>

                <!-- Nearest / Selected Orphanage Info Bar -->
                <div class="map-nearest-bar" id="nearest_orphanage_bar">
                    <div class="nearest-bar-icon">
                        <i class="fas fa-map-pin"></i>
                    </div>
                    <div class="nearest-bar-content">
                        <div class="nearest-bar-name" id="nearest_hub_name">Orphanages in Malaysia</div>
                        <div class="nearest-bar-meta">
                            <span id="nearest_hub_dist"><i class="fas fa-map-marker-alt"></i> Search all Malaysia</span>
                            <span class="nearest-status-dot">•</span>
                            <span id="nearest_hub_status" style="color: #10b981; font-weight: 700;">Check details with each home</span>
                        </div>
                    </div>
                    <a href="https://www.google.com/maps/search/?api=1&amp;query=orphanages+in+Malaysia" id="nearest_hub_dir" target="_blank" class="nearest-dir-btn" title="Open in Google Maps">
                        <i class="fas fa-directions"></i> Google Maps
                    </a>
                </div>
            </div>
    </section>

    <div class="studio-values" aria-label="Our care priorities"><span>Daily care</span><span><i class="fas fa-asterisk" aria-hidden="true"></i> Stable housing</span><span><i class="fas fa-asterisk" aria-hidden="true"></i> Full schooling</span><span><i class="fas fa-asterisk" aria-hidden="true"></i> Trained house parents</span></div>
    <!-- Programs & Care Pillars Section -->
    <div id="programs">
        <div class="section-title-wrap">
            <h1 class="section-header">programs</h1>
            <p class="section-subtitle">Six core programs cover health, schooling, and life after graduation.</p>
        </div>
        <div class="programs-grid">
            <div class="program-card">
                <div class="program-icon-box">
                    <i class="fas fa-utensils"></i>
                </div>
                <h3>Meals & Medical Care</h3>
                <p>Kitchen staff cook three balanced meals each day. Pediatricians and dentists run scheduled checkups on campus.</p>
            </div>
            <div class="program-card">
                <div class="program-icon-box">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <h3>Schooling & STEM</h3>
                <p>We enroll residents in accredited K-12 schools, run evening tutoring in our computer lab, and fund university scholarships.</p>
            </div>
            <div class="program-card">
                <div class="program-icon-box">
                    <i class="fas fa-heart-pulse"></i>
                </div>
                <h3>Counseling & Mental Health</h3>
                <p>Licensed child psychologists and trauma counselors meet with residents one on one to work through grief and past trauma.</p>
            </div>
            <div class="program-card">
                <div class="program-icon-box">
                    <i class="fas fa-palette"></i>
                </div>
                <h3>Arts & Sports</h3>
                <p>Children paint, perform in theater, sing in choir, and play weekend soccer matches with local teams.</p>
            </div>
            <div class="program-card">
                <div class="program-icon-box">
                    <i class="fas fa-tools"></i>
                </div>
                <h3>Life Skills & Job Prep</h3>
                <p>Teenagers learn budgeting, cooking, and vocational trades while working with career mentors before leaving campus.</p>
            </div>
            <div class="program-card">
                <div class="program-icon-box">
                    <i class="fas fa-people-roof"></i>
                </div>
                <h3>Family & Foster Placement</h3>
                <p>Our social workers screen relatives and foster families to reunite children with family when placement is safe.</p>
            </div>
        </div>
    </div>

    <!-- Gallery / Daily Life Section matching template 2 #work -->
    <div id="work">
        <div class="section-title-wrap">
            <h1 class="section-header">gallery</h1>
            <p class="section-subtitle">Select a photo to enlarge it and see classrooms, workshops, and daily routines at IOWRMS.</p>
        </div>
        <div id="photos">
            <div class="gallery-item">
                <img onclick="magnify(this.src, 'Children learning with a teacher in a classroom', this)" src="{{ asset('images/gallery/classroom-learning.jpg') }}" alt="Children learning with a teacher in a classroom" loading="lazy">
                <span class="gallery-badge">Classroom Learning</span>
            </div>
            <div class="gallery-item">
                <img onclick="magnify(this.src, 'Children and volunteers showing handmade masks during a craft session', this)" src="{{ asset('images/gallery/arts-crafts.jpg') }}" alt="Children and volunteers showing handmade masks during a craft session" loading="lazy">
                <span class="gallery-badge">Arts & Crafts</span>
            </div>
            <div class="gallery-item">
                <img onclick="magnify(this.src, 'Children warming up together on an indoor futsal court', this)" src="{{ asset('images/gallery/sports-futsal.jpg') }}" alt="Children warming up together on an indoor futsal court" loading="lazy">
                <span class="gallery-badge">Sports & Futsal</span>
            </div>
            <div class="gallery-item">
                <img onclick="magnify(this.src, 'Children sharing snacks and drinks at the dining hall table', this)" src="{{ asset('images/gallery/shared-meals.jpg') }}" alt="Children sharing snacks and drinks at the dining hall table" loading="lazy">
                <span class="gallery-badge">Shared Meals</span>
            </div>
            <div class="gallery-item">
                <img onclick="magnify(this.src, 'Children harvesting fresh vegetables outdoors during a farm trip', this)" src="{{ asset('images/gallery/farm-outing.jpg') }}" alt="Children harvesting fresh vegetables outdoors during a farm trip" loading="lazy">
                <span class="gallery-badge">Farm Outing</span>
            </div>
            <div class="gallery-item">
                <img onclick="magnify(this.src, 'Children relaxing together outdoors on the home lawn', this)" src="{{ asset('images/gallery/campus-life.jpg') }}" alt="Children relaxing together outdoors on the home lawn" loading="lazy">
                <span class="gallery-badge">Campus Life</span>
            </div>
        </div>
    </div>

    <!-- About Us & Impact Story matching template 2 #bio -->
    <div id="bio">
        <div class="section-title-wrap">
            <h1 class="section-header">our story</h1>
            <p class="section-subtitle">House parents, teachers, and social workers running family-style homes.</p>
        </div>
        <div class="bio-content-grid">
            <div class="bio-text">
                <p>
                    We opened IOWRMS ten years ago so orphaned and displaced children can grow up in a stable home with hot meals and full-time schooling.
                </p>
                <p>
                    Our campus groups children into small family-style cottages led by trained house parents. Caregivers handle meals and school runs, while counselors and mentors help older teens prepare for university or trade work.
                </p>
                <p>
                    An independent advisory board audits our accounts each year and enforces written child protection rules across campus.
                </p>
            </div>
            <div class="bio-stats-grid">
                <div class="stat-box">
                    <div class="stat-number">{{ $homeStats['children_count'] }}</div>
                    <div class="stat-label">Children in Active Care</div>
                </div>
                <div class="stat-box">
                    <div class="stat-number">{{ $homeStats['orphanages_count'] }}</div>
                    <div class="stat-label">Orphanages Connected</div>
                </div>
                <div class="stat-box">
                    <div class="stat-number">{{ $homeStats['pass_rate'] }}</div>
                    <div class="stat-label">School Pass Rate</div>
                </div>
                <div class="stat-box">
                    <div class="stat-number">{{ $homeStats['health_records_count'] }}</div>
                    <div class="stat-label">Health &amp; Clinic Records</div>
                </div>
            </div>
        </div>
    </div>



    <!-- Contact & Inquiry Section matching template 2 -->
    <div id="contact">
        <div class="contact-layout">
        <div class="contact-info-col">
        <div class="section-title-wrap">
            <h1 class="section-header">contact</h1>
            <p class="section-subtitle">Write to schedule a volunteer visit or ask about child sponsorship.</p>
        </div>
        <div id="inner_div">
            <table id="inner_table">
                <tr>
                    <td>
                        <i class="fas fa-phone"></i> &nbsp; +1 (800) 467-3428
                    </td>
                </tr>
                <tr>
                    <td>
                        <i class="fas fa-at"></i> &nbsp; care@hopehaven-orphanage.org
                    </td>
                </tr>
                <tr>
                    <td>
                        <i class="fas fa-clock"></i> &nbsp; Visiting: Mon - Sat (9:00 AM - 4:00 PM)
                    </td>
                </tr>
                <tr>
                    <td>
                        <i class="fas fa-map-marker-alt"></i>
                        <div id="address">
                            IOWRMS,<br>
                            742 Blossom Lane, Haven Valley,<br>
                            California, USA
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <a class="social" href="#contact"><i class="fab fa-facebook"></i></a>
                        <a class="social" href="#contact"><i class="fab fa-twitter"></i></a>
                        <a class="social" href="#contact"><i class="fab fa-instagram"></i></a>
                        <a class="social" href="#contact"><i class="fab fa-youtube"></i></a>
                        <a class="social" href="#contact"><i class="fab fa-linkedin-in"></i></a>
                    </td>
                </tr>
            </table>
        </div>
        </div>

        @php
            $contactMembers = [
                [
                    'image' => null,
                    'initials' => 'M1',
                    'tone' => '#374d36',
                    'name' => 'Member One',
                    'email' => 'member1@hopehaven.org',
                ],
                [
                    'image' => null,
                    'initials' => 'M2',
                    'tone' => '#3f4e63',
                    'name' => 'Member Two',
                    'email' => 'member2@hopehaven.org',
                ],
                [
                    'image' => null,
                    'initials' => 'M3',
                    'tone' => '#5f527a',
                    'name' => 'Member Three',
                    'email' => 'member3@hopehaven.org',
                ],
                [
                    'image' => null,
                    'initials' => 'M4',
                    'tone' => '#6b5d47',
                    'name' => 'Member Four',
                    'email' => 'member4@hopehaven.org',
                ],
                [
                    'image' => null,
                    'initials' => 'M5',
                    'tone' => '#2f6145',
                    'name' => 'Member Five',
                    'email' => 'member5@hopehaven.org',
                ],
            ];
        @endphp

        <div class="contact-team-grid" aria-label="Contact team directory">
            @foreach($contactMembers as $member)
                <article class="contact-member-card">
                    <div class="contact-member-photo">
                        @if(!empty($member['image']))
                            <img src="{{ $member['image'] }}" alt="{{ $member['name'] }}" loading="lazy">
                        @else
                            <span class="contact-member-initials" style="background: {{ $member['tone'] }};" aria-hidden="true">{{ $member['initials'] }}</span>
                        @endif
                    </div>
                    <h3 class="contact-member-name">{{ $member['name'] }}</h3>
                    <a class="contact-member-email" href="mailto:{{ $member['email'] }}">{{ $member['email'] }}</a>
                </article>
            @endforeach
        </div>
        </div>
    </div>



    <!-- Notification Toast Element -->
    <div id="toast_msg"></div>

    <!-- Footer matching template 2 -->
    <div id="footer">
        <div>
            IOWRMS &copy; {{ date('Y') }} • Child care and education
        </div>
        <div class="footer-links">
            <a href="#top_part">Home</a>
            <a href="#programs">Programs</a>
            <a href="#bio">Our Story</a>
            <a href="#contact">Contact</a>
            @auth
                <a href="{{ route('dashboard') }}">Admin Dashboard</a>
            @else
                <a href="{{ route('dashboard') }}">Staff & Admin Portal</a>
            @endauth
        </div>
    </div>

    <!-- Template 2 Interaction JS -->
    <script src="{{ asset('js/home-motion.js') }}?v={{ substr(hash_file('sha256', public_path('js/home-motion.js')), 0, 12) }}" defer></script>
    <script src="{{ asset('js/template2.js') }}?v={{ substr(hash_file('sha256', public_path('js/template2.js')), 0, 12) }}" type="text/javascript"></script>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        if (document.getElementById('malaysia_places_map')) return;
        const frame = document.getElementById('live_orphanage_map');
        const status = document.getElementById('orphanage_map_status');
        const embedKey = @json(config('services.google_maps.embed_key'));
        function search(query, label, center) {
            const url = embedKey
                ? new URL('https://www.google.com/maps/embed/v1/search')
                : new URL('https://www.google.com/maps');
            url.searchParams.set('q', query);
            if (embedKey) {
                url.searchParams.set('key', embedKey);
                url.searchParams.set('region', 'MY');
                url.searchParams.set('center', center || '4.2,109.5');
                url.searchParams.set('zoom', center ? '12' : '5');
            } else {
                url.searchParams.set('output', 'embed');
                url.searchParams.set('ll', center || '4.2,109.5');
                url.searchParams.set('z', center ? '12' : '5');
            }
            frame.src = url.toString();
            frame.title = 'Google Maps: ' + label;
            document.getElementById('nearest_hub_name').textContent = label;
            document.getElementById('nearest_hub_dist').textContent = 'View listings and directions';
            document.getElementById('nearest_hub_dir').href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(query);
        }
        document.querySelectorAll('#state_filter_tabs .state-tab').forEach(function (button) {
            button.addEventListener('click', function () {
                document.querySelectorAll('#state_filter_tabs .state-tab').forEach(function (tab) {
                    tab.classList.toggle('active', tab === button);
                    tab.setAttribute('aria-pressed', String(tab === button));
                });
                const region = button.dataset.region;
                search('orphanages in ' + region + (region === 'Malaysia' ? '' : ', Malaysia'), 'Orphanages in ' + region);
                status.textContent = 'Google Maps results for ' + region + '. Zoom or pan to browse; Google Maps may miss smaller homes.';
            });
        });
        document.getElementById('btn_locate_user').addEventListener('click', function () {
            const button = this;
            if (!navigator.geolocation) { status.textContent = 'Your browser blocked location access. Select All Malaysia to browse.'; return; }
            button.disabled = true;
            document.getElementById('locate_btn_text').textContent = 'Locating…';
            navigator.geolocation.getCurrentPosition(function (position) {
                const coordinates = position.coords.latitude + ',' + position.coords.longitude;
                search('orphanages near ' + coordinates + ' Malaysia', 'Orphanages near your location', coordinates);
                document.querySelectorAll('#state_filter_tabs .state-tab').forEach(function (tab) { tab.classList.remove('active'); tab.setAttribute('aria-pressed', 'false'); });
                status.textContent = 'Showing Google Maps results near you. Contact the home to confirm visiting hours.';
                finish();
            }, function () { status.textContent = 'We could not read your location. Select All Malaysia to browse.'; finish(); }, {timeout: 10000});
            function finish() { button.disabled = false; document.getElementById('locate_btn_text').textContent = 'Near Me'; }
        });
        search('orphanages in Malaysia', 'Orphanages in Malaysia');
    });
    </script>
    @env('local')
        <script src="{{ asset('js/development-refresh.js') }}?v={{ substr(hash_file('sha256', public_path('js/development-refresh.js')), 0, 12) }}"></script>
    @endenv
    <script src="{{ asset('js/hopehaven-studio.js') }}?v={{ substr(hash_file('sha256', public_path('js/hopehaven-studio.js')), 0, 12) }}" defer></script>
    <script src="{{ asset('js/home-particles.js') }}?v={{ file_exists(public_path('js/home-particles.js')) ? substr(hash_file('sha256', public_path('js/home-particles.js')), 0, 12) : '1' }}" defer></script>
    <script src="{{ asset('js/home-gallery-curve.js') }}?v={{ file_exists(public_path('js/home-gallery-curve.js')) ? substr(hash_file('sha256', public_path('js/home-gallery-curve.js')), 0, 12) : '1' }}" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/lenis@1.1.20/dist/lenis.min.js" defer></script>
    <script src="{{ asset('js/home-smooth-scroll.js') }}?v={{ file_exists(public_path('js/home-smooth-scroll.js')) ? substr(hash_file('sha256', public_path('js/home-smooth-scroll.js')), 0, 12) : '1' }}" defer></script>
    <script src="{{ asset('js/home-page-transition.js') }}?v={{ file_exists(public_path('js/home-page-transition.js')) ? substr(hash_file('sha256', public_path('js/home-page-transition.js')), 0, 12) : '1' }}" defer></script>
</body>
</html>
