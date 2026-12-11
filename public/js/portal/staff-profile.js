/**
 * HopeHaven Orphanage Management Portal - Staff Profile Logic
 * File: public/js/portal/staff-profile.js
 */

const staffCfg = window.__STAFF_PROFILE__ || {};
const initialProfile = staffCfg.profile || {};

var profileData = {
    isAuthenticated: Boolean(initialProfile.is_authenticated),
    fullname: initialProfile.full_name || 'Guest Account',
    username: initialProfile.username || 'guest',
    affiliation: initialProfile.affiliation || 'HopeHaven Orphanage',
    ward: initialProfile.ward || 'Not assigned',
    email: initialProfile.email || 'Not set',
    phone: initialProfile.phone || 'Not set',
    address: initialProfile.address || 'Not set',
    role: initialProfile.position || initialProfile.role_label || 'Staff',
    shiftStatus: initialProfile.shift_status || 'On Duty',
    shiftLabel: initialProfile.shift_label || 'Standard Roster',
};

var isInlineEditing = false;

function extractStaffError(data, fallback) {
    if (data && data.errors) {
        const firstKey = Object.keys(data.errors)[0];
        if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey][0]) {
            return data.errors[firstKey][0];
        }
    }
    return (data && data.message) ? data.message : fallback;
}

// 1. Tab Switching Function
function switchStaffProfileTab(tabId, btnElement) {
    $('.staff-tab-btn').removeClass('active');
    $(btnElement).addClass('active');

    $('.staff-tab-pane').removeClass('active').hide();
    $('#' + tabId).fadeIn(200).addClass('active');
}

// 2. Toggle Inline Edit Mode
function toggleInlineEdit(forceState) {
    if (typeof forceState !== 'undefined') {
        isInlineEditing = forceState;
    } else {
        isInlineEditing = !isInlineEditing;
    }

    if (isInlineEditing) {
        if (!profileData.isAuthenticated) {
            isInlineEditing = false;
            showPortalToast('Please sign in first to edit your profile.', false);
            return;
        }
        if (!$('#tab_identity').hasClass('active')) {
            switchStaffProfileTab('tab_identity', $('.staff-tab-btn[data-tab="tab_identity"]'));
        }

        syncInputsFromData();
        $('#profile_inline_form').addClass('edit-mode-active');
        $('#inline_edit_btn_text').text('Exit Edit Mode');
        $('#btn_toggle_inline_edit').addClass('active').css({'background': '#059669', 'color': '#ffffff', 'border-color': '#059669'});
        $('#inline_input_fullname').focus();
    } else {
        $('#profile_inline_form').removeClass('edit-mode-active');
        $('#inline_edit_btn_text').text('Inline Edit Mode');
        $('#btn_toggle_inline_edit').removeClass('active').css({'background': '', 'color': '', 'border-color': ''});
        syncInputsFromData();
    }
}

// 3. Synchronize Form Inputs from profileData
function syncInputsFromData() {
    const cleanEmail = (profileData.email && profileData.email !== 'Not set' && profileData.email !== 'Not signed in') ? profileData.email : '';
    const cleanPhone = (profileData.phone && profileData.phone !== 'Not set') ? profileData.phone : '';
    const cleanAddress = (profileData.address && profileData.address !== 'Not set') ? profileData.address : '';
    const cleanWard = (profileData.ward && profileData.ward !== 'Not assigned') ? profileData.ward : '';

    $('#inline_input_fullname').val(profileData.fullname);
    $('#inline_input_username').val(profileData.username);
    $('#inline_input_email').val(cleanEmail);
    $('#inline_input_phone').val(cleanPhone);
    $('#inline_input_address').val(cleanAddress);

    $('#modal_input_fullname').val(profileData.fullname);
    $('#modal_input_username').val(profileData.username);
    $('#modal_input_affiliation').val(profileData.affiliation);
    $('#modal_input_ward').val(cleanWard);
    $('#modal_input_email').val(cleanEmail);
    $('#modal_input_phone').val(cleanPhone);
    $('#modal_input_address').val(cleanAddress);
}

// 4. Open Dedicated Field Modal
function openEditProfileModal(targetField) {
    if (!profileData.isAuthenticated) {
        showPortalToast('Please sign in first to edit your profile.', false);
        return;
    }

    syncInputsFromData();
    openModal('modal_edit_profile');
    setTimeout(function() {
        if (targetField === 'fullname') $('#modal_input_fullname').focus();
        else if (targetField === 'username') $('#modal_input_username').focus();
        else if (targetField === 'ward') $('#modal_input_ward').focus();
        else if (targetField === 'email') $('#modal_input_email').focus();
        else if (targetField === 'phone') $('#modal_input_phone').focus();
        else if (targetField === 'address') $('#modal_input_address').focus();
    }, 220);
}

async function persistStaffProfile(payload, triggerBtn, onSuccess) {
    if (!profileData.isAuthenticated) {
        showPortalToast('Please sign in first to edit your profile.', false);
        return;
    }

    var btn = $(triggerBtn);
    var origHtml = btn.html();
    var csrf = $('meta[name="csrf-token"]').attr('content') || '';
    btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');

    try {
        const res = await fetch(staffCfg.updateUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify(payload),
        });

        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.saved) {
            showPortalToast(extractStaffError(data, 'Could not update profile details.'), false);
            return;
        }

        const updated = data.profile || {};
        updateProfileDOM(
            updated.full_name || payload.fullname,
            updated.username || payload.username,
            updated.affiliation || profileData.affiliation || 'Unassigned Orphanage',
            updated.ward || payload.ward || 'Not assigned',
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

// 5. Handle Save Modal Form
function handleSaveModalProfile(e) {
    e.preventDefault();

    var newFullname = $('#modal_input_fullname').val().trim();
    var newUsername = $('#modal_input_username').val().trim().replace(/^@/, '');
    var newWard = $('#modal_input_ward').val().trim();
    var newEmail = $('#modal_input_email').val().trim();
    var newPhone = $('#modal_input_phone').val().trim();
    var newAddress = $('#modal_input_address').val().trim();

    if (!newFullname || !newEmail) {
        showPortalToast('Full Name and Account Email are required.', false);
        return;
    }

    persistStaffProfile({
        fullname: newFullname,
        username: newUsername,
        ward: newWard,
        email: newEmail,
        phone: newPhone,
        address: newAddress,
    }, '#btn_modal_save_profile', function() {
        closeModal('modal_edit_profile');
    });
}

// 6. Handle Save Inline Form
function handleSaveInlineProfile(e) {
    e.preventDefault();

    var newFullname = $('#inline_input_fullname').val().trim();
    var newUsername = $('#inline_input_username').val().trim().replace(/^@/, '');
    var newWard = (profileData.ward && profileData.ward !== 'Not assigned') ? profileData.ward : '';
    var newEmail = $('#inline_input_email').val().trim();
    var newPhone = $('#inline_input_phone').val().trim();
    var newAddress = ($('#inline_input_address').val() ?? '').trim();

    if (!newFullname || !newEmail) {
        showPortalToast('Full Name and Account Email are required.', false);
        return;
    }

    persistStaffProfile({
        fullname: newFullname,
        username: newUsername,
        ward: newWard,
        email: newEmail,
        phone: newPhone,
        address: newAddress,
    }, '#btn_inline_save_profile', function() {
        toggleInlineEdit(false);
    });
}

// 7. Central DOM Updater
function updateProfileDOM(fullname, username, affiliation, ward, email, phone, address) {
    profileData.fullname = fullname;
    profileData.username = username;
    profileData.affiliation = affiliation;
    profileData.ward = ward;
    profileData.email = email;
    profileData.phone = phone;
    profileData.address = address;

    var initials = fullname.split(' ').filter(Boolean).map(function(w) { return w[0]; }).join('').substring(0, 2).toUpperCase() || 'U';
    var badgeLabel = profileData.isAuthenticated ? 'Verified Account' : 'Guest';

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
    $('#shift_affiliation_label').text(affiliation);

    $('#kpi_ward').html('<i class="fas fa-building-user"></i> ' + ward);
    $('#shift_ward_summary').text('Assigned Unit: ' + ward);

    $('#display_email').text(email);
    $('#security_login_email').text(email);

    $('#display_phone').text(phone);
    $('#display_address').text(address);

    syncInputsFromData();
}

// 8. Shift Status Switcher
async function setShiftStatus(status) {
    $('.shift-status-toggle-btn').removeClass('active');
    profileData.shiftStatus = status;

    if (status === 'On Duty') {
        $('#btn_status_duty').addClass('active');
        $('#hero_duty_text').text('On Duty');
        $('#hero_duty_pill').css({'background': 'rgba(16, 185, 129, 0.15)', 'color': '#047857', 'border-color': 'rgba(16, 185, 129, 0.3)'});
        $('#kpi_shift_status').html('<i class="fas fa-clock"></i> On Duty · ' + profileData.shiftLabel).css('color', '#059669');
    } else if (status === 'On Break') {
        $('#btn_status_break').addClass('active');
        $('#hero_duty_text').text('On Break');
        $('#hero_duty_pill').css({'background': 'rgba(245, 158, 11, 0.15)', 'color': '#b45309', 'border-color': 'rgba(245, 158, 11, 0.3)'});
        $('#kpi_shift_status').html('<i class="fas fa-coffee"></i> On Break · ' + profileData.shiftLabel).css('color', '#d97706');
    } else if (status === 'Handover') {
        $('#btn_status_handover').addClass('active');
        $('#hero_duty_text').text('Handover');
        $('#hero_duty_pill').css({'background': 'rgba(59, 130, 246, 0.15)', 'color': '#1d4ed8', 'border-color': 'rgba(59, 130, 246, 0.3)'});
        $('#kpi_shift_status').html('<i class="fas fa-exchange-alt"></i> Handover · ' + profileData.shiftLabel).css('color', '#2563eb');
    }
    $('#shift_badge_label').text(status);

    if (!profileData.isAuthenticated || !staffCfg.shiftUrl) {
        return;
    }

    try {
        var csrf = $('meta[name="csrf-token"]').attr('content') || '';
        const res = await fetch(staffCfg.shiftUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ shift_status: status }),
        });
        if (res.ok) {
            showPortalToast('Duty status saved: ' + status, true);
        }
    } catch (err) {
    }
}

// 9. Save Shift Handover Note
async function saveShiftNote() {
    if (!profileData.isAuthenticated) {
        showPortalToast('Please sign in first to save shift handover notes.', false);
        return;
    }

    var note = $('#shift_handover_notes').val().trim();
    if (!note) {
        showPortalToast('Please enter a handover note before saving.', false);
        return;
    }

    var btn = $('#btn_save_shift_note');
    var origHtml = btn.html();
    var csrf = $('meta[name="csrf-token"]').attr('content') || '';
    btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');

    try {
        const res = await fetch(staffCfg.shiftUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ shift_note: note }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.saved) {
            showPortalToast(extractStaffError(data, 'Could not save handover note.'), false);
            return;
        }
        showPortalToast('Shift handover note saved.', true);
    } catch (err) {
        showPortalToast('Network error while saving handover note.', false);
    } finally {
        btn.prop('disabled', false).html(origHtml);
    }
}

// 11. Toggle input type for password modal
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

// 12. Dynamic password strength evaluator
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

// 13. Handle Change Password
async function handleChangePassword(e) {
    e.preventDefault();
    if (!profileData.isAuthenticated) {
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
        const res = await fetch(staffCfg.passwordUrl, {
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

        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.saved) {
            showPortalToast(extractStaffError(data, 'Could not update password.'), false);
            return;
        }

        closeModal('modal_change_password');
        $('#change_password_form')[0].reset();
        evaluateNewPasswordStrength('');
        showPortalToast('Account password updated in SQL Server.', true);
    } catch (err) {
        showPortalToast('Network error while updating password.', false);
    } finally {
        btn.prop('disabled', false).html(origHtml);
    }
}

// 14. CV / Resume Upload & Delete
function syncResumeUI(resume) {
    const hasResume = Boolean(resume && resume.view_url);
    const badge = $('#resume_status_badge');
    if (hasResume) {
        badge.html('<i class="fas fa-check-circle"></i> Uploaded')
            .css({ background: 'rgba(16, 185, 129, 0.12)', color: '#047857' });
        $('#resume_file_name').text(resume.name || 'CV / Resume');
        $('#resume_uploaded_at').text(resume.uploaded_at ? 'Uploaded: ' + resume.uploaded_at : '');
        $('#resume_view_link').attr('href', resume.view_url);
        $('#resume_download_link').attr('href', resume.download_url || resume.view_url);
        $('#resume_current_box').show();
        $('#resume_empty_box').hide();
        $('#btn_upload_staff_resume').html('<i class="fas fa-cloud-upload-alt"></i> Replace CV / Resume');

        $('#tab_resume_name').text(resume.name || 'CV / Resume');
        $('#tab_resume_view_link').attr('href', resume.view_url);
        $('#tab_resume_meta').text(resume.uploaded_at ? 'Uploaded: ' + resume.uploaded_at : 'Uploaded in My Profile');
        $('#tab_resume_card').show();
    } else {
        badge.html('<i class="fas fa-clock"></i> Not Uploaded')
            .css({ background: 'rgba(100, 116, 139, 0.12)', color: '#475569' });
        $('#resume_current_box').hide();
        $('#resume_empty_box').show();
        $('#btn_upload_staff_resume').html('<i class="fas fa-cloud-upload-alt"></i> Upload CV / Resume');
        $('#tab_resume_card').hide();
    }
}

async function handleStaffResumeSelected(input) {
    const file = input && input.files ? input.files[0] : null;
    if (!file) return;

    if (!profileData.isAuthenticated || !staffCfg.resumeUploadUrl) {
        showPortalToast('Please sign in first to upload your CV / Resume.', false);
        input.value = '';
        return;
    }

    if (file.size > 10 * 1024 * 1024) {
        showPortalToast('CV / Resume must be 10 MB or smaller.', false);
        input.value = '';
        return;
    }

    const ext = (file.name.split('.').pop() || '').toLowerCase();
    if (!['pdf', 'doc', 'docx'].includes(ext)) {
        showPortalToast('Please upload a PDF, DOC, or DOCX file.', false);
        input.value = '';
        return;
    }

    const btn = $('#btn_upload_staff_resume');
    const origHtml = btn.html();
    const csrf = $('meta[name="csrf-token"]').attr('content') || '';
    const formData = new FormData();
    formData.append('resume', file);

    btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Uploading...');
    try {
        const res = await fetch(staffCfg.resumeUploadUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: formData,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.saved) {
            showPortalToast(extractStaffError(data, 'Could not upload CV / Resume.'), false);
            return;
        }
        syncResumeUI(data.resume || null);
        try {
            if (window.HopeHavenSync) window.HopeHavenSync.write('hopehaven_mysql_sync_ts', String(Date.now()));
            else localStorage.setItem('hopehaven_mysql_sync_ts', String(Date.now()));
        } catch (_) {}
        showPortalToast('CV / Resume uploaded and shared with Staff & Volunteers.', true);
    } catch (err) {
        showPortalToast('Network error while uploading CV / Resume.', false);
    } finally {
        input.value = '';
        btn.prop('disabled', false);
        if (!$('#resume_current_box').is(':visible')) {
            btn.html(origHtml);
        }
    }
}

async function deleteStaffResume() {
    if (!profileData.isAuthenticated || !staffCfg.resumeDeleteUrl) {
        showPortalToast('Please sign in first to manage your CV / Resume.', false);
        return;
    }
    if (!confirm('Remove your uploaded CV / Resume?')) return;

    const csrf = $('meta[name="csrf-token"]').attr('content') || '';
    try {
        const res = await fetch(staffCfg.resumeDeleteUrl, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.deleted) {
            showPortalToast(extractStaffError(data, 'Could not remove CV / Resume.'), false);
            return;
        }
        syncResumeUI(null);
        try {
            if (window.HopeHavenSync) window.HopeHavenSync.write('hopehaven_mysql_sync_ts', String(Date.now()));
            else localStorage.setItem('hopehaven_mysql_sync_ts', String(Date.now()));
        } catch (_) {}
        showPortalToast('CV / Resume removed.', true);
    } catch (err) {
        showPortalToast('Network error while removing CV / Resume.', false);
    }
}

// 15. Copy to Clipboard Helper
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

$(document).ready(function() {
    syncInputsFromData();
});
