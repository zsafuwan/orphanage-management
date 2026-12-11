@extends('layouts.portal')

@section('title', 'Director Profile & Account Details')
@section('breadcrumb', 'Director Profile')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/profile.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/profile.css')), 0, 12) }}">
@endpush

@php
    $profile = $profile ?? app(\App\Services\PortalProfileService::class)->buildFull(auth()->user(), 'director');
    $inputEmail = in_array($profile['email'], ['Not set', 'Not signed in'], true) ? '' : $profile['email'];
    $inputPhone = $profile['phone'] === 'Not set' ? '' : $profile['phone'];
    $inputAddress = $profile['address'] === 'Not set' ? '' : $profile['address'];
@endphp

@section('content')
<!-- Profile Hero Identity Card -->
<div class="profile-hero-card">
    <div class="profile-hero-content">
        <div class="profile-hero-left">
            <div class="profile-avatar-wrapper">
                <div class="profile-avatar-circle" id="hero_avatar_display">
                    {{ $profile['initials'] }}
                </div>
                <div class="avatar-status-dot" title="{{ $profile['is_authenticated'] ? 'Signed-in account' : 'Guest session' }}"></div>
            </div>

            <div class="profile-hero-details">
                <h1 id="hero_fullname_display">
                    {{ $profile['full_name'] }}
                    <span class="tag-badge verified-badge" title="Account Verification Status">
                        <i class="fas fa-check-circle"></i> {{ $profile['is_authenticated'] ? 'Verified' : 'Guest' }}
                    </span>
                </h1>

                <div class="profile-tag-group">
                    <span class="tag-badge role-badge" id="hero_role_badge">
                        <i class="fas fa-crown"></i> {{ $profile['role_label'] }}
                    </span>
                    <span class="tag-badge username-badge" id="hero_username_badge" onclick="copyText($('#display_username').text(), 'Username copied to clipboard!')" style="cursor: pointer;" title="Click to copy username">
                        <i class="fas fa-at"></i> <span id="hero_username_text">{{ $profile['username'] }}</span> <i class="fas fa-copy" style="font-size: 10px; margin-left: 2px;"></i>
                    </span>
                </div>

                <div class="profile-affiliation-sub" id="hero_affiliation_display">
                    <i class="fas fa-building" style="color: var(--primary);"></i>
                    <span id="hero_affiliation_text">{{ $profile['affiliation'] }}</span>
                </div>
            </div>
        </div>

        <div class="profile-hero-right">
            <button type="button" class="btn-outline" onclick="openEditProfileModal('fullname')">
                <i class="fas fa-pen"></i> Edit Profile
            </button>
            <button type="button" class="btn-outline" onclick="copyText($('#display_email').text(), 'Official Email copied!')">
                <i class="fas fa-envelope"></i> Copy Email
            </button>
            <button type="button" class="btn-outline" onclick="openModal('modal_qr_id')">
                <i class="fas fa-qrcode"></i> Digital ID Pass
            </button>
        </div>
    </div>

    <!-- Quick Personnel KPIs -->
    <div class="hero-stats-row">
        <div class="hero-stat-item">
            <span class="hero-stat-label">System Role</span>
            <span class="hero-stat-val" id="kpi_role">
                <i class="fas fa-crown" style="color: #8b5cf6;"></i> {{ $profile['role_label'] }}
            </span>
        </div>
        <div class="hero-stat-item">
            <span class="hero-stat-label">Access Level</span>
            <span class="hero-stat-val" style="color: #10b981;">
                <i class="fas fa-certificate"></i> {{ $profile['access_level'] }}
            </span>
        </div>
        <div class="hero-stat-item">
            <span class="hero-stat-label">Account ID</span>
            <span class="hero-stat-val" style="color: var(--teal);">
                <i class="fas fa-id-badge"></i> {{ $profile['staff_code'] }}
            </span>
        </div>
    </div>
</div>

<!-- Unified Inline Edit Form Wrapper -->
<form id="profile_inline_form" onsubmit="handleSaveInlineProfile(event)">
    <!-- Main Profile Layout Grid -->
    <div class="profile-grid-layout">
        <!-- Left Column: Detailed Identity, Contact & Password Information -->
        <div>
            <!-- Card 1: Core Personal & Organizational Identity -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-user-circle"></i> Core Identity &amp; Organizational Affiliation
                    </div>
                </div>

                <div class="profile-card-body">
                    <div class="detail-fields-grid">
                        <!-- 1. FULL NAME (Editable) -->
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

                        <!-- 2. USERNAME (Editable) -->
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

                        <!-- 3. ROLE (Appointed / Non-editable here) -->
                        <div class="detail-field-item">
                            <label class="field-label">
                                <i class="fas fa-user-tag"></i> Role
                            </label>
                            <div class="field-value-box">
                                <span class="field-value-text" id="display_role">{{ $profile['role_label'] }}</span>
                                <span class="tag-badge role-badge" style="font-size: 10px; padding: 2px 7px;">{{ $profile['rbac_tier'] }}</span>
                            </div>
                        </div>

                        <!-- 4. PERSONNEL CODE (Director ID) -->
                        <div class="detail-field-item">
                            <label class="field-label">
                                <i class="fas fa-barcode"></i> Account / Director ID
                            </label>
                            <div class="field-value-box mono">
                                <span class="field-value-text" id="display_staff_code">{{ $profile['staff_code'] }}</span>
                                <span class="tag-badge" style="background: rgba(16, 185, 129, 0.1); color: #10b981; font-size: 10px;">Active</span>
                            </div>
                        </div>

                        <!-- 5. AFFILIATION (Editable) -->
                        <div class="detail-field-item full-width">
                            <label class="field-label" for="inline_input_affiliation">
                                <i class="fas fa-hospital-alt"></i> Organization
                            </label>
                            <div class="view-mode-item field-value-box">
                                <span class="field-value-text" id="display_affiliation">{{ $profile['affiliation'] }}</span>
                                <div class="field-actions-cluster">
                                    <button type="button" class="field-action-btn edit-btn" onclick="openEditProfileModal('affiliation')" title="Edit Affiliation">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button type="button" class="field-action-btn" onclick="copyText($('#display_affiliation').text(), 'Affiliation copied!')" title="Copy Affiliation">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            <input type="text" id="inline_input_affiliation" class="edit-mode-item editable-input" style="display: none;" value="{{ $profile['affiliation'] }}">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Contact Information & Residential Address -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-map-marker-alt"></i> Contact Communications &amp; Physical Address
                    </div>
                </div>

                <div class="profile-card-body">
                    <div class="detail-fields-grid">
                        <!-- 6. EMAIL ADDRESS (Editable) -->
                        <div class="detail-field-item">
                            <label class="field-label" for="inline_input_email">
                                <i class="fas fa-envelope"></i> Email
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

                        <!-- 7. NO. PHONE (Editable) -->
                        <div class="detail-field-item">
                            <label class="field-label" for="inline_input_phone">
                                <i class="fas fa-phone"></i> No. Phone (Telephone)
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

                        <!-- 8. PHYSICAL ADDRESS (Editable) -->
                        <div class="detail-field-item full-width">
                            <label class="field-label" for="inline_input_address">
                                <i class="fas fa-home"></i> Physical Address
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
                            <textarea id="inline_input_address" class="edit-mode-item editable-input" rows="2" style="display: none;" placeholder="Enter physical address">{{ $inputAddress }}</textarea>
                        </div>
                    </div>

                    <!-- Inline Actions Bar (Save / Cancel) -->
                    <div class="edit-actions-panel" id="inline_actions_panel">
                        <button type="button" class="btn-outline" onclick="toggleInlineEdit(false)">
                            Cancel
                        </button>
                        <button type="submit" class="btn-primary" id="btn_inline_save_profile">
                            <i class="fas fa-save"></i> Save All Changes
                        </button>
                    </div>

                    <!-- Affiliation / Location Preview -->
                    <div class="address-map-card">
                        <div class="address-map-icon">
                            <i class="fas fa-compass"></i>
                        </div>
                        <div class="address-map-text">
                            <h4 id="display_affiliation_map">{{ $profile['affiliation'] }}</h4>
                            <p id="display_address_map">{{ $profile['address'] !== 'Not set' ? $profile['address'] : 'Add your organization address above to keep contact records up to date.' }}</p>
                        </div>
                        <button type="button" class="btn-pill-small" onclick="copyText($('#display_address').text(), 'Organization address copied to clipboard!')">
                            <i class="fas fa-copy"></i> Copy Address
                        </button>
                    </div>
                </div>
            </div>

            <!-- Card 3: Security & Password Management -->
            <div class="profile-card">
                <div class="profile-card-header">
                    <div class="profile-card-title">
                        <i class="fas fa-lock"></i> Authentication &amp; Password Credentials
                    </div>
                    <span class="tag-badge" style="background: rgba(16, 185, 129, 0.1); color: #10b981;">
                        <i class="fas fa-shield-alt"></i> Bcrypt Secured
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
                                <button type="button" class="btn-pill-small btn-primary-pill" onclick="openModal('modal_change_password')">
                                    <i class="fas fa-edit"></i> Change Password
                                </button>
                            </div>
                        </div>

                        <div class="password-meta-info">
                            <div class="strength-indicator">
                                <i class="fas fa-shield-virus"></i> Account Security: Bcrypt Hash
                                <div class="strength-dots-bar">
                                    <div class="strength-dot"></div>
                                    <div class="strength-dot"></div>
                                    <div class="strength-dot"></div>
                                    <div class="strength-dot"></div>
                                </div>
                            </div>
                            <div style="font-size: 11.5px; color: #94a3b8;">
                                <i class="fas fa-database"></i> Stored in SQL Server <code style="font-size: 11px;">dbo.[User]</code> (#{{ $profile['user_id'] ?? '—' }})
                            </div>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 14px;">
                        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between;">
                                <div>
                                    <div style="font-size: 12.5px; font-weight: 700; color: var(--dark);">Login Email</div>
                                    <div style="font-size: 11px; color: var(--dark-muted);" id="security_login_email">{{ $profile['email'] }}</div>
                                </div>
                                <span class="tag-badge verified-badge" style="font-size: 10px;">Active</span>
                            </div>
                        </div>

                        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between;">
                                <div>
                                    <div style="font-size: 12.5px; font-weight: 700; color: var(--dark);">Assigned Role</div>
                                    <div style="font-size: 11px; color: var(--dark-muted);">{{ $profile['role_raw'] }} · {{ $profile['access_level'] }}</div>
                                </div>
                                <span class="tag-badge" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6; font-size: 10px;">Verified</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Recent Activity Timeline -->
        <div class="profile-card">
            <div class="profile-card-header">
                <div class="profile-card-title">
                    <i class="fas fa-history"></i> Recent Security &amp; Account Audits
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
</form>

<!-- ========================================================================= -->
<!-- MODAL 1: EDIT PROFILE DETAILS (Dedicated Edit Modal) -->
<!-- ========================================================================= -->
<div id="modal_edit_profile" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 580px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Edit Profile Information</h3>
                <p class="modal-sub">Update your account identity, affiliation, and contact details.</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal_edit_profile')">&times;</button>
        </div>

        <form id="modal_edit_profile_form" onsubmit="handleSaveModalProfile(event)">
            <div class="form-row">
                <!-- Full Name -->
                <div class="form-group">
                    <label class="form-label" for="modal_input_fullname">
                        <i class="fas fa-signature"></i> Full Name *
                    </label>
                    <input type="text" id="modal_input_fullname" class="form-control" placeholder="Enter your full name" required>
                </div>

                <!-- Username -->
                <div class="form-group">
                    <label class="form-label" for="modal_input_username">
                        <i class="fas fa-at"></i> Username
                    </label>
                    <div class="input-prefix-group">
                        <span class="input-prefix-addon">@</span>
                        <input type="text" id="modal_input_username" class="form-control" placeholder="username.handle">
                    </div>
                </div>
            </div>

            <!-- Affiliation -->
            <div class="form-group">
                <label class="form-label" for="modal_input_affiliation">
                    <i class="fas fa-hospital-alt"></i> Organizational Affiliation
                </label>
                <input type="text" id="modal_input_affiliation" class="form-control" placeholder="HopeHaven Orphanage">
            </div>

            <div class="form-row">
                <!-- Email -->
                <div class="form-group">
                    <label class="form-label" for="modal_input_email">
                        <i class="fas fa-envelope"></i> Account Email *
                    </label>
                    <input type="email" id="modal_input_email" class="form-control" placeholder="name@example.com" required>
                </div>

                <!-- No. Phone -->
                <div class="form-group">
                    <label class="form-label" for="modal_input_phone">
                        <i class="fas fa-phone"></i> No. Phone (Telephone)
                    </label>
                    <input type="tel" id="modal_input_phone" class="form-control" placeholder="+60 ...">
                </div>
            </div>

            <!-- Address -->
            <div class="form-group">
                <label class="form-label" for="modal_input_address">
                    <i class="fas fa-home"></i> Physical Address
                </label>
                <textarea id="modal_input_address" class="form-control" rows="3" placeholder="Enter physical address"></textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_edit_profile')">Cancel</button>
                <button type="submit" class="btn-primary" id="btn_modal_save_profile">
                    <i class="fas fa-check-circle"></i> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 2: CHANGE PASSWORD -->
<!-- ========================================================================= -->
<div id="modal_change_password" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Update Security Password</h3>
                <p class="modal-sub">Update the login password for {{ $profile['email'] }}.</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal_change_password')">&times;</button>
        </div>

        <form id="change_password_form" onsubmit="handleChangePassword(event)">
            <div class="form-group">
                <label class="form-label" for="current_password">Current Password *</label>
                <div style="position: relative;">
                    <input type="password" id="current_password" class="form-control" placeholder="Enter existing password" required>
                    <button type="button" class="field-action-btn" onclick="toggleInputType('current_password', this)" style="position: absolute; right: 12px; top: 10px;">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="new_password">New Password *</label>
                <div style="position: relative;">
                    <input type="password" id="new_password" class="form-control" placeholder="Minimum 8 characters" minlength="8" required onkeyup="evaluateNewPasswordStrength(this.value)">
                    <button type="button" class="field-action-btn" onclick="toggleInputType('new_password', this)" style="position: absolute; right: 12px; top: 10px;">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
                <!-- Dynamic Strength Meter -->
                <div style="margin-top: 8px;">
                    <div style="display: flex; justify-content: space-between; font-size: 11px; margin-bottom: 4px; color: var(--dark-muted);">
                        <span>Password Strength:</span>
                        <strong id="strength_text" style="color: #ef4444;">Weak</strong>
                    </div>
                    <div style="height: 4px; background: #e2e8f0; border-radius: 2px; overflow: hidden;">
                        <div id="strength_bar" style="height: 100%; width: 20%; background: #ef4444; transition: all 0.3s ease;"></div>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="confirm_new_password">Confirm New Password *</label>
                <div style="position: relative;">
                    <input type="password" id="confirm_new_password" class="form-control" placeholder="Re-type new password" minlength="8" required>
                    <button type="button" class="field-action-btn" onclick="toggleInputType('confirm_new_password', this)" style="position: absolute; right: 12px; top: 10px;">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px; margin-bottom: 20px;">
                <div style="font-size: 11.5px; font-weight: 700; color: var(--dark); margin-bottom: 4px;">Security Policy Requirements:</div>
                <ul style="font-size: 11px; color: var(--dark-muted); padding-left: 18px; margin: 0; line-height: 1.6;">
                    <li>Minimum 8 characters</li>
                    <li>Password is hashed with Bcrypt before saving to SQL Server</li>
                </ul>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_change_password')">Cancel</button>
                <button type="submit" class="btn-primary" id="btn_save_password">
                    <i class="fas fa-check-circle"></i> Save New Password
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 3: DIGITAL ID PASS -->
<!-- ========================================================================= -->
<div id="modal_qr_id" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 400px; text-align: center;">
        <div class="modal-header" style="justify-content: center; position: relative;">
            <h3 class="modal-title">Official Orphanage Digital Pass</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal_qr_id')" style="position: absolute; right: 0; top: 0;">&times;</button>
        </div>

        <div style="padding: 20px 0;">
            <div style="width: 140px; height: 140px; margin: 0 auto 16px auto; background: #ffffff; border: 2px solid var(--border-color); border-radius: 12px; padding: 10px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(0,0,0,0.06);">
                <i class="fas fa-qrcode" style="font-size: 110px; color: var(--dark);"></i>
            </div>
            <h4 style="font-size: 16px; font-weight: 800; color: var(--dark); margin-bottom: 4px;" id="modal_pass_name">{{ $profile['full_name'] }}</h4>
            <div style="font-size: 12px; font-weight: 700; color: #8b5cf6; margin-bottom: 8px;" id="modal_pass_role">{{ $profile['role_label'] }}</div>
            <div style="font-size: 11.5px; font-family: 'JetBrains Mono', monospace; color: var(--dark-muted);" id="modal_pass_code">ID: {{ $profile['staff_code'] }} • {{ $profile['access_level'] }}</div>
        </div>

        <div class="modal-footer" style="justify-content: center;">
            <button type="button" class="btn-primary" onclick="closeModal('modal_qr_id'); showPortalToast('Digital Pass ready.', true);">
                <i class="fas fa-check"></i> Done
            </button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    var profileConfig = {!! json_encode([
        'isAuthenticated' => $profile['is_authenticated'],
        'updateUrl' => route('portal.profile.update'),
        'passwordUrl' => route('portal.profile.password'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};

    var profileData = {!! json_encode([
        'fullname' => $profile['full_name'],
        'username' => $profile['username'],
        'affiliation' => $profile['affiliation'],
        'email' => $profile['email'],
        'phone' => $profile['phone'],
        'address' => $profile['address'],
        'roleLabel' => $profile['role_label'],
        'staffCode' => $profile['staff_code'],
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};

    function extractProfileError(data, fallback) {
        if (data && data.errors) {
            var firstKey = Object.keys(data.errors)[0];
            if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey][0]) {
                return data.errors[firstKey][0];
            }
        }
        return (data && data.message) ? data.message : fallback;
    }

    function openEditProfileModal(focusField) {
        if (!profileConfig.isAuthenticated) {
            showPortalToast('Please sign in first to edit your profile.', false);
            return;
        }

        $('#modal_input_fullname').val(profileData.fullname || '');
        $('#modal_input_username').val(profileData.username || '');
        $('#modal_input_affiliation').val(profileData.affiliation || '');
        $('#modal_input_email').val(profileData.email && profileData.email !== 'Not set' && profileData.email !== 'Not signed in' ? profileData.email : '');
        $('#modal_input_phone').val(profileData.phone && profileData.phone !== 'Not set' ? profileData.phone : '');
        $('#modal_input_address').val(profileData.address && profileData.address !== 'Not set' ? profileData.address : '');

        openModal('modal_edit_profile');

        setTimeout(function() {
            if (focusField === 'username') $('#modal_input_username').focus();
            else if (focusField === 'affiliation') $('#modal_input_affiliation').focus();
            else if (focusField === 'email') $('#modal_input_email').focus();
            else if (focusField === 'phone') $('#modal_input_phone').focus();
            else if (focusField === 'address') $('#modal_input_address').focus();
            else $('#modal_input_fullname').focus();
        }, 250);
    }

    async function persistProfileChanges(payload, triggerBtn, onSuccess) {
        if (!profileConfig.isAuthenticated) {
            showPortalToast('Please sign in first to edit your profile.', false);
            return;
        }

        var btn = $(triggerBtn);
        var origHtml = btn.html();
        var csrf = $('meta[name="csrf-token"]').attr('content') || '';
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');

        try {
            var res = await fetch(profileConfig.updateUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify(payload),
            });
            var data = await res.json().catch(function() { return {}; });
            if (!res.ok || !data.saved) {
                showPortalToast(extractProfileError(data, 'Could not update profile details.'), false);
                return;
            }

            var updated = data.profile || {};
            updateProfileDOM(
                updated.full_name || payload.fullname,
                updated.username || payload.username,
                updated.affiliation || payload.affiliation || 'HopeHaven Orphanage',
                updated.email || payload.email,
                updated.phone || payload.phone || 'Not set',
                updated.address || payload.address || 'Not set'
            );

            if (typeof onSuccess === 'function') {
                onSuccess();
            }
            showPortalToast('Profile details updated and saved.', true);
        } catch (err) {
            showPortalToast('Network error while saving profile.', false);
        } finally {
            btn.prop('disabled', false).html(origHtml);
        }
    }

    function handleSaveModalProfile(e) {
        e.preventDefault();

        var newFullname = $('#modal_input_fullname').val().trim();
        var newUsername = $('#modal_input_username').val().trim().replace(/^@/, '');
        var newAffiliation = $('#modal_input_affiliation').val().trim();
        var newEmail = $('#modal_input_email').val().trim();
        var newPhone = $('#modal_input_phone').val().trim();
        var newAddress = $('#modal_input_address').val().trim();

        if (!newFullname || !newEmail) {
            showPortalToast('Full Name and Account Email are required.', false);
            return;
        }

        persistProfileChanges({
            fullname: newFullname,
            username: newUsername,
            affiliation: newAffiliation,
            email: newEmail,
            phone: newPhone,
            address: newAddress,
        }, '#btn_modal_save_profile', function() {
            closeModal('modal_edit_profile');
        });
    }

    var isInlineEditActive = false;

    function toggleInlineEdit(forceState) {
        if (typeof forceState !== 'undefined') {
            isInlineEditActive = forceState;
        } else {
            isInlineEditActive = !isInlineEditActive;
        }

        if (isInlineEditActive) {
            if (!profileConfig.isAuthenticated) {
                isInlineEditActive = false;
                showPortalToast('Please sign in first to edit your profile.', false);
                return;
            }

            $('#inline_input_fullname').val(profileData.fullname || '');
            $('#inline_input_username').val(profileData.username || '');
            $('#inline_input_affiliation').val(profileData.affiliation || '');
            $('#inline_input_email').val(profileData.email && profileData.email !== 'Not set' && profileData.email !== 'Not signed in' ? profileData.email : '');
            $('#inline_input_phone').val(profileData.phone && profileData.phone !== 'Not set' ? profileData.phone : '');
            $('#inline_input_address').val(profileData.address && profileData.address !== 'Not set' ? profileData.address : '');

            $('.view-mode-item').hide();
            $('.edit-mode-item').fadeIn(150);
            $('#inline_actions_panel').css('display', 'flex');
            $('#inline_edit_btn_text').text('Exit Inline Edit');
            $('#btn_toggle_inline_edit').addClass('active').css('background', 'var(--primary-light)').css('color', 'var(--primary)');
            $('#inline_input_fullname').focus();
        } else {
            $('.edit-mode-item').hide();
            $('.view-mode-item').fadeIn(150);
            $('#inline_actions_panel').hide();
            $('#inline_edit_btn_text').text('Inline Edit Mode');
            $('#btn_toggle_inline_edit').removeClass('active').css('background', '').css('color', '');
        }
    }

    function handleSaveInlineProfile(e) {
        e.preventDefault();

        var newFullname = $('#inline_input_fullname').val().trim();
        var newUsername = $('#inline_input_username').val().trim().replace(/^@/, '');
        var newAffiliation = $('#inline_input_affiliation').val().trim();
        var newEmail = $('#inline_input_email').val().trim();
        var newPhone = $('#inline_input_phone').val().trim();
        var newAddress = $('#inline_input_address').val().trim();

        if (!newFullname || !newEmail) {
            showPortalToast('Full Name and Account Email are required.', false);
            return;
        }

        persistProfileChanges({
            fullname: newFullname,
            username: newUsername,
            affiliation: newAffiliation,
            email: newEmail,
            phone: newPhone,
            address: newAddress,
        }, '#btn_inline_save_profile', function() {
            toggleInlineEdit(false);
        });
    }

    function updateProfileDOM(fullname, username, affiliation, email, phone, address) {
        profileData.fullname = fullname;
        profileData.username = username;
        profileData.affiliation = affiliation;
        profileData.email = email;
        profileData.phone = phone;
        profileData.address = address;

        var initials = fullname.split(' ').filter(Boolean).map(function(w) { return w[0]; }).join('').substring(0, 2).toUpperCase() || 'U';
        var badgeLabel = profileConfig.isAuthenticated ? 'Verified' : 'Guest';

        $('#display_fullname').text(fullname);
        $('#hero_fullname_display').html(fullname + ' <span class="tag-badge verified-badge" title="Account Verification Status"><i class="fas fa-check-circle"></i> ' + badgeLabel + '</span>');
        $('#modal_pass_name').text(fullname);
        $('#hero_avatar_display').text(initials);
        $('.user-avatar, .topbar-avatar').text(initials);
        $('.user-meta-name').text(fullname);
        $('.topbar-username').text(username);

        $('#display_username').text(username);
        $('#hero_username_text').text(username);

        $('#display_affiliation').text(affiliation);
        $('#hero_affiliation_text').text(affiliation);
        $('#display_affiliation_map').text(affiliation);

        $('#display_email').text(email);
        $('#security_login_email').text(email);

        $('#display_phone').text(phone);

        $('#display_address').text(address);
        $('#display_address_map').text(address !== 'Not set' ? address : 'Add your organization address above to keep contact records up to date.');
    }

    function toggleInputType(inputId, btn) {
        var input = $('#' + inputId);
        var icon = $(btn).find('i');
        if (input.attr('type') === 'password') {
            input.attr('type', 'text');
            icon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            input.attr('type', 'password');
            icon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    }

    function evaluateNewPasswordStrength(pwd) {
        var strength = 0;
        if (pwd.length >= 8) strength += 25;
        if (pwd.match(/[A-Z]/)) strength += 25;
        if (pwd.match(/[0-9]/)) strength += 25;
        if (pwd.match(/[^A-Za-z0-9]/)) strength += 25;

        var bar = $('#strength_bar');
        var text = $('#strength_text');

        bar.css('width', Math.max(strength, 15) + '%');

        if (strength <= 25) {
            bar.css('background', '#ef4444');
            text.css('color', '#ef4444').text('Weak');
        } else if (strength <= 75) {
            bar.css('background', '#f59e0b');
            text.css('color', '#f59e0b').text('Moderate');
        } else {
            bar.css('background', '#10b981');
            text.css('color', '#10b981').text('Strong (Secure)');
        }
    }

    async function handleChangePassword(e) {
        e.preventDefault();
        if (!profileConfig.isAuthenticated) {
            showPortalToast('Please sign in first to change your password.', false);
            return;
        }

        var current = $('#current_password').val();
        var newPass = $('#new_password').val();
        var confirmPass = $('#confirm_new_password').val();

        if (newPass !== confirmPass) {
            showPortalToast('New passwords do not match. Please re-enter.', false);
            $('#confirm_new_password').focus();
            return;
        }

        if (newPass.length < 8) {
            showPortalToast('Password must contain at least 8 characters.', false);
            return;
        }

        var btn = $('#btn_save_password');
        var origHtml = btn.html();
        var csrf = $('meta[name="csrf-token"]').attr('content') || '';
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Updating...');

        try {
            var res = await fetch(profileConfig.passwordUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    current_password: current,
                    new_password: newPass,
                    new_password_confirmation: confirmPass,
                }),
            });

            var data = await res.json().catch(function() { return {}; });
            if (!res.ok || !data.saved) {
                showPortalToast(extractProfileError(data, 'Could not update password.'), false);
                return;
            }

            closeModal('modal_change_password');
            $('#change_password_form')[0].reset();
            evaluateNewPasswordStrength('');
            showPortalToast('Security password updated in SQL Server.', true);
        } catch (err) {
            showPortalToast('Network error while updating password.', false);
        } finally {
            btn.prop('disabled', false).html(origHtml);
        }
    }

    function copyText(text, successMsg) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(function() {
                showPortalToast(successMsg, true);
            });
        } else {
            var temp = $('<input>');
            $('body').append(temp);
            temp.val(text).select();
            document.execCommand('copy');
            temp.remove();
            showPortalToast(successMsg, true);
        }
    }
</script>
@endpush
