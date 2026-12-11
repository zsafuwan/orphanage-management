@extends('layouts.portal')

@section('title', 'Director Staff Registration & Account Setup')
@section('breadcrumb', 'Access & Security / Register Staff')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/director-register-staff.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/director-register-staff.css')), 0, 12) }}">
@endpush

@section('content')
@php
    $directorAccount = app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'director');
@endphp
<div class="portal-container">
    <!-- Director Authorizing Hero Banner -->
    <div class="dir-reg-hero">
        <div>
            <div class="dir-reg-hero-badge">
                <i class="fas fa-crown"></i> Director of Staff & Volunteers Management · Statutory Onboarding
            </div>
            <h1 class="dir-reg-hero-title">Register Staff</h1>
            <p class="dir-reg-hero-sub">
                Official employee and caregiver registration under the Child Act 2001 (Act 611). Only the Executive Director possesses the authority to issue permanent orphanage credentials and assign ward custody duties.
            </p>
        </div>
        <div class="dir-authorizer-badge">
            <div class="dir-authorizer-avatar" id="director_authorizer_avatar">{{ $directorAccount['initials'] }}</div>
            <div class="dir-authorizer-meta">
                <label><i class="fas fa-signature"></i> Approving Director</label>
                <span id="director_authorizer_name">{{ $directorAccount['full_name'] }}</span>
                <div id="director_authorizer_orphanage" style="font-size: 11px; color: #c7d2fe;">Loading orphanage…</div>
            </div>
        </div>
    </div>

    <div id="director_orphanage_scope_bar" class="orphanage-scope-bar is-director" style="margin-bottom: 22px;">
        <div class="scope-bar-info">
            <span class="scope-bar-badge"><i class="fas fa-crown"></i> Director Orphanage Scope</span>
            <p class="scope-bar-text">Active Director account determines which orphanage newly registered staff are assigned to and displayed under.</p>
        </div>
        <div class="scope-bar-control">
            <label for="active_director_context_select">Active Director</label>
            <select id="active_director_context_select" class="dir-select">
                <option value="">Loading director context…</option>
            </select>
        </div>
    </div>

    <!-- Director Staff Provisioning Metrics -->
    <div class="dir-reg-metrics">
        <div class="dir-reg-metric-card">
            <div class="dir-reg-metric-icon" style="background:#eef2ff; color:#4f46e5;">
                <i class="fas fa-users-gear"></i>
            </div>
            <div>
                <div class="dir-reg-metric-val">0 Caregivers</div>
                <div class="dir-reg-metric-lbl">Active Orphanage Staff</div>
            </div>
        </div>

        <div class="dir-reg-metric-card">
            <div class="dir-reg-metric-icon" style="background:#e0f2fe; color:#0369a1;">
                <i class="fas fa-fingerprint"></i>
            </div>
            <div>
                <div class="dir-reg-metric-val" style="font-family: monospace;">HH-CARE-01</div>
                <div class="dir-reg-metric-lbl">Next Allocated Staff ID</div>
            </div>
        </div>

        <div class="dir-reg-metric-card">
            <div class="dir-reg-metric-icon" style="background:#ecfdf5; color:#059669;">
                <i class="fas fa-shield-halved"></i>
            </div>
            <div>
                <div class="dir-reg-metric-val">0% Cleared</div>
                <div class="dir-reg-metric-lbl">CV / Credentials Submitted</div>
            </div>
        </div>

        <div class="dir-reg-metric-card">
            <div class="dir-reg-metric-icon" style="background:#f5f3ff; color:#7c3aed;">
                <i class="fas fa-building-user"></i>
            </div>
            <div>
                <div class="dir-reg-metric-val">0 Homes</div>
                <div class="dir-reg-metric-lbl">Orphanage Ward Coverage</div>
            </div>
        </div>
    </div>

    <!-- Main Two-Column Layout -->
    <div class="dir-reg-grid">
        <!-- Left: Registration Form -->
        <div class="dir-reg-card">
            <div class="dir-reg-card-head">
                <h2><i class="fas fa-user-plus" style="color: #4f46e5;"></i> Staff Registration</h2>
                <span style="font-size: 12px; color: #64748b;">Required fields are marked *</span>
            </div>
            <form class="dir-reg-form" onsubmit="submitStaffRegistration(event)">
                <!-- Staff details & Assigned Orphanage -->
                <div class="form-group-grid">
                    <div class="dir-input-group">
                        <label for="staff_name_input">Full Name *</label>
                        <input type="text" id="staff_name_input" class="dir-input" placeholder="e.g. Nurul Huda Binti Ahmad" required>
                    </div>
                    <div class="dir-input-group">
                        <label for="staff_orphanage_name">Assigned Orphanage (Locked to Director) *</label>
                        <input type="hidden" id="staff_orphanage_id" value="">
                        <input type="text" id="staff_orphanage_name" class="dir-input" value="" placeholder="No orphanage assigned yet" style="background: #f8fafc; font-weight: 700; color: #2f6145;" readonly>
                    </div>
                </div>

                <!-- Role and shift -->
                <div class="form-group-grid">
                    <div class="dir-input-group">
                        <label for="staff_role_select">Designation & Responsibilities *</label>
                        <input type="text" id="staff_role_select" class="dir-input" placeholder="e.g. Lead Clinical Caregiver" maxlength="50" required>
                    </div>
                    <div class="dir-input-group">
                        <label for="staff_shift_select">Assigned Shift *</label>
                        <select id="staff_shift_select" class="dir-select" required>
                            <option value="" disabled selected>Choose a shift</option>
                            <option value="morning">Morning (08:00–16:00)</option>
                            <option value="evening">Evening (16:00–00:00)</option>
                            <option value="night">Night (00:00–08:00)</option>
                        </select>
                    </div>
                </div>

                <!-- Contact & Staff ID -->
                <div class="form-group-grid">
                    <div class="dir-input-group">
                        <label for="staff_email_input">Official Email Address *</label>
                        <input type="email" id="staff_email_input" class="dir-input" placeholder="e.g. huda.ahmad@hopehaven.org.my" required>
                    </div>
                    <div class="dir-input-group">
                        <label for="staff_phone_input">Contact Mobile Number *</label>
                        <input type="tel" id="staff_phone_input" class="dir-input" placeholder="e.g. +60 17-891 2345" required>
                    </div>
                </div>

                <div class="form-group-grid">
                    <div class="dir-input-group">
                        <label for="staff_id_input">Assigned Staff Access ID</label>
                        <input type="text" id="staff_id_input" class="dir-input" value="HH-CARE-01" style="font-family: monospace; font-weight: 700; background: #f8fafc;" readonly>
                    </div>
                    <div class="dir-input-group">
                        <label for="staff_password_input">Initial Temporary Access Password *</label>
                        <input type="text" id="staff_password_input" class="dir-input" value="Caregiver@2026" style="font-family: monospace;" required>
                    </div>
                </div>


                <!-- Director Authorization Seal Checkbox -->
                <div style="background: #eef2ff; border: 1px solid #c7d2fe; border-radius: 8px; padding: 14px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px;">
                    <input type="checkbox" id="director_authorizer_check" checked style="width: 20px; height: 20px; accent-color: #4f46e5; cursor: pointer;">
                    <label for="director_authorizer_check" style="font-size: 12px; color: #312e81; font-weight: 600; cursor: pointer; line-height: 1.5;">
                        I, <strong>{{ $directorAccount['full_name'] }} ({{ $directorAccount['role_label'] }})</strong>, authorize this staff member to join orphanage operations.
                    </label>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 12px;">
                    <button type="reset" class="btn-tab" style="background:#f1f5f9; border:none; padding:10px 20px; border-radius:6px; cursor:pointer;">Reset</button>
                    <button type="submit" class="btn-sign" style="padding: 10px 22px; font-size: 13px;">
                        <i class="fas fa-stamp"></i> Provision & Issue Staff Credentials
                    </button>
                </div>
            </form>
        </div>

        <!-- Right: Recent List -->
        <div>
            <!-- Recently Registered Staff by Director -->
            <div class="dir-reg-card">
                <div class="dir-reg-card-head">
                    <h2><i class="fas fa-clock-rotate-left"></i> New Staff & Volunteers</h2>
                    <span style="font-size: 11px; color: #64748b;">Active Payroll</span>
                </div>
                <div id="recent_staff_list">
                    <div style="text-align: center; padding: 24px 16px; color: #94a3b8; font-size: 12.5px;">
                        No staff members registered yet.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Include Modal Partial -->
@include('portal.director.partials.register-staff-modals')
@endsection

@push('scripts')
    <script src="{{ asset('js/portal/director-register-staff.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/director-register-staff.js')), 0, 12) }}"></script>
@endpush
