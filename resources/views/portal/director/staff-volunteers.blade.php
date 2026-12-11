@extends('layouts.portal')

@section('title', 'Staff & Volunteers Management')
@section('breadcrumb', 'Staff & Volunteers')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/director-staff-volunteers.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/director-staff-volunteers.css')), 0, 12) }}">
@endpush

@section('content')
<div class="portal-container">
    <!-- Header -->
    <div class="dir-staff-header">
        <div>
            <h1><i class="fas fa-users-cog" style="color: #4f46e5;"></i> Staff & Volunteers</h1>
            <p>Director Overview of orphanage staff, background vetting, safeguarding certifications, and volunteer deployment.</p>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="{{ route('director.register-staff') }}" class="btn-director-approve" style="text-decoration: none; padding: 8px 16px;">
                <i class="fas fa-user-plus"></i> Register New Staff
            </a>
            <x-download-button onclick="window.HopeHavenPdf ? window.HopeHavenPdf.downloadStaffComplianceLedger() : showPortalToast('Sanctuary Staff Vetting Register (JKM Audit) exported.', 'info')">Export Staff Compliance Ledger</x-download-button>
        </div>
    </div>

    <div id="director_orphanage_scope_bar" class="orphanage-scope-bar is-director">
        <div class="scope-bar-info">
            <span class="scope-bar-badge"><i class="fas fa-crown"></i> Director Orphanage Scope</span>
            <p class="scope-bar-text" id="director_scope_summary">Showing all staff assigned to this orphanage.</p>
        </div>
        <div class="scope-bar-control">
            <label for="active_director_context_select">Active Director</label>
            <select id="active_director_context_select" class="portal-select">
                <option value="">Loading director context…</option>
            </select>
        </div>
    </div>

    <!-- Director Staff KPIs -->
    <div class="dir-staff-kpis">
        <div class="dir-staff-kpi-card">
            <div class="dir-staff-kpi-icon" style="background:#eef2ff; color:#4f46e5;">
                <i class="fas fa-user-nurse"></i>
            </div>
            <div>
                <div class="dir-staff-kpi-val">0 Caregivers</div>
                <div class="dir-staff-kpi-lbl">Orphanage Staff on Payroll</div>
            </div>
        </div>

        <div class="dir-staff-kpi-card">
            <div class="dir-staff-kpi-icon" style="background:#ecfdf5; color:#059669;">
                <i class="fas fa-hand-holding-heart"></i>
            </div>
            <div>
                <div class="dir-staff-kpi-val">0 Active</div>
                <div class="dir-staff-kpi-lbl">Vetted Volunteer Corps</div>
            </div>
        </div>

        <div class="dir-staff-kpi-card">
            <div class="dir-staff-kpi-icon" style="background:#f5f3ff; color:#7c3aed;">
                <i class="fas fa-shield-check"></i>
            </div>
            <div>
                <div class="dir-staff-kpi-val">0% Cleared</div>
                <div class="dir-staff-kpi-lbl">CV / Credentials Submitted</div>
            </div>
        </div>

        <div class="dir-staff-kpi-card">
            <div class="dir-staff-kpi-icon" style="background:#fef3c7; color:#d97706;">
                <i class="fas fa-calendar-check"></i>
            </div>
            <div>
                <div class="dir-staff-kpi-val">0 On Duty</div>
                <div class="dir-staff-kpi-lbl">Active Shift Operations Today</div>
            </div>
        </div>
    </div>

    <!-- Permanent Staff Roster & Compliance Table -->
    <div class="dir-staff-table-card">
        <div class="director-card-head">
            <div class="director-card-title">
                <i class="fas fa-id-badge"></i>
                <span>Orphanage Permanent Staff & Caregiver Safeguarding</span>
            </div>
            <span class="badge" style="background:#ecfdf5; color:#047857; font-weight:700; padding:4px 10px; border-radius:20px;">
                <i class="fas fa-check"></i> 0 Staff Verified
            </span>
        </div>
        <table class="dir-staff-table">
            <thead>
                <tr>
                    <th>Staff Caregiver</th>
                    <th>Orphanage &amp; Role</th>
                    <th>Safeguarding Status</th>
                    <th>CV / Resume &amp; Credentials</th>
                    <th>Shift Status</th>
                    <th style="text-align: right;">Director Oversight</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="6" style="text-align:center; padding: 28px; color: #94a3b8; font-size: 13px;">
                        No staff records found for this orphanage yet.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Active Volunteer Corps Table -->
    <div class="dir-staff-table-card">
        <div class="director-card-head">
            <div class="director-card-title">
                <i class="fas fa-hand-holding-heart" style="color: #059669;"></i>
                <span>Community Volunteers & Hours Verification</span>
            </div>
            <span style="font-size: 12px; color: #64748b;">0 Active Volunteers</span>
        </div>
        <table class="dir-staff-table">
            <thead>
                <tr>
                    <th>Volunteer Name</th>
                    <th>Profession / Specialization</th>
                    <th>Assigned Duties</th>
                    <th>Logged Hours</th>
                    <th>Director Review</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="5" style="text-align:center; padding: 28px; color: #94a3b8; font-size: 13px;">
                        No active volunteers found in database yet.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

@include('portal.director.partials.staff-volunteers-modals')
@endsection

@push('scripts')
    <script src="{{ asset('js/portal/director-staff-volunteers.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/director-staff-volunteers.js')), 0, 12) }}"></script>
@endpush
