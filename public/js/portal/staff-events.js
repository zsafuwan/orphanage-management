/* Multi-Database Campus Events Publisher (/staff/events & /events)
 * Connects:
 * 1. MySQL (10.213.198.141 / orphanage_system): event, event_registration, staff, volunteer, duty, duty_assignment
 * 2. SQL Server (10.213.198.248 / QUERY_DB): Orphanage, User, Notification
 * 3. Local PostgreSQL (127.0.0.1 / postgres): child
 * 4. Remote PostgreSQL (10.213.198.128 / workshop2_izzah): inventory, orphanage
 * 5. MariaDB (10.213.198.163 / iowrms_db): donor
 */
(() => {
    'use strict';

    const MYSQL_SYNC_KEY = 'hopehaven_mysql_sync_ts';

    const esc = value => window.HopeHavenSync
        ? window.HopeHavenSync.escape(value)
        : String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    const notify = (msg, ok = true) => {
        if (typeof window.showPortalToast === 'function') window.showPortalToast(msg, ok);
        else alert(msg);
    };

    const broadcastMysqlSync = () => {
        try {
            if (window.HopeHavenSync) window.HopeHavenSync.write(MYSQL_SYNC_KEY, String(Date.now()));
            else localStorage.setItem(MYSQL_SYNC_KEY, String(Date.now()));
        } catch (_) {}
    };

    function defaultStartDateTime() {
        const d = new Date(Date.now() + 3 * 86400000);
        d.setHours(10, 0, 0, 0);
        const pad = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T10:00`;
    }

    function defaultEndDateTime() {
        const d = new Date(Date.now() + 3 * 86400000);
        d.setHours(13, 0, 0, 0);
        const pad = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T13:00`;
    }

    const COVER_GALLERY = [
        '/images/gallery/classroom-learning.jpg',
        '/images/gallery/arts-crafts.jpg',
        '/images/gallery/sports-futsal.jpg',
        '/images/gallery/shared-meals.jpg',
        '/images/gallery/farm-outing.jpg',
        '/images/gallery/campus-life.jpg'
    ];

    const adminEventModalState = {
        overlay: null,
        backdrop: null,
        dialog: null,
        sourceEl: null,
        openId: null,
        isClosing: false,
        previousBodyOverflow: ''
    };

    function prefersReducedMotion() {
        return typeof window.matchMedia === 'function'
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function findAdminEventCardById(evId) {
        if (evId === null || evId === undefined) return null;
        const cards = document.querySelectorAll('.staff-event-card.is-admin-expandable[data-admin-event-id]');
        for (const el of cards) {
            if (el.getAttribute('data-admin-event-id') === String(evId)) return el;
        }
        return null;
    }

    function onAdminEventModalKeyDown(event) {
        if (event.key === 'Escape' && adminEventModalState.overlay) {
            event.preventDefault();
            closeAdminEventModal();
        }
    }

    function cleanupAdminEventModalImmediate() {
        document.removeEventListener('keydown', onAdminEventModalKeyDown);
        if (adminEventModalState.sourceEl) {
            adminEventModalState.sourceEl.classList.remove('is-expanding-source');
        }
        if (adminEventModalState.overlay && adminEventModalState.overlay.parentNode) {
            adminEventModalState.overlay.parentNode.removeChild(adminEventModalState.overlay);
        }
        document.body.style.overflow = adminEventModalState.previousBodyOverflow;
        adminEventModalState.overlay = null;
        adminEventModalState.backdrop = null;
        adminEventModalState.dialog = null;
        adminEventModalState.sourceEl = null;
        adminEventModalState.openId = null;
        adminEventModalState.isClosing = false;
    }

    function buildAdminEventModalHtml(ev, evRegs, volNames, home) {
        const status = ev.Status || 'Upcoming';
        const statusClass = status === 'Completed' ? 'status-pending-admin' : 'status-approved-admin';
        const parsedDesc = parseEventDescriptionAndImage(ev.Description);
        const coverSrc = getEventCoverImage(ev, parsedDesc.imageUrl);
        const scheduleText = formatEventSchedule(ev.Start_At, ev.End_At);
        const cap = Number(ev.Capacity) || 30;

        return `
            <button type="button" class="admin-event-modal-close" aria-label="Close event details">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
            <div class="admin-event-modal-cover">
                <img src="${esc(coverSrc)}" alt="${esc(ev.Title || 'Campus Event')}">
                <div class="staff-event-card-badges">
                    <span class="staff-event-id-badge">EVT-${String(ev.Event_ID).padStart(3, '0')}</span>
                    <span class="req-status-pill ${statusClass}">
                        <i class="fas fa-bullhorn" aria-hidden="true"></i> ${esc(status)}
                    </span>
                </div>
            </div>
            <div class="admin-event-modal-body">
                <div class="staff-event-category">
                    <i class="fas fa-tag" aria-hidden="true"></i> ${esc(ev.Event_Type || 'Community Care')}
                </div>
                <h3 id="admin-event-modal-title" class="admin-event-modal-title">${esc(ev.Title || 'Campus Event')}</h3>
                <div class="admin-event-modal-content">
                    <p class="admin-event-modal-desc">${esc(parsedDesc.text || 'Join our campus event for resident children and community volunteers.')}</p>
                    <dl class="admin-event-modal-detail-grid">
                        <div class="staff-event-meta-item">
                            <dt><i class="fas fa-location-dot" aria-hidden="true"></i> Location</dt>
                            <dd>${esc(ev.Location || (home ? home.Name : 'HopeHaven Campus'))}</dd>
                        </div>
                        <div class="staff-event-meta-item">
                            <dt><i class="fas fa-clock" aria-hidden="true"></i> Schedule</dt>
                            <dd>${esc(scheduleText)}</dd>
                        </div>
                        <div class="staff-event-meta-item">
                            <dt><i class="fas fa-users" aria-hidden="true"></i> Volunteer Capacity</dt>
                            <dd>${evRegs.length} / ${esc(cap)} Joined</dd>
                        </div>
                        <div class="staff-event-meta-item">
                            <dt><i class="fas fa-circle-check" aria-hidden="true"></i> Status</dt>
                            <dd>${esc(status)}</dd>
                        </div>
                    </dl>
                    <div class="admin-event-modal-volunteers">
                        <h4>Assigned Volunteers (${volNames.length})</h4>
                        <div class="staff-event-volunteers">
                            ${volNames.length
                                ? volNames.map(n => `<span class="staff-event-vol-pill"><i class="fas fa-user-check" aria-hidden="true"></i> ${esc(n)}</span>`).join('')
                                : `<span class="staff-event-open-pill">Open for volunteer signups on Homepage</span>`
                            }
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    function openAdminEventModal(cardEl, ev, evRegs, volNames, home) {
        if (!ev || adminEventModalState.isClosing) return;
        if (adminEventModalState.overlay) {
            cleanupAdminEventModalImmediate();
        }

        const sourceRect = cardEl && typeof cardEl.getBoundingClientRect === 'function'
            ? cardEl.getBoundingClientRect()
            : null;

        const overlay = document.createElement('div');
        overlay.className = 'admin-event-modal-overlay';

        const backdrop = document.createElement('div');
        backdrop.className = 'admin-event-modal-backdrop';
        backdrop.addEventListener('click', () => closeAdminEventModal());

        const dialog = document.createElement('div');
        dialog.className = 'admin-event-modal';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', 'admin-event-modal-title');
        dialog.innerHTML = buildAdminEventModalHtml(ev, evRegs, volNames, home);

        overlay.appendChild(backdrop);
        overlay.appendChild(dialog);

        adminEventModalState.previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.body.appendChild(overlay);

        if (cardEl) {
            cardEl.classList.add('is-expanding-source');
        }

        adminEventModalState.overlay = overlay;
        adminEventModalState.backdrop = backdrop;
        adminEventModalState.dialog = dialog;
        adminEventModalState.sourceEl = cardEl || null;
        adminEventModalState.openId = ev.Event_ID;
        adminEventModalState.isClosing = false;

        const closeBtn = dialog.querySelector('.admin-event-modal-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => closeAdminEventModal());
        }
        document.addEventListener('keydown', onAdminEventModalKeyDown);

        const targetRect = dialog.getBoundingClientRect();
        const contentEl = dialog.querySelector('.admin-event-modal-content');

        if (!prefersReducedMotion() && sourceRect && targetRect.width > 0 && targetRect.height > 0 && dialog.animate) {
            const dx = sourceRect.left - targetRect.left;
            const dy = sourceRect.top - targetRect.top;
            const sx = Math.max(0.15, sourceRect.width / targetRect.width);
            const sy = Math.max(0.15, sourceRect.height / targetRect.height);

            backdrop.animate(
                [{ opacity: 0 }, { opacity: 1 }],
                { duration: 240, easing: 'ease-out', fill: 'both' }
            );

            dialog.style.transformOrigin = 'top left';
            const morph = dialog.animate(
                [
                    { transform: `translate(${dx}px, ${dy}px) scale(${sx}, ${sy})` },
                    { transform: 'translate(0, 0) scale(1, 1)' }
                ],
                { duration: 380, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
            );
            morph.finished.then(() => {
                if (adminEventModalState.dialog === dialog) {
                    dialog.style.transformOrigin = '';
                }
            }, () => {});

            if (contentEl && contentEl.animate) {
                contentEl.animate(
                    [
                        { opacity: 0, transform: 'translateY(20px)', filter: 'blur(4px)' },
                        { opacity: 1, transform: 'translateY(0)', filter: 'blur(0px)' }
                    ],
                    { duration: 300, delay: 100, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
                );
            }
        }

        if (closeBtn) {
            closeBtn.focus({ preventScroll: true });
        }
    }

    function closeAdminEventModal() {
        if (!adminEventModalState.overlay || adminEventModalState.isClosing) return;

        const overlay = adminEventModalState.overlay;
        const backdrop = adminEventModalState.backdrop;
        const dialog = adminEventModalState.dialog;
        const sourceEl = findAdminEventCardById(adminEventModalState.openId) || adminEventModalState.sourceEl;

        if (prefersReducedMotion() || !dialog || !dialog.animate) {
            cleanupAdminEventModalImmediate();
            if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                sourceEl.focus({ preventScroll: true });
            }
            return;
        }

        adminEventModalState.isClosing = true;
        document.removeEventListener('keydown', onAdminEventModalKeyDown);

        const contentEl = dialog.querySelector('.admin-event-modal-content');
        if (contentEl && contentEl.animate) {
            contentEl.animate(
                [
                    { opacity: 1, transform: 'translateY(0)', filter: 'blur(0px)' },
                    { opacity: 0, transform: 'translateY(10px)', filter: 'blur(4px)' }
                ],
                { duration: 150, easing: 'ease-in', fill: 'both' }
            );
        }

        if (backdrop && backdrop.animate) {
            backdrop.animate(
                [{ opacity: 1 }, { opacity: 0 }],
                { duration: 240, easing: 'ease-in', fill: 'both' }
            );
        }

        const finishClose = () => {
            if (sourceEl) {
                sourceEl.classList.remove('is-expanding-source');
            }
            if (overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
            document.body.style.overflow = adminEventModalState.previousBodyOverflow;
            adminEventModalState.overlay = null;
            adminEventModalState.backdrop = null;
            adminEventModalState.dialog = null;
            adminEventModalState.sourceEl = null;
            adminEventModalState.openId = null;
            adminEventModalState.isClosing = false;

            if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                sourceEl.focus({ preventScroll: true });
            }
        };

        const targetRect = sourceEl && document.body.contains(sourceEl)
            ? sourceEl.getBoundingClientRect()
            : null;
        const currentRect = dialog.getBoundingClientRect();

        if (targetRect && targetRect.width > 0 && targetRect.height > 0 && currentRect.width > 0 && currentRect.height > 0) {
            const dx = targetRect.left - currentRect.left;
            const dy = targetRect.top - currentRect.top;
            const sx = Math.max(0.15, targetRect.width / currentRect.width);
            const sy = Math.max(0.15, targetRect.height / currentRect.height);

            dialog.style.transformOrigin = 'top left';
            const reverseMorph = dialog.animate(
                [
                    { transform: 'translate(0, 0) scale(1, 1)', opacity: 1 },
                    { transform: `translate(${dx}px, ${dy}px) scale(${sx}, ${sy})`, opacity: 0.7 }
                ],
                { duration: 280, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
            );
            reverseMorph.finished.then(finishClose, finishClose);
            return;
        }

        const fadeOut = dialog.animate(
            [
                { opacity: 1, transform: 'scale(1)' },
                { opacity: 0, transform: 'scale(0.95)' }
            ],
            { duration: 200, easing: 'ease-in', fill: 'both' }
        );
        fadeOut.finished.then(finishClose, finishClose);
    }

    let pendingEventImageData = null;

    function parseEventDescriptionAndImage(rawDesc) {
        const raw = String(rawDesc || '');
        const match = raw.match(/\[IMAGE:([^\]]+)\]/);
        const imageUrl = match ? match[1].trim() : null;
        const cleanText = raw.replace(/\s*\[IMAGE:[^\]]+\]/g, '').trim();
        return {text: cleanText, imageUrl};
    }

    function getEventCoverImage(ev, parsedImageUrl) {
        if (parsedImageUrl) return parsedImageUrl;
        const text = `${ev?.Title || ''} ${ev?.Event_Type || ''} ${ev?.Description || ''}`.toLowerCase();
        if (/\b(tutor|study|academic|stem|reading|school|education|tuition|homework|workshop)\b/.test(text)) {
            return '/images/gallery/classroom-learning.jpg';
        }
        if (/\b(art|craft|paint|draw|music|creative|culture|cultural)\b/.test(text)) {
            return '/images/gallery/arts-crafts.jpg';
        }
        if (/\b(sport|futsal|football|soccer|badminton|game|tournament|fitness|recreation)\b/.test(text)) {
            return '/images/gallery/sports-futsal.jpg';
        }
        if (/\b(meal|food|cook|dinner|lunch|breakfast|feast|banquet|festival|celebration)\b/.test(text)) {
            return '/images/gallery/shared-meals.jpg';
        }
        if (/\b(farm|outing|garden|nature|park|trip|picnic|camp|outdoor|excursion)\b/.test(text)) {
            return '/images/gallery/farm-outing.jpg';
        }
        const idx = Math.abs(Number(ev?.Event_ID) || 0) % COVER_GALLERY.length;
        return COVER_GALLERY[idx];
    }

    // MySQL stores campus times without an offset. Interpret them in Malaysia.
    function campusTime(raw) {
        if (!raw) return NaN;
        const value = String(raw).trim().replace(' ', 'T');
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return Date.parse(value + 'T00:00:00+08:00');
        return Date.parse(/(Z|[+-]\d{2}:?\d{2})$/i.test(value) ? value : value + '+08:00');
    }

    let scheduleTimer;
    function scheduledEvents(events) {
        clearTimeout(scheduleTimer);
        const now = Date.now();
        let nextChange = Infinity;
        const result = events.map(event => {
            const status = event.Status || 'Upcoming';
            if (!['Upcoming', 'Scheduled', 'Active'].includes(status)) return event;
            const start = campusTime(event.Start_At);
            if (!Number.isFinite(start)) return {...event, Status: 'Unscheduled'};
            const end = campusTime(event.End_At);
            const day = 86400000;
            const offset = 8 * 3600000;
            const finish = end > start ? end : (Math.floor((start + offset) / day) + 1) * day - offset;
            if (now >= finish) return {...event, Status: 'Completed'};
            nextChange = Math.min(nextChange, now < start ? start : finish);
            return {...event, Status: now >= start ? 'Active' : status === 'Scheduled' ? 'Scheduled' : 'Upcoming'};
        });
        if (Number.isFinite(nextChange)) {
            scheduleTimer = setTimeout(window.renderStaffEventsList, Math.min(nextChange - now, 2147483647));
        }
        return result;
    }

    function formatEventSchedule(startRaw, endRaw) {
        const formatOne = raw => {
            if (!raw) return '';
            const dt = new Date(campusTime(raw));
            if (isNaN(dt.getTime())) return String(raw).slice(0, 16);
            return dt.toLocaleString('en-MY', {
                timeZone: 'Asia/Kuala_Lumpur',
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit'
            });
        };
        const startText = formatOne(startRaw);
        const endText = formatOne(endRaw);
        if (!startText) return 'Date not set';
        return endText ? `${startText} to ${endText}` : startText;
    }

    window.handleEventImageSelect = function (inputEl) {
        const file = inputEl?.files?.[0];
        if (!file) return;
        if (!/^image\/(jpeg|jpg|png|webp|gif)$/i.test(file.type)) {
            notify('Please choose a valid JPEG, PNG, WebP, or GIF image.', false);
            inputEl.value = '';
            return;
        }
        if (file.size > 5 * 1024 * 1024) {
            notify('Please choose an image smaller than 5 MB.', false);
            inputEl.value = '';
            return;
        }
        const reader = new FileReader();
        reader.onload = function (ev) {
            pendingEventImageData = ev.target?.result || null;
            const previewImg = document.getElementById('event_image_preview');
            const previewWrap = document.getElementById('event_image_preview_wrap');
            const filenameEl = document.getElementById('event_image_filename');
            const clearBtn = document.getElementById('btn_clear_event_image');
            if (previewImg && pendingEventImageData) previewImg.src = pendingEventImageData;
            if (previewWrap) previewWrap.style.display = 'block';
            if (filenameEl) filenameEl.textContent = file.name;
            if (clearBtn) clearBtn.style.display = 'inline-flex';
        };
        reader.readAsDataURL(file);
    };

    window.clearEventImageSelection = function () {
        pendingEventImageData = null;
        const fileInput = document.getElementById('event_image_input');
        const existingInput = document.getElementById('event_existing_image_url');
        const previewImg = document.getElementById('event_image_preview');
        const previewWrap = document.getElementById('event_image_preview_wrap');
        const filenameEl = document.getElementById('event_image_filename');
        const clearBtn = document.getElementById('btn_clear_event_image');
        if (fileInput) fileInput.value = '';
        if (existingInput) existingInput.value = '';
        if (previewImg) previewImg.src = '';
        if (previewWrap) previewWrap.style.display = 'none';
        if (filenameEl) filenameEl.textContent = 'JPEG, PNG, or WebP photo';
        if (clearBtn) clearBtn.style.display = 'none';
    };

    function setEventTimeLocked(locked) {
        ['event_start_input', 'event_end_input'].forEach(inputId => {
            const input = document.getElementById(inputId);
            if (!input) return;
            input.disabled = locked;
            input.readOnly = locked;
            const card = input.closest('.datetime-picker-card');
            if (card) {
                card.classList.toggle('is-locked', locked);
                card.setAttribute('aria-disabled', locked ? 'true' : 'false');
                const badge = card.querySelector('span');
                if (badge) {
                    badge.textContent = locked ? 'Locked (existing event)' : 'Click to pick';
                }
            }
        });
    }

    window.openEventDateTimePicker = function (inputId) {
        const input = document.getElementById(inputId);
        if (!input || input.disabled || input.readOnly) return;
        input.focus();
        if (typeof input.showPicker === 'function') {
            try {
                input.showPicker();
            } catch (_) {
                input.click();
            }
        } else {
            input.click();
        }
    };

    window.updateEventDateTimeCardDisplay = function (inputId, displayId) {
        const input = document.getElementById(inputId);
        const display = document.getElementById(displayId);
        if (!input || !display) return;
        if (!input.value) {
            display.textContent = inputId.includes('start') ? 'Select start date & time' : 'Select end date & time';
            return;
        }
        const dt = new Date(input.value);
        if (isNaN(dt.getTime())) {
            display.textContent = input.value.replace('T', ' ');
            return;
        }
        display.textContent = dt.toLocaleString('en-MY', {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    };

    window.syncCustomLocationFromOrphanage = function (selectEl) {
        const val = selectEl?.value || '';
        const parts = val.split('|');
        const label = parts[1] || parts[0] || 'HopeHaven Main Campus';
        const locInput = document.getElementById('event_location_input');
        if (locInput) locInput.value = label;
    };

    window.resetStaffEventForm = function () {
        const form = document.getElementById('staff_create_event_form');
        if (!form) return;
        form.reset();
        const editId = document.getElementById('event_edit_id');
        if (editId) editId.value = '';
        setEventTimeLocked(false);
        const startInput = document.getElementById('event_start_input');
        if (startInput) {
            const now = new Date();
            const pad = n => String(n).padStart(2, '0');
            startInput.min = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
            startInput.value = defaultStartDateTime();
        }
        window.updateEventDateTimeCardDisplay('event_start_input', 'event_start_display');
        window.clearEventImageSelection();
        const orphSelect = document.getElementById('event_orphanage_select');
        if (orphSelect) window.syncCustomLocationFromOrphanage(orphSelect);
        const btn = document.getElementById('btn_save_event');
        if (btn) btn.innerHTML = '<i class="fas fa-paper-plane"></i> Publish Event to Homepage';
    };

    function populateCrossDatabaseSelects() {
        const mysql = window.HopeHavenMysqlDatabase?.data || {};
        const sqlsrv = window.HopeHavenSqlsrvWelfare?.data || {};
        const pgsqlInv = window.HopeHavenPgsqlInventory?.data || {};
        const mariadb = window.HopeHavenMariadbDonations?.data || {};
        const children = window.HopeHavenChildStore?.getAll?.() || [];

        // 1. Registered orphanages from the admin directory
        const orphSelect = document.getElementById('event_orphanage_select');
        if (orphSelect) {
            const homesMap = new Map();
            (sqlsrv.orphanage || []).forEach(h => {
                const id = Number(h.Orphanage_Id);
                if (!id) return;
                const label = `${h.Name}${h.Address ? ' (' + h.Address + ')' : ''}`;
                homesMap.set(label.toLowerCase(), {id, label});
            });


            if (!homesMap.size) {
                orphSelect.innerHTML = '<option value="">No registered orphanage available</option>';
            } else {
                const current = orphSelect.value;
                orphSelect.innerHTML = Array.from(homesMap.values()).map(h =>
                    `<option value="${esc(h.id)}|${esc(h.label)}">${esc(h.label)}</option>`
                ).join('');
                if ([...orphSelect.options].some(o => o.value === current)) {
                    orphSelect.value = current;
                } else {
                    window.syncCustomLocationFromOrphanage(orphSelect);
                }
            }
        }

        // 2. Staff Coordinator: show only the logged-in staff/user creating the event
        const staffSelect = document.getElementById('event_staff_select');
        if (staffSelect) {
            const staffList = mysql.staff || [];
            const loggedUserId = Number(document.body?.dataset?.portalUserId || 0);
            const rawUserLabel = String(document.body?.dataset?.portalUserName || 'On-Duty Staff').trim();
            const cleanUserName = rawUserLabel.replace(/\s*\([^)]+\)\s*$/, '').trim();
            const matched = staffList.find(s =>
                (loggedUserId > 0 && Number(s.User_Id) === loggedUserId)
                || (cleanUserName && String(s.Name || '').trim().toLowerCase() === cleanUserName.toLowerCase())
            );

            if (matched) {
                staffSelect.innerHTML = `<option value="${esc(matched.Staff_Id)}" data-name="${esc(matched.Name)}" selected>${esc(matched.Name)} (${esc(matched.Position || 'Staff')})</option>`;
                staffSelect.value = String(matched.Staff_Id);
            } else {
                staffSelect.innerHTML = `<option value="" data-name="${esc(cleanUserName || rawUserLabel)}" selected>${esc(cleanUserName || rawUserLabel)}</option>`;
                staffSelect.value = '';
            }
        }

        // 3. Volunteers from MySQL (orphanage_system)
        const volSelect = document.getElementById('event_volunteer_select');
        if (volSelect) {
            const volList = mysql.volunteer || [];
            const current = volSelect.value;
            volSelect.innerHTML = `<option value="">Open for all volunteers</option>` +
                volList.map(v =>
                    `<option value="${esc(v.Volunteer_Id)}" data-name="${esc(v.Name)}">${esc(v.Name)}${v.Email ? ' (' + esc(v.Email) + ')' : ''}</option>`
                ).join('');
            if ([...volSelect.options].some(o => o.value === current)) volSelect.value = current;
        }

        // 4. Children from Local PostgreSQL (postgres)
        const childSelect = document.getElementById('event_child_select');
        if (childSelect) {
            const current = childSelect.value;
            childSelect.innerHTML = `<option value="All Resident Children">All Resident Children (${children.length} ${children.length === 1 ? 'Child' : 'Children'})</option>` +
                children.map(c =>
                    `<option value="${esc(c.name)} (${esc(c.dorm || 'Resident')})">${esc(c.name)} (${esc(c.id)} · ${esc(c.dorm || 'Ward')})</option>`
                ).join('');
            if ([...childSelect.options].some(o => o.value === current)) childSelect.value = current;
        }

        // 5. Donors from MariaDB (iowrms_db)
        const donorSelect = document.getElementById('event_donor_select');
        if (donorSelect) {
            const donors = mariadb.donor || [];
            const current = donorSelect.value;
            donorSelect.innerHTML = `<option value="">HopeHaven Community Fund</option>` +
                donors.map(d =>
                    `<option value="${esc(d.Donor_name)}">${esc(d.Donor_name)}${d.Email ? ' (' + esc(d.Email) + ')' : ''}</option>`
                ).join('');
            if ([...donorSelect.options].some(o => o.value === current)) donorSelect.value = current;
        }

        // 6. Supplies from Remote PostgreSQL (workshop2_izzah) & SQL Server (QUERY_DB)
        const supplySelect = document.getElementById('event_supply_select');
        if (supplySelect) {
            const items = [];
            (pgsqlInv.inventory || []).forEach(i => items.push(`${i.name} (${i.quantity} in stock)`));
            (sqlsrv.inventory || []).forEach(i => items.push(`${i.Name} (${i.Quantity} in stock)`));
            const current = supplySelect.value;
            supplySelect.innerHTML = `<option value="">No specific inventory item required</option>` +
                items.map(label => `<option value="${esc(label)}">${esc(label)}</option>`).join('');
            if ([...supplySelect.options].some(o => o.value === current)) supplySelect.value = current;
        }

        // Update Connected Resources KPI Card
        const totalResources =
            (children.length || 0) +
            ((mysql.staff || []).length) +
            ((mysql.volunteer || []).length) +
            ((mariadb.donor || []).length) +
            ((pgsqlInv.inventory || []).length) +
            ((sqlsrv.orphanage || []).length);

        const resVal = document.getElementById('kpi_events_resources');
        const resSub = document.getElementById('kpi_events_resources_sub');
        if (resVal) resVal.textContent = `${totalResources} Records`;
        if (resSub) {
            resSub.textContent = `${children.length} children · ${(mysql.staff || []).length} staff · ${(mysql.volunteer || []).length} volunteers · ${(mariadb.donor || []).length} donors`;
        }
    }

    window.editStaffEvent = function (eventId) {
        const events = window.HopeHavenMysqlDatabase?.data?.event || [];
        const ev = events.find(e => Number(e.Event_ID) === Number(eventId));
        if (!ev) return;

        const parsedDesc = parseEventDescriptionAndImage(ev.Description);
        document.getElementById('event_edit_id').value = String(ev.Event_ID);
        document.getElementById('event_title_input').value = ev.Title || '';
        document.getElementById('event_location_input').value = ev.Location || 'HopeHaven Main Campus';
        document.getElementById('event_capacity_input').value = ev.Capacity || 30;
        document.getElementById('event_description_input').value = parsedDesc.text || '';

        window.clearEventImageSelection();
        if (parsedDesc.imageUrl) {
            const existingInput = document.getElementById('event_existing_image_url');
            const previewImg = document.getElementById('event_image_preview');
            const previewWrap = document.getElementById('event_image_preview_wrap');
            const filenameEl = document.getElementById('event_image_filename');
            const clearBtn = document.getElementById('btn_clear_event_image');
            if (existingInput) existingInput.value = parsedDesc.imageUrl;
            if (previewImg) previewImg.src = parsedDesc.imageUrl;
            if (previewWrap) previewWrap.style.display = 'block';
            if (filenameEl) filenameEl.textContent = 'Current event image';
            if (clearBtn) clearBtn.style.display = 'inline-flex';
        }

        const typeSelect = document.getElementById('event_type_select');
        if (typeSelect && ev.Event_Type) {
            if (![...typeSelect.options].some(o => o.value === ev.Event_Type)) {
                const opt = document.createElement('option');
                opt.value = ev.Event_Type;
                opt.textContent = ev.Event_Type;
                typeSelect.appendChild(opt);
            }
            typeSelect.value = ev.Event_Type;
        }

        const statusSelect = document.getElementById('event_status_select');
        if (statusSelect && ev.Status) statusSelect.value = ev.Status;

        const orphSelect = document.getElementById('event_orphanage_select');
        if (orphSelect && ev.Orphanage_ID) {
            const matchOpt = [...orphSelect.options].find(o => o.value.startsWith(`${ev.Orphanage_ID}|`));
            if (matchOpt) orphSelect.value = matchOpt.value;
        }

        const startInput = document.getElementById('event_start_input');
        const endInput = document.getElementById('event_end_input');
        if (startInput) startInput.value = ev.Start_At ? String(ev.Start_At).replace(' ', 'T').slice(0, 16) : '';
        if (endInput) endInput.value = ev.End_At ? String(ev.End_At).replace(' ', 'T').slice(0, 16) : '';
        window.updateEventDateTimeCardDisplay('event_start_input', 'event_start_display');
        window.updateEventDateTimeCardDisplay('event_end_input', 'event_end_display');
        setEventTimeLocked(true);

        const btn = document.getElementById('btn_save_event');
        if (btn) btn.innerHTML = `<i class="fas fa-save"></i> Update Event #${ev.Event_ID}`;
        document.getElementById('event_title_input')?.focus();
    };

    window.renderStaffEventsList = function () {
        const container = document.getElementById('staff_events_list_container');
        if (!container) return;

        if (window.HopeHavenMysqlDatabase && !window.HopeHavenMysqlDatabase.loaded) {
            container.innerHTML = `<div class="portal-card">${window.HopeHavenLoader ? window.HopeHavenLoader.inlineHtml('Loading campus events…') : '<div style="padding:32px;text-align:center;color:#64748b;">Loading campus events…</div>'}</div>`;
            return;
        }

        const mysql = window.HopeHavenMysqlDatabase?.data || {};
        const sqlsrv = window.HopeHavenSqlsrvWelfare?.data || {};
        const events = scheduledEvents(mysql.event || []);
        const regs = mysql['event-registration'] || [];
        const volunteers = mysql.volunteer || [];
        const homes = sqlsrv.orphanage || [];

        const search = (document.getElementById('staff_event_search')?.value || '').toLowerCase().trim();
        const statusFilter = document.getElementById('staff_event_status_filter')?.value || 'all';

        const upcoming = events.filter(e => e.Status === 'Upcoming' || e.Status === 'Scheduled');
        const upcomingIds = new Set(upcoming.map(e => Number(e.Event_ID)));
        const setEl = (id, text) => { const el = document.getElementById(id); if (el) el.textContent = text; };
        setEl('kpi_events_total', `${events.length} Events`);
        setEl('kpi_events_upcoming', `${upcoming.length} Upcoming`);
        setEl('kpi_events_registrations', `${regs.filter(r => upcomingIds.has(Number(r.Event_Id))).length} Assigned`);

        const filtered = events.filter(e => {
            const matchesStatus = statusFilter === 'all' || (statusFilter === 'Upcoming'
                ? upcomingIds.has(Number(e.Event_ID))
                : e.Status === statusFilter);
            const textBlob = [e.Title, e.Description, e.Event_Type, e.Location, e.Status].join(' ').toLowerCase();
            return matchesStatus && (!search || textBlob.includes(search));
        });

        const isStaffView = Boolean(document.getElementById('staff_create_event_form'));
        if (filtered.length === 0) {
            container.innerHTML = `
                <div class="portal-card" style="padding: 40px; text-align: center; color: #94a3b8;">
                    <i class="fas fa-calendar-xmark" style="font-size: 32px; margin-bottom: 12px; color: #cbd5e1;"></i>
                    <h4 style="font-size: 15px; color: #475569; margin-bottom: 4px;">No events found</h4>
                    <p style="font-size: 12.5px; margin: 0;">${isStaffView ? 'Use the form on the left to publish a new event to the homepage.' : 'No campus events have been created by staff yet.'}</p>
                </div>
            `;
            return;
        }

        const cardEntries = filtered.map(ev => {
            const evRegs = regs.filter(r => Number(r.Event_Id) === Number(ev.Event_ID));
            const volNames = evRegs.map(r => {
                const v = volunteers.find(vol => Number(vol.Volunteer_Id) === Number(r.Volunteer_Id));
                return v ? v.Name : `Volunteer #${r.Volunteer_Id}`;
            });
            const home = ev.Orphanage_ID ? homes.find(h => Number(h.Orphanage_Id) === Number(ev.Orphanage_ID)) : null;
            return {ev, evRegs, volNames, home};
        });

        container.innerHTML = cardEntries.map(({ev, evRegs, volNames, home}) => {
            const status = ev.Status || 'Upcoming';
            const statusClass = status === 'Completed' ? 'status-pending-admin' : 'status-approved-admin';
            const parsedDesc = parseEventDescriptionAndImage(ev.Description);
            const coverSrc = getEventCoverImage(ev, parsedDesc.imageUrl);
            const scheduleText = formatEventSchedule(ev.Start_At, ev.End_At);

            if (!isStaffView) {
                return `
                    <article class="staff-event-card is-admin-expandable" data-admin-event-id="${esc(ev.Event_ID)}" role="button" tabindex="0" aria-label="Open details for ${esc(ev.Title || 'Campus Event')}">
                        <div class="staff-event-card-media">
                            <img src="${esc(coverSrc)}" alt="${esc(ev.Title || 'Campus Event')}">
                            <div class="staff-event-card-badges">
                                <span class="staff-event-id-badge">EVT-${String(ev.Event_ID).padStart(3, '0')}</span>
                                <span class="req-status-pill ${statusClass}">
                                    <i class="fas fa-bullhorn" aria-hidden="true"></i> ${esc(status)}
                                </span>
                            </div>
                        </div>
                        <div class="staff-event-card-body">
                            <div class="staff-event-category">
                                <i class="fas fa-tag" aria-hidden="true"></i> ${esc(ev.Event_Type || 'Community Care')}
                            </div>
                            <h3 class="staff-event-title admin-event-card-title">${esc(ev.Title || 'Campus Event')}</h3>
                            <dl class="staff-event-meta-grid">
                                <div class="staff-event-meta-item is-location">
                                    <dt><i class="fas fa-location-dot" aria-hidden="true"></i> Location</dt>
                                    <dd>${esc(ev.Location || (home ? home.Name : 'HopeHaven Campus'))}</dd>
                                </div>
                                <div class="staff-event-meta-item">
                                    <dt><i class="fas fa-clock" aria-hidden="true"></i> Schedule</dt>
                                    <dd>${esc(scheduleText)}</dd>
                                </div>
                                <div class="staff-event-meta-item">
                                    <dt><i class="fas fa-users" aria-hidden="true"></i> Capacity</dt>
                                    <dd>${evRegs.length} / ${esc(ev.Capacity || 30)} Joined</dd>
                                </div>
                            </dl>
                        </div>
                        <footer class="staff-event-card-footer">
                            <span class="staff-event-footer-id"><i class="fas fa-calendar" aria-hidden="true"></i> Event #${esc(ev.Event_ID)}</span>
                            <span class="admin-event-expand-hint">View details <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></span>
                        </footer>
                    </article>
                `;
            }

            return `
                <article class="staff-event-card">
                    <div class="staff-event-card-media">
                        <img src="${esc(coverSrc)}" alt="${esc(ev.Title || 'Campus Event')}">
                        <div class="staff-event-card-badges">
                            <span class="staff-event-id-badge">EVT-${String(ev.Event_ID).padStart(3, '0')}</span>
                            <span class="req-status-pill ${statusClass}">
                                <i class="fas fa-bullhorn" aria-hidden="true"></i> ${esc(status)}
                            </span>
                        </div>
                    </div>
                    <div class="staff-event-card-body">
                        <div class="staff-event-category">
                            <i class="fas fa-tag" aria-hidden="true"></i> ${esc(ev.Event_Type || 'Community Care')}
                        </div>
                        <h3 class="staff-event-title">${esc(ev.Title || 'Campus Event')}</h3>
                        <dl class="staff-event-meta-grid">
                            <div class="staff-event-meta-item is-location">
                                <dt><i class="fas fa-location-dot" aria-hidden="true"></i> Location</dt>
                                <dd>${esc(ev.Location || (home ? home.Name : 'HopeHaven Campus'))}</dd>
                            </div>
                            <div class="staff-event-meta-item">
                                <dt><i class="fas fa-clock" aria-hidden="true"></i> Schedule</dt>
                                <dd>${esc(scheduleText)}</dd>
                            </div>
                            <div class="staff-event-meta-item">
                                <dt><i class="fas fa-users" aria-hidden="true"></i> Capacity</dt>
                                <dd>${evRegs.length} / ${esc(ev.Capacity || 30)} Joined</dd>
                            </div>
                        </dl>
                        <div class="staff-event-desc-wrap">
                            <h4>Public Homepage Description</h4>
                            <p class="staff-event-desc">${esc(parsedDesc.text || 'Join our campus event for resident children and community volunteers.')}</p>
                        </div>
                        <div class="staff-event-volunteers">
                            ${volNames.length
                                ? volNames.map(n => `<span class="staff-event-vol-pill"><i class="fas fa-user-check" aria-hidden="true"></i> ${esc(n)}</span>`).join('')
                                : `<span class="staff-event-open-pill">Open for volunteer signups on Homepage</span>`
                            }
                        </div>
                    </div>
                    <footer class="staff-event-card-footer">
                        <span class="staff-event-footer-id"><i class="fas fa-calendar" aria-hidden="true"></i> Event #${esc(ev.Event_ID)}</span>
                        <div class="staff-event-footer-actions">
                            <button type="button" class="btn-outline btn-sm staff-event-action-btn" onclick="editStaffEvent(${Number(ev.Event_ID)})">
                                <i class="fas fa-pen" aria-hidden="true"></i> Edit
                            </button>
                        </div>
                    </footer>
                </article>
            `;
        }).join('');

        if (!isStaffView) {
            container.querySelectorAll('.staff-event-card.is-admin-expandable[data-admin-event-id]').forEach((cardEl, index) => {
                const entry = cardEntries[index];
                if (!entry) return;
                const open = () => openAdminEventModal(cardEl, entry.ev, entry.evRegs, entry.volNames, entry.home);
                cardEl.addEventListener('click', open);
                cardEl.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        open();
                    }
                });
            });
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (!document.getElementById('staff_events_list_container')) return;
        const form = document.getElementById('staff_create_event_form');

        if (form) {
            window.resetStaffEventForm();
        }
        populateCrossDatabaseSelects();
        window.renderStaffEventsList();

        // Re-populate whenever any of the 5 database snapshots finish loading
        ['mysql-staff-volunteer-loaded', 'sqlsrv-welfare-loaded', 'pgsql-inventory-loaded', 'mariadb-donations-loaded', 'care-data-loaded'].forEach(evtName => {
            document.addEventListener(evtName, () => {
                populateCrossDatabaseSelects();
                window.renderStaffEventsList();
            });
        });

        window.HopeHavenMysqlDatabase?.ready?.catch(() => {
            const setEl = (id, text) => { const el = document.getElementById(id); if (el) el.textContent = text; };
            setEl('kpi_events_total', '0 Events');
            setEl('kpi_events_upcoming', '0 Upcoming');
            setEl('kpi_events_registrations', '0 Assigned');
        });

        if (window.HopeHavenSync) {
            window.HopeHavenSync.subscribe('hopehaven_children_registry_v2', () => {
                populateCrossDatabaseSelects();
            });
        }

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                window.HopeHavenMysqlDatabase?.refresh?.().catch(() => {});
            }
        });

        if (!form) return;

        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (form.dataset.saving) return;

            const editId = document.getElementById('event_edit_id')?.value || '';
            const title = document.getElementById('event_title_input')?.value?.trim() || '';
            const eventType = document.getElementById('event_type_select')?.value || 'Community Care';
            const status = document.getElementById('event_status_select')?.value || 'Upcoming';
            const startAt = document.getElementById('event_start_input')?.value || '';
            const endAt = '';
            if (!editId && startAt) {
                const startMs = new Date(startAt).getTime();
                if (!Number.isNaN(startMs) && startMs < Date.now() - 60000) {
                    notify('Start date & time cannot be in the past.', false);
                    return;
                }
            }
            const location = document.getElementById('event_location_input')?.value?.trim() || 'HopeHaven Campus';
            const capacity = parseInt(document.getElementById('event_capacity_input')?.value, 10) || 30;
            const rawDesc = document.getElementById('event_description_input')?.value?.trim() || '';

            const orphVal = document.getElementById('event_orphanage_select')?.value || '';
            const orphanageId = Number(orphVal.split('|')[0]);
            if (!orphanageId) return notify('Select a registered orphanage.', false);

            const staffSelect = document.getElementById('event_staff_select');
            const staffId = staffSelect?.value ? parseInt(staffSelect.value, 10) : null;
            const staffName = staffSelect?.options[staffSelect.selectedIndex]?.dataset?.name || (document.body?.dataset?.portalUserName || 'Staff');

            const volSelect = document.getElementById('event_volunteer_select');
            const volunteerId = volSelect?.value ? parseInt(volSelect.value, 10) : null;

            const childGroup = document.getElementById('event_child_select')?.value || '';
            const sponsorDonor = document.getElementById('event_donor_select')?.value || '';
            const supplyItem = document.getElementById('event_supply_select')?.value || '';

            // Enrich description with cross-database context if selected
            const metaTags = [];
            if (childGroup) metaTags.push(`Participants: ${childGroup}`);
            if (sponsorDonor) metaTags.push(`Sponsor: ${sponsorDonor}`);
            if (supplyItem) metaTags.push(`Supplies: ${supplyItem.split(' (')[0]}`);
            if (staffName) metaTags.push(`Coordinator: ${staffName}`);

            let finalDescription = rawDesc;
            if (metaTags.length > 0 && !rawDesc.includes('Participants:')) {
                finalDescription = `${rawDesc} (${metaTags.join(' · ')})`;
            }

            const sqlUsers = window.HopeHavenSqlsrvWelfare?.data?.user || [];
            const staffUser = sqlUsers.find(u => String(u.Role || '').toLowerCase() === 'staff') || sqlUsers[0];
            const userId = staffUser ? Number(staffUser.User_Id) : 2;

            form.dataset.saving = 'true';
            const btn = document.getElementById('btn_save_event');
            if (btn) btn.disabled = true;

            try {
                const existingImageUrl = document.getElementById('event_existing_image_url')?.value || null;
                // 1. Save Event + Volunteer Registration + Staff Duty in MySQL (orphanage_system)
                const res = await window.HopeHavenMysqlDatabase.save('event', {
                    ...(editId ? {Event_ID: Number(editId)} : {}),
                    Title: title,
                    Description: finalDescription,
                    Event_Type: eventType,
                    Location: location,
                    ...(!editId ? {
                        Start_At: startAt || null,
                        End_At: endAt || null
                    } : {}),
                    Capacity: capacity,
                    Status: status,
                    Orphanage_ID: orphanageId,
                    User_Id: userId,
                    ...(pendingEventImageData ? {Image_Data: pendingEventImageData} : {}),
                    ...(!pendingEventImageData && existingImageUrl ? {Image_Url: existingImageUrl} : {}),
                    ...(staffId ? {Staff_Id: staffId} : {Staff_Name: staffName}),
                    ...(volunteerId ? {Volunteer_Id: volunteerId} : {})
                });

                // 2. Log Notification in SQL Server (QUERY_DB) so topbar bell updates across portals
                if (window.HopeHavenSqlsrvWelfare) {
                    window.HopeHavenSqlsrvWelfare.save('notification', {
                        Message: `New Homepage Event Published: "${title}" at ${location} (${startAt ? startAt.replace('T', ' ') : 'Upcoming'})`.slice(0, 500),
                        Status: 'Unread',
                        User_Id: userId
                    }).then(() => window.HopeHavenSqlsrvWelfare.refresh()).catch(() => {});
                }

                window.resetStaffEventForm();
                broadcastMysqlSync();
                await window.HopeHavenMysqlDatabase.refresh();
                window.renderStaffEventsList();

                notify(`Event "${res.record?.Title || title}" published on the Homepage.`, true);
            } catch (err) {
                notify(err.message, false);
            } finally {
                delete form.dataset.saving;
                if (btn) btn.disabled = false;
            }
        });
    });
})();
