@extends('layouts.portal')

@section('title', 'Orphanage Director Accounts')
@section('breadcrumb', 'Access & Security / Register Director')

@push('styles')
    <!-- Registration / Provisioning CSS -->
    <link rel="stylesheet" href="{{ asset('css/portal/auth.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/auth.css')), 0, 12) }}">
@endpush

@section('content')

<!-- Restricted Administrative Context Hero -->
<section class="admin-provision-hero">
    <div>
        <div class="hero-main-title">
            <i class="fas fa-crown"></i>
            <span>Orphanage Director Accounts</span>
        </div>
        <p class="hero-desc">
            <strong>Director Assignment Rules:</strong> Admins register Orphanage Directors and assign each Director to a specific orphanage. Each Director manages and registers staff only for their assigned home.
        </p>
    </div>
    <div class="hero-auth-badge">
        <div class="hero-auth-avatar">SG</div>
        <div class="hero-auth-meta">
            <div class="meta-label">
                <i class="fas fa-lock"></i> Approving Admin
            </div>
            <div class="meta-name">Sister Grace</div>
            <div class="meta-id">ID: ADM-2026-001 · Super Admin</div>
        </div>
    </div>
</section>

<!-- Quick Director Metrics -->
<div class="provision-metrics-row">
    <div class="prov-metric-card">
        <div class="prov-metric-icon coral">
            <i class="fas fa-crown"></i>
        </div>
        <div class="prov-metric-info">
            <div class="m-label">Registered Directors</div>
            <div class="m-val" id="stat_total_directors">2 Directors</div>
        </div>
    </div>
    <div class="prov-metric-card">
        <div class="prov-metric-icon blue">
            <i class="fas fa-fingerprint"></i>
        </div>
        <div class="prov-metric-info">
            <div class="m-label">Next Director ID</div>
            <div class="m-val" style="font-family: 'JetBrains Mono', monospace; font-size: 17px;" id="stat_next_director_id">DIR-2026-003</div>
        </div>
    </div>
    <div class="prov-metric-card">
        <div class="prov-metric-icon green">
            <i class="fas fa-home"></i>
        </div>
        <div class="prov-metric-info">
            <div class="m-label">Assigned Orphanages</div>
            <div class="m-val" id="stat_covered_orphanages">2 Homes</div>
        </div>
    </div>
    <div class="prov-metric-card">
        <div class="prov-metric-icon purple">
            <i class="fas fa-building-user"></i>
        </div>
        <div class="prov-metric-info">
            <div class="m-label">Portal Access</div>
            <div class="m-val">Director Portal</div>
        </div>
    </div>
</div>

<!-- Main 2-Column Provisioning Workspace -->
<div class="provision-layout-grid">
    <!-- Left Column: Director Registration Form -->
    <div class="provision-card">
        <div class="provision-card-header">
            <div>
                <h2 class="provision-card-title">
                    <i class="fas fa-user-plus" style="color: var(--primary);"></i> Register New Orphanage Director
                </h2>
                <p class="provision-card-subtitle">
                    Select the orphanage this Director oversees, then enter full name, email, password, and Director ID.
                </p>
            </div>
            <span class="badge-role welfare" style="font-size: 11.5px;">
                <i class="fas fa-home"></i> Orphanage Scoped
            </span>
        </div>

        <div class="provision-card-body">
            <form id="director_provision_form" onsubmit="handleDirectorProvision(event)">
                @csrf

                <!-- Section: Orphanage Assignment & Credentials -->
                <div class="form-section-divider">
                    <i class="fas fa-home"></i> Orphanage Assignment &amp; Director Credentials
                </div>

                <!-- 1. Assigned Orphanage -->
                <div class="form-group">
                    <label class="form-label" for="director_orphanage_id">
                        Assigned Orphanage <span style="color: var(--primary);">*</span>
                    </label>
                    <div class="input-with-icon">
                        <i class="fas fa-house-chimney-user input-icon-left"></i>
                        <select id="director_orphanage_id" name="orphanage_id" class="form-control" required>
                            <option value="1">Rumah Anak Yatim Kasih (Melaka)</option>
                            <option value="2">Rumah Kebajikan Harapan (Kuala Lumpur)</option>
                        </select>
                    </div>
                    <div class="field-hint">This Director can register and manage staff working at the selected orphanage</div>
                </div>

                <div class="form-grid-2">
                    <!-- 2. Full Name -->
                    <div class="form-group">
                        <label class="form-label" for="director_full_name">
                            Full Name <span style="color: var(--primary);">*</span>
                        </label>
                        <div class="input-with-icon">
                            <i class="fas fa-user input-icon-left"></i>
                            <input
                                type="text"
                                id="director_full_name"
                                name="name"
                                class="form-control"
                                placeholder="e.g. Puan Aminah Binti Yusof"
                                required
                            >
                        </div>
                        <div class="field-hint">Official name of the appointed Orphanage Director</div>
                    </div>

                    <!-- 3. Director ID -->
                    <div class="form-group">
                        <label class="form-label" for="director_id">
                            Director ID <span style="color: var(--primary);">*</span>
                        </label>
                        <div class="input-group-action">
                            <div class="input-with-icon" style="flex: 1;">
                                <i class="fas fa-id-badge input-icon-left"></i>
                                <input
                                    type="text"
                                    id="director_id"
                                    name="director_id"
                                    class="form-control font-mono"
                                    value="DIR-2026-003"
                                    placeholder="DIR-YYYY-XXX"
                                    pattern="DIR-[0-9]{4}-[0-9]{3,4}"
                                    title="Format must be DIR-YYYY-XXX (e.g. DIR-2026-003)"
                                    required
                                >
                            </div>
                            <button
                                type="button"
                                class="btn-inline-action"
                                onclick="generateNextDirectorId()"
                                title="Auto-increment next sequential Director ID"
                            >
                                <i class="fas fa-sync-alt"></i> Auto ID
                            </button>
                        </div>
                        <div class="field-hint">
                            <span class="badge-admin-id" style="font-size: 10px; padding: 1px 6px;">DIR-YYYY-XXX</span>
                            Unique Director identifier
                        </div>
                    </div>
                </div>

                <!-- 4. Official Email -->
                <div class="form-group">
                    <label class="form-label" for="director_email">
                        Work Email <span style="color: var(--primary);">*</span>
                    </label>
                    <div class="input-with-icon">
                        <i class="fas fa-envelope input-icon-left"></i>
                        <input
                            type="email"
                            id="director_email"
                            name="email"
                            class="form-control"
                            placeholder="e.g. aminah.yusof@hopehaven.org"
                            required
                        >
                    </div>
                    <div class="field-hint">Official work email for Director Portal notifications and audit logs</div>
                </div>

                <!-- 5. Initial Password & Confirmation -->
                <div class="form-grid-2">
                    <div class="form-group">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <label class="form-label" for="director_password" style="margin-bottom: 0;">
                                Initial Temporary Password <span style="color: var(--primary);">*</span>
                            </label>
                            <button
                                type="button"
                                onclick="generateDirectorPassword()"
                                style="background: none; border: none; color: var(--primary); font-size: 11.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;"
                            >
                                <i class="fas fa-magic"></i> Auto-Generate
                            </button>
                        </div>
                        <div class="input-with-icon">
                            <i class="fas fa-lock input-icon-left"></i>
                            <input
                                type="password"
                                id="director_password"
                                name="password"
                                class="form-control"
                                placeholder="Min. 8 characters"
                                minlength="8"
                                oninput="checkDirectorPasswordStrength(this.value)"
                                required
                            >
                            <button type="button" class="btn-toggle-eye" onclick="toggleDirPasswordVisibility('director_password', this)">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="pw-strength-bar">
                            <div class="pw-strength-fill" id="dir_pw_strength_fill"></div>
                        </div>
                        <div class="field-hint" id="dir_pw_strength_text">Minimum 8 characters with letters &amp; numbers</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="director_password_confirmation">
                            Confirm Password <span style="color: var(--primary);">*</span>
                        </label>
                        <div class="input-with-icon">
                            <i class="fas fa-check-double input-icon-left"></i>
                            <input
                                type="password"
                                id="director_password_confirmation"
                                name="password_confirmation"
                                class="form-control"
                                placeholder="Re-enter password"
                                minlength="8"
                                required
                            >
                            <button type="button" class="btn-toggle-eye" onclick="toggleDirPasswordVisibility('director_password_confirmation', this)">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="field-hint">Must match password exactly</div>
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" id="btn_director_provision_submit" class="auth-submit-action">
                    <i class="fas fa-crown"></i> Create Director Account
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Director Governance Protocol & Verification Seal -->
    <div>
        <div class="protocol-card">
            <h3 class="protocol-title">
                <i class="fas fa-crown" style="color: var(--primary);"></i>
                Director Governance Protocol
            </h3>

            <div class="protocol-step-item">
                <div class="step-num">1</div>
                <div class="step-info">
                    <div class="step-heading">Orphanage-Based Assignment</div>
                    <div class="step-text">
                        Every Director account is bound to a single orphanage upon registration so responsibilities remain clear across homes.
                    </div>
                </div>
            </div>

            <div class="protocol-step-item">
                <div class="step-num">2</div>
                <div class="step-info">
                    <div class="step-heading">Staff Registration Authority</div>
                    <div class="step-text">
                        Assigned Directors can register caregivers and staff directly under their orphanage in the Director Portal.
                    </div>
                </div>
            </div>

            <div class="protocol-step-item">
                <div class="step-num">3</div>
                <div class="step-info">
                    <div class="step-heading">Safeguarding &amp; Rosters</div>
                    <div class="step-text">
                        Directors oversee all staff schedules, child welfare requests, and safeguarding compliance for their own orphanage.
                    </div>
                </div>
            </div>

            <div class="protocol-step-item">
                <div class="step-num">4</div>
                <div class="step-info">
                    <div class="step-heading">Admin Audit Visibility</div>
                    <div class="step-text">
                        System Administrators retain full oversight across every orphanage and can review all Director and Staff registrations.
                    </div>
                </div>
            </div>
        </div>

        <div class="seal-card">
            <div class="seal-icon">
                <i class="fas fa-certificate"></i>
            </div>
            <div class="seal-title">Verified Authorizer Clearance</div>
            <div class="seal-sub">
                Current Active Session: <strong>Sister Grace</strong><br>
                Clearance: Level 4 Super Administrator (Charter #HH-SANCT-01)
            </div>
            <div class="seal-timestamp">
                <i class="fas fa-clock"></i> Session Timestamp: {{ now()->format('Y-m-d H:i') }} UTC+8
            </div>
        </div>
    </div>
</div>

<!-- Section: Registered Orphanage Directors Directory -->
<div class="admin-directory-section">
    <div class="directory-toolbar">
        <div>
            <h3 class="directory-toolbar-title">
                <i class="fas fa-crown" style="color: var(--primary);"></i>
                Registered Orphanage Directors
                <span class="badge-count" id="director_count_badge">2 Registered</span>
            </h3>
            <p style="font-size: 12.5px; color: var(--dark-muted); margin-top: 3px;">
                Directory of appointed Directors and the orphanage each Director leads.
            </p>
        </div>

        <div class="directory-search-box">
            <div class="input-with-icon">
                <i class="fas fa-search input-icon-left"></i>
                <input
                    type="text"
                    id="search_directors_input"
                    class="directory-search-input"
                    placeholder="Search by Name, Orphanage, or Director ID..."
                    oninput="filterDirectors(this.value)"
                >
            </div>
        </div>
    </div>

    <div class="admin-table-container">
        <table class="admin-table" id="directors_table">
            <thead>
                <tr>
                    <th>Director ID</th>
                    <th>Director</th>
                    <th>Assigned Orphanage</th>
                    <th>Official Email</th>
                    <th>Authorizing Admin</th>
                    <th>Status</th>
                    <th class="action-column" style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody id="directors_tbody">
                <tr data-director-id="DIR-2026-001">
                    <td>
                        <span class="badge-admin-id">
                            <i class="fas fa-id-badge"></i> DIR-2026-001
                        </span>
                    </td>
                    <td>
                        <div class="admin-profile-cell">
                            <div class="admin-avatar" style="background: #3f4e63;">SS</div>
                            <div>
                                <div class="admin-cell-name">Sister Sarah</div>
                                <div class="admin-cell-email">Orphanage Director</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span style="display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;padding:3px 10px;border-radius:999px;background:#eef2e5;color:#2f6145;">
                            <i class="fas fa-home"></i> Rumah Anak Yatim Kasih (Melaka)
                        </span>
                    </td>
                    <td><code>sarah.director@hopehaven.org</code></td>
                    <td><span style="color: #334155; font-size: 12px; font-weight: 500;">Sister Grace (ADM-001)</span></td>
                    <td>
                        <span class="status-indicator active">
                            <span class="status-dot"></span> Active
                        </span>
                    </td>
                    <td style="text-align: right;">
                        <button class="table-action-btn" onclick="viewDirectorVoucherModal('DIR-2026-001', 'Sister Sarah', 'Rumah Anak Yatim Kasih (Melaka)', 'sarah.director@hopehaven.org', 'Sister Grace (ADM-001)')">
                            <i class="fas fa-file-invoice"></i> Voucher
                        </button>
                    </td>
                </tr>
                <tr data-director-id="DIR-2026-002">
                    <td>
                        <span class="badge-admin-id">
                            <i class="fas fa-id-badge"></i> DIR-2026-002
                        </span>
                    </td>
                    <td>
                        <div class="admin-profile-cell">
                            <div class="admin-avatar" style="background: #2f6145;">EH</div>
                            <div>
                                <div class="admin-cell-name">Encik Hafiz Rahman</div>
                                <div class="admin-cell-email">Orphanage Director</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span style="display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;padding:3px 10px;border-radius:999px;background:#eef2e5;color:#2f6145;">
                            <i class="fas fa-home"></i> Rumah Kebajikan Harapan (Kuala Lumpur)
                        </span>
                    </td>
                    <td><code>hafiz.rahman@hopehaven.org</code></td>
                    <td><span style="color: #334155; font-size: 12px; font-weight: 500;">Sister Grace (ADM-001)</span></td>
                    <td>
                        <span class="status-indicator active">
                            <span class="status-dot"></span> Active
                        </span>
                    </td>
                    <td style="text-align: right;">
                        <button class="table-action-btn" onclick="viewDirectorVoucherModal('DIR-2026-002', 'Encik Hafiz Rahman', 'Rumah Kebajikan Harapan (Kuala Lumpur)', 'hafiz.rahman@hopehaven.org', 'Sister Grace (ADM-001)')">
                            <i class="fas fa-file-invoice"></i> Voucher
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- DIRECTOR CREDENTIALS VOUCHER MODAL -->
<div id="modal_director_voucher" class="modal-voucher-backdrop">
    <div class="modal-voucher-content">
        <div class="voucher-header">
            <button class="voucher-close-btn" onclick="closeDirectorVoucherModal()">&times;</button>
            <span class="voucher-badge">
                <i class="fas fa-check-circle"></i> Director Account Creation Record
            </span>
            <div class="voucher-title">Orphanage Director Account Details</div>
            <div class="voucher-sub">HopeHaven Orphanage &amp; Child Care Security Council</div>
        </div>

        <div class="voucher-body">
            <div class="voucher-card-box">
                <div class="voucher-field">
                    <div class="voucher-field-label">Director Identification Code</div>
                    <div class="voucher-field-value">
                        <span class="voucher-admin-id-highlight" id="dir_voucher_id">DIR-2026-003</span>
                        <button class="voucher-copy-btn" onclick="copyDirVoucherText('dir_voucher_id', 'Director ID copied!')">
                            <i class="fas fa-copy"></i> Copy ID
                        </button>
                    </div>
                </div>

                <div class="voucher-field">
                    <div class="voucher-field-label">Full Name</div>
                    <div class="voucher-field-value" id="dir_voucher_name">Director Name</div>
                </div>

                <div class="voucher-field">
                    <div class="voucher-field-label">Assigned Orphanage</div>
                    <div class="voucher-field-value" id="dir_voucher_orphanage">Rumah Anak Yatim Kasih (Melaka)</div>
                </div>

                <div class="voucher-field">
                    <div class="voucher-field-label">Work Email</div>
                    <div class="voucher-field-value">
                        <span id="dir_voucher_email">director@hopehaven.org</span>
                        <button class="voucher-copy-btn" onclick="copyDirVoucherText('dir_voucher_email', 'Email copied!')">
                            <i class="fas fa-copy"></i> Copy Email
                        </button>
                    </div>
                </div>

                <div class="voucher-field">
                    <div class="voucher-field-label">Initial Temporary Password</div>
                    <div class="voucher-field-value">
                        <span class="voucher-password-highlight" id="dir_voucher_password">••••••••••••</span>
                        <button class="voucher-copy-btn" onclick="copyDirVoucherText('dir_voucher_password', 'Password copied!')">
                            <i class="fas fa-copy"></i> Copy Password
                        </button>
                    </div>
                </div>

                <div class="voucher-field">
                    <div class="voucher-field-label">Appointed Role</div>
                    <div class="voucher-field-value" id="dir_voucher_role">Orphanage Director</div>
                </div>

                <div class="voucher-field" style="border-top: 1px dashed #cbd5e1; padding-top: 10px; margin-top: 10px;">
                    <div class="voucher-field-label">Authorizing Administrator &amp; Timestamp</div>
                    <div style="font-size: 12px; color: #475569; margin-top: 2px;">
                        Authorized by: <strong id="dir_voucher_authorizer">Sister Grace (ADM-2026-001)</strong> · {{ now()->format('M d, Y H:i') }} UTC+8
                    </div>
                </div>
            </div>

            <div class="voucher-footer">
                <button type="button" class="voucher-btn-primary" onclick="copyFullDirectorPackage()">
                    <i class="fas fa-clipboard-check"></i> Copy Full Credential Package
                </button>
                <button type="button" class="voucher-btn-secondary" onclick="closeDirectorVoucherModal()">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    var nextDirectorIdNumber = 3;

    function escDirHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, function(c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    function escDirAttr(str) {
        return String(str ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'");
    }

    function generateNextDirectorId() {
        var year = new Date().getFullYear();
        var seqFormatted = String(nextDirectorIdNumber).padStart(3, '0');
        var generatedId = "DIR-" + year + "-" + seqFormatted;
        $('#director_id').val(generatedId);
        showDirToast("Generated Next Director ID: " + generatedId, true);
    }

    function toggleDirPasswordVisibility(fieldId, btn) {
        var input = document.getElementById(fieldId);
        var icon = $(btn).find('i');
        if (input.type === 'password') {
            input.type = 'text';
            icon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    }

    function generateDirectorPassword() {
        var chars = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%&*";
        var password = "";
        for (var i = 0; i < 12; i++) {
            password += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        $('#director_password').val(password);
        $('#director_password_confirmation').val(password);
        checkDirectorPasswordStrength(password);
        showDirToast("Generated 12-character temporary password.", true);
    }

    function checkDirectorPasswordStrength(val) {
        var fill = $('#dir_pw_strength_fill');
        var text = $('#dir_pw_strength_text');

        if (!val || val.length === 0) {
            fill.removeClass('weak medium strong').css('width', '0%');
            text.text('Minimum 8 characters with letters & numbers').css('color', '#64748b');
            return;
        }

        var score = 0;
        if (val.length >= 8) score++;
        if (val.length >= 10) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/[0-9]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;

        if (score <= 2) {
            fill.removeClass('medium strong').addClass('weak');
            text.text('Weak: add numbers, upper & lowercase letters').css('color', '#ef4444');
        } else if (score <= 4) {
            fill.removeClass('weak strong').addClass('medium');
            text.text('Good password strength').css('color', '#f59e0b');
        } else {
            fill.removeClass('weak medium').addClass('strong');
            text.text('Strong institutional-grade security password').css('color', '#10b981');
        }
    }

    function showDirToast(message, isSuccess) {
        var toast = $("#portal_toast");
        toast.html((isSuccess ? '<i class="fas fa-check-circle" style="color:#10b981; font-size:16px;"></i> ' : '<i class="fas fa-exclamation-circle" style="color:#ef4444; font-size:16px;"></i> ') + message);
        toast.css("display", "flex");
        setTimeout(function() {
            toast.fadeOut(400);
        }, 4000);
    }

    function copyDirVoucherText(elementId, successMsg) {
        var text = $('#' + elementId).text().trim();
        navigator.clipboard.writeText(text).then(function() {
            showDirToast(successMsg || "Copied to clipboard!", true);
        });
    }

    function copyFullDirectorPackage() {
        var id = $('#dir_voucher_id').text().trim();
        var name = $('#dir_voucher_name').text().trim();
        var orphanage = $('#dir_voucher_orphanage').text().trim();
        var email = $('#dir_voucher_email').text().trim();
        var pw = $('#dir_voucher_password').text().trim();

        var packageText =
            "=========================================\n" +
            "HOPEHAVEN ORPHANAGE - DIRECTOR CREDENTIALS\n" +
            "=========================================\n" +
            "DirectorID : " + id + "\n" +
            "Full Name  : " + name + "\n" +
            "Orphanage  : " + orphanage + "\n" +
            "Email      : " + email + "\n" +
            "Password   : " + pw + "\n" +
            "Role       : Orphanage Director\n" +
            "Portal URL : " + window.location.origin + "/director\n" +
            "Authorized : Sister Grace (ADM-2026-001)\n" +
            "=========================================\n" +
            "Note: Enforced 2FA and password change on first login.";

        navigator.clipboard.writeText(packageText).then(function() {
            showDirToast("Full Director credentials package copied to clipboard!", true);
        });
    }

    function viewDirectorVoucherModal(directorId, name, orphanageName, email, authorizer, pw) {
        $('#dir_voucher_id').text(directorId);
        $('#dir_voucher_name').text(name);
        $('#dir_voucher_orphanage').text(orphanageName || 'Assigned Orphanage');
        $('#dir_voucher_email').text(email);
        $('#dir_voucher_role').text('Orphanage Director');
        $('#dir_voucher_authorizer').text(authorizer || 'Sister Grace (ADM-2026-001)');

        if (pw) {
            $('#dir_voucher_password').text(pw);
        } else {
            $('#dir_voucher_password').text("•••••••••••• [Protected Hash]");
        }

        $('#modal_director_voucher').css('display', 'flex');
    }

    function closeDirectorVoucherModal() {
        $('#modal_director_voucher').fadeOut(200);
    }

    function handleDirectorProvision(e) {
        e.preventDefault();

        var orphanageSelect = document.getElementById('director_orphanage_id');
        var orphanageId = orphanageSelect ? orphanageSelect.value : '';
        var orphanageName = orphanageSelect && orphanageSelect.selectedIndex >= 0
            ? orphanageSelect.options[orphanageSelect.selectedIndex].text.trim()
            : '';
        var fullName = $('#director_full_name').val().trim();
        var email = $('#director_email').val().trim();
        var directorId = $('#director_id').val().trim();
        var password = $('#director_password').val();
        var passwordConfirm = $('#director_password_confirmation').val();

        if (!orphanageId) {
            showDirToast("Please select an orphanage for this Director.", false);
            $('#director_orphanage_id').focus();
            return;
        }

        if (password !== passwordConfirm) {
            showDirToast("Passwords do not match. Please verify.", false);
            $('#director_password_confirmation').focus();
            return;
        }

        var duplicate = false;
        $('#directors_tbody tr').each(function() {
            if ($(this).attr('data-director-id') === directorId) {
                duplicate = true;
            }
        });

        if (duplicate) {
            showDirToast("Director ID " + directorId + " is already assigned. Click 'Auto ID' for the next sequence.", false);
            $('#director_id').focus();
            return;
        }

        var btn = $('#btn_director_provision_submit');
        var originalBtnHtml = btn.html();

        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Creating Director ' + escDirHtml(directorId) + '...');

        setTimeout(function() {
            btn.prop('disabled', false).html(originalBtnHtml);

            var initials = fullName.split(' ').filter(Boolean).map(function(n) { return n[0]; }).join('').substring(0, 2).toUpperCase() || 'DR';
            var newRow =
                '<tr class="newly-added" data-director-id="' + escDirHtml(directorId) + '">' +
                    '<td><span class="badge-admin-id"><i class="fas fa-id-badge"></i> ' + escDirHtml(directorId) + '</span></td>' +
                    '<td>' +
                        '<div class="admin-profile-cell">' +
                            '<div class="admin-avatar" style="background: #3f4e63;">' + escDirHtml(initials) + '</div>' +
                            '<div>' +
                                '<div class="admin-cell-name">' + escDirHtml(fullName) + '</div>' +
                                '<div class="admin-cell-email">Orphanage Director</div>' +
                            '</div>' +
                        '</div>' +
                    '</td>' +
                    '<td><span style="display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;padding:3px 10px;border-radius:999px;background:#eef2e5;color:#2f6145;"><i class="fas fa-home"></i> ' + escDirHtml(orphanageName) + '</span></td>' +
                    '<td><code>' + escDirHtml(email) + '</code></td>' +
                    '<td><span style="color: #334155; font-size: 12px; font-weight: 500;">Sister Grace (ADM-001)</span></td>' +
                    '<td><span class="status-indicator active"><span class="status-dot"></span> Active</span></td>' +
                    '<td style="text-align: right;">' +
                        '<button class="table-action-btn" onclick="viewDirectorVoucherModal(\'' + escDirAttr(directorId) + '\', \'' + escDirAttr(fullName) + '\', \'' + escDirAttr(orphanageName) + '\', \'' + escDirAttr(email) + '\', \'Sister Grace (ADM-001)\', \'' + escDirAttr(password) + '\')">' +
                            '<i class="fas fa-file-invoice"></i> Voucher' +
                        '</button>' +
                    '</td>' +
                '</tr>';

            $('#directors_tbody').prepend(newRow);

            nextDirectorIdNumber++;
            var totalDirectors = $('#directors_tbody tr').length;
            $('#stat_total_directors').text(totalDirectors + ' Directors');
            $('#director_count_badge').text(totalDirectors + ' Registered');

            var year = new Date().getFullYear();
            var nextFormatted = "DIR-" + year + "-" + String(nextDirectorIdNumber).padStart(3, '0');
            $('#stat_next_director_id').text(nextFormatted);

            showDirToast("Success! Director " + fullName + " (" + directorId + ") registered for " + orphanageName + ".", true);

            viewDirectorVoucherModal(directorId, fullName, orphanageName, email, 'Sister Grace (ADM-2026-001)', password);

            $('#director_provision_form')[0].reset();
            $('#director_orphanage_id').val(orphanageId);
            $('#director_id').val(nextFormatted);
            $('#dir_pw_strength_fill').removeClass('weak medium strong').css('width', '0%');
            $('#dir_pw_strength_text').text('Minimum 8 characters with letters & numbers').css('color', '#64748b');
        }, 350);
    }

    function filterDirectors(query) {
        var term = (query || '').toLowerCase().trim();
        $('#directors_tbody tr').each(function() {
            var rowText = $(this).text().toLowerCase();
            $(this).toggle(rowText.indexOf(term) > -1);
        });
    }

    $(document).keyup(function(e) {
        if (e.key === "Escape") {
            closeDirectorVoucherModal();
        }
    });

    $('#modal_director_voucher').click(function(e) {
        if (e.target === this) {
            closeDirectorVoucherModal();
        }
    });
</script>
@endpush
