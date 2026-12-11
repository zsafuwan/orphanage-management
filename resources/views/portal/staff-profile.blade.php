@extends('layouts.portal')

@section('title', 'Staff Profile & Account Details')
@section('breadcrumb', 'Staff Profile')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/profile.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/profile.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/staff-profile.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/staff-profile.css')), 0, 12) }}">
@endpush

@php
    $profile = $profile ?? app(\App\Services\PortalProfileService::class)->buildFull(auth()->user(), 'staff');
    $inputEmail = in_array($profile['email'], ['Not set', 'Not signed in'], true) ? '' : $profile['email'];
    $inputPhone = $profile['phone'] === 'Not set' ? '' : $profile['phone'];
    $inputAddress = $profile['address'] === 'Not set' ? '' : $profile['address'];
    $inputWard = $profile['ward'] === 'Not assigned' ? '' : $profile['ward'];
@endphp

@section('content')
<!-- Staff Profile Hero Identity Card -->
<div class="staff-hero-card">
    <div class="profile-hero-content">
        <div class="profile-hero-left">
            <div class="profile-avatar-wrapper">
                <div class="staff-avatar-circle" id="hero_avatar_display">
                    {{ $profile['initials'] }}
                </div>
                <div class="avatar-status-dot" style="background: #10b981;" title="{{ $profile['is_authenticated'] ? 'Signed-in staff account' : 'Guest session' }}"></div>
            </div>

            <div class="profile-hero-details">
                <h1 id="hero_fullname_display">
                    {{ $profile['full_name'] }}
                    <span class="tag-badge verified-badge" title="Account Verification Status">
                        <i class="fas fa-check-circle"></i> {{ $profile['is_authenticated'] ? 'Verified Account' : 'Guest' }}
                    </span>
                </h1>

                <div class="profile-tag-group">
                    <span class="tag-badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; border: 1px solid rgba(16, 185, 129, 0.25);" id="hero_role_badge">
                        <i class="fas fa-user-nurse"></i> {{ $profile['position'] }}
                    </span>
                    <span class="tag-badge username-badge" id="hero_username_badge" onclick="copyText($('#display_username').text(), 'Username copied to clipboard!')" style="cursor: pointer;" title="Click to copy username">
                        <i class="fas fa-at"></i> <span id="hero_username_text">{{ $profile['username'] }}</span> <i class="fas fa-copy" style="font-size: 10px; margin-left: 2px;"></i>
                    </span>
                    <span class="staff-duty-pill" id="hero_duty_pill">
                        <span class="staff-pulse-dot"></span> <span id="hero_duty_text">{{ $profile['shift_status'] }}</span>
                    </span>
                </div>

                <div class="profile-affiliation-sub" id="hero_affiliation_display">
                    <i class="fas fa-hospital-alt" style="color: #059669;"></i>
                    <span id="hero_affiliation_text">{{ $profile['affiliation'] }}</span>
                </div>
            </div>
        </div>

        <div class="profile-hero-right">
            <button type="button" class="btn-outline" onclick="openEditProfileModal('fullname')">
                <i class="fas fa-pen"></i> Edit Profile
            </button>
            <button type="button" class="btn-outline" onclick="copyText($('#display_email').text(), 'Account email copied to clipboard!')">
                <i class="fas fa-envelope"></i> Copy Email
            </button>
            <button type="button" class="btn-outline" style="border-color: #10b981; color: #059669; font-weight: 600;" onclick="openModal('modal_qr_id')">
                <i class="fas fa-qrcode"></i> Digital Staff ID
            </button>
        </div>
    </div>

    <!-- Quick Staff KPIs Bar -->
    <div class="hero-stats-row">
        <div class="hero-stat-item">
            <span class="hero-stat-label">System Role</span>
            <span class="hero-stat-val" id="kpi_role" style="color: #059669;">
                <i class="fas fa-id-badge"></i> {{ $profile['role_label'] }} ({{ $profile['rbac_tier'] }})
            </span>
        </div>

        <div class="hero-stat-item">
            <span class="hero-stat-label">Assigned Unit / Ward</span>
            <span class="hero-stat-val" id="kpi_ward" style="color: #0f766e;">
                <i class="fas fa-building-user"></i> {{ $profile['ward'] }}
            </span>
        </div>

        <div class="hero-stat-item">
            <span class="hero-stat-label">Duty Shift Status</span>
            <span class="hero-stat-val" id="kpi_shift_status" style="color: #059669;">
                <i class="fas fa-clock"></i> {{ $profile['shift_status'] }} · {{ $profile['shift_label'] }}
            </span>
        </div>
    </div>
</div>

<!-- Tab Navigation Header (Divided Sections) -->
<div class="staff-profile-tabs">
    <button type="button" class="staff-tab-btn active" data-tab="tab_identity" onclick="switchStaffProfileTab('tab_identity', this)">
        <i class="fas fa-id-card"></i> Account &amp; Contact Details
    </button>
    <button type="button" class="staff-tab-btn" data-tab="tab_shift" onclick="switchStaffProfileTab('tab_shift', this)">
        <i class="fas fa-clock"></i> Shift &amp; Operations
    </button>
    <button type="button" class="staff-tab-btn" data-tab="tab_clearance" onclick="switchStaffProfileTab('tab_clearance', this)">
        <i class="fas fa-certificate"></i> Qualifications &amp; Activity <span class="badge-pill">{{ count($profile['qualifications']) }}</span>
    </button>
    <button type="button" class="staff-tab-btn" data-tab="tab_security" onclick="switchStaffProfileTab('tab_security', this)">
        <i class="fas fa-shield-alt"></i> Security
    </button>
</div>

<!-- Main Form Wrapper for Inline Editing -->
<form id="profile_inline_form" onsubmit="handleSaveInlineProfile(event)">

    <!-- ========================================================================= -->
    <!-- TAB 1: PERSONNEL & WARD DETAILS -->
    <!-- ========================================================================= -->
    <div class="staff-tab-pane active" id="tab_identity">
        <div class="tab-two-column-grid">
            <!-- Card 1: Caregiver Identity & Password -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-user-circle" style="color: #059669;"></i> Account Identity &amp; Password
                    </div>
                </div>

                <div class="profile-card-body">
                    <div class="detail-fields-grid">
                        <!-- Full Name -->
                        <div class="detail-field-item">
                            <label class="field-label" for="inline_input_fullname">
                                <i class="fas fa-signature"></i> Full Name
                            </label>
                            <div class="view-mode-item field-value-box">
                                <span class="field-value-text" id="display_fullname">{{ $profile['full_name'] }}</span>
                                <div class="field-actions-cluster">
                                    <button type="button" class="field-action-btn edit-btn" onclick="openEditProfileModal('fullname')" title="Edit Full Name">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button type="button" class="field-action-btn" onclick="copyText($('#display_fullname').text(), 'Full Name copied!')" title="Copy Full Name">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            <input type="text" id="inline_input_fullname" class="edit-mode-item editable-input" style="display: none;" value="{{ $profile['full_name'] }}" required>
                        </div>

                        <!-- Username -->
                        <div class="detail-field-item">
                            <label class="field-label" for="inline_input_username">
                                <i class="fas fa-at"></i> Username
                            </label>
                            <div class="view-mode-item field-value-box mono">
                                <span class="field-value-text" id="display_username">{{ $profile['username'] }}</span>
                                <div class="field-actions-cluster">
                                    <button type="button" class="field-action-btn edit-btn" onclick="openEditProfileModal('username')" title="Edit Username">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button type="button" class="field-action-btn" onclick="copyText($('#display_username').text(), 'Username copied!')" title="Copy Username">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="edit-mode-item input-prefix-group" style="display: none;">
                                <span class="input-prefix-addon">@</span>
                                <input type="text" id="inline_input_username" class="editable-input" value="{{ $profile['username'] }}">
                            </div>
                        </div>

                        <!-- Role (Read-only) -->
                        <div class="detail-field-item">
                            <label class="field-label">
                                <i class="fas fa-user-tag"></i> Role / Designation
                            </label>
                            <div class="field-value-box">
                                <span class="field-value-text" id="display_role">{{ $profile['position'] }}</span>
                                <span class="tag-badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; font-size: 10px; padding: 2px 7px;">{{ $profile['rbac_tier'] }}</span>
                            </div>
                        </div>

                        <!-- Staff ID (Read-only) -->
                        <div class="detail-field-item">
                            <label class="field-label">
                                <i class="fas fa-barcode"></i> Account / Staff ID
                            </label>
                            <div class="field-value-box mono">
                                <span class="field-value-text" id="display_staff_code">{{ $profile['staff_code'] }}</span>
                                <span class="tag-badge" style="background: rgba(16, 185, 129, 0.1); color: #10b981; font-size: 10px;">Active</span>
                            </div>
                        </div>

                        <!-- Affiliation (Read-only, assigned by registering Director) -->
                        <div class="detail-field-item full-width">
                            <label class="field-label">
                                <i class="fas fa-hospital-alt"></i> Organization Affiliation
                            </label>
                            <div class="field-value-box">
                                <span class="field-value-text" id="display_affiliation">{{ $profile['affiliation'] }}</span>
                                <div class="field-actions-cluster">
                                    <span class="tag-badge" style="background: rgba(100, 116, 139, 0.12); color: #475569; font-size: 10px;">
                                        <i class="fas fa-lock"></i> Assigned by Director
                                    </span>
                                    <button type="button" class="field-action-btn" onclick="copyText($('#display_affiliation').text(), 'Affiliation copied!')" title="Copy Affiliation">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Password -->
                        <div class="detail-field-item full-width">
                            <span class="field-label"><i class="fas fa-key" aria-hidden="true"></i> Current Account Password</span>
                            <div class="password-display-wrapper">
                                <div class="password-row-main">
                                    <div>
                                        <span class="password-hidden-dots" id="identity_password_mask" aria-label="Password hidden">••••••••••••••••</span>
                                        <span style="font-size: 12px; color: #64748b; margin-left: 8px;">Protected (Bcrypt Encrypted)</span>
                                    </div>
                                    <div class="password-actions-group">
                                        <button type="button" class="btn-pill-small btn-primary-pill" style="background: #059669;" onclick="openModal('modal_change_password')">
                                            <i class="fas fa-edit" aria-hidden="true"></i> Change Password
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Contact Information & Staff Residence -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-map-marker-alt" style="color: #059669;"></i> Contact Details
                    </div>
                </div>

                <div class="profile-card-body">
                    <div class="detail-fields-grid">
                        <!-- Email -->
                        <div class="detail-field-item">
                            <label class="field-label" for="inline_input_email">
                                <i class="fas fa-envelope"></i> Account Email
                            </label>
                            <div class="view-mode-item field-value-box">
                                <span class="field-value-text" id="display_email">{{ $profile['email'] }}</span>
                                <div class="field-actions-cluster">
                                    <button type="button" class="field-action-btn edit-btn" onclick="openEditProfileModal('email')" title="Edit Email">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button type="button" class="field-action-btn" onclick="copyText($('#display_email').text(), 'Email copied!')" title="Copy Email">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            <input type="email" id="inline_input_email" class="edit-mode-item editable-input" style="display: none;" value="{{ $inputEmail }}" required>
                        </div>

                        <!-- Phone -->
                        <div class="detail-field-item">
                            <label class="field-label" for="inline_input_phone">
                                <i class="fas fa-phone"></i> Telephone / Mobile
                            </label>
                            <div class="view-mode-item field-value-box mono">
                                <span class="field-value-text" id="display_phone">{{ $profile['phone'] }}</span>
                                <div class="field-actions-cluster">
                                    <button type="button" class="field-action-btn edit-btn" onclick="openEditProfileModal('phone')" title="Edit Phone Number">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button type="button" class="field-action-btn" onclick="copyText($('#display_phone').text(), 'Phone copied!')" title="Copy Phone">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            <input type="tel" id="inline_input_phone" class="edit-mode-item editable-input" style="display: none;" value="{{ $inputPhone }}" placeholder="+60 ...">
                        </div>

                        <!-- Address -->
                        <div class="detail-field-item full-width">
                            <label class="field-label" for="inline_input_address">
                                <i class="fas fa-home"></i> Organization / Contact Address
                            </label>
                            <div class="view-mode-item field-value-box">
                                <span class="field-value-text" id="display_address">{{ $profile['address'] }}</span>
                                <div class="field-actions-cluster">
                                    <button type="button" class="field-action-btn edit-btn" onclick="openEditProfileModal('address')" title="Edit Address">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button type="button" class="field-action-btn" onclick="copyText($('#display_address').text(), 'Address copied!')" title="Copy Address">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            <textarea id="inline_input_address" class="edit-mode-item editable-input" rows="2" style="display: none;" placeholder="Enter organization or contact address">{{ $inputAddress }}</textarea>
                        </div>
                    </div>

                    <!-- Inline Actions Bar (Save / Cancel) -->
                    <div class="inline-actions-panel edit-actions-panel" style="display: none; margin-top: 18px;">
                        <button type="button" class="btn-outline" onclick="toggleInlineEdit(false)">Cancel</button>
                        <button type="submit" class="btn-primary" id="btn_inline_save_profile" style="background: #059669; border-color: #047857;">
                            <i class="fas fa-save"></i> Save All Changes
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card: CV / Resume Document Upload -->
        @php
            $staffResume = $profile['resume'] ?? null;
        @endphp
        <div class="profile-card" id="staff_resume_card" style="margin-top: 20px;">
            <div class="profile-card-header">
                <div class="profile-card-title">
                    <i class="fas fa-file-alt" style="color: #059669;"></i> CV / Resume Document
                </div>
                <span class="tag-badge" id="resume_status_badge" style="{{ $staffResume ? 'background: rgba(16, 185, 129, 0.12); color: #047857;' : 'background: rgba(100, 116, 139, 0.12); color: #475569;' }}">
                    <i class="fas {{ $staffResume ? 'fa-check-circle' : 'fa-clock' }}"></i>
                    {{ $staffResume ? 'Uploaded' : 'Not Uploaded' }}
                </span>
            </div>
            <div class="profile-card-body">
                <p style="font-size: 12.5px; color: var(--dark-muted); margin-bottom: 14px;">
                    Upload your CV or Resume (PDF, DOC, or DOCX, max 10 MB). Once uploaded, your Director, Admin, and colleagues can view it in <strong>Staff &amp; Volunteers</strong>.
                </p>

                <div id="resume_current_box" style="{{ $staffResume ? '' : 'display: none;' }} background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px; margin-bottom: 14px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 38px; height: 38px; border-radius: 8px; background: rgba(16, 185, 129, 0.12); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 16px;">
                                <i class="fas fa-file-pdf"></i>
                            </div>
                            <div>
                                <div style="font-size: 13.5px; font-weight: 700; color: var(--dark);" id="resume_file_name">{{ $staffResume['name'] ?? '' }}</div>
                                <div style="font-size: 11.5px; color: #64748b;" id="resume_uploaded_at">
                                    {{ ! empty($staffResume['uploaded_at']) ? 'Uploaded: '.$staffResume['uploaded_at'] : '' }}
                                </div>
                            </div>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <a id="resume_view_link" href="{{ $staffResume['view_url'] ?? '#' }}" target="_blank" rel="noopener" class="btn-pill-small btn-primary-pill" style="background: #059669; text-decoration: none;">
                                <i class="fas fa-eye"></i> View CV / Resume
                            </a>
                            <a id="resume_download_link" href="{{ $staffResume['download_url'] ?? '#' }}" class="btn-pill-small" style="text-decoration: none;">
                                <i class="fas fa-download"></i> Download
                            </a>
                            <button type="button" class="btn-pill-small" style="color: #dc2626; border-color: rgba(220, 38, 38, 0.25);" onclick="deleteStaffResume()">
                                <i class="fas fa-trash"></i> Remove
                            </button>
                        </div>
                    </div>
                </div>

                <div id="resume_empty_box" style="{{ $staffResume ? 'display: none;' : '' }} padding: 16px; background: #f8fafc; border: 1px dashed var(--border-color); border-radius: var(--radius-sm); color: #64748b; font-size: 13px; margin-bottom: 14px;">
                    No CV / Resume uploaded yet. Upload a PDF, DOC, or DOCX file (max 10 MB).
                </div>

                <input type="file" id="staff_resume_file_input" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" style="display: none;" onchange="handleStaffResumeSelected(this)">
                <button type="button" id="btn_upload_staff_resume" class="btn-primary" style="background: #059669; border-color: #047857;" onclick="document.getElementById('staff_resume_file_input')?.click()">
                    <i class="fas fa-cloud-upload-alt"></i> {{ $staffResume ? 'Replace CV / Resume' : 'Upload CV / Resume' }}
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 2: SHIFT ROSTER & OPERATIONS -->
    <!-- ========================================================================= -->
    <div class="staff-tab-pane" id="tab_shift">
        <div class="tab-two-column-grid">
            <!-- Card 3: Active Shift Schedule & Status -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-clock" style="color: #059669;"></i> Active Shift &amp; Status
                    </div>
                    <div class="shift-status-toggle-group">
                        <button type="button" class="shift-status-toggle-btn {{ $profile['shift_status'] === 'On Duty' ? 'active' : '' }}" id="btn_status_duty" onclick="setShiftStatus('On Duty')">On Duty</button>
                        <button type="button" class="shift-status-toggle-btn {{ $profile['shift_status'] === 'On Break' ? 'active' : '' }}" id="btn_status_break" onclick="setShiftStatus('On Break')">On Break</button>
                        <button type="button" class="shift-status-toggle-btn {{ $profile['shift_status'] === 'Handover' ? 'active' : '' }}" id="btn_status_handover" onclick="setShiftStatus('Handover')">Handover</button>
                    </div>
                </div>

                <div class="profile-card-body">
                    <div style="background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.2); border-radius: var(--radius-sm); padding: 14px; margin-bottom: 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                            <span style="font-size: 12px; font-weight: 700; color: #047857; text-transform: uppercase; letter-spacing: 0.5px;">Current Duty Schedule</span>
                            <span class="tag-badge" style="background: #10b981; color: #ffffff; font-size: 10px;" id="shift_badge_label">{{ $profile['shift_status'] }}</span>
                        </div>
                        <div style="font-size: 15px; font-weight: 800; color: var(--dark);" id="shift_schedule_label">{{ $profile['shift_label'] }}</div>
                        <div style="font-size: 12px; color: var(--dark-muted); margin-top: 3px;" id="shift_ward_summary">
                            Assigned Unit: {{ $profile['ward'] }}
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 10px 12px;">
                            <div style="font-size: 11px; color: #64748b; font-weight: 700; text-transform: uppercase;">Account Role</div>
                            <div style="font-size: 12.5px; font-weight: 700; color: var(--dark); margin-top: 2px;">{{ $profile['role_label'] }}</div>
                            <div style="font-size: 11px; color: #8b5cf6;">{{ $profile['access_level'] }}</div>
                        </div>
                        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 10px 12px;">
                            <div style="font-size: 11px; color: #64748b; font-weight: 700; text-transform: uppercase;">Organization</div>
                            <div style="font-size: 12.5px; font-weight: 700; color: var(--dark); margin-top: 2px;" id="shift_affiliation_label">{{ $profile['affiliation'] }}</div>
                            <div style="font-size: 11px; color: #059669;">ID: {{ $profile['staff_code'] }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 4: Daily Shift Handover Log -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-clipboard-list" style="color: #059669;"></i> Shift Handover Remarks &amp; Notes
                    </div>
                </div>

                <div class="profile-card-body">
                    <label class="field-label" for="shift_handover_notes">
                        <i class="fas fa-comment-alt"></i> Notes for Incoming Caregiver
                    </label>
                    <textarea id="shift_handover_notes" class="form-control" rows="4" style="font-size: 12.5px; resize: vertical;" placeholder="Add remarks for incoming shift staff...">{{ $profile['shift_note'] }}</textarea>
                    <div style="display: flex; justify-content: flex-end; margin-top: 12px;">
                        <button type="button" class="btn-primary" id="btn_save_shift_note" style="background: #059669; border-color: #047857;" onclick="saveShiftNote()">
                            <i class="fas fa-check"></i> Save Shift Handover Note
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 3: ACCREDITATIONS & RECENT ACTIVITY LOGS -->
    <!-- ========================================================================= -->
    <div class="staff-tab-pane" id="tab_clearance">
        <div class="tab-two-column-grid">
            <!-- Card 5: Recorded Qualifications -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-certificate" style="color: #059669;"></i> Qualifications &amp; Clearances
                    </div>
                    <span class="tag-badge verified-badge">
                        <i class="fas fa-check"></i> {{ count($profile['qualifications']) }} Recorded
                    </span>
                </div>

                <div class="profile-card-body">
                    <div id="tab_resume_card" class="cert-card-item" style="{{ ! empty($profile['resume']) ? '' : 'display: none;' }}">
                        <div class="cert-icon-wrap" style="background: rgba(16, 185, 129, 0.12); color: #059669;">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <div style="flex: 1;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                                <div style="font-size: 13px; font-weight: 700; color: var(--dark);" id="tab_resume_name">{{ $profile['resume']['name'] ?? 'CV / Resume' }}</div>
                                <a id="tab_resume_view_link" href="{{ $profile['resume']['view_url'] ?? '#' }}" target="_blank" rel="noopener" class="tag-badge verified-badge" style="font-size: 10px; padding: 3px 8px; text-decoration: none;">
                                    <i class="fas fa-eye"></i> View CV / Resume
                                </a>
                            </div>
                            <div style="font-size: 11px; color: #64748b; margin-top: 2px;" id="tab_resume_meta">
                                {{ ! empty($profile['resume']['uploaded_at']) ? 'Uploaded: '.$profile['resume']['uploaded_at'] : 'Uploaded in My Profile' }}
                            </div>
                        </div>
                    </div>

                    @forelse ($profile['qualifications'] as $qual)
                        <div class="cert-card-item">
                            <div class="cert-icon-wrap" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                                <i class="fas fa-award"></i>
                            </div>
                            <div style="flex: 1;">
                                <div style="display: flex; align-items: center; justify-content: space-between;">
                                    <div style="font-size: 13px; font-weight: 700; color: var(--dark);">{{ $qual['name'] }}</div>
                                    <span class="tag-badge verified-badge" style="font-size: 9.5px; padding: 2px 6px;">Verified</span>
                                </div>
                                <div style="font-size: 11px; color: #64748b; margin-top: 2px;">
                                    {{ $qual['year'] ? 'Year Obtained: '.$qual['year'] : 'Recorded on staff registry' }}
                                </div>
                            </div>
                        </div>
                    @empty
                        @if (empty($profile['resume']))
                            <div style="padding: 18px; background: #f8fafc; border: 1px dashed var(--border-color); border-radius: var(--radius-sm); color: #64748b; font-size: 13px;">
                                No CV / Resume or qualifications recorded for this account yet. Upload your CV / Resume in Account &amp; Contact Details.
                            </div>
                        @endif
                    @endforelse
                </div>
            </div>

            <!-- Card 6: Recent Account Activity -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-history" style="color: #059669;"></i> Recent Account Activity
                    </div>
                    <button type="button" class="btn-pill-small" onclick="window.location.reload()">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </button>
                </div>

                <div class="profile-card-body">
                    <div class="activity-timeline">
                        @foreach ($profile['recent_activity'] as $item)
                            <div class="timeline-item">
                                <div class="timeline-dot" style="border-color: {{ $item['color'] ?? '#10b981' }};"></div>
                                <div class="timeline-title">{{ $item['title'] }}</div>
                                <div class="timeline-time">{{ $item['meta'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 4: SECURITY & CREDENTIALS -->
    <!-- ========================================================================= -->
    <div class="staff-tab-pane" id="tab_security">
        <div class="tab-two-column-grid">
            <!-- Card 7: Password Management -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-lock" style="color: #059669;"></i> Authentication &amp; Password Credentials
                    </div>
                    <span class="tag-badge" style="background: rgba(16, 185, 129, 0.1); color: #10b981;">
                        <i class="fas fa-shield-alt"></i> Bcrypt Encrypted
                    </span>
                </div>

                <div class="profile-card-body">
                    <label class="field-label">
                        <i class="fas fa-key"></i> Current Account Password
                    </label>

                    <div class="password-display-wrapper">
                        <div class="password-row-main">
                            <div>
                                <span class="password-hidden-dots" id="password_display_text">••••••••••••••••</span>
                                <span style="font-size: 12px; color: #64748b; margin-left: 8px;">Protected (Bcrypt Encrypted)</span>
                            </div>

                            <div class="password-actions-group">
                                <button type="button" class="btn-pill-small btn-primary-pill" style="background: #059669;" onclick="openModal('modal_change_password')">
                                    <i class="fas fa-edit"></i> Change Password
                                </button>
                            </div>
                        </div>

                        <div class="password-meta-info">
                            <div class="strength-indicator">
                                <i class="fas fa-shield-virus" style="color: #10b981;"></i> Bcrypt Hash Protection
                                <div class="strength-dots-bar">
                                    <div class="strength-dot" style="background: #10b981;"></div>
                                    <div class="strength-dot" style="background: #10b981;"></div>
                                    <div class="strength-dot" style="background: #10b981;"></div>
                                    <div class="strength-dot" style="background: #10b981;"></div>
                                </div>
                            </div>
                            <div style="font-size: 11.5px; color: #94a3b8;">
                                <i class="fas fa-database"></i> Account ID #{{ $profile['user_id'] ?? '—' }} in SQL Server
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 8: Account Access Summary -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-user-shield" style="color: #059669;"></i> Account Access Summary
                    </div>
                </div>

                <div class="profile-card-body">
                    <div style="display: flex; flex-direction: column; gap: 14px;">
                        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between;">
                                <div>
                                    <div style="font-size: 13px; font-weight: 700; color: var(--dark);">Login Email</div>
                                    <div style="font-size: 11.5px; color: var(--dark-muted); margin-top: 2px;" id="security_login_email">{{ $profile['email'] }}</div>
                                </div>
                                <span class="tag-badge verified-badge" style="font-size: 10px;">Active</span>
                            </div>
                        </div>

                        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between;">
                                <div>
                                    <div style="font-size: 13px; font-weight: 700; color: var(--dark);">Assigned Role &amp; Access Level</div>
                                    <div style="font-size: 11.5px; color: var(--dark-muted); margin-top: 2px;">{{ $profile['role_raw'] }} · {{ $profile['access_level'] }}</div>
                                </div>
                                <span class="tag-badge" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6; font-size: 10px;">Verified</span>
                            </div>
                        </div>

                        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between;">
                                <div>
                                    <div style="font-size: 13px; font-weight: 700; color: var(--dark);">Orphanage Digital Pass</div>
                                    <div style="font-size: 11.5px; color: var(--dark-muted); margin-top: 2px;">ID: {{ $profile['staff_code'] }}</div>
                                </div>
                                <button type="button" class="btn-pill-small" style="background: #059669; color: #ffffff;" onclick="openModal('modal_qr_id')">
                                    <i class="fas fa-qrcode"></i> View Pass
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Include Modals Partial -->
@include('portal.partials.staff-profile-modals', ['profile' => $profile])

@endsection

@push('scripts')
    <script>
        window.__STAFF_PROFILE__ = {!! json_encode([
            'profile' => $profile,
            'updateUrl' => route('portal.profile.update'),
            'passwordUrl' => route('portal.profile.password'),
            'shiftUrl' => route('portal.profile.shift'),
            'resumeUploadUrl' => route('portal.profile.resume.upload'),
            'resumeDeleteUrl' => route('portal.profile.resume.delete'),
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};
    </script>
    <script src="{{ asset('js/portal/staff-profile.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/staff-profile.js')), 0, 12) }}"></script>
@endpush
