/**
 * Director Profile JavaScript
 */

function extractDirectorError(data, fallback) {
    if (data && data.errors) {
        const firstKey = Object.keys(data.errors)[0];
        if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey][0]) {
            return data.errors[firstKey][0];
        }
    }
    return (data && data.message) ? data.message : fallback;
}

function syncDirectorDom(p) {
    if (!p) return;
    $('#dir_avatar_display').text(p.initials || 'U');
    $('#dir_profile_name_text').text(p.full_name || '');
    $('#dir_profile_subtitle').text((p.position || p.role_label || '') + ' · ' + (p.affiliation || 'HopeHaven Orphanage'));
    $('#dir_badge_code').html('<i class="fas fa-id-badge"></i> ID: ' + (p.staff_code || ''));
    $('#dir_display_email').text(p.email || 'Not set');
    $('#dir_display_phone').text(p.phone || 'Not set');
    $('#dir_display_code').text(p.staff_code || '');
    $('#dir_display_role').text((p.role_label || '') + ' (' + (p.access_level || '') + ')');
    $('#dir_display_affiliation').text(p.affiliation || 'HopeHaven Orphanage');
    $('#dir_display_address').text(p.address || 'Not set');

    $('.user-avatar, .topbar-avatar').text(p.initials || 'U');
    $('.user-meta-name').text(p.full_name || '');
    $('.topbar-username').text(p.username || p.full_name || '');
}

function openDirectorEditModal() {
    const cfg = window.__DIRECTOR_PROFILE__ || {};
    const p = cfg.profile || {};
    if (!p.is_authenticated) {
        showPortalToast('Please sign in first to edit your profile.', false);
        return;
    }

    $('#dir_input_fullname').val(p.full_name || '');
    $('#dir_input_username').val(p.username || '');
    $('#dir_input_email').val(p.email && p.email !== 'Not set' ? p.email : '');
    $('#dir_input_phone').val(p.phone && p.phone !== 'Not set' ? p.phone : '');
    $('#dir_input_affiliation').val(p.affiliation || '');
    $('#dir_input_address').val(p.address && p.address !== 'Not set' ? p.address : '');

    openModal('modal_director_edit_profile');
}

function triggerDirectorPasswordChange() {
    const cfg = window.__DIRECTOR_PROFILE__ || {};
    const p = cfg.profile || {};
    if (!p.is_authenticated) {
        showPortalToast('Please sign in first to change your password.', false);
        return;
    }

    openModal('modal_director_change_password');
}

async function handleSaveDirectorProfile(e) {
    e.preventDefault();
    const cfg = window.__DIRECTOR_PROFILE__ || {};
    const btn = $('#btn_dir_save_profile');
    const origHtml = btn.html();
    const csrf = $('meta[name="csrf-token"]').attr('content') || '';

    btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');

    try {
        const res = await fetch(cfg.updateUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                fullname: $('#dir_input_fullname').val().trim(),
                username: $('#dir_input_username').val().trim(),
                email: $('#dir_input_email').val().trim(),
                phone: $('#dir_input_phone').val().trim(),
                affiliation: $('#dir_input_affiliation').val().trim(),
                address: $('#dir_input_address').val().trim(),
            }),
        });

        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.saved) {
            showPortalToast(extractDirectorError(data, 'Could not update profile.'), false);
            return;
        }

        cfg.profile = data.profile;
        syncDirectorDom(data.profile);
        closeModal('modal_director_edit_profile');
        showPortalToast('Profile updated successfully.', true);
    } catch (err) {
        showPortalToast('Network error while saving profile.', false);
    } finally {
        btn.prop('disabled', false).html(origHtml);
    }
}

async function handleSaveDirectorPassword(e) {
    e.preventDefault();
    const cfg = window.__DIRECTOR_PROFILE__ || {};
    const currentPassword = $('#dir_current_password').val();
    const newPassword = $('#dir_new_password').val();
    const confirmPassword = $('#dir_confirm_password').val();

    if (newPassword !== confirmPassword) {
        showPortalToast('New passwords do not match.', false);
        $('#dir_confirm_password').focus();
        return;
    }

    const btn = $('#btn_dir_save_password');
    const origHtml = btn.html();
    const csrf = $('meta[name="csrf-token"]').attr('content') || '';

    btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Updating...');

    try {
        const res = await fetch(cfg.passwordUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                current_password: currentPassword,
                new_password: newPassword,
                new_password_confirmation: confirmPassword,
            }),
        });

        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.saved) {
            showPortalToast(extractDirectorError(data, 'Could not update password.'), false);
            return;
        }

        closeModal('modal_director_change_password');
        $('#director_change_password_form')[0].reset();
        showPortalToast('Account password updated successfully.', true);
    } catch (err) {
        showPortalToast('Network error while updating password.', false);
    } finally {
        btn.prop('disabled', false).html(origHtml);
    }
}
