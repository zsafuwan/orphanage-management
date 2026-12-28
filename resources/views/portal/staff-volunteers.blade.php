@extends('layouts.portal')

@php
    $isStaff = request()->routeIs('dashboard.staff') || request()->routeIs('staff.*') || request()->routeIs('*.staff') || request('view') === 'staff' || request('role') === 'staff';
@endphp

@section('title', $isStaff ? 'Staff Schedules & Volunteers' : 'Staff & Volunteer Management')
@section('breadcrumb', $isStaff ? 'Work Schedules & Volunteers' : 'Staff & Volunteers')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/staff-volunteers.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/staff-volunteers.css')), 0, 12) }}">
    <style>
        .sv-delete-modal { max-width: 440px; }
        .sv-delete-icon {
            width: 44px; height: 44px; border-radius: 12px;
            background: rgba(220, 38, 38, 0.12); color: #dc2626;
            display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .sv-delete-header { display: flex; align-items: flex-start; gap: 14px; }
        .sv-delete-summary {
            margin: 14px 0 0; padding: 12px 14px; border-radius: 10px;
            background: #f8fafc; border: 1px solid #e2e8f0;
            font-size: 0.9rem; color: #334155;
        }
        .sv-delete-summary strong { color: #0f172a; }
        .btn-danger-solid {
            background: #dc2626; color: #fff; border: 0; border-radius: 10px;
            padding: 10px 18px; font-weight: 600; cursor: pointer;
            box-shadow: 0 2px 8px rgba(220, 38, 38, 0.25);
        }
        .btn-danger-solid:hover { background: #b91c1c; }
        .btn-danger-solid:disabled { opacity: 0.65; cursor: not-allowed; }

        /* Butang Edit & Delete di bahagian bawah kad (1 baris) */
        .sv-card-actions {
            display: flex;
            flex-direction: row;
            gap: 8px;
            margin-top: 12px;
            width: 100%;
        }
        .sv-action-btn {
            flex: 1;
            height: 36px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #334155;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
            transition: all 0.15s ease;
        }
        .sv-action-btn:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }
        .sv-action-btn.sv-action-delete {
            border-color: #fecaca;
            color: #dc2626;
            background: #fff5f5;
        }
        .sv-action-btn.sv-action-delete:hover {
            background: #fee2e2;
            border-color: #fca5a5;
        }
        .sv-action-btn svg {
            width: 13px;
            height: 13px;
            flex-shrink: 0;
        }
    </style>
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

<!-- MODAL EDIT -->
<div id="modal_edit_personnel" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 520px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title" id="edit_pers_title">Edit Staff or Volunteer</h3>
                <p class="modal-sub" id="edit_pers_subtitle">Update profile, contact, and safeguarding details.</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal_edit_personnel')">&times;</button>
        </div>

        <form id="form_edit_personnel">
            <input type="hidden" id="edit_pers_id">
            <input type="hidden" id="edit_pers_type" value="staff">

            <div class="form-group">
                <label class="form-label" for="edit_pers_name">Full Name *</label>
                <input type="text" id="edit_pers_name" class="form-control" placeholder="e.g. Sister Angela Davis" required>
            </div>

            <div class="form-row">
                <div class="form-group" id="edit_pers_role_group">
                    <label class="form-label" for="edit_pers_role">Job Role</label>
                    <input type="text" id="edit_pers_role" class="form-control" placeholder="House Parent, Tutor">
                </div>
                <div class="form-group" id="edit_pers_dept_group">
                    <label class="form-label" for="edit_pers_dept">Department</label>
                    <select id="edit_pers_dept" class="form-control">
                        <option value="Child Welfare & Protection">Child Welfare & Protection</option>
                        <option value="Residential Operations">Residential Operations</option>
                        <option value="Education & Tutoring">Education & Tutoring</option>
                        <option value="Health & Clinic">Health & Clinic</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_pers_email">Email</label>
                    <input type="email" id="edit_pers_email" class="form-control" placeholder="name@hopehaven.org">
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_pers_phone">Phone</label>
                    <input type="text" id="edit_pers_phone" class="form-control" placeholder="+60 12-345 6789">
                </div>
            </div>

            <div class="form-group" id="edit_pers_orphanage_group">
                <label class="form-label" for="edit_pers_orphanage">Assigned Orphanage (For Permanent Staff)</label>
                <select id="edit_pers_orphanage" class="form-control">
                    <option value="">— Unassigned —</option>
                    <option value="1">Rumah Anak Yatim Kasih (Melaka)</option>
                    <option value="2">Rumah Kebajikan Harapan (Kuala Lumpur)</option>
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_pers_qualification">Qualification / License</label>
                    <input type="text" id="edit_pers_qualification" class="form-control" placeholder="e.g. LCSW License, B.Ed STEM">
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_pers_training">Training Completed</label>
                    <input type="text" id="edit_pers_training" class="form-control" placeholder="e.g. Pediatric CPR & First Aid">
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_edit_personnel')">Cancel</button>
                <button type="submit" id="btn_save_edit_personnel" class="btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL CONFIRM DELETE -->
<div id="modal_delete_personnel" class="portal-modal-backdrop">
    <div class="portal-modal sv-delete-modal">
        <div class="modal-header">
            <div class="sv-delete-header">
                <span class="sv-delete-icon" aria-hidden="true">
                    <i class="fas fa-trash-alt"></i>
                </span>
                <div>
                    <h3 class="modal-title">Delete Record?</h3>
                    <p class="modal-sub">This action will remove the record from the directory.</p>
                </div>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal_delete_personnel')">&times;</button>
        </div>

        <div class="sv-delete-summary">
            Are you sure you want to delete <strong id="delete_pers_name">this record</strong>?
        </div>

        <div class="modal-footer">
            <button type="button" class="btn-outline" onclick="closeModal('modal_delete_personnel')">Cancel</button>
            <button type="button" id="btn_confirm_delete_personnel" class="btn-danger-solid">Delete Record</button>
        </div>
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
    const container = document.getElementById('staff_directory_container') || document.body;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let activeEditCard = null;
    let activeDeleteCard = null;
    let observerPaused = false;

    function notify(message, ok) {
        if (typeof window.showPortalToast === 'function') {
            window.showPortalToast(message, !!ok);
        } else {
            alert(message);
        }
    }

    function openPortalModal(id) {
        if (typeof window.openModal === 'function') window.openModal(id);
        else document.getElementById(id)?.classList.add('active');
    }

    function closePortalModal(id) {
        if (typeof window.closeModal === 'function') window.closeModal(id);
        else document.getElementById(id)?.classList.remove('active');
    }

    function detectRecordMeta(card) {
        const wrapper = card.closest('.searchable-staff') || card;

        const id = card.dataset.id
            || card.dataset.staffId
            || card.dataset.volunteerId
            || card.getAttribute('data-record-id')
            || wrapper.dataset.staffId
            || wrapper.dataset.volunteerId
            || wrapper.dataset.id
            || '';

        let type = (card.dataset.type || card.dataset.resource || wrapper.dataset.type || '').toLowerCase();
        if (!type) {
            if (card.dataset.volunteerId || wrapper.dataset.volunteerId) type = 'volunteer';
            else if (card.dataset.staffId || wrapper.dataset.staffId) type = 'staff';
            else if (card.textContent.toLowerCase().includes('volunteer') && !card.textContent.toLowerCase().includes('permanent staff')) {
                type = 'volunteer';
            } else {
                type = 'staff';
            }
        }

        const name = (card.querySelector('.profile-name')?.textContent || '').trim();
        const roleEl = card.querySelector('.profile-role, .profile-subtitle, .profile-meta-line');
        const roleText = (roleEl?.textContent || '').trim();

        let email = card.dataset.email || wrapper.dataset.email || '';
        let phone = card.dataset.phone || wrapper.dataset.phone || '';
        let department = card.dataset.department || wrapper.dataset.department || '';
        let orphanageId = card.dataset.orphanageId || wrapper.dataset.orphanageId || '';
        let qualification = card.dataset.qualification || wrapper.dataset.qualification || '';
        let training = card.dataset.training || wrapper.dataset.training || '';

        card.querySelectorAll('.info-rows > *, .personnel-details-body > *').forEach(function (row) {
            const label = (row.querySelector('.info-row-label')?.textContent || '').toLowerCase();
            const val = (row.querySelector('.info-row-val')?.textContent || '').trim();
            if (!phone && (label.includes('phone') || label.includes('contact'))) phone = val;
            if (!email && label.includes('email')) email = val;
            if (!department && label.includes('department')) department = val;
            if (!qualification && (label.includes('qualification') || label.includes('license') || label.includes('credential'))) qualification = val;
            if (!training && label.includes('training')) training = val;
            if (!orphanageId && label.includes('orphanage')) {
                const match = val.match(/\b(1|2)\b/);
                if (match) orphanageId = match[1];
            }
        });

        return { id, type, name, roleText, department, email, phone, orphanageId, qualification, training };
    }

    async function sendMutation(url, method, payload) {
        const headers = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        };
        if (csrfToken) headers['X-CSRF-TOKEN'] = csrfToken;
        if (payload !== undefined) headers['Content-Type'] = 'application/json';

        const res = await fetch(url, {
            method: method,
            headers: headers,
            body: payload !== undefined ? JSON.stringify(payload) : undefined
        });

        let data = null;
        try { data = await res.json(); } catch (_) {}

        if (!res.ok) {
            const msg = (data && (data.message || data.error)) || ('Request failed (' + res.status + ')');
            throw new Error(msg);
        }
        return data;
    }

    function openEditModalForCard(card) {
        const meta = detectRecordMeta(card);
        activeEditCard = card;

        document.getElementById('edit_pers_id').value = meta.id;
        document.getElementById('edit_pers_type').value = meta.type;
        document.getElementById('edit_pers_title').textContent =
            meta.type === 'volunteer' ? 'Edit Volunteer' : 'Edit Staff Member';
        document.getElementById('edit_pers_name').value = meta.name;
        document.getElementById('edit_pers_role').value = meta.roleText;
        document.getElementById('edit_pers_email').value = meta.email;
        document.getElementById('edit_pers_phone').value = meta.phone;
        document.getElementById('edit_pers_orphanage').value = meta.orphanageId;
        document.getElementById('edit_pers_qualification').value = meta.qualification;
        document.getElementById('edit_pers_training').value = meta.training;

        const deptSelect = document.getElementById('edit_pers_dept');
        if (meta.department && Array.from(deptSelect.options).some(o => o.value === meta.department)) {
            deptSelect.value = meta.department;
        }

        const isVol = meta.type === 'volunteer';
        document.getElementById('edit_pers_role_group').style.display = isVol ? 'none' : '';
        document.getElementById('edit_pers_dept_group').style.display = isVol ? 'none' : '';
        document.getElementById('edit_pers_orphanage_group').style.display = isVol ? 'none' : '';

        openPortalModal('modal_edit_personnel');
    }

    function openDeleteModalForCard(card) {
        const meta = detectRecordMeta(card);
        activeDeleteCard = card;
        document.getElementById('delete_pers_name').textContent = meta.name || 'this record';
        openPortalModal('modal_delete_personnel');
    }

    function applyCardDomUpdate(card, type, payload) {
        const nameEl = card.querySelector('.profile-name');
        if (nameEl && payload.Name) nameEl.textContent = payload.Name;

        if (type === 'staff') {
            const roleEl = card.querySelector('.profile-role, .profile-subtitle, .profile-meta-line');
            if (roleEl && payload.Position !== undefined) roleEl.textContent = payload.Position || '';
            if (payload.Orphanage_Id !== undefined) {
                card.dataset.orphanageId = payload.Orphanage_Id ? String(payload.Orphanage_Id) : '';
            }
            if (payload.Department !== undefined) card.dataset.department = payload.Department || '';
        }

        if (payload.Email !== undefined) card.dataset.email = payload.Email || '';
        if (payload.Contact_Number !== undefined) card.dataset.phone = payload.Contact_Number || '';
        if (payload.Qualification !== undefined) card.dataset.qualification = payload.Qualification || '';
        if (payload.Training !== undefined) card.dataset.training = payload.Training || '';

        card.querySelectorAll('.info-rows > *, .personnel-details-body > *').forEach(function (row) {
            const label = (row.querySelector('.info-row-label')?.textContent || '').toLowerCase();
            const valEl = row.querySelector('.info-row-val');
            if (!valEl) return;
            if ((label.includes('phone') || label.includes('contact')) && payload.Contact_Number !== undefined) {
                valEl.textContent = payload.Contact_Number || '';
            }
            if (label.includes('email') && payload.Email !== undefined) {
                valEl.textContent = payload.Email || '';
            }
            if ((label.includes('qualification') || label.includes('license')) && payload.Qualification !== undefined) {
                valEl.textContent = payload.Qualification || '';
            }
            if (label.includes('training') && payload.Training !== undefined) {
                valEl.textContent = payload.Training || '';
            }
        });
    }

    function enhancePersonnelCard(card) {
        const rows = card.querySelector('.info-rows');
        if (rows && !card.querySelector('.personnel-details')) {
            const nameEl = card.querySelector('.profile-name');
            const name = nameEl ? nameEl.textContent.trim() : 'Personnel';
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
                    link.href = /Email:/.test(label.textContent)
                        ? 'mailto:' + link.textContent
                        : 'tel:' + link.textContent.replace(/[^+0-9]/g, '');
                    value.replaceChildren(link);
                }
                body.appendChild(row);
            });

            details.appendChild(body);
            rows.after(details);
        }

        if (card.querySelector('.sv-card-actions')) return;

        const wrap = document.createElement('div');
        wrap.className = 'sv-card-actions';

        // Butang Edit (dengan teks)
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'sv-action-btn';
        editBtn.title = 'Edit';
        editBtn.setAttribute('aria-label', 'Edit');
        editBtn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg> <span>Edit</span>`;
        editBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            openEditModalForCard(card);
        });

        // Butang Delete (dengan teks)
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'sv-action-btn sv-action-delete';
        delBtn.title = 'Delete';
        delBtn.setAttribute('aria-label', 'Delete');
        delBtn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/></svg> <span>Delete</span>`;
        delBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            openDeleteModalForCard(card);
        });

        wrap.appendChild(editBtn);
        wrap.appendChild(delBtn);
        card.appendChild(wrap);
    }

    document.getElementById('form_edit_personnel').addEventListener('submit', async function (e) {
        e.preventDefault();
        const saveBtn = document.getElementById('btn_save_edit_personnel');
        const id = document.getElementById('edit_pers_id').value;
        const type = document.getElementById('edit_pers_type').value;

        const payload = {
            Name: document.getElementById('edit_pers_name').value.trim(),
            Email: document.getElementById('edit_pers_email').value.trim() || null,
            Contact_Number: document.getElementById('edit_pers_phone').value.trim() || null,
            Qualification: document.getElementById('edit_pers_qualification').value.trim() || null,
            Training: document.getElementById('edit_pers_training').value.trim() || null
        };

        if (type === 'staff') {
            const orph = document.getElementById('edit_pers_orphanage').value;
            payload.Position = document.getElementById('edit_pers_role').value.trim() || null;
            payload.Department = document.getElementById('edit_pers_dept').value || null;
            payload.Orphanage_Id = orph ? Number(orph) : null;
        }

        saveBtn.disabled = true;
        try {
            if (typeof window.svUpdateRecord === 'function') {
                await window.svUpdateRecord(type, id, payload, activeEditCard);
            } else if (id) {
                const url = activeEditCard?.dataset?.updateUrl || ('/staff-volunteer-data/' + encodeURIComponent(type) + '/' + encodeURIComponent(id));
                await sendMutation(url, 'PUT', payload);
            } else {
                throw new Error('Record ID not found. Cannot update.');
            }

            if (activeEditCard) {
                observerPaused = true;
                applyCardDomUpdate(activeEditCard, type, payload);
                observerPaused = false;
            }
            if (typeof window.loadStaffDirectory === 'function') {
                window.loadStaffDirectory();
            }

            closePortalModal('modal_edit_personnel');
            notify('Record updated successfully.', true);
        } catch (err) {
            notify(err.message || 'Failed to update record.', false);
        } finally {
            saveBtn.disabled = false;
        }
    });

    document.getElementById('btn_confirm_delete_personnel').addEventListener('click', async function () {
        const delBtn = this;
        const card = activeDeleteCard;
        if (!card) return;

        const meta = detectRecordMeta(card);
        delBtn.disabled = true;

        try {
            if (typeof window.svDeleteRecord === 'function') {
                await window.svDeleteRecord(meta.type, meta.id, card);
            } else if (meta.id) {
                const baseUrl = card.dataset.deleteUrl || ('/staff-volunteer-data/' + encodeURIComponent(meta.type) + '/' + encodeURIComponent(meta.id));
                const url = baseUrl + (baseUrl.includes('?') ? '&' : '?') + 'delete_related=1';
                await sendMutation(url, 'DELETE');
            } else {
                throw new Error('Record ID not found. Cannot delete.');
            }

            observerPaused = true;
            const gridItem = card.closest('.searchable-staff, .personnel-card-wrap, .col, [class*="col-"]') || card;
            if (gridItem && gridItem !== container) {
                gridItem.remove();
            } else {
                card.remove();
            }
            observerPaused = false;
            activeDeleteCard = null;

            if (typeof window.loadStaffDirectory === 'function') {
                window.loadStaffDirectory();
            }

            closePortalModal('modal_delete_personnel');
            notify('Record deleted successfully.', true);
        } catch (err) {
            notify(err.message || 'Failed to delete record.', false);
        } finally {
            delBtn.disabled = false;
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closePortalModal('modal_edit_personnel');
            closePortalModal('modal_delete_personnel');
        }
    });

    function scanAll() {
        if (observerPaused) return;
        container.querySelectorAll('.child-profile-card').forEach(enhancePersonnelCard);
    }

    scanAll();
    new MutationObserver(scanAll).observe(container, { childList: true, subtree: true });
});
</script>
@endpush