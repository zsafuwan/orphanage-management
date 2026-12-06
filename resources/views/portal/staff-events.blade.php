@extends('layouts.portal')

@php
    $isStaff = request()->routeIs('dashboard.staff') || request()->routeIs('staff.*') || request()->routeIs('*.staff') || request('view') === 'staff' || request('role') === 'staff';
@endphp

@section('title', $isStaff ? 'Campus Events & Homepage Publishing' : 'Events & Homepage Overview')
@section('breadcrumb', $isStaff ? 'Workspace | Campus Events' : 'Events & Homepage')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/welfare-requests.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/welfare-requests.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/dashboard.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/embedded/portal-staff-welfare-requests-1.css') }}?v={{ substr(hash_file('sha256', public_path('css/embedded/portal-staff-welfare-requests-1.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/staff-events.css') }}?v={{ file_exists(public_path('css/portal/staff-events.css')) ? substr(hash_file('sha256', public_path('css/portal/staff-events.css')), 0, 12) : '1' }}">
@endpush

@section('content')

<!-- Staff / Admin Events Hero Header -->
<div class="{{ $isStaff ? 'staff-welfare-hero' : 'admin-welfare-hero' }}">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div style="max-width: 700px;">
            <h1 style="font-size: 24px; font-weight: 800; margin: 0 0 8px 0; letter-spacing: -0.5px;">
                {{ $isStaff ? 'Campus Events & Homepage Publisher' : 'Events & Homepage Overview' }}
            </h1>
            <p style="font-size: 13.5px; opacity: 0.92; margin: 0; line-height: 1.5;">
                {{ $isStaff
                    ? 'Create and manage orphanage community events, tutoring sessions, medical clinics, and donor visits. Published events automatically appear on the public homepage.'
                    : 'Review all orphanage community events created by staff and currently displayed on the public homepage.' }}
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <a href="{{ route('home') }}#events" target="_blank" class="btn-outline" style="background: rgba(255,255,255,0.14); color: #ffffff; border-color: rgba(255,255,255,0.35); font-weight: 700; text-decoration: none;">
                <i class="fas fa-external-link-alt"></i> View on Homepage
            </a>
            @if($isStaff)
            <button type="button" class="btn-primary" style="background: #ffffff; color: #1e40af; border-color: #ffffff; font-weight: 700;" onclick="document.getElementById('event_title_input')?.focus()">
                <i class="fas fa-calendar-plus"></i> Create New Event
            </button>
            @endif
        </div>
    </div>
</div>

<!-- Metric KPI Cards -->
<div class="metrics-grid" style="margin-bottom: 24px;">
    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Published Events</span>
            <div class="metric-icon" style="background: rgba(37, 99, 235, 0.12); color: #2563eb;">
                <i class="fas fa-calendar-days"></i>
            </div>
        </div>
        <div class="metric-val" id="kpi_events_total">0 Events</div>
        <div class="metric-sub">Displayed on public homepage (#events)</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Upcoming Schedule</span>
            <div class="metric-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="fas fa-clock"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #059669;" id="kpi_events_upcoming">0 Upcoming</div>
        <div class="metric-sub">Open for campus visits &amp; volunteers</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Volunteer Registrations</span>
            <div class="metric-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="fas fa-users"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #d97706;" id="kpi_events_registrations">0 Assigned</div>
        <div class="metric-sub">Registered volunteers for upcoming events</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Connected Resources</span>
            <div class="metric-icon" style="background: rgba(139, 92, 246, 0.12); color: #8b5cf6;">
                <i class="fas fa-database"></i>
            </div>
        </div>
        <div class="metric-val" id="kpi_events_resources">Loading…</div>
        <div class="metric-sub" id="kpi_events_resources_sub">Children, staff, donors &amp; supplies</div>
    </div>
</div>

<!-- Main Workspace Grid: Staff sees Create Form + List | Admin sees only the Events Created by Staff -->
<div class="staff-events-workspace {{ $isStaff ? 'is-staff' : 'is-admin' }}">

    @if($isStaff)
    <!-- Left Column (Staff Only): Create Event Form -->
    <div class="portal-card" style="padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid #e2e8f0;">
            <div>
                <h2 style="font-size: 17px; font-weight: 800; color: #0f172a; margin: 0;">
                    <i class="fas fa-calendar-plus" style="color: #2563eb;"></i> Create Homepage Event
                </h2>
                <p style="font-size: 12px; color: #64748b; margin: 3px 0 0 0;">
                    Published events appear on the public homepage and notify on-duty staff.
                </p>
            </div>
            <span class="badge badge-success">Homepage Live</span>
        </div>

        <form id="staff_create_event_form">
            <input type="hidden" id="event_edit_id" value="">

            <div class="form-group">
                <label class="form-label" for="event_title_input">Event Title *</label>
                <input type="text" id="event_title_input" class="form-control" placeholder="e.g. Weekend STEM & Reading Camp for Children" maxlength="120" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="event_type_select">Event Category / Type *</label>
                    <select id="event_type_select" class="form-control" required>
                        <option value="Education & Tutoring">Education &amp; Tutoring</option>
                        <option value="Community Care">Community Care &amp; Open Day</option>
                        <option value="Health & Medical Clinic">Health &amp; Medical Clinic</option>
                        <option value="Arts, Sports & Recreation">Arts, Sports &amp; Recreation</option>
                        <option value="Charity & Donor Visit">Charity &amp; Donor Appreciation</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="event_status_select">Homepage Status *</label>
                    <select id="event_status_select" class="form-control" required>
                        <option value="Upcoming" selected>Upcoming (Featured on Homepage)</option>
                        <option value="Active">Active / Ongoing Today</option>
                        <option value="Scheduled">Scheduled</option>
                        <option value="Completed">Completed</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <div class="datetime-picker-card" onclick="openEventDateTimePicker('event_start_input')" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openEventDateTimePicker('event_start_input');}" style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 12px 14px; cursor: pointer; transition: border-color 0.2s, box-shadow 0.2s; position: relative;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <label class="form-label" for="event_start_input" style="margin: 0; cursor: pointer; color: #1e40af; font-weight: 700;">
                                <i class="fas fa-calendar-day"></i> Start Date &amp; Time *
                            </label>
                            <span style="font-size: 11px; color: #2563eb; background: #eff6ff; padding: 2px 8px; border-radius: 6px; font-weight: 600;">Click to pick</span>
                        </div>
                        <div id="event_start_display" style="font-size: 13.5px; font-weight: 700; color: #0f172a; margin-bottom: 4px;">Select start date &amp; time</div>
                        <input type="datetime-local" id="event_start_input" class="form-control" style="cursor: pointer; background: #ffffff;" onclick="event.stopPropagation(); openEventDateTimePicker('event_start_input')" onchange="updateEventDateTimeCardDisplay('event_start_input', 'event_start_display')" required>
                    </div>
                </div>
                <div class="form-group">
                    <div class="datetime-picker-card" onclick="openEventDateTimePicker('event_end_input')" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openEventDateTimePicker('event_end_input');}" style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 12px 14px; cursor: pointer; transition: border-color 0.2s, box-shadow 0.2s; position: relative;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <label class="form-label" for="event_end_input" style="margin: 0; cursor: pointer; color: #0f766e; font-weight: 700;">
                                <i class="fas fa-calendar-check"></i> End Date &amp; Time
                            </label>
                            <span style="font-size: 11px; color: #0d9488; background: #f0fdfa; padding: 2px 8px; border-radius: 6px; font-weight: 600;">Click to pick</span>
                        </div>
                        <div id="event_end_display" style="font-size: 13.5px; font-weight: 700; color: #0f172a; margin-bottom: 4px;">Select end date &amp; time</div>
                        <input type="datetime-local" id="event_end_input" class="form-control" style="cursor: pointer; background: #ffffff;" onclick="event.stopPropagation(); openEventDateTimePicker('event_end_input')" onchange="updateEventDateTimeCardDisplay('event_end_input', 'event_end_display')">
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="event_orphanage_select">Host Orphanage *</label>
                    <select id="event_orphanage_select" class="form-control" onchange="syncCustomLocationFromOrphanage(this)">
                        <option value="1|Rumah Anak Yatim Kasih (Melaka)">Rumah Anak Yatim Kasih (Melaka)</option>
                        <option value="2|Rumah Kebajikan Harapan (Kuala Lumpur)">Rumah Kebajikan Harapan (Kuala Lumpur)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="event_staff_select">Assigned Staff Coordinator</label>
                    <select id="event_staff_select" class="form-control">
                        <option value="">Nurse Mary (On-Duty Staff)</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="event_location_input">Venue / Room Details *</label>
                    <input type="text" id="event_location_input" class="form-control" value="Rumah Anak Yatim Kasih (Melaka)" placeholder="e.g. Rumah Anak Yatim Kasih · Main Study Hall" maxlength="150" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="event_capacity_input">Participant Capacity *</label>
                    <input type="number" id="event_capacity_input" class="form-control" value="30" min="1" max="500" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="event_description_input">Public Event Description (Shown on Homepage) *</label>
                <textarea id="event_description_input" class="form-control" rows="3" placeholder="Describe what visitors, volunteers, and children will do during this event..." required></textarea>
            </div>

            <div class="form-group">
                <label class="form-label" for="event_image_input">Event Banner / Photo (Displayed on Homepage)</label>
                <input type="file" id="event_image_input" accept="image/jpeg,image/png,image/webp,image/gif" style="display: none;" onchange="handleEventImageSelect(this)">
                <input type="hidden" id="event_existing_image_url" value="">
                <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <button type="button" class="btn-outline" onclick="document.getElementById('event_image_input')?.click()" style="display: inline-flex; align-items: center; gap: 8px; background: #f8fafc; border: 1.5px dashed #94a3b8; color: #1e40af; font-weight: 700; padding: 10px 16px; border-radius: 10px; cursor: pointer;">
                        <i class="fas fa-cloud-upload-alt" style="font-size: 16px; color: #2563eb;"></i> Upload Event Image
                    </button>
                    <span id="event_image_filename" style="font-size: 12px; color: #64748b;">JPEG, PNG, or WebP photo</span>
                    <button type="button" id="btn_clear_event_image" class="btn-outline btn-sm" onclick="clearEventImageSelection()" style="display: none; color: #ef4444; border-color: #fecaca; padding: 4px 10px; font-size: 11px;">
                        <i class="fas fa-times"></i> Remove Image
                    </button>
                </div>
                <div id="event_image_preview_wrap" style="display: none; margin-top: 12px; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; background: #f8fafc; max-width: 100%;">
                    <img id="event_image_preview" src="" alt="Event image preview" style="width: 100%; max-height: 190px; object-fit: cover; display: block;">
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px;">
                <button type="button" class="btn-outline" onclick="resetStaffEventForm()">Reset</button>
                <button type="submit" id="btn_save_event" class="btn-primary" style="background: #2563eb; border-color: #2563eb;">
                    <i class="fas fa-paper-plane"></i> Publish Event to Homepage
                </button>
            </div>
        </form>
    </div>
    @endif

    <!-- Published Events Directory & Homepage Preview -->
    <div>
        <div class="filter-bar staff-record-filters" style="margin-bottom: 16px;">
            <div class="search-box-wrapper">
                <i class="fas fa-search search-icon" aria-hidden="true"></i>
                <input type="text" id="staff_event_search" class="search-input" aria-label="Search events" placeholder="Search events by title, location, type, or volunteer..." oninput="renderStaffEventsList()">
            </div>

            <div class="filter-select-wrapper">
                <select id="staff_event_status_filter" class="filter-select" aria-label="Filter by status" onchange="renderStaffEventsList()">
                    <option value="all">All Event Statuses</option>
                    <option value="Upcoming">Upcoming</option>
                    <option value="Active">Active</option>
                    <option value="Scheduled">Scheduled</option>
                    <option value="Completed">Completed</option>
                </select>
            </div>
        </div>

        <div id="staff_events_list_container" class="staff-events-list" aria-label="Published campus events">
            <!-- Populated dynamically from MySQL event & event_registration -->
        </div>
    </div>
</div>

@endsection

@push('scripts')
    <script src="{{ asset('js/portal/staff-events.js') }}?v={{ file_exists(public_path('js/portal/staff-events.js')) ? substr(hash_file('sha256', public_path('js/portal/staff-events.js')), 0, 12) : time() }}"></script>
@endpush
