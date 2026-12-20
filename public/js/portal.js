// HopeHaven Orphanage Sanctuary - Portal Interactive Logic (HTML/CSS/JS)

$(document).ready(function() {
    // Center control columns and their headings, including newly synced rows.
    function alignTableControls(table) {
        if (!table.tHead || !table.tHead.rows.length) return;
        const headers = [...table.tHead.rows[table.tHead.rows.length - 1].cells];
        const rows = [...table.tBodies].flatMap(body => [...body.rows]);
        headers.forEach(function(header, index) {
            if (header.colSpan !== 1) return;
            const cells = rows.map(row => row.cells[index]).filter(cell => cell && cell.colSpan === 1);
            const controls = header.classList.contains('action-column') || cells.some(cell => cell.querySelector('button,a[class*="btn"],input[type="checkbox"]'));
            header.classList.toggle('table-control-column', controls);
            cells.forEach(function(cell) {
                cell.classList.toggle('table-control-column', controls);
                if (controls) [...cell.children].forEach(function(child) {
                    if (child.tagName === 'DIV' && getComputedStyle(child).display === 'flex') child.classList.add('table-control-group');
                });
            });
        });
    }
    const tableArea = document.querySelector('.portal-content');
    if (tableArea) {
        tableArea.querySelectorAll('table').forEach(alignTableControls);
        const changedTables = new Set();
        let alignmentFrame;
        new MutationObserver(function(changes) {
            changes.forEach(function(change) {
                const table = change.target.closest?.('table');
                if (table) changedTables.add(table);
                change.addedNodes.forEach(function(node) {
                    if (node.nodeType !== 1) return;
                    if (node.matches('table')) changedTables.add(node);
                    node.querySelectorAll('table').forEach(table => changedTables.add(table));
                });
            });
            if (changedTables.size && !alignmentFrame) alignmentFrame = requestAnimationFrame(function() {
                alignmentFrame = null;
                changedTables.forEach(table => { if (table.isConnected) alignTableControls(table); });
                changedTables.clear();
            });
        }).observe(tableArea, {childList:true,subtree:true});
    }
    document.querySelectorAll('.form-group,.staff-field-group').forEach(function(group) {
        const label=group.querySelector('label'), field=group.querySelector('input[id],select[id],textarea[id]');
        if(label && field && !label.htmlFor) label.htmlFor=field.id;
    });
    // Director dialogs share one accessible overlay behavior on every page.
    const dialogTriggers = new WeakMap();
    document.querySelectorAll('.director-modal-overlay').forEach(function(overlay, index) {
        const heading = overlay.querySelector('h3');
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-hidden', overlay.classList.contains('active') ? 'false' : 'true');
        overlay.setAttribute('tabindex', '-1');
        if (heading) { heading.id = heading.id || 'care-dialog-heading-' + index; overlay.setAttribute('aria-labelledby', heading.id); }
        overlay.querySelectorAll('.director-modal-close').forEach(button => button.setAttribute('aria-label', 'Close dialog'));
        new MutationObserver(function() {
            const open = overlay.classList.contains('active');
            overlay.setAttribute('aria-hidden', open ? 'false' : 'true');
            document.body.classList.toggle('has-care-dialog', !!document.querySelector('.director-modal-overlay.active'));
            if (open) {
                dialogTriggers.set(overlay, document.activeElement);
                (overlay.querySelector('button,input,select,textarea,[tabindex="0"]') || overlay).focus();
            } else dialogTriggers.get(overlay)?.focus?.({preventScroll:true});
        }).observe(overlay, {attributes:true, attributeFilter:['class']});
        overlay.addEventListener('click', event => { if (event.target === overlay) overlay.classList.remove('active'); });
    });
    document.addEventListener('keydown', function(event) {
        const open = [...document.querySelectorAll('.director-modal-overlay.active')].at(-1);
        if (!open) return;
        if (event.key === 'Escape') { open.classList.remove('active'); return; }
        if (event.key !== 'Tab') return;
        const fields = [...open.querySelectorAll('button,input,select,textarea,a[href],[tabindex="0"]')].filter(field => !field.disabled && field.getClientRects().length);
        const first = fields[0], last = fields.at(-1);
        if (!first) { event.preventDefault(); open.focus(); }
        else if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    // 1. Sidebar Toggle Switch (Mobile Drawer + Desktop Collapse)
    const isMobileViewport = () => window.matchMedia("(max-width: 992px)").matches;
    const syncSidebarToggleState = () => {
        const toggleInput = document.getElementById("sidebar_burger_toggle");
        if (!toggleInput) return;
        if (isMobileViewport()) {
            const isOpen = $(".portal-sidebar").hasClass("open");
            toggleInput.checked = isOpen;
            toggleInput.setAttribute("aria-expanded", isOpen ? "true" : "false");
        } else {
            const isCollapsed = $("body").hasClass("sidebar-collapsed");
            toggleInput.checked = isCollapsed;
            toggleInput.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
        }
    };

    $("#sidebar_burger_toggle").on("change", function() {
        if (isMobileViewport()) {
            $(".portal-sidebar").toggleClass("open", this.checked);
            $(this).attr("aria-expanded", this.checked ? "true" : "false");
        } else {
            $("body").toggleClass("sidebar-collapsed", this.checked);
            $(this).attr("aria-expanded", this.checked ? "false" : "true");
        }
    });

    $(document).on("click", function(e) {
        if (isMobileViewport() && !$(e.target).closest(".portal-sidebar, #mobile_sidebar_toggle").length) {
            $(".portal-sidebar").removeClass("open");
            $("#sidebar_burger_toggle").prop("checked", false).attr("aria-expanded", "false");
        }
    });

    $(document).on("keydown", function(e) {
        if (e.key === "Escape" && isMobileViewport() && $(".portal-sidebar").hasClass("open")) {
            $(".portal-sidebar").removeClass("open");
            $("#sidebar_burger_toggle").prop("checked", false).attr("aria-expanded", "false").trigger("focus");
        }
    });

    $(window).on("resize", syncSidebarToggleState);
    syncSidebarToggleState();

    // 2. Generic Tab Switching Logic
    $(".tab-btn[data-tab]").on("click", function() {
        var targetTab = $(this).data("tab");
        var container = $(this).closest(".portal-content");
        
        container.find(".tab-btn").removeClass("active");
        $(this).addClass("active");

        container.find(".tab-pane").hide();
        $("#" + targetTab).fadeIn(200);
    });

    // 3. Table and Card Search Filtering
    $(".search-input[data-search-target]").on("keyup", function() {
        var value = $(this).val().toLowerCase();
        var targetSelector = $(this).data("search-target");

        $(targetSelector).filter(function() {
            var text = $(this).text().toLowerCase();
            $(this).toggle(text.indexOf(value) > -1);
        });
    });

    // 4. Dropdown Category Filtering
    $(".category-filter").on("change", function() {
        var selected = $(this).val();
        var targetRows = $(this).data("filter-target");

        if (selected === "All") {
            $(targetRows).show();
        } else {
            $(targetRows).each(function() {
                var category = $(this).data("category");
                if (category === selected) {
                    $(this).show();
                } else {
                    $(this).hide();
                }
            });
        }
    });

    // 5. Close modal on genuine backdrop click (not drag-select release) or ESC
    let backdropMouseDownTarget = null;
    $(".portal-modal-backdrop").on("mousedown", function(e) {
        backdropMouseDownTarget = e.target;
    }).on("click", function(e) {
        if (backdropMouseDownTarget === this && e.target === this) {
            $(this).fadeOut(150);
        }
        backdropMouseDownTarget = null;
    });

    $(document).on("keydown", function(e) {
        if (e.key === "Escape") {
            $(".portal-modal-backdrop,.staff-duty-modal-backdrop,.modal-voucher-backdrop").fadeOut(150);
        }
    });
});

// Modal Helpers
function openModal(id) {
    $("#" + id).css("display", "flex").hide().fadeIn(200);
}

function closeModal(id) {
    $("#" + id).fadeOut(150);
}

// Modern Toast & Notification System
function showPortalToast(message, isSuccess, title, meta) {
    if (typeof isSuccess === 'string') {
        return showPrettyNotification({
            message: message,
            type: isSuccess === 'error' ? 'danger' : isSuccess,
            title: title,
            meta: meta
        });
    }
    if (
        isSuccess === false &&
        typeof message === 'string' &&
        /host\.docker\.internal|pg_hba\.conf|SQLSTATE\[08006\]/i.test(message)
    ) {
        return;
    }

    var toast = $("#portal_toast");
    if (!toast.length) {
        $("body").append('<div id="portal_toast"></div>');
        toast = $("#portal_toast");
    }

    var type = isSuccess === false ? 'danger' : 'success';
    var iconHtml = isSuccess === false 
        ? '<i class="fas fa-exclamation-triangle"></i>' 
        : '<i class="fas fa-check-circle"></i>';

    var displayTitle = title || (isSuccess === false ? 'Action Alert' : 'Duty Action Completed');
    var displayMeta = meta || 'Just now · Orphanage Management';

    var borderColor = isSuccess === false ? '#ef4444' : '#10b981';

    toast.css('border-left-color', borderColor);
    toast.html(`
        <div class="toast-icon-wrap ${type}">
            ${iconHtml}
        </div>
        <div class="toast-body">
            <div class="toast-title">
                <span>${displayTitle}</span>
                <button class="toast-close-btn" onclick="$('#portal_toast').fadeOut(200);">&times;</button>
            </div>
            <div class="toast-desc">${window.HopeHavenSync.escape(message)}</div>
            <div class="toast-meta"><i class="fas fa-clock"></i> ${displayMeta}</div>
        </div>
        <div class="toast-progress-bar" style="background: ${borderColor};"></div>
    `);

    toast.stop(true, true).css("display", "flex").hide().fadeIn(250);

    // Clear previous timeout if any
    if (window.portalToastTimer) {
        clearTimeout(window.portalToastTimer);
    }

    window.portalToastTimer = setTimeout(function() {
        toast.fadeOut(350);
    }, 4200);
}

// Dedicated Pretty Notification Helper with custom types
function showPrettyNotification(options) {
    if (
        options &&
        typeof options.message === 'string' &&
        /host\.docker\.internal|pg_hba\.conf|SQLSTATE\[08006\]/i.test(options.message)
    ) {
        return;
    }

    var toast = $("#portal_toast");
    if (!toast.length) {
        $("body").append('<div id="portal_toast"></div>');
        toast = $("#portal_toast");
    }

    var type = options.type || 'success'; // success, clinical, warning, danger, info
    var iconMap = {
        'success': '<i class="fas fa-check-circle"></i>',
        'clinical': '<i class="fas fa-stethoscope"></i>',
        'warning': '<i class="fas fa-bell"></i>',
        'danger': '<i class="fas fa-exclamation-triangle"></i>',
        'info': '<i class="fas fa-info-circle"></i>'
    };

    var borderMap = {
        'success': '#10b981',
        'clinical': '#8b5cf6',
        'warning': '#f59e0b',
        'danger': '#ef4444',
        'info': '#3b82f6'
    };

    var borderColor = borderMap[type] || '#10b981';
    var iconHtml = options.icon ? `<i class="${options.icon}"></i>` : (iconMap[type] || iconMap.success);

    toast.css('border-left-color', borderColor);
    toast.html(`
        <div class="toast-icon-wrap ${type}">
            ${iconHtml}
        </div>
        <div class="toast-body">
            <div class="toast-title">
                <span>${options.title || 'Duty Alert'}</span>
                <button class="toast-close-btn" onclick="$('#portal_toast').fadeOut(200);">&times;</button>
            </div>
            <div class="toast-desc">${window.HopeHavenSync.escape(options.message)}</div>
            <div class="toast-meta"><i class="fas fa-clock"></i> ${options.meta || 'Just now · Duty Staff Log'}</div>
        </div>
        <div class="toast-progress-bar" style="background: ${borderColor};"></div>
    `);

    toast.stop(true, true).css("display", "flex").hide().fadeIn(250);

    if (window.portalToastTimer) {
        clearTimeout(window.portalToastTimer);
    }

    window.portalToastTimer = setTimeout(function() {
        toast.fadeOut(350);
    }, 4200);
}

// Topbar Notifications Dropdown Logic
function toggleNotificationsDropdown(e) {
    if (e) e.stopPropagation();
    $("#notifications_dropdown").fadeToggle(180);
}

function markAllNotificationsRead(e) {
    if (e) e.stopPropagation();
    $(".notif-item").removeClass("unread");
    $("#topbar_bell_count").fadeOut(200);
    $("#dropdown_unread_badge").text("0 New").css("background", "#f1f5f9");
    showPortalToast("All duty notifications marked as read.", true, "Notifications Cleared", "Just now · Topbar");
}

function handleNotificationClick(title, details) {
    $("#notifications_dropdown").fadeOut(150);
    showPrettyNotification({
        title: title,
        message: details,
        type: 'info',
        meta: 'Viewing duty bulletin'
    });
}

// Click outside to close notifications dropdown
$(document).on("click", function(e) {
    if (!$(e.target).closest(".topbar-notifications-wrap").length) {
        $("#notifications_dropdown").fadeOut(150);
    }
});

// Subsystem 1: Role-Based Access Control Simulation (Child Welfare)
function simulateRole(roleName, element) {
    $(".role-pill").removeClass("active");
    $(element).addClass("active");

    $("#current_role_badge").text(roleName);

    if (roleName === "Educator") {
        $(".confidential-dossier").html(`
            <div style="background: rgba(245, 158, 11, 0.1); border: 1px dashed #f59e0b; padding: 12px; border-radius: 8px; color: #b45309; font-size: 12px; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-lock"></i>
                <span><strong>Confidential Clinical Record Redacted:</strong> Educational credentials active. Intake trauma & psychiatric evaluations are restricted to Social Workers & Clinic Officers.</span>
            </div>
        `);
        showPortalToast("Switched to Educator clearance. Clinical trauma notes masked.", true);
    } else if (roleName === "Clinic Nurse") {
        $(".confidential-dossier").html(`
            <div style="background: rgba(59, 130, 246, 0.08); border: 1px solid #93c5fd; padding: 12px; border-radius: 8px; color: #1d4ed8; font-size: 12px;">
                <i class="fas fa-notes-medical"></i> <strong>Medical PDF Clear:</strong> Immunization schedule, prescription allergies, and growth records fully unlocked.
            </div>
        `);
        showPortalToast("Switched to Clinic Nurse mode. Medical records unlocked.", true);
    } else if (roleName === "Staff Caregiver") {
        $(".confidential-dossier").html(`
            <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid #86efac; padding: 12px; border-radius: 8px; color: #166534; font-size: 12px;">
                <i class="fas fa-user-check"></i> <strong>Staff Duty Clearance Active:</strong> Nurse Mary authorized to insert child records, key in term examination papers, and document daily medical conditions.
            </div>
        `);
        showPortalToast("Active clearance: Staff Caregiver (Nurse Mary). Full entry enabled.", true);
    } else {
        // Social Worker / Administrator
        $(".confidential-dossier").html(`
            <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid #86efac; padding: 12px; border-radius: 8px; color: #166534; font-size: 12px;">
                <i class="fas fa-shield-alt"></i> <strong>Full Case Clearance:</strong> Intake trauma baselines, court guardianship certificates, and psychiatric evaluations visible.
            </div>
        `);
        showPortalToast("Role updated to " + roleName + ". Full clearance active.", true);
    }
}

// Subsystem 2: Quick Record Stock Movement
function handleStockReceiptSubmit(event) {
    event.preventDefault();
    var itemName = $("#receipt_item_select option:selected").text();
    var qty = $("#receipt_qty_input").val();
    var supplier = $("#receipt_supplier_input").val() || "Verified Merchant";

    var newRow = `
        <tr>
            <td><span class="badge badge-success"><i class="fas fa-arrow-down"></i> Receipt</span></td>
            <td style="font-family: monospace; font-weight: 600;">REC-2026-${Math.floor(100 + Math.random() * 900)}</td>
            <td><strong>${itemName}</strong></td>
            <td style="font-weight: 700; color: #10b981;">+${qty} units</td>
            <td style="font-size: 12px; color: #64748b;">Today</td>
            <td>${supplier}</td>
            <td><span class="badge badge-secondary">Central Storeroom</span></td>
        </tr>
    `;

    $("#movements_tbody").prepend(newRow);
    closeModal('modal_stock_receipt');
    showPortalToast("Inbound delivery of " + qty + " units recorded into stock!", true);
    event.target.reset();
}

// Subsystem 4: Quick Log Volunteer Hours
function handleVolunteerHoursSubmit(event) {
    event.preventDefault();
    var volunteer = $("#vol_name_select").val();
    var hours = $("#vol_hours_input").val();
    var activity = $("#vol_activity_input").val();

    var newLog = `
        <tr>
            <td><strong>${volunteer}</strong></td>
            <td>${activity}</td>
            <td style="font-size: 12px; color: #64748b;">Today</td>
            <td><span class="badge badge-success" style="font-weight: 800;">${hours} hrs</span></td>
            <td>Sister Teresa Maria</td>
            <td style="font-style: italic; font-size: 12px; color: #64748b;">"Service logged by coordinator"</td>
        </tr>
    `;

    $("#attendance_tbody").prepend(newLog);
    closeModal('modal_volunteer_hours');
    showPortalToast("Logged " + hours + " service hours for " + volunteer + "!", true);
    event.target.reset();
}

// Subsystem 5: Quick Record Donation
function handleDonationSubmit(event) {
    event.preventDefault();
    var donor = $("#don_name_input").val();
    var amount = $("#don_amount_input").val();
    var need = $("#don_need_input").val() || "General Orphanage Welfare";

    var rcpNo = "RCP-2026-" + Math.floor(1000 + Math.random() * 9000);

    var newRow = `
        <tr>
            <td style="font-family: monospace; font-weight: 700;">${rcpNo}</td>
            <td><strong>${donor}</strong></td>
            <td><span class="badge badge-success">Monetary</span></td>
            <td style="font-size: 15px; font-weight: 800; color: #10b981;">RM ${Number(amount).toLocaleString()}</td>
            <td><strong>${need}</strong></td>
            <td style="font-size: 12px; color: #64748b;">Today</td>
            <td><button class="btn-outline btn-sm" onclick="showPortalToast('E-Receipt ${rcpNo} sent to donor', true)"><i class="fas fa-print"></i> E-Receipt</button></td>
        </tr>
    `;

    $("#donations_tbody").prepend(newRow);
    closeModal('modal_record_donation');
    showPortalToast("Donation of $" + amount + " recorded and official E-Receipt generated!", true);
    event.target.reset();
}

// ============================================================================
// Unified PDF 1.4 Document Generator & Exporter (window.HopeHavenPdf)
// ============================================================================
(function() {
    'use strict';

    function sanitizePdfText(str) {
        return String(str ?? '')
            .replace(/[\u2018\u2019]/g, "'")
            .replace(/[\u201C\u201D]/g, '"')
            .replace(/[\u2013\u2014]/g, '-')
            .replace(/\u2022/g, '*')
            .replace(/\u2026/g, '...')
            .replace(/[^\x20-\x7E]/g, ' ')
            .replace(/\\/g, '\\\\')
            .replace(/\(/g, '\\(')
            .replace(/\)/g, '\\)');
    }

    function wrapText(text, maxChars) {
        const clean = String(text ?? '').replace(/\s+/g, ' ').trim();
        if (!clean) return ['Not recorded'];
        const words = clean.split(' ');
        const lines = [];
        let current = '';

        const pushChunked = word => {
            for (let i = 0; i < word.length; i += maxChars) {
                lines.push(word.slice(i, i + maxChars));
            }
        };

        words.forEach(word => {
            if (word.length > maxChars) {
                if (current) {
                    lines.push(current);
                    current = '';
                }
                const remainder = word.length % maxChars;
                if (remainder === 0) {
                    pushChunked(word);
                } else {
                    const head = word.slice(0, word.length - remainder);
                    if (head) pushChunked(head);
                    current = word.slice(word.length - remainder);
                }
            } else if (!current) {
                current = word;
            } else if ((current + ' ' + word).length <= maxChars) {
                current += ' ' + word;
            } else {
                lines.push(current);
                current = word;
            }
        });
        if (current) lines.push(current);
        return lines;
    }

    function getOrgInfo() {
        const orgRow = window.HopeHavenDatabase?.data?.organization?.[0] || null;
        const ds = document.body?.dataset || {};
        return {
            name: String(orgRow?.Organization_Name || ds.portalOrgName || 'HopeHaven Orphanage').trim(),
            address: String(orgRow?.Organization_Address || ds.portalOrgAddress || 'Not recorded').trim(),
            phone: String(orgRow?.Organization_ConNum || ds.portalOrgPhone || 'Not recorded').trim(),
            email: String(orgRow?.Organization_Email || ds.portalOrgEmail || 'Not recorded').trim()
        };
    }

    function getSignedInUserLabel() {
        const ds = document.body?.dataset || {};
        const name = String(ds.portalUserName || '').trim();
        const role = String(ds.portalUserRole || '').trim();
        if (!name || name === 'Guest Account') return 'Not recorded';
        return role ? `${name} (${role})` : name;
    }

    function getOrphanageNameById(orphanageId) {
        if (orphanageId === null || orphanageId === undefined || orphanageId === '') {
            return 'Not assigned';
        }
        const homes = window.HopeHavenSqlsrvWelfare?.data?.orphanage
            || window.HopeHavenDatabase?.data?.orphanage
            || [];
        const match = homes.find(h => Number(h.Orphanage_Id ?? h.orphanage_id ?? 0) === Number(orphanageId));
        if (!match) return `Orphanage #${orphanageId}`;
        return String(match.Name || match.Orphanage_Name || match.name || `Orphanage #${orphanageId}`).trim();
    }

    function getBeneficiaryInfo(preferOrphanage) {
        if (preferOrphanage) {
            const ds = document.body?.dataset || {};
            let name = String(ds.portalOrphanageName || '').trim();
            let address = String(ds.portalOrphanageAddress || '').trim();
            if ((!name || !address) && ds.portalUserId) {
                const users = window.HopeHavenSqlsrvWelfare?.data?.user || [];
                const uRow = users.find(u => Number(u.User_Id) === Number(ds.portalUserId));
                if (uRow) {
                    if (!name && uRow.Orphanage_Name) name = String(uRow.Orphanage_Name).trim();
                    if (uRow.Orphanage_Id) {
                        const homes = window.HopeHavenSqlsrvWelfare?.data?.orphanage || [];
                        const home = homes.find(h => Number(h.Orphanage_Id ?? h.orphanage_id ?? 0) === Number(uRow.Orphanage_Id));
                        if (home) {
                            if (!name && (home.Name || home.Orphanage_Name)) name = String(home.Name || home.Orphanage_Name).trim();
                            if (!address && (home.Address || home.Orphanage_Address)) address = String(home.Address || home.Orphanage_Address).trim();
                        }
                    }
                }
            }
            const email = (ds.portalUserEmail && ds.portalUserEmail !== 'Not set' && ds.portalUserEmail !== 'Not signed in')
                ? String(ds.portalUserEmail).trim()
                : 'Not recorded';
            return {
                isOrphanage: true,
                name: name || 'Not recorded',
                address: address || 'Not recorded',
                phone: String(ds.portalUserPhone || '').trim() || 'Not recorded',
                email: email
            };
        }
        return { isOrphanage: false, ...getOrgInfo() };
    }

    function buildPdfBytes(doc) {
        const orgInfo = getOrgInfo();
        const headerName = doc.headerTitle || orgInfo.name;
        const title = doc.title || 'Official Orphanage Document';
        const subtitle = doc.subtitle || `${headerName} Management System`;
        const refCode = doc.refCode || ('HH-PDF-' + new Date().toISOString().slice(0, 10));
        const sections = Array.isArray(doc.sections) ? doc.sections : [];
        const generatedAt = new Date().toLocaleString('en-MY', {
            year: 'numeric', month: 'short', day: '2-digit', hour: '2-digit', minute: '2-digit'
        });

        const pages = [];
        let ops = [];
        let y = 700;

        function startNewPage(isFirst) {
            ops = [];
            const headerBottom = 758;
            const headerHeight = 84;
            // Top header bar (Teal #0f766e -> 0.059 0.463 0.431)
            ops.push('0.059 0.463 0.431 rg');
            ops.push(`0 ${headerBottom} 595 ${headerHeight} re f`);

            const orgHeaderLines = wrapText(headerName.toUpperCase(), 54).slice(0, 1);
            const subLines = wrapText(subtitle, 84).slice(0, 2);
            const refLines = wrapText('Reference: ' + refCode + '   |   Generated: ' + generatedAt, 90).slice(0, 1);

            ops.push('1 1 1 rg');
            ops.push(`BT /F2 13.5 Tf 42 818 Td (${sanitizePdfText(orgHeaderLines[0])}) Tj ET`);
            subLines.forEach((line, idx) => {
                ops.push(`BT /F1 8.5 Tf 42 ${802 - idx * 11} Td (${sanitizePdfText(line)}) Tj ET`);
            });
            const refY = subLines.length > 1 ? 773 : 781;
            ops.push(`BT /F1 8.2 Tf 42 ${refY} Td (${sanitizePdfText(refLines[0])}) Tj ET`);

            if (isFirst) {
                const titleLines = wrapText(title, 60);
                const boxHeight = titleLines.length * 15 + 16;
                const boxBottom = headerBottom - 10 - boxHeight;
                ops.push('0.941 0.992 0.957 rg');
                ops.push(`42 ${boxBottom} 511 ${boxHeight} re f`);
                ops.push(`0.059 0.463 0.431 RG 1 w 42 ${boxBottom} 511 ${boxHeight} re S`);
                ops.push('0.059 0.290 0.240 rg');
                const firstLineY = boxBottom + boxHeight - 19;
                titleLines.forEach((line, idx) => {
                    ops.push(`BT /F2 11.5 Tf 52 ${firstLineY - idx * 15} Td (${sanitizePdfText(line)}) Tj ET`);
                });
                y = boxBottom - 20;
            } else {
                const contLines = wrapText(title + ' (Continued)', 66);
                ops.push('0.059 0.290 0.240 rg');
                let curY = headerBottom - 20;
                contLines.forEach(line => {
                    ops.push(`BT /F2 10.5 Tf 42 ${curY} Td (${sanitizePdfText(line)}) Tj ET`);
                    curY -= 14;
                });
                y = curY - 6;
            }
        }

        function flushPage() {
            pages.push(ops.join('\n'));
        }

        function ensureSpace(heightNeeded) {
            if (y - heightNeeded < 68) {
                flushPage();
                startNewPage(false);
            }
        }

        startNewPage(true);

        sections.forEach(sec => {
            const headingLines = wrapText(String(sec.heading || 'Section').toUpperCase(), 68);
            const headingBarHeight = headingLines.length * 14 + 8;
            ensureSpace(headingBarHeight + 36);

            // Section Heading
            const barBottom = y - headingBarHeight + 12;
            ops.push('0.945 0.961 0.976 rg');
            ops.push(`42 ${barBottom} 511 ${headingBarHeight} re f`);
            ops.push('0.059 0.090 0.165 rg');
            headingLines.forEach((line, idx) => {
                ops.push(`BT /F2 10 Tf 50 ${y - idx * 14} Td (${sanitizePdfText(line)}) Tj ET`);
            });
            y = barBottom - 16;

            const rows = Array.isArray(sec.rows) ? sec.rows : [];
            rows.forEach(row => {
                if (Array.isArray(row)) {
                    const labelText = String(row[0] ?? '').trim();
                    const labelLines = wrapText((labelText ? labelText + ':' : ''), 24);
                    const valLines = wrapText(row[1] ?? 'Not recorded', 56);
                    const lineCount = Math.max(labelLines.length, valLines.length);
                    const rowHeight = lineCount * 13.5 + 8;
                    ensureSpace(rowHeight);

                    ops.push('0.278 0.333 0.412 rg');
                    labelLines.forEach((line, idx) => {
                        ops.push(`BT /F2 9 Tf 50 ${y - idx * 13.5} Td (${sanitizePdfText(line)}) Tj ET`);
                    });
                    ops.push('0.059 0.090 0.165 rg');
                    valLines.forEach((line, idx) => {
                        ops.push(`BT /F1 9 Tf 208 ${y - idx * 13.5} Td (${sanitizePdfText(line)}) Tj ET`);
                    });

                    const dividerY = y - lineCount * 13.5 + 4;
                    ops.push(`0.925 0.941 0.961 RG 0.5 w 46 ${dividerY} m 549 ${dividerY} l S`);
                    y -= rowHeight;
                } else {
                    const textLines = wrapText(String(row ?? ''), 82);
                    const rowHeight = textLines.length * 13.5 + 6;
                    ensureSpace(rowHeight);
                    ops.push('0.059 0.090 0.165 rg');
                    textLines.forEach((line, idx) => {
                        ops.push(`BT /F1 9 Tf 50 ${y - idx * 13.5} Td (${sanitizePdfText(line)}) Tj ET`);
                    });
                    y -= rowHeight;
                }
            });

            y -= 8;
        });

        flushPage();

        // Add footers with page numbers to all pages
        const totalPages = pages.length;
        const footerLeft = wrapText(`${headerName}  |  Official Verified PDF Export`, 78)[0];
        const finalStreams = pages.map((content, idx) => {
            const footer = [
                '0.886 0.910 0.941 RG 0.8 w 42 48 m 553 48 l S',
                '0.392 0.455 0.545 rg',
                `BT /F1 8 Tf 42 34 Td (${sanitizePdfText(footerLeft)}) Tj ET`,
                `BT /F2 8 Tf 495 34 Td (${sanitizePdfText('Page ' + (idx + 1) + ' of ' + totalPages)}) Tj ET`
            ].join('\n');
            return content + '\n' + footer;
        });

        // Assemble PDF 1.4 objects
        const objects = [];
        const pageObjIds = [];
        let nextId = 5;
        finalStreams.forEach(() => {
            pageObjIds.push({ pageId: nextId, contentId: nextId + 1 });
            nextId += 2;
        });

        objects.push({ id: 1, body: '<< /Type /Catalog /Pages 2 0 R >>' });
        objects.push({
            id: 2,
            body: `<< /Type /Pages /Kids [${pageObjIds.map(p => p.pageId + ' 0 R').join(' ')}] /Count ${pageObjIds.length} >>`
        });
        objects.push({ id: 3, body: '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>' });
        objects.push({ id: 4, body: '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>' });

        pageObjIds.forEach((p, idx) => {
            const streamData = finalStreams[idx];
            objects.push({
                id: p.pageId,
                body: `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ${p.contentId} 0 R >>`
            });
            objects.push({
                id: p.contentId,
                body: `<< /Length ${streamData.length} >>\nstream\n${streamData}\nendstream`
            });
        });

        let pdf = '%PDF-1.4\n';
        const offsets = [0];
        objects.forEach(obj => {
            offsets[obj.id] = pdf.length;
            pdf += `${obj.id} 0 obj\n${obj.body}\nendobj\n`;
        });

        const xrefStart = pdf.length;
        pdf += `xref\n0 ${objects.length + 1}\n`;
        pdf += '0000000000 65535 f \n';
        for (let i = 1; i <= objects.length; i++) {
            pdf += String(offsets[i]).padStart(10, '0') + ' 00000 n \n';
        }
        pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefStart}\n%%EOF`;
        return pdf;
    }

    function triggerPdfDownload(filename, docConfig, toastMessage) {
        const cleanFilename = String(filename || 'HopeHaven-Document.pdf').replace(/[^a-zA-Z0-9._-]+/g, '-');
        const finalName = cleanFilename.endsWith('.pdf') ? cleanFilename : (cleanFilename + '.pdf');
        const pdfContent = buildPdfBytes(docConfig);

        if (typeof Blob !== 'undefined' && typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
            const blob = new Blob([pdfContent], { type: 'application/pdf' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = finalName;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1500);
        }

        if (toastMessage && typeof window.showPortalToast === 'function') {
            window.showPortalToast(toastMessage, true);
        }
        return pdfContent;
    }

    const currentYear = new Date().getFullYear();

    window.HopeHavenPdf = {
        download: triggerPdfDownload,

        downloadChildDossier: function(childId) {
            const store = window.HopeHavenChildStore;
            const all = store ? store.getAll() : [];
            const child = (childId && store ? store.getById(childId) : null) || all[0];
            if (!child) {
                window.showPortalToast?.('No child record found to export.', false);
                return;
            }
            const med = child.basicMedical || {};
            const acad = child.academic || {};
            const papers = Array.isArray(acad.paperResults) ? acad.paperResults : [];

            const paperRows = [];
            if (papers.length === 0) {
                paperRows.push(['Examination Papers', 'No examination results recorded yet']);
            } else {
                papers.forEach((p, idx) => {
                    const subjText = Array.isArray(p.subjects) && p.subjects.length
                        ? p.subjects.map(s => `${s.name}: ${s.score}% (${s.grade || '-'})`).join(', ')
                        : 'No subject breakdown';
                    paperRows.push([
                        `Exam #${idx + 1} (${p.term || 'Term'})`,
                        `${p.examName || 'Assessment'} | Date: ${p.date || 'Not recorded'} | Overall: ${p.overallScore ?? 'N/A'}% (${p.status || 'Recorded'})`
                    ]);
                    paperRows.push(['Subject Scores', subjText]);
                    if (p.remarks) paperRows.push(['Teacher / Staff Remarks', p.remarks]);
                });
            }

            return triggerPdfDownload(
                `Child-Record-${child.id}-${child.name}.pdf`,
                {
                    title: `OFFICIAL CHILD CARE DOSSIER: ${child.name}`,
                    subtitle: 'Child Welfare, Education & Clinical Record',
                    refCode: `WARD-${child.id}`,
                    sections: [
                        {
                            heading: '1. Resident Identity & Placement',
                            rows: [
                                ['Child Registry ID', child.id],
                                ['Full Legal Name', child.name],
                                ['Gender & Age', `${child.gender || 'Not recorded'} (${child.age ?? 'N/A'} years old)`],
                                ['Date of Birth', child.dob || 'Not recorded'],
                                ['Assigned Orphanage', child.dorm || 'Not assigned']
                            ]
                        },
                        {
                            heading: '2. Academic & Schooling Profile',
                            rows: [
                                ['Enrolled School', child.school || 'Not recorded'],
                                ['School Attendance', acad.attendance !== undefined ? `${acad.attendance} days` : 'Not recorded'],
                                ...paperRows
                            ]
                        },
                        {
                            heading: '3. Clinical & Medical Record',
                            rows: [
                                ['Blood Type', med.bloodType || 'Not recorded'],
                                ['Immunization Status', med.immunization || 'Not recorded'],
                                ['Primary Medical Condition', med.condition || 'Not recorded'],
                                ['Known Allergies', med.allergies || 'None recorded'],
                                ['Active Prescriptions', med.medications || 'None recorded'],
                                ['Next Clinic Appointment', med.nextClinicDate || 'None scheduled'],
                                ['Attending Doctor / Clinic', med.clinicDoctor || 'Not assigned'],
                                ['Caregiver Instructions', med.medicalNotes || 'Not recorded']
                            ]
                        }
                    ]
                },
                `Official Child PDF downloaded for ${child.name} (${child.id}).`
            );
        },

        downloadHealthPassport: function(childNameOrId) {
            const store = window.HopeHavenChildStore;
            const all = store ? store.getAll() : [];
            const child = all.find(c => String(c.id) === String(childNameOrId) || c.name === childNameOrId) || all[0];
            const name = child?.name || document.getElementById('dossier_child_name')?.textContent?.trim() || childNameOrId || 'Not recorded';
            const med = child?.basicMedical || {};

            return triggerPdfDownload(
                `Health-Passport-${name}.pdf`,
                {
                    title: `CHILD HEALTH PASSPORT: ${name}`,
                    subtitle: 'Orphanage Clinical Care & Medical Record',
                    refCode: `MED-PASS-${child?.id || 'N-A'}`,
                    sections: [
                        {
                            heading: '1. Patient Identification',
                            rows: [
                                ['Child Name', name],
                                ['Registry ID', child?.id || document.getElementById('dossier_child_mykid')?.textContent?.trim() || 'Not recorded'],
                                ['Orphanage / Age', child ? `${child.dorm || 'Not assigned'} (${child.age ?? 'N/A'} yrs)` : (document.getElementById('dossier_child_meta')?.textContent?.trim() || 'Not recorded')],
                                ['Blood Group', med.bloodType || document.getElementById('dossier_medical_blood')?.textContent?.trim() || 'Not recorded'],
                                ['Immunization Status', med.immunization || document.getElementById('dossier_medical_immunization')?.textContent?.trim() || 'Not recorded']
                            ]
                        },
                        {
                            heading: '2. Clinical Diagnosis, Allergies & Medications',
                            rows: [
                                ['Medical Condition', med.condition || document.getElementById('dossier_medical_condition')?.textContent?.trim() || 'Not recorded'],
                                ['Active Allergy Alerts', med.allergies || document.getElementById('dossier_medical_allergies')?.textContent?.trim() || 'None recorded'],
                                ['Prescribed Medications', med.medications || document.getElementById('dossier_medical_medications')?.textContent?.trim() || 'None recorded'],
                                ['Attending Physician', med.clinicDoctor || document.getElementById('dossier_medical_doctor')?.textContent?.trim() || 'Not assigned'],
                                ['Next Scheduled Visit', med.nextClinicDate || document.getElementById('dossier_medical_review')?.textContent?.trim() || 'Not scheduled'],
                                ['Caregiver & Clinical Notes', med.medicalNotes || document.getElementById('dossier_medical_notes')?.textContent?.trim() || 'Not recorded']
                            ]
                        }
                    ]
                },
                `Child Health Passport PDF downloaded for ${name}.`
            );
        },

        downloadHealthRegister: function() {
            const children = window.HopeHavenChildStore ? window.HopeHavenChildStore.getAll() : [];
            const org = getOrgInfo();
            const rows = children.length
                ? children.map((c, idx) => {
                    const med = c.basicMedical || {};
                    return [
                        `${idx + 1}. ${c.name} (#${c.id})`,
                        `Orphanage: ${c.dorm || 'Not assigned'} | Blood: ${med.bloodType || 'Not recorded'} | Condition: ${med.condition || 'Not recorded'} | Allergies: ${med.allergies || 'None'} | Next Visit: ${med.nextClinicDate || 'None'}`
                    ];
                })
                : [['Status', 'No children currently registered in the health ledger.']];

            return triggerPdfDownload(
                'HopeHaven-Children-Health-Register.pdf',
                {
                    title: 'ORPHANAGE CHILDREN MEDICAL & HEALTH REGISTER',
                    subtitle: `${org.name} - Clinical & Immunization Ledger`,
                    refCode: `HH-MED-REG-${currentYear}`,
                    sections: [
                        {
                            heading: '1. Clinical Summary',
                            rows: [
                                ['Organization', org.name],
                                ['Total Registered Children', String(children.length)],
                                ['Generated By', getSignedInUserLabel()],
                                ['Data Source', 'PostgreSQL Child Care & Medical Registry']
                            ]
                        },
                        {
                            heading: '2. Individual Child Health Profiles',
                            rows: rows
                        }
                    ]
                },
                'Orphanage Medical Report (PDF) downloaded.'
            );
        },

        downloadStudentTranscript: function(studentName) {
            const store = window.HopeHavenChildStore;
            const all = store ? store.getAll() : [];
            const child = all.find(c => c.name === studentName || String(c.id) === String(window.HopeHavenSelectedChildId)) || all[0];
            const name = child?.name || document.getElementById('portfolio_student_name')?.textContent?.trim() || studentName || 'Not recorded';
            const school = child?.school || document.getElementById('portfolio_school_name')?.textContent?.trim() || 'Not recorded';
            const attendance = child?.academic?.attendance !== undefined
                ? `${child.academic.attendance} days`
                : (document.getElementById('portfolio_attendance')?.textContent?.trim() || 'Not recorded');
            const papers = child?.academic?.paperResults || [];

            const scoreRows = [];
            if (papers.length > 0) {
                papers.forEach((p, idx) => {
                    scoreRows.push([`Exam #${idx + 1}`, `${p.examName || 'Examination'} (${p.term || 'Term'}) - Overall: ${p.overallScore ?? 'N/A'}%`]);
                    (p.subjects || []).forEach(s => {
                        scoreRows.push([`  - ${s.name}`, `${s.score}% (Grade ${s.grade || '-'})`]);
                    });
                    if (p.remarks) scoreRows.push(['  Remarks', p.remarks]);
                });
            } else {
                const trs = document.querySelectorAll('#portfolio_scorecard_body tr');
                trs.forEach(tr => {
                    const tds = tr.querySelectorAll('td');
                    if (tds.length >= 3) {
                        scoreRows.push([tds[0].textContent.trim(), `${tds[1].textContent.trim()} (Grade ${tds[2].textContent.trim()})`]);
                    }
                });
                if (!scoreRows.length) scoreRows.push(['Academic Results', 'No subject scores recorded yet']);
            }

            return triggerPdfDownload(
                `Academic-Transcript-${name}.pdf`,
                {
                    title: `OFFICIAL STUDENT ACADEMIC TRANSCRIPT: ${name}`,
                    subtitle: 'Orphanage Education Oversight & Examination Scorecard',
                    refCode: `EDU-TR-${child?.id || currentYear}`,
                    sections: [
                        {
                            heading: '1. Student Enrollment Information',
                            rows: [
                                ['Student Name', name],
                                ['Registry Code', child?.id || 'Not recorded'],
                                ['School Name', school],
                                ['Recorded Attendance', attendance]
                            ]
                        },
                        {
                            heading: '2. Official Examination Scorecard',
                            rows: scoreRows
                        }
                    ]
                },
                `Official Academic Transcript PDF downloaded for ${name}.`
            );
        },

        downloadStaffDossier: function(staffName, staffRole, staffId) {
            const name = staffName || document.getElementById('dossier_staff_name')?.textContent?.trim() || 'Staff Caregiver';
            const role = staffRole || document.getElementById('dossier_staff_role')?.textContent?.trim() || 'Orphanage Caregiver';
            const mysqlData = window.HopeHavenMysqlDatabase?.data || {};
            const staffList = mysqlData.staff || [];
            const staffRow = staffList.find(s =>
                (staffId && Number(s.Staff_Id) === Number(staffId))
                || String(s.Name || '').trim().toLowerCase() === String(name).trim().toLowerCase()
            );

            const sid = staffRow ? Number(staffRow.Staff_Id) : null;
            const staffCode = sid ? ('HH-CARE-' + String(sid).padStart(2, '0')) : 'Not assigned';
            const orphanageName = staffRow ? getOrphanageNameById(staffRow.Orphanage_Id) : 'Not assigned';

            const qualLinks = sid ? (mysqlData['staff-qualification'] || []).filter(sq => Number(sq.Staff_Id) === sid) : [];
            const qualNames = qualLinks.map(sq => {
                const q = (mysqlData.qualification || []).find(item => Number(item.Qualification_id) === Number(sq.Qualification_Id));
                if (!q || q.Is_Resume || q.Resume_Name) return null;
                return `${q.Qualification_name}${sq.Year_Obtained ? ' (' + sq.Year_Obtained + ')' : ''}`;
            }).filter(Boolean);

            const trainingLinks = sid ? (mysqlData['training-record'] || []).filter(tr => Number(tr.Staff_Id) === sid) : [];
            const trainingNames = trainingLinks.map(tr => {
                const t = (mysqlData.training || []).find(item => Number(item.Training_Id) === Number(tr.Training_Id));
                return t ? `${t.Training_Name} (${tr.Status || 'Completed'}${tr.Completion_Date ? ', ' + tr.Completion_Date : ''})` : null;
            }).filter(Boolean);

            const dutyLinks = sid ? (mysqlData['duty-assignment'] || []).filter(da => Number(da.Staff_Id) === sid) : [];
            const dutyNames = dutyLinks.map(da => {
                const d = (mysqlData.duty || []).find(item => Number(item.Duty_Id) === Number(da.Duty_Id));
                return d ? `${d.Duty_name}${da.Assignment_date ? ' (' + da.Assignment_date + ')' : ''}` : null;
            }).filter(Boolean);

            const resumeText = staffRow?.Has_Resume
                ? `${staffRow.Resume_Name || 'Uploaded'}${staffRow.Resume_Uploaded_At ? ' (Uploaded ' + staffRow.Resume_Uploaded_At + ')' : ''}`
                : 'Not uploaded';

            return triggerPdfDownload(
                `Staff-Safeguarding-${name}.pdf`,
                {
                    title: `STAFF CREDENTIAL & PROFILE DOSSIER: ${name}`,
                    subtitle: 'Caregiver Qualification, CV / Resume & Duty Record',
                    refCode: `STF-${sid || 'N-A'}`,
                    sections: [
                        {
                            heading: '1. Caregiver Profile',
                            rows: [
                                ['Full Name', staffRow?.Name || name],
                                ['Staff ID', staffCode],
                                ['Assigned Position', staffRow?.Position || role],
                                ['Assigned Orphanage', orphanageName],
                                ['Contact Number', staffRow?.Contact_Number || 'Not recorded']
                            ]
                        },
                        {
                            heading: '2. CV / Resume & Logged Records',
                            rows: [
                                ['CV / Resume', resumeText],
                                ['Qualifications', qualNames.length ? qualNames.join(', ') : 'None recorded'],
                                ['Training Records', trainingNames.length ? trainingNames.join(', ') : 'None recorded'],
                                ['Assigned Duty Shifts', dutyNames.length ? dutyNames.join(', ') : 'None assigned']
                            ]
                        }
                    ]
                },
                `Staff Safeguarding PDF downloaded for ${name}.`
            );
        },

        downloadStaffComplianceLedger: function() {
            const mysqlData = window.HopeHavenMysqlDatabase?.data || {};
            const staffList = mysqlData.staff || [];
            const volList = mysqlData.volunteer || [];
            const resumeCount = staffList.filter(s => Boolean(s.Has_Resume)).length;

            const staffRows = staffList.length
                ? staffList.map((s, i) => [
                    `${i + 1}. ${s.Name}`,
                    `Role: ${s.Position || 'Caregiver'} | Orphanage: ${getOrphanageNameById(s.Orphanage_Id)} | Contact: ${s.Contact_Number || 'Not recorded'} | ${s.Has_Resume ? 'CV: ' + (s.Resume_Name || 'Uploaded') : 'No CV uploaded'}`
                ])
                : [['Staff Roster', 'No staff recorded in database.']];

            const volRows = volList.length
                ? volList.map((v, i) => [
                    `${i + 1}. ${v.Name}`,
                    `Email: ${v.Email || 'Not recorded'} | Phone: ${v.Contact_Number || 'Not recorded'} | Active Volunteer`
                ])
                : [['Volunteer Roster', 'No volunteers recorded in database.']];

            return triggerPdfDownload(
                'HopeHaven-Staff-Volunteer-Compliance-Ledger.pdf',
                {
                    title: 'STAFF & VOLUNTEER COMPLIANCE LEDGER',
                    subtitle: 'Orphanage Caregivers, CV / Resumes & Volunteer Corps',
                    refCode: `HH-STAFF-${currentYear}`,
                    sections: [
                        {
                            heading: '1. Workforce Summary',
                            rows: [
                                ['Total Staff Caregivers', String(staffList.length)],
                                ['Staff with CV / Resume', `${resumeCount} of ${staffList.length}`],
                                ['Total Volunteers', String(volList.length)],
                                ['Exported By', getSignedInUserLabel()]
                            ]
                        },
                        {
                            heading: '2. Permanent Staff Caregivers',
                            rows: staffRows
                        },
                        {
                            heading: '3. Accredited Volunteer Corps',
                            rows: volRows
                        }
                    ]
                },
                'Staff & Volunteer Compliance Ledger (PDF) downloaded.'
            );
        },

        downloadStaffCredentialSlip: function(staffObj) {
            const name = staffObj?.name || document.getElementById('success_staff_name')?.textContent?.trim() || document.getElementById('preview_name')?.textContent?.trim() || 'Not recorded';
            const id = staffObj?.id || document.getElementById('success_staff_id')?.textContent?.trim() || 'Not assigned';
            const role = staffObj?.role || document.getElementById('success_staff_role')?.textContent?.trim() || document.getElementById('preview_role')?.textContent?.trim() || 'Not recorded';
            const shift = staffObj?.shift || document.getElementById('success_staff_shift')?.textContent?.trim() || document.getElementById('preview_shift')?.textContent?.trim() || 'Not assigned';
            const orphanage = staffObj?.orphanageName || document.getElementById('staff_orphanage_name')?.value?.trim() || 'Not assigned';
            const portalDirName = (document.body?.dataset?.portalUserName || '').trim();
            const portalDirRole = (document.body?.dataset?.portalUserRole || 'Director').trim();
            const authorizedBy = staffObj?.authorizedBy
                || document.getElementById('success_staff_authorizer')?.textContent?.trim()
                || (portalDirName && portalDirName !== 'Guest Account' ? `${portalDirName} (${portalDirRole})` : '')
                || document.getElementById('director_authorizer_name')?.textContent?.trim()
                || 'Not recorded';

            return triggerPdfDownload(
                `Staff-Credential-Slip-${id}.pdf`,
                {
                    title: `OFFICIAL STAFF ACCREDITATION & CREDENTIAL SLIP`,
                    subtitle: 'Directorate Onboarding & Portal Access Authorization',
                    refCode: `CRED-${id}`,
                    sections: [
                        {
                            heading: '1. Accredited Staff Member',
                            rows: [
                                ['Full Name', name],
                                ['Official Staff ID', id],
                                ['Assigned Orphanage', orphanage],
                                ['Assigned Role', role],
                                ['Duty Shift Assignment', shift],
                                ['Portal Workspace URL', window.location.origin + '/staff/child-welfare'],
                                ['Authorized By', authorizedBy]
                            ]
                        }
                    ]
                },
                `Official Staff Credential Slip PDF downloaded for ${name}.`
            );
        },

        downloadDonationReceipt: function(info) {
            const useOrphanage = info?.useOrphanage ?? (document.body?.dataset?.portalRole === 'director');
            const ben = getBeneficiaryInfo(useOrphanage);
            const ref = info?.receiptNo || 'Not recorded';
            const donor = info?.donor || 'Not recorded';
            const amount = info?.amount || 'RM 0.00';
            const date = info?.date || new Date().toLocaleDateString('en-CA');
            const method = info?.method || 'Not recorded';
            const purpose = info?.purpose || 'Not recorded';
            const receiver = info?.receiver || getSignedInUserLabel();

            return triggerPdfDownload(
                `Donation-Receipt-${ref}.pdf`,
                {
                    headerTitle: ben.name,
                    title: `OFFICIAL DONATION RECEIPT (${ref})`,
                    subtitle: `${ben.name} - Contribution Receipt`,
                    refCode: ref,
                    sections: [
                        {
                            heading: '1. Contribution Details',
                            rows: [
                                ['Official Receipt Number', ref],
                                ['Receipt Issue Date', date],
                                ['Received From (Donor)', donor],
                                ['Recognized Amount / Value', amount],
                                ['Payment Channel / Type', method],
                                ['Designated Fund / Purpose', purpose],
                                ['Authenticated By', receiver]
                            ]
                        },
                        {
                            heading: '2. Beneficiary Organization',
                            rows: [
                                [ben.isOrphanage ? 'Orphanage Name' : 'Organization Name', ben.name],
                                [ben.isOrphanage ? 'Orphanage Address' : 'Organization Address', ben.address],
                                ['Contact Number', ben.phone],
                                ['Official Email', ben.email]
                            ]
                        }
                    ]
                },
                `Official Donation E-Receipt (${ref}) downloaded as PDF.`
            );
        },

        downloadDonationReceiptFromProofModal: function() {
            const ref = document.getElementById('proof_tx_ref')?.textContent?.trim() || 'Not recorded';
            const donor = document.getElementById('proof_donor_name')?.textContent?.trim() || 'Not recorded';
            const amount = document.getElementById('proof_amount')?.textContent?.trim() || 'RM 0.00';
            const date = document.getElementById('proof_timestamp')?.textContent?.trim() || new Date().toLocaleDateString('en-CA');
            const method = document.getElementById('proof_bank_name')?.textContent?.trim() || 'Not recorded';
            const purpose = document.getElementById('proof_purpose')?.textContent?.trim() || 'Not recorded';
            return this.downloadDonationReceipt({
                receiptNo: ref,
                donor: donor,
                amount: amount,
                date: date,
                method: method,
                purpose: purpose,
                receiver: getSignedInUserLabel()
            });
        },

        downloadReceiptFromStaffModal: function() {
            const refText = document.getElementById('receipt_modal_ref')?.textContent || 'Not recorded';
            const ref = refText.replace(/^Receipt No:\s*/i, '').trim() || 'Not recorded';
            const dateText = document.getElementById('receipt_modal_date')?.textContent || '';
            const date = dateText.replace(/^Date:\s*/i, '').trim();
            return this.downloadDonationReceipt({
                receiptNo: ref,
                donor: document.getElementById('receipt_modal_donor')?.textContent?.trim(),
                amount: document.getElementById('receipt_modal_amount')?.textContent?.trim(),
                date: date,
                method: document.getElementById('receipt_modal_method')?.textContent?.trim(),
                purpose: document.getElementById('receipt_modal_fund')?.textContent?.trim(),
                receiver: document.getElementById('receipt_modal_staff')?.textContent?.trim() || getSignedInUserLabel()
            });
        },

        downloadReceiptFromAdminModal: function() {
            const modal = document.getElementById('modal_view_receipt');
            const refText = modal?.querySelector('.modal-sub')?.textContent || 'Not recorded';
            const ref = refText.replace(/^Receipt No:\s*/i, '').trim() || 'Not recorded';
            const strongs = modal ? modal.querySelectorAll('strong') : [];
            return this.downloadDonationReceipt({
                receiptNo: ref,
                date: strongs[0]?.textContent?.trim() || 'Not recorded',
                donor: strongs[1]?.textContent?.trim() || 'Not recorded',
                amount: strongs[2]?.textContent?.trim() || 'RM 0.00',
                method: strongs[3]?.textContent?.trim() || 'Not recorded',
                purpose: strongs[4]?.textContent?.trim() || 'Not recorded',
                receiver: getSignedInUserLabel()
            });
        },

        downloadFundLedger: function() {
            const mariaData = window.HopeHavenMariadbDonations?.data || {};
            const org = getOrgInfo();
            const donations = mariaData.donation || [];
            const donors = mariaData.donor || [];
            const receipts = mariaData['donation-receipt'] || [];
            const totalAmount = donations.reduce((sum, d) => sum + (Number(d.Amount) || 0), 0);

            const rows = donations.length
                ? donations.map((d, idx) => {
                    const donor = donors.find(dn => Number(dn.Donor_Id) === Number(d.Donor_Id));
                    const rcp = receipts.find(r => Number(r.Donation_Id) === Number(d.Donation_Id));
                    const ref = rcp?.Receipt_reference || `RCP-${d.Donation_Id}`;
                    return [
                        `${idx + 1}. ${ref} (${d.Donation_Date || 'Recorded'})`,
                        `Donor: ${donor ? donor.Donor_name : ('Donor #' + d.Donor_Id)} | Amount: RM ${Number(d.Amount || 0).toFixed(2)} | Type: ${d.Donation_Type || 'Monetary'}`
                    ];
                })
                : [['Donation Ledger', 'No contributions recorded in database yet.']];

            return triggerPdfDownload(
                'HopeHaven-Donations-Fund-Ledger.pdf',
                {
                    title: 'ORPHANAGE DONATIONS & GRANTS FUND LEDGER',
                    subtitle: `${org.name} - Treasury Audit Report`,
                    refCode: `HH-FUND-LEDGER-${currentYear}`,
                    sections: [
                        {
                            heading: '1. Treasury Summary',
                            rows: [
                                ['Organization', org.name],
                                ['Total Registered Donors', String(donors.length)],
                                ['Total Recorded Contributions', String(donations.length)],
                                ['Total Monetary Value', `RM ${totalAmount.toFixed(2)}`],
                                ['Exported By', getSignedInUserLabel()]
                            ]
                        },
                        {
                            heading: '2. Serialized Contribution Receipts',
                            rows: rows
                        }
                    ]
                },
                'Orphanage Donation Records (Fund Ledger PDF) downloaded.'
            );
        },

        downloadOrphanageAudit: function(name, inflow, outflow, net, solvency) {
            return triggerPdfDownload(
                `Audit-${name || 'Orphanage'}.pdf`,
                {
                    title: `ORPHANAGE FINANCIAL AUDIT: ${name || 'Orphanage'}`,
                    subtitle: 'Cash Flow & Spending Reconciliation from Live Databases',
                    refCode: `HH-AUDIT-${currentYear}`,
                    sections: [
                        {
                            heading: '1. Audited Cash Flow & Spending Metrics',
                            rows: [
                                ['Orphanage Facility', name || 'Not recorded'],
                                ['Total Cash Inflow (Receipts)', inflow || 'RM 0.00'],
                                ['Care & Facility Spending', outflow || 'RM 0.00'],
                                ['Net Balance', net || 'RM 0.00'],
                                ['Approved Requests / Status', solvency || 'Not recorded'],
                                ['Exported By', getSignedInUserLabel()]
                            ]
                        }
                    ]
                },
                `${name || 'Orphanage'} Detailed Audit PDF downloaded.`
            );
        },

        downloadExecutiveReport: function(roleLabel) {
            const org = getOrgInfo();
            const children = window.HopeHavenChildStore ? window.HopeHavenChildStore.getAll() : [];
            const mysqlData = window.HopeHavenMysqlDatabase?.data || {};
            const mariaData = window.HopeHavenMariadbDonations?.data || {};
            const invData = window.HopeHavenPgsqlInventory?.data || {};
            const sqlsrvData = window.HopeHavenSqlsrvWelfare?.data || {};

            const totalDonations = (mariaData.donation || []).reduce((s, d) => s + (Number(d.Amount) || 0), 0);

            return triggerPdfDownload(
                `HopeHaven-Executive-Report-${roleLabel || 'Audit'}.pdf`,
                {
                    title: `EXECUTIVE ORPHANAGE AUDIT REPORT (${(roleLabel || 'ADMIN').toUpperCase()})`,
                    subtitle: `${org.name} - 5-Database Operations Summary`,
                    refCode: `HH-EXEC-${currentYear}`,
                    sections: [
                        {
                            heading: '1. Operations Summary',
                            rows: [
                                ['Organization', org.name],
                                ['Generated By', getSignedInUserLabel()],
                                ['1. Child Care & Education', `${children.length} Registered Resident Children`],
                                ['2. Staff & Volunteers', `${(mysqlData.staff || []).length} Staff Caregivers | ${(mysqlData.volunteer || []).length} Active Volunteers`],
                                ['3. Donations & Treasury', `${(mariaData.donation || []).length} Contributions (RM ${totalDonations.toFixed(2)} Total) | ${(mariaData.donor || []).length} Donors`],
                                ['4. Storeroom Inventory', `${(invData.inventory || []).length} Inventory Items | ${(invData.supplier || []).length} Certified Suppliers`],
                                ['5. Welfare Requests', `${(sqlsrvData['welfare-request'] || sqlsrvData.requests || []).length} Welfare Request Tickets Tracked`]
                            ]
                        },
                        {
                            heading: '2. Child Welfare & Academic Roster Snapshot',
                            rows: children.length
                                ? children.slice(0, 15).map((c, i) => [
                                    `${i + 1}. ${c.name} (#${c.id})`,
                                    `Orphanage: ${c.dorm || 'Not assigned'} | School: ${c.school || 'Not recorded'} | Condition: ${c.basicMedical?.condition || 'Not recorded'}`
                                ])
                                : [['Roster Status', 'No children registered in database yet.']]
                        }
                    ]
                },
                'Comprehensive Orphanage Executive Report (PDF) downloaded.'
            );
        },

        downloadProfileDossier: function() {
            const ds = document.body?.dataset || {};
            const role = ds.portalRole || 'admin';
            const liveProfile = window.__ADMIN_PROFILE__?.profile
                || window.__DIRECTOR_PROFILE__?.profile
                || window.__STAFF_PROFILE__?.profile
                || null;

            const name = liveProfile?.full_name || ds.portalUserName || 'Not recorded';
            const username = liveProfile?.username || ds.portalUserUsername || 'Not recorded';
            const staffCode = liveProfile?.staff_code || ds.portalUserCode || 'Not assigned';
            const designation = liveProfile?.position || liveProfile?.role_label || ds.portalUserRole || role;
            const email = liveProfile?.email || ds.portalUserEmail || 'Not recorded';
            const phone = liveProfile?.phone || 'Not recorded';
            const affiliation = liveProfile?.affiliation || getOrgInfo().name;

            return triggerPdfDownload(
                `HopeHaven-Profile-Dossier-${name}.pdf`,
                {
                    title: `OFFICIAL ACCOUNT PROFILE DOSSIER: ${name}`,
                    subtitle: 'Account Identity & Portal Access Summary',
                    refCode: `PROF-${staffCode}`,
                    sections: [
                        {
                            heading: '1. Account Identity & Affiliation',
                            rows: [
                                ['Full Name', name],
                                ['Username', username],
                                ['Account / Staff ID', staffCode],
                                ['Assigned Role', designation],
                                ['Portal View', role.toUpperCase()],
                                ['Organization Affiliation', affiliation],
                                ['Email Address', email],
                                ['Contact Phone', phone]
                            ]
                        }
                    ]
                },
                `Official Profile PDF downloaded for ${name}.`
            );
        }
    };
})();

