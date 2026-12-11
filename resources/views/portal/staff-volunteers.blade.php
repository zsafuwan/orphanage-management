@extends('layouts.portal')

@php
    $isStaff = request()->routeIs('dashboard.staff') || request()->routeIs('staff.*') || request()->routeIs('*.staff') || request('view') === 'staff' || request('role') === 'staff';
@endphp

@section('title', $isStaff ? 'Staff Schedules & Volunteers' : 'Staff & Volunteer Management')
@section('breadcrumb', $isStaff ? 'Work Schedules & Volunteers' : 'Staff & Volunteers')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/staff-volunteers.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/staff-volunteers.css')), 0, 12) }}">
@endpush

@section('content')
<!-- Subsystem Header -->
<div class="page-header-card">
    <div>

        <h1 class="page-title">{{ $isStaff ? 'Staff Schedules & Volunteers' : 'Staff, Volunteers & Work Schedules' }}</h1>
        <p class="page-desc">
            {{ $isStaff
                ? 'Check your shifts, coordinate with staff on duty, and log volunteer hours.'
                : 'Add staff and volunteers, track CPR and safeguarding expiry dates, and assign shifts.' }}
        </p>
    </div>
    @if($isStaff)
        <div class="header-action-group">
            <button class="btn-primary" onclick="openModal('modal_volunteer_hours')">
                <i class="fas fa-clock"></i> Log Volunteer Hours
            </button>
            <button class="btn-outline" onclick="openModal('modal_assign_shift')">
                <i class="fas fa-exchange-alt"></i> Shift Handover Note
            </button>
        </div>
    @else
        <div class="header-action-group">
            <button class="btn-primary" onclick="openModal('modal_register_personnel')">
                <i class="fas fa-user-plus"></i> Add Staff / Volunteer
            </button>
            <button class="btn-outline" onclick="openModal('modal_assign_shift')">
                <i class="fas fa-calendar-plus"></i> Assign Shift
            </button>
            <button class="btn-outline" onclick="openModal('modal_volunteer_hours')">
                <i class="fas fa-clock"></i> Log Volunteer Hours
            </button>
        </div>
    @endif
</div>

@if($isStaff)
<div id="staff_orphanage_scope_bar" class="orphanage-scope-bar is-staff">
    <div class="scope-bar-info">
        <span class="scope-bar-badge"><i class="fas fa-house-user"></i> Orphanage Scope</span>
        <p class="scope-bar-text" id="staff_scope_summary">Showing staff working at your assigned orphanage only.</p>
    </div>
    <div class="scope-bar-control">
        <label for="active_staff_context_select">Active Staff Orphanage</label>
        <select id="active_staff_context_select" class="portal-select">
            <option value="1">Rumah Anak Yatim Kasih (Melaka)</option>
            <option value="2">Rumah Kebajikan Harapan (Kuala Lumpur)</option>
        </select>
    </div>
</div>
@else
<div id="admin_orphanage_scope_bar" class="orphanage-scope-bar is-admin">
    <div class="scope-bar-info">
        <span class="scope-bar-badge"><i class="fas fa-sitemap"></i> Admin System Scope</span>
        <p class="scope-bar-text">Viewing all staff registered across every orphanage, categorized by home.</p>
    </div>
</div>
@endif

<!-- Metric KPI Cards -->
<div class="metrics-grid">
    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Permanent Staff</span>
            <div class="metric-icon" style="background: rgba(139, 92, 246, 0.12); color: #8b5cf6;">
                <i class="fas fa-id-badge"></i>
            </div>
        </div>
        <div class="metric-val">0 Staff</div>
        <div class="metric-sub">Registered staff records</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Active Volunteers</span>
            <div class="metric-icon" style="background: rgba(255, 44, 90, 0.12); color: var(--primary);">
                <i class="fas fa-heart"></i>
            </div>
        </div>
        <div class="metric-val">0 Active</div>
        <div class="metric-sub">Registered community volunteers</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Total Volunteer Hours</span>
            <div class="metric-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="fas fa-stopwatch"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #10b981;">0 hrs</div>
        <div class="metric-sub">Logged volunteer hours</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Safeguarding Compliance</span>
            <div class="metric-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="fas fa-shield-alt"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #f59e0b;">0 Active</div>
        <div class="metric-sub">Verified qualifications &amp; trainings</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container">
    <button class="tab-btn active" data-tab="tab_directory">
        <i class="fas fa-users"></i> Staff &amp; Volunteers Directory (0)
    </button>
    <button class="tab-btn" data-tab="tab_credentials">
        <i class="fas fa-award"></i> Safeguarding & Qualifications
    </button>
    <button class="tab-btn" data-tab="tab_roster">
        <i class="fas fa-calendar-check"></i> Duty & Shift Rostering
    </button>
    <button class="tab-btn" data-tab="tab_attendance">
        <i class="fas fa-clock"></i> Volunteer Attendance & Hours
    </button>
</div>

<!-- Search & Filter Bar -->
<div class="filter-bar">
    <div class="search-box-wrapper">
        <i class="fas fa-search"></i>
        <input type="text" class="portal-input search-input" data-search-target=".searchable-staff" placeholder="Search by name, role, or department...">
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        @if(!$isStaff)
            <select id="admin_orphanage_filter" class="portal-select" aria-label="Filter staff by orphanage">
                <option value="all">All Orphanages</option>
                <option value="1">Rumah Anak Yatim Kasih (Melaka)</option>
                <option value="2">Rumah Kebajikan Harapan (Kuala Lumpur)</option>
            </select>
        @endif
        <select class="portal-select category-filter" data-filter-target=".searchable-staff">
            <option value="All">All Staff Types</option>
            <option value="Staff">Permanent Staff</option>
            <option value="Volunteer">Active Volunteers</option>
        </select>
    </div>
</div>

<!-- TAB 1: PERSONNEL DIRECTORY -->
<div id="tab_directory" class="tab-pane personnel-directory">
    <div id="staff_directory_container">
        <div class="portal-card">
            <x-loading-indicator label="Loading staff &amp; volunteers directory…" />
        </div>
    </div>
</div>

<!-- TAB 2: CREDENTIALS & SAFEGUARDING -->
<div id="tab_credentials" class="tab-pane" style="display: none;">
    <div class="portal-card">
        <div class="table-responsive">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Staff Member</th>
                        <th>CV / Resume &amp; Qualification</th>
                        <th>Accreditation Authority</th>
                        <th>Issue Date</th>
                        <th>Expiry Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 24px; color: #64748b;">No qualification or training records in MySQL yet.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 3: DUTY ROSTER SHIFTS -->
<div id="tab_roster" class="tab-pane" style="display: none;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px;">
        <div class="portal-card" style="padding: 28px; text-align: center; color: #64748b;">
            No duty shifts scheduled in MySQL yet.
        </div>
    </div>
</div>

<!-- TAB 4: VOLUNTEER ATTENDANCE LOG -->
<div id="tab_attendance" class="tab-pane" style="display: none;">
    <div class="portal-card">
        <div class="table-responsive">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Volunteer Name</th>
                        <th>Activity / Duty</th>
                        <th>Date</th>
                        <th>Hours Logged</th>
                        <th>Supervisor Signoff</th>
                        <th>Feedback</th>
                    </tr>
                </thead>
                <tbody id="attendance_tbody">
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 24px; color: #64748b;">No volunteer attendance logged yet.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL 1: REGISTER PERSONNEL -->
<div id="modal_register_personnel" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 520px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Register Staff or Volunteer</h3>
                <p class="modal-sub">Add a staff member or volunteer to the directory.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_register_personnel')">&times;</button>
        </div>

        <form onsubmit="event.preventDefault(); closeModal('modal_register_personnel'); showPortalToast('Added staff record.', true);">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" class="form-control" placeholder="e.g. Sister Angela Davis" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Classification</label>
                    <select class="form-control">
                        <option>Permanent Staff</option>
                        <option>Active Volunteer</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Job Role</label>
                    <input type="text" class="form-control" placeholder="House Parent, Tutor">
                </div>
                <div class="form-group">
                    <label class="form-label">Department</label>
                    <select class="form-control">
                        <option>Child Welfare & Protection</option>
                        <option>Residential Operations</option>
                        <option>Education & Tutoring</option>
                        <option>Health & Clinic</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" placeholder="name@hopehaven.org">
                </div>
                <div class="form-group">
                    <label class="form-label">Phone</label>
                    <input type="text" class="form-control" placeholder="+1 (555) 000-0000">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="reg_pers_orphanage">Assigned Orphanage (For Permanent Staff)</label>
                <select id="reg_pers_orphanage" class="form-control">
                    <option value="1">Rumah Anak Yatim Kasih (Melaka)</option>
                    <option value="2">Rumah Kebajikan Harapan (Kuala Lumpur)</option>
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Qualification / License</label>
                    <input type="text" id="reg_pers_qualification" class="form-control" placeholder="e.g. LCSW License, B.Ed STEM">
                </div>
                <div class="form-group">
                    <label class="form-label">Training Completed</label>
                    <input type="text" id="reg_pers_training" class="form-control" placeholder="e.g. Pediatric CPR & First Aid">
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_register_personnel')">Cancel</button>
                <button type="submit" class="btn-primary">Save Staff Member</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: LOG VOLUNTEER HOURS -->
<div id="modal_volunteer_hours" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 480px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Log Volunteer Hours</h3>
                <p class="modal-sub">Record hours and supervisor feedback.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_volunteer_hours')">&times;</button>
        </div>

        <form onsubmit="handleVolunteerHoursSubmit(event)">
            <div class="form-group">
                <label class="form-label">Volunteer</label>
                <select id="vol_name_select" class="form-control">
                    <option value="">Loading volunteers…</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Activity Performed</label>
                <input type="text" id="vol_activity_input" class="form-control" placeholder="e.g. Weekend Math Tutoring Session" required>
            </div>

            <div class="form-group">
                <label class="form-label">Event / Program (Optional)</label>
                <input type="text" id="vol_event_input" class="form-control" placeholder="e.g. Weekend Study Camp">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Hours Served</label>
                    <input type="number" id="vol_hours_input" class="form-control" placeholder="1.0" step="0.5" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Supervisor Signoff</label>
                    <input type="text" class="form-control" value="{{ ($portalAccount ?? app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'admin'))['full_name'] }}">
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_volunteer_hours')">Cancel</button>
                <button type="submit" class="btn-primary">Record Service Hours</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: ASSIGN SHIFT -->
<div id="modal_assign_shift" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 480px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Schedule a Shift</h3>
                <p class="modal-sub">Assign a caregiving, tutoring, or kitchen shift.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_assign_shift')">&times;</button>
        </div>

        <form onsubmit="event.preventDefault(); closeModal('modal_assign_shift'); showPortalToast('Saved shift to roster.', true);">
            <div class="form-group">
                <label class="form-label">Duty Activity</label>
                <input type="text" class="form-control" placeholder="e.g. Dining Hall Lunch Prep" required>
            </div>

            <div class="form-group">
                <label class="form-label">Staff & Volunteers</label>
                <select class="form-control">
                    <option>Sister Teresa Maria</option>
                    <option>Brother Luke Montgomery</option>
                    <option>Mr. David Tan</option>
                    <option>Elena Rostova</option>
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Day of Week</label>
                    <input type="text" class="form-control" placeholder="Sunday / Mon - Fri">
                </div>
                <div class="form-group">
                    <label class="form-label">Shift Hours</label>
                    <input type="text" class="form-control" placeholder="10:00 AM - 02:00 PM">
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_assign_shift')">Cancel</button>
                <button type="submit" class="btn-primary">Schedule Duty</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.personnel-directory .child-profile-card').forEach(function (card) {
        const rows = card.querySelector('.info-rows');
        if (!rows) return;
        const name = card.querySelector('.profile-name').textContent.trim();
        const details = document.createElement('details');
        details.className = 'personnel-details';
        const summary = document.createElement('summary');
        summary.textContent = 'Contact & Qualifications';
        summary.setAttribute('aria-label', 'Contact and credentials for ' + name);
        details.appendChild(summary);
        const body = document.createElement('div');
        body.className = 'personnel-details-body';
        Array.from(rows.children).slice(1).forEach(function (row) {
            const value = row.querySelector('.info-row-val');
            const label = row.querySelector('.info-row-label');
            if (value && label && /Email:|Phone:/.test(label.textContent)) {
                const link = document.createElement('a');
                link.textContent = value.textContent.trim();
                link.href = /Email:/.test(label.textContent) ? 'mailto:' + link.textContent : 'tel:' + link.textContent.replace(/[^+0-9]/g, '');
                value.replaceChildren(link);
            }
            body.appendChild(row);
        });
        details.appendChild(body);
        rows.after(details);
    });
});
</script>
@endpush
