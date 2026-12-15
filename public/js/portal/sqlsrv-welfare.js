/* Connect Welfare_Request, Request_Item, Approval_History, Notification, Inventory, Orphanage, and User views & forms to SQL Server (10.213.198.248 / QUERY_DB). */
(() => {
    'use strict';

    const SYNC_KEY = 'hopehaven_sqlsrv_welfare_sync_ts';
    const esc = value => window.HopeHavenSync ? window.HopeHavenSync.escape(value) : String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const escJs = value => String(value ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'");

    const api = async (url, payload) => {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const response = await fetch(url, {
            method: payload ? 'POST' : 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                ...(payload ? {'Content-Type': 'application/json'} : {}),
                ...(csrf ? {'X-CSRF-TOKEN': csrf} : {})
            },
            ...(payload ? {body: JSON.stringify(payload)} : {})
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const msg = response.status === 422
                ? Object.values(result.errors || {}).flat().join(' ')
                : (result.message || 'Could not save or load SQL Server welfare records.');
            throw new Error(msg);
        }
        return result;
    };

    const notify = (msg, ok = true) => {
        if (typeof window.showPortalToast === 'function') window.showPortalToast(msg, ok);
        else alert(msg);
    };

    const broadcastSync = () => {
        try {
            if (window.HopeHavenSync) window.HopeHavenSync.write(SYNC_KEY, String(Date.now()));
            else localStorage.setItem(SYNC_KEY, String(Date.now()));
        } catch (_) {}
    };

    const currentPortalUserLabel = () => {
        const name = document.body?.dataset?.portalUserName || '';
        const role = document.body?.dataset?.portalUserRole || '';
        return name ? (role ? `${name} (${role})` : name) : 'Portal User';
    };

    const currentPortalAuthorizer = () => {
        const name = document.body?.dataset?.portalUserName || 'Portal Admin';
        const code = document.body?.dataset?.portalUserCode || '';
        return code ? `${name} (${code})` : name;
    };

    const db = window.HopeHavenSqlsrvWelfare = {
        loaded: false,
        data: {
            'approval-history': [],
            'inventory': [],
            'notification': [],
            'orphanage': [],
            'request-item': [],
            'user': [],
            'welfare-request': []
        },
        save: (endpoint, payload) => api('/welfare-data/' + endpoint, payload),
        async refresh() {
            const snapshot = await api('/welfare-data');
            db.data = Object.assign({}, db.data, snapshot);
            db.loaded = true;
            syncWelfareStore();
            syncInventoryRequisitions();
            renderTopbarNotifications();
            renderRegisterUsers();
            populateReqChildSelect();
            renderDashboardWelfare();
            applyWelfareOverrides();
            document.dispatchEvent(new CustomEvent('sqlsrv-welfare-loaded', {detail: db.data}));
            return db.data;
        }
    };

    function inferCategory(itemNames, rawCat) {
        if (rawCat && ['Medical / Surgical', 'Education & Tuition', 'Clothing & Bedding', 'Nutrition & Diet', 'Assistive Equipment'].includes(rawCat)) {
            return rawCat;
        }
        const joined = String(itemNames || '').toLowerCase();
        if (joined.includes('baju') || joined.includes('cloth') || joined.includes('bed') || joined.includes('quilt') || joined.includes('shoe') || joined.includes('linen')) return 'Clothing & Bedding';
        if (joined.includes('book') || joined.includes('calc') || joined.includes('school') || joined.includes('sekolah') || joined.includes('edu') || joined.includes('pen')) return 'Education & Tuition';
        if (joined.includes('beras') || joined.includes('minyak') || joined.includes('susu') || joined.includes('milk') || joined.includes('formula') || joined.includes('food') || joined.includes('nutr')) return 'Nutrition & Diet';
        return 'Medical / Surgical';
    }

    function inferInventoryCategory(itemName) {
        const s = String(itemName || '').toLowerCase();
        if (s.includes('baju') || s.includes('bed') || s.includes('linen') || s.includes('cloth')) return 'Linen';
        if (s.includes('book') || s.includes('sekolah') || s.includes('school') || s.includes('calc') || s.includes('pen')) return 'Education';
        if (s.includes('beras') || s.includes('minyak') || s.includes('susu') || s.includes('milk') || s.includes('formula') || s.includes('food')) return 'Nutrition';
        if (s.includes('wipe') || s.includes('diaper') || s.includes('shampoo') || s.includes('dettol') || s.includes('hyg')) return 'Hygiene';
        return 'Medical';
    }

    function parseNotificationMeta(requestId) {
        const notifs = db.data.notification || [];
        let title = null;
        let child = null;
        let cat = null;
        let urgency = null;
        let note = null;
        let fund = null;
        let remarks = null;
        let directorBy = null;
        let directorRemarks = null;
        let adminBy = null;
        let adminRemarks = null;
        let paymentRef = null;

        notifs.forEach(n => {
            const msg = String(n.Message || '');
            if (msg.startsWith(`WR #${requestId}:`)) {
                const body = msg.replace(`WR #${requestId}:`, '').trim();
                const parts = body.split('|').map(p => p.trim());
                if (parts[0]) title = parts[0];
                parts.slice(1).forEach(p => {
                    if (p.startsWith('Child:')) child = p.replace('Child:', '').trim();
                    if (p.startsWith('Cat:')) cat = p.replace('Cat:', '').trim();
                    if (p.startsWith('Urgency:')) urgency = p.replace('Urgency:', '').trim();
                    if (p.startsWith('Note:')) note = p.replace('Note:', '').trim();
                });
            } else if (msg.startsWith(`WR #${requestId} Director `)) {
                const parts = msg.split('|').map(p => p.trim());
                const byMatch = parts[0].match(/by\s+(.+)$/i);
                if (byMatch) directorBy = byMatch[1].trim();
                parts.slice(1).forEach(p => {
                    if (p.startsWith('Remarks:')) directorRemarks = p.replace('Remarks:', '').trim();
                });
            } else if (msg.startsWith(`WR #${requestId} `)) {
                const parts = msg.split('|').map(p => p.trim());
                const byMatch = parts[0].match(/by\s+(.+)$/i);
                if (byMatch) adminBy = byMatch[1].trim();
                parts.slice(1).forEach(p => {
                    if (p.startsWith('Fund:')) fund = p.replace('Fund:', '').trim();
                    if (p.startsWith('Remarks:')) {
                        remarks = p.replace('Remarks:', '').trim();
                        adminRemarks = remarks;
                        const refMatch = remarks.match(/Ref:\s*(BPZ-[A-Z0-9-]+)/i);
                        if (refMatch) paymentRef = refMatch[1].toUpperCase();
                    }
                });
            }
        });

        return {title, child, cat, urgency, note, fund, remarks, directorBy, directorRemarks, adminBy, adminRemarks, paymentRef};
    }

    function extractDbRequestId(ticketId) {
        const m = String(ticketId || '').match(/(?:WR|REQ)-(?:\d{4}-)?0*(\d+)$/i);
        if (m) return Number(m[1]);
        if (/^\d+$/.test(String(ticketId || ''))) return Number(ticketId);
        return null;
    }

    function syncWelfareStore() {
        if (!window.HopeHavenWelfareStore) return;
        const requests = db.data['welfare-request'] || [];
        if (requests.length === 0) {
            window.HopeHavenWelfareStore.saveAll([]);
            if (typeof window.renderDirectorWelfareRequests === 'function') window.renderDirectorWelfareRequests();
            if (typeof window.renderAdminRequests === 'function') window.renderAdminRequests();
            if (typeof window.renderStaffRequests === 'function') window.renderStaffRequests();
            return;
        }
        const reqItems = db.data['request-item'] || [];
        const inv = db.data.inventory || [];
        const homes = db.data.orphanage || [];
        const users = db.data.user || [];
        const approvals = db.data['approval-history'] || [];

        const mapped = requests.map(req => {
            const reqId = Number(req.Request_Id);
            const home = homes.find(h => Number(h.Orphanage_Id) === Number(req.Orphanage_Id));
            const user = users.find(u => Number(u.User_Id) === Number(req.User_Id));
            const items = reqItems.filter(ri => Number(ri.Request_Id) === reqId);
            const reqApprovals = approvals.filter(a => Number(a.Request_Id) === reqId);
            const directorApproval = reqApprovals.find(a => /^director\s+/i.test(String(a.Decision || '')));
            const adminApproval = reqApprovals.find(a => /^admin\s+/i.test(String(a.Decision || '')))
                || reqApprovals.find(a => !/^director\s+/i.test(String(a.Decision || '')));
            const directorUser = directorApproval ? users.find(u => Number(u.User_Id) === Number(directorApproval.User_Id)) : null;
            const adminUser = adminApproval ? users.find(u => Number(u.User_Id) === Number(adminApproval.User_Id)) : null;
            const meta = parseNotificationMeta(reqId);

            const lineItems = items.map(ri => {
                const invItem = inv.find(i => Number(i.Item_Id) === Number(ri.Item_Id));
                const itemName = invItem ? invItem.Name : `Supply Item #${ri.Item_Id}`;
                const qty = Number(ri.Quantity_Requested) || 1;
                return {
                    item: `${itemName} (${qty} units)`,
                    rawItem: itemName,
                    qty: qty,
                    cost: Number((qty * 15).toFixed(2))
                };
            });

            if (lineItems.length === 0) {
                const fallbackItem = inv[(reqId - 1) % Math.max(1, inv.length)];
                const itemName = fallbackItem ? fallbackItem.Name : 'Orphanage Welfare Assistance';
                lineItems.push({
                    item: `${itemName} (5 units)`,
                    rawItem: itemName,
                    qty: 5,
                    cost: 75.00
                });
            }

            const totalCost = lineItems.reduce((sum, li) => sum + (Number(li.cost) || 0), 0);
            const rawNames = lineItems.map(li => li.rawItem).join(', ');
            const rawStatus = String(req.Status || 'Pending Director').trim();
            let uiStatus = 'Pending Director Approval';
            if (/^pending\s*admin$/i.test(rawStatus)) {
                uiStatus = 'Pending Admin Approval';
            } else if (/^director\s*approv/i.test(rawStatus)) {
                uiStatus = 'Approved by Director';
            } else if (/^director\s*reject/i.test(rawStatus)) {
                uiStatus = 'Rejected by Director';
            } else if (/^admin\s*reject|^reject|^declin|^return/i.test(rawStatus)) {
                uiStatus = 'Rejected by Admin';
            } else if (/^approv|^receiv|^dispat/i.test(rawStatus)) {
                uiStatus = 'Approved';
            } else {
                uiStatus = 'Pending Director Approval';
            }

            let directorDecision = null;
            if (uiStatus === 'Rejected by Director' || uiStatus === 'Approved by Director' || uiStatus === 'Pending Admin Approval' || uiStatus === 'Approved' || uiStatus === 'Rejected by Admin') {
                const dirRejected = uiStatus === 'Rejected by Director';
                directorDecision = {
                    decision: dirRejected ? 'Rejected' : 'Approved',
                    reviewedBy: meta.directorBy || (directorUser ? `${directorUser.Username} (${directorUser.Role})` : 'Orphanage Director'),
                    decisionDate: directorApproval?.Decision_Date || req.Request_Date || '2026-10-19',
                    remarks: meta.directorRemarks || (dirRejected
                        ? `Rejected during Director review (Request #${reqId}).`
                        : (uiStatus === 'Approved by Director'
                            ? `Approved by Director for inventory supply fulfillment (Request #${reqId}).`
                            : `Approved by Director and sent to Admin (Request #${reqId}).`))
                };
            }

            let adminDecision = null;
            if (uiStatus === 'Approved' || uiStatus === 'Rejected by Admin') {
                const isApproved = uiStatus === 'Approved';
                adminDecision = {
                    decision: isApproved ? 'Approved' : 'Rejected',
                    approvedBy: meta.adminBy || (adminUser ? `${adminUser.Username} (${adminUser.Role})` : 'Orphanage Admin'),
                    decisionDate: adminApproval?.Decision_Date || req.Request_Date || '2026-10-19',
                    fundingSource: meta.fund || (isApproved ? 'General Orphanage Welfare Allocation' : 'N/A'),
                    remarks: meta.adminRemarks || meta.remarks || (isApproved
                        ? `Approved by Admin (Request #${reqId}).`
                        : `Rejected by Admin (Request #${reqId}).`),
                    disbursementRef: isApproved
                        ? (meta.paymentRef || (adminApproval ? `APR-SQL-${String(adminApproval.Approval_Id).padStart(3, '0')}` : `DISB-SQL-${String(reqId).padStart(3, '0')}`))
                        : null
                };
            }

            return {
                id: 'WR-2026-' + String(reqId).padStart(3, '0'),
                dbId: reqId,
                orphanageId: Number(req.Orphanage_Id || 1),
                title: meta.title || `Welfare Supply Request: ${rawNames}`,
                category: inferCategory(rawNames, meta.cat),
                beneficiaryName: meta.child || (home ? home.Name : 'Rumah Anak Yatim Kasih'),
                beneficiaryId: 'ORM-' + String(req.Orphanage_Id || 1).padStart(3, '0'),
                dorm: home ? `${home.Name} (${home.Address})` : 'Rumah Anak Yatim Kasih',
                urgency: meta.urgency || (reqId % 2 === 1 ? 'High' : 'Standard'),
                cost: totalCost,
                lineItems: lineItems,
                justification: meta.note || `Welfare & supply requisition submitted by ${user ? user.Username : 'staff'} for ${home ? home.Name : 'orphanage ward'}.`,
                requestedBy: user ? `${user.Username} (${user.Role})` : 'staff01 (Staff)',
                requestedDate: String(req.Request_Date || '').slice(0, 16) || '2026-10-19',
                status: uiStatus,
                directorDecision: directorDecision,
                adminDecision: adminDecision
            };
        });

        window.HopeHavenWelfareStore.saveAll(mapped);
        if (typeof window.renderDirectorWelfareRequests === 'function') window.renderDirectorWelfareRequests();
        if (typeof window.renderAdminRequests === 'function') window.renderAdminRequests();
        if (typeof window.renderStaffRequests === 'function') window.renderStaffRequests();
    }

    function syncInventoryRequisitions() {
        if (!window.HopeHavenInventory) return;
        const requests = db.data['welfare-request'] || [];
        if (requests.length === 0) {
            window.HopeHavenInventory.saveRequisitions([]);
            if (typeof window.renderAllStaffInventory === 'function') window.renderAllStaffInventory();
            if (typeof window.renderDirectorInventory === 'function') window.renderDirectorInventory();
            return;
        }

        const reqItems = db.data['request-item'] || [];
        const inv = db.data.inventory || [];
        const homes = db.data.orphanage || [];
        const users = db.data.user || [];
        const approvals = db.data['approval-history'] || [];

        const mappedReqs = requests.map(req => {
            const reqId = Number(req.Request_Id);
            const home = homes.find(h => Number(h.Orphanage_Id) === Number(req.Orphanage_Id));
            const user = users.find(u => Number(u.User_Id) === Number(req.User_Id));
            const ri = reqItems.find(item => Number(item.Request_Id) === reqId);
            const invItem = ri ? inv.find(i => Number(i.Item_Id) === Number(ri.Item_Id)) : inv[(reqId - 1) % Math.max(1, inv.length)];
            const approval = approvals.find(a => Number(a.Request_Id) === reqId);
            const approver = approval ? users.find(u => Number(u.User_Id) === Number(approval.User_Id)) : null;
            const meta = parseNotificationMeta(reqId);

            const itemName = invItem ? invItem.Name : (meta.title || `Supply Item #${reqId}`);
            const qty = ri ? (Number(ri.Quantity_Requested) || 1) : 5;
            const rawStatus = String(req.Status || 'Pending').trim();
            let status = 'Pending';
            if (/receiv/i.test(rawStatus)) {
                status = 'Received';
            } else if (/reject|declin|return/i.test(rawStatus)) {
                status = 'Rejected';
            } else if (/^pending\s*admin$/i.test(rawStatus) || /approv|dispat/i.test(rawStatus)) {
                status = 'Approved';
            }

            return {
                id: 'REQ-2026-' + String(reqId).padStart(3, '0'),
                dbId: reqId,
                item: itemName,
                itemId: invItem ? ('WINV-' + String(invItem.Item_Id).padStart(3, '0')) : null,
                unit: 'units',
                qty: qty,
                category: inferInventoryCategory(itemName),
                destination: home ? home.Name : 'Rumah Anak Yatim Kasih',
                priority: meta.urgency === 'Emergency' ? 'Critical' : (meta.urgency === 'High' ? 'Urgent' : 'Normal'),
                notes: meta.note || `Requisition #${reqId} (${home ? home.Address : 'Campus'})`,
                requestedBy: user ? `${user.Username} (${user.Role})` : 'staff01',
                status: status,
                statusLabel: status === 'Approved' ? 'Approved' : (status === 'Rejected' ? 'Returned' : (status === 'Received' ? 'Received by Staff' : 'Awaiting Approval')),
                directorRemarks: meta.directorRemarks || meta.remarks || (approval ? `${approval.Decision} on ${String(approval.Decision_Date).slice(0, 16)}` : ''),
                reviewedBy: approver ? approver.Username : (status === 'Pending' ? '' : (meta.directorBy || 'Orphanage Director')),
                time: String(req.Request_Date || '').slice(0, 16)
            };
        });

        window.HopeHavenInventory.saveRequisitions(mappedReqs);
        if (typeof window.renderAllStaffInventory === 'function') window.renderAllStaffInventory();
        if (typeof window.renderDirectorInventory === 'function') window.renderDirectorInventory();
    }

    function renderTopbarNotifications() {
        const listEl = document.getElementById('dropdown_notif_list');
        const bellCountEl = document.getElementById('topbar_bell_count');
        const unreadBadgeEl = document.getElementById('dropdown_unread_badge');
        const notifs = db.data.notification || [];
        const users = db.data.user || [];

        if (!listEl) return;

        if (notifs.length === 0) {
            if (bellCountEl) {
                bellCountEl.textContent = '0';
                bellCountEl.style.display = 'none';
            }
            if (unreadBadgeEl) {
                unreadBadgeEl.textContent = '0 New';
                unreadBadgeEl.style.background = '#f1f5f9';
            }
            listEl.innerHTML = '<div style="padding: 20px 16px; text-align: center; color: #64748b; font-size: 12.5px;">No notifications yet.</div>';
            return;
        }

        const unreadCount = notifs.filter(n => String(n.Status || '').toLowerCase() !== 'read').length;
        if (bellCountEl) {
            bellCountEl.textContent = String(unreadCount);
            bellCountEl.style.display = unreadCount > 0 ? 'flex' : 'none';
        }
        if (unreadBadgeEl) {
            unreadBadgeEl.textContent = `${unreadCount} New`;
            unreadBadgeEl.style.background = unreadCount > 0 ? '#e2e8f0' : '#f1f5f9';
        }

        const colors = ['red', 'amber', 'green', 'purple'];
        const icons = ['fa-bell', 'fa-clipboard-check', 'fa-hand-holding-heart', 'fa-box-open'];

        listEl.innerHTML = notifs.map((n, idx) => {
            const isUnread = String(n.Status || '').toLowerCase() !== 'read';
            const user = users.find(u => Number(u.User_Id) === Number(n.User_Id));
            const color = colors[idx % colors.length];
            const icon = icons[idx % icons.length];
            const title = `SQL Notification #${n.Notification_Id} (${user ? user.Username : 'User #' + n.User_Id})`;
            const msg = String(n.Message || '');

            return `
                <div class="notif-item ${isUnread ? 'unread' : ''}" data-notif-id="${esc(n.Notification_Id)}" onclick="handleSqlsrvNotificationClick(${Number(n.Notification_Id)}, '${escJs(title)}', '${escJs(msg)}')">
                    <div class="notif-item-icon ${color}">
                        <i class="fas ${icon}"></i>
                    </div>
                    <div class="notif-item-text">
                        <div class="notif-item-title">${esc(title)}</div>
                        <div class="notif-item-desc">${esc(msg)}</div>
                        <div class="notif-item-time">${esc(n.Status)} · User: ${esc(user ? `${user.Username} (${user.Role})` : '#' + n.User_Id)}</div>
                    </div>
                </div>
            `;
        }).join('');
    }

    window.handleSqlsrvNotificationClick = async function (notifId, title, details) {
        if (typeof window.handleNotificationClick === 'function') {
            window.handleNotificationClick(title, details);
        }
        try {
            await db.save('notifications/read', {notification_id: notifId});
            broadcastSync();
            await db.refresh();
        } catch (_) {}
    };

    function renderRegisterUsers() {
        const users = db.data.user || [];
        const homes = db.data.orphanage || [];

        const gradients = ['#374d36', '#3f4e63', '#5f527a', '#6b5d47'];
        const year = new Date().getFullYear();

        // 1. /register (System Admin Directory Table)
        const adminsTbody = document.getElementById('admins_tbody');
        if (adminsTbody) {
            const adminUsers = users.filter(u => ['admin', 'administrator'].includes(String(u.Role || '').trim().toLowerCase()));
            if (adminUsers.length > 0) {
                adminsTbody.innerHTML = adminUsers.map((u, idx) => {
                    const rawName = String(u.Username || 'admin');
                    const idMatch = rawName.match(/\((ADM-[0-9]{4}-[0-9]{3,4})\)/i);
                    const code = idMatch ? idMatch[1].toUpperCase() : `USR-SQL-${String(u.User_Id).padStart(3, '0')}`;
                    const username = rawName.replace(/\s*\(ADM-[0-9]{4}-[0-9]{3,4}\)\s*$/i, '').trim() || rawName;
                    const role = String(u.Role || 'Admin');
                    const initials = username.replace(/[^A-Za-z0-9]/g, '').slice(0, 2).toUpperCase() || 'AD';
                    const email = u.Email || (username.includes('@') ? username : `${username.toLowerCase().replace(/[^a-z0-9.]/g, '')}@hopehaven.org`);
                    const grad = gradients[idx % gradients.length];

                    return `
                        <tr data-sqlsrv-user="true" data-admin-id="${esc(code)}" data-name="${esc(username)}" data-email="${esc(email)}">
                            <td>
                                <span class="badge-admin-id">
                                    <i class="fas fa-database"></i> ${esc(code)}
                                </span>
                            </td>
                            <td>
                                <div class="admin-profile-cell">
                                    <div class="admin-avatar" style="background: ${grad};">${esc(initials)}</div>
                                    <div>
                                        <div class="admin-cell-name">${esc(username)}</div>
                                        <div class="admin-cell-email">Account #${esc(u.User_Id)}</div>
                                    </div>
                                </div>
                            </td>
                            <td><code>${esc(email)}</code></td>
                            <td>
                                <span class="badge-role super">
                                    <i class="fas fa-user-shield"></i> ${esc(role)}
                                </span>
                            </td>
                            <td><span style="color: #334155; font-size: 12px; font-weight: 500;">HopeHaven Portal</span></td>
                            <td>
                                <span class="status-indicator active">
                                    <span class="status-dot"></span> Active
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <button class="table-action-btn" onclick="viewCredentialsModal('${escJs(code)}', '${escJs(username)}', '${escJs(email)}', '${escJs(role)}', 'HopeHaven Portal')">
                                    <i class="fas fa-file-invoice"></i> Voucher
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');
            } else {
                adminsTbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#64748b;padding:24px;">No administrator accounts registered in SQL Server yet.</td></tr>';
            }

            const totalRows = adminUsers.length;
            const statTotal = document.getElementById('stat_total_admins');
            const badgeCount = document.getElementById('admin_count_badge');
            if (statTotal) statTotal.textContent = `${totalRows} Admins`;
            if (badgeCount) badgeCount.textContent = `${totalRows} Registered`;

            const maxNum = adminUsers.reduce((max, u) => {
                const m = String(u.Username || '').match(/ADM-\d{4}-(\d+)/i);
                const n = m ? parseInt(m[1], 10) : 0;
                return Math.max(max, isNaN(n) ? 0 : n);
            }, 0);
            const nextNum = Math.max(adminUsers.length + 1, maxNum + 1);
            window.nextIdNumber = nextNum;
            const nextCode = `ADM-${year}-${String(nextNum).padStart(3, '0')}`;
            const nextEl = document.getElementById('stat_next_id');
            if (nextEl) nextEl.textContent = nextCode;
            const adminIdInput = document.getElementById('admin_id');
            if (adminIdInput) adminIdInput.value = nextCode;
        }

        // 2. /register-director (Orphanage Director Directory Table)
        const directorsTbody = document.getElementById('directors_tbody');
        if (directorsTbody) {
            const directorUsers = users.filter(u => String(u.Role || '').trim().toLowerCase() === 'director');
            const coveredHomeIds = new Set();
            const authorizerLabel = currentPortalAuthorizer();

            if (directorUsers.length > 0) {
                const rowsHtml = directorUsers.map((u, idx) => {
                    const rawName = String(u.Username || 'Director');
                    const idMatch = rawName.match(/\((DIR-[0-9]{4}-[0-9]{3,4})\)/i);
                    const dirCode = idMatch ? idMatch[1].toUpperCase() : `USR-SQL-${String(u.User_Id).padStart(3, '0')}`;
                    const cleanName = rawName.replace(/\s*\(DIR-[0-9]{4}-[0-9]{3,4}\)\s*$/i, '').trim() || rawName;
                    const home = u.Orphanage_Id ? homes.find(h => Number(h.Orphanage_Id) === Number(u.Orphanage_Id)) : null;
                    if (u.Orphanage_Id) {
                        coveredHomeIds.add('id:' + Number(u.Orphanage_Id));
                    } else if (u.Orphanage_Name) {
                        coveredHomeIds.add('name:' + String(u.Orphanage_Name).trim().toLowerCase());
                    }
                    const orphanageLabel = home
                        ? `${home.Name}${home.Address ? ' (' + home.Address + ')' : ''}`
                        : (u.Orphanage_Name || 'Assigned Orphanage');
                    const initials = cleanName.split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase() || 'DR';
                    const email = u.Email || (cleanName.includes('@') ? cleanName : `${cleanName.toLowerCase().replace(/[^a-z0-9]/g, '.').replace(/\.+/g, '.').replace(/^\.|\.$/g, '')}@hopehaven.org`);
                    const grad = gradients[idx % gradients.length];

                    return `
                        <tr data-sqlsrv-director="true" data-director-id="${esc(dirCode)}">
                            <td>
                                <span class="badge-admin-id">
                                    <i class="fas fa-id-badge"></i> ${esc(dirCode)}
                                </span>
                            </td>
                            <td>
                                <div class="admin-profile-cell">
                                    <div class="admin-avatar" style="background: ${grad};">${esc(initials)}</div>
                                    <div>
                                        <div class="admin-cell-name">${esc(cleanName)}</div>
                                        <div class="admin-cell-email">Orphanage Director</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span style="display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;padding:3px 10px;border-radius:999px;background:#eef2e5;color:#2f6145;">
                                    <i class="fas fa-home"></i> ${esc(orphanageLabel)}
                                </span>
                            </td>
                            <td><code>${esc(email)}</code></td>
                            <td><span style="color: #334155; font-size: 12px; font-weight: 500;">${esc(authorizerLabel)}</span></td>
                            <td>
                                <span class="status-indicator active">
                                    <span class="status-dot"></span> Active
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <button class="table-action-btn" onclick="viewDirectorVoucherModal('${escJs(dirCode)}', '${escJs(cleanName)}', '${escJs(orphanageLabel)}', '${escJs(email)}', '${escJs(authorizerLabel)}')">
                                    <i class="fas fa-file-invoice"></i> Voucher
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');

                directorsTbody.innerHTML = rowsHtml;
            } else {
                directorsTbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#64748b;padding:24px;">No director accounts registered in SQL Server yet.</td></tr>';
            }

            const statTotalDirs = document.getElementById('stat_total_directors');
            const badgeDirCount = document.getElementById('director_count_badge');
            const statCovered = document.getElementById('stat_covered_orphanages');
            if (statTotalDirs) statTotalDirs.textContent = `${directorUsers.length} Directors`;
            if (badgeDirCount) badgeDirCount.textContent = `${directorUsers.length} Registered`;
            if (statCovered) statCovered.textContent = `${coveredHomeIds.size} Homes`;

            const maxDirNum = directorUsers.reduce((max, u) => {
                const m = String(u.Username || '').match(/DIR-\d{4}-(\d+)/i);
                const n = m ? parseInt(m[1], 10) : 0;
                return Math.max(max, isNaN(n) ? 0 : n);
            }, 0);
            const nextDirNum = Math.max(directorUsers.length + 1, maxDirNum + 1);
            window.nextDirectorIdNumber = nextDirNum;
            const nextDirCode = `DIR-${year}-${String(nextDirNum).padStart(3, '0')}`;
            const nextDirEl = document.getElementById('stat_next_director_id');
            if (nextDirEl) nextDirEl.textContent = nextDirCode;
            const dirIdInput = document.getElementById('director_id');
            if (dirIdInput) dirIdInput.value = nextDirCode;
        }
    }

    function renderDirectorProfile() {
        const hero = document.querySelector('.dir-profile-hero');
        if (!hero) return;

        const users = db.data.user || [];
        const homes = db.data.orphanage || [];
        const directors = users.filter(u => String(u.Role || '').toLowerCase() === 'director');
        if (directors.length === 0) return;

        let savedId = null;
        try {
            savedId = localStorage.getItem('hopehaven_active_director_id');
        } catch (_) {}
        const activeDir = (savedId ? directors.find(d => String(d.User_Id) === String(savedId)) : null) || directors[0];
        if (!activeDir) return;

        const rawName = String(activeDir.Username || 'Sister Sarah');
        const cleanName = rawName.replace(/\s*\(DIR-[0-9]{4}-[0-9]{3,4}\)\s*$/i, '').trim() || rawName;
        const initials = cleanName.split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase() || 'DR';

        let matchedHome = activeDir.Orphanage_Id ? homes.find(h => Number(h.Orphanage_Id) === Number(activeDir.Orphanage_Id)) : null;
        if (!matchedHome && activeDir.Orphanage_Name) {
            matchedHome = homes.find(h => String(activeDir.Orphanage_Name).toLowerCase().includes(String(h.Name || '').toLowerCase()));
        }
        const homeLabel = matchedHome
            ? `${matchedHome.Name}${matchedHome.Address ? ' (' + matchedHome.Address + ')' : ''}`
            : (activeDir.Orphanage_Name || 'HopeHaven Orphanage');

        const avatarEl = hero.querySelector('.dir-avatar-circle');
        if (avatarEl) avatarEl.textContent = initials;

        const nameEl = hero.querySelector('.dir-profile-name');
        if (nameEl) {
            const badge = nameEl.querySelector('.dir-badge-pill');
            nameEl.textContent = cleanName + ' ';
            if (badge) nameEl.appendChild(badge);
        }

        const titleEl = hero.querySelector('.dir-profile-title');
        if (titleEl) {
            titleEl.textContent = `Orphanage Director · ${homeLabel}`;
        }

        const fieldSpans = document.querySelectorAll('.dir-info-grid .dir-field-box span');
        if (fieldSpans.length >= 5) {
            const email = cleanName.includes('@')
                ? cleanName
                : `${cleanName.toLowerCase().replace(/[^a-z0-9]/g, '.').replace(/\.+/g, '.').replace(/^\.|\.$/g, '')}@hopehaven.org.my`;
            fieldSpans[0].textContent = email;
            fieldSpans[4].textContent = `${homeLabel} · Director User #${activeDir.User_Id}`;
        }
    }

    function populateReqChildSelect() {
        const sel = document.getElementById('req_child_select');
        if (!sel) return;
        const children = window.HopeHavenChildStore?.getAll?.() || [];
        if (children.length === 0) return;

        const current = sel.value;
        sel.innerHTML = children.map(c => {
            const dorm = c.dorm || 'Rumah Anak Yatim Kasih';
            const val = `${c.name}|${c.id}|${dorm}`;
            return `<option value="${esc(val)}">${esc(c.name)} (${esc(dorm)})</option>`;
        }).join('');
        if ([...sel.options].some(o => o.value === current)) sel.value = current;
    }

    function renderDashboardWelfare() {
        const requests = (window.HopeHavenWelfareStore?.getAll?.() || [])
            .filter(r => ['Pending Admin Approval', 'Approved', 'Rejected by Admin'].includes(r.status));
        const pendingList = requests.filter(r => r.status === 'Pending Admin Approval');
        const pendingCount = pendingList.length;
        const pendingAmount = pendingList.reduce((sum, r) => sum + (Number(r.cost) || 0), 0);

        // Admin Dashboard: Pending Approvals & Action Queue card
        const pendingCountEl = document.getElementById('admin_queue_pending_count');
        const pendingAmtEl = document.getElementById('admin_queue_pending_amount');
        const pendingListEl = document.getElementById('admin_pending_approvals_list');
        if (db.loaded) {
            if (pendingCountEl) pendingCountEl.textContent = String(pendingCount);
            if (pendingAmtEl) {
                pendingAmtEl.textContent = 'RM ' + pendingAmount.toLocaleString('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            }
            if (pendingListEl) {
                if (pendingList.length === 0) {
                    pendingListEl.innerHTML = '<div class="admin-feed-empty">All caught up — no welfare requests awaiting admin approval.</div>';
                } else {
                    pendingListEl.innerHTML = pendingList.slice(0, 5).map(r => {
                        const urgency = String(r.urgency || 'Standard');
                        const badgeClass = /high|urgent|critical|emergency/i.test(urgency) ? 'is-urgent' : 'is-standard';
                        const costText = 'RM ' + Number(r.cost || 0).toLocaleString('en-US', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                        return `
                            <div class="admin-feed-item">
                                <div class="admin-feed-main">
                                    <div class="admin-feed-title-row">
                                        <span class="admin-feed-title">${esc(r.title)}</span>
                                        <span class="admin-feed-badge ${badgeClass}">${esc(urgency)}</span>
                                    </div>
                                    <div class="admin-feed-sub">${esc(r.id)} · ${esc(r.dorm || r.beneficiaryName)} · ${esc(r.requestedDate)}</div>
                                </div>
                                <div class="admin-feed-right">
                                    <span class="admin-feed-amount">${esc(costText)}</span>
                                    <a href="/welfare-requests" class="admin-queue-review-btn">Review</a>
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            }
        }

        const isAdminPage = document.body?.dataset?.portalRole === 'admin';
        if (isAdminPage) {
            const kpiPurple = document.querySelector('.kpi-card.c-purple');
            if (kpiPurple && db.loaded) {
                const pill = kpiPurple.querySelector('.kpi-pill');
                const val = kpiPurple.querySelector('.kpi-value');
                const cmp = kpiPurple.querySelector('.kpi-compare');
                if (pill) pill.innerHTML = `<i class="fas fa-clock"></i> ${pendingCount} Review`;
                if (val) val.textContent = `${requests.length} Tickets`;
                if (cmp) {
                    cmp.textContent = requests.length === 0
                        ? 'No welfare requests recorded yet'
                        : `${pendingCount} awaiting admin review · ${requests.filter(r => r.status === 'Approved').length} approved`;
                }
            }
            const quickLinkMeta = document.querySelector('.subsystem-admin-card.s-requests .s-meta');
            if (quickLinkMeta && db.loaded) {
                quickLinkMeta.innerHTML = `<i class="fas fa-clipboard-check"></i> ${pendingCount} Pending Review`;
            }
        }

        const recentSupportTbody = document.querySelector('.adminator-table tbody');
        if (recentSupportTbody) {
            if (requests.length === 0) {
                if (db.loaded) {
                    recentSupportTbody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#64748b;padding:18px;">No support requests recorded yet.</td></tr>';
                }
                return;
            }
            recentSupportTbody.innerHTML = requests.slice(0, 5).map(r => {
                const tagClass = r.status === 'Approved' ? 'tag-new' : (r.status === 'Rejected by Admin' ? 'tag-unavail' : 'tag-used');
                const tagLabel = r.status === 'Pending Admin Approval' ? 'Awaiting Admin' : r.status;
                return `
                    <tr>
                        <td><strong>${esc(r.title)}</strong></td>
                        <td><span class="adminator-tag ${tagClass}">${esc(tagLabel)}</span></td>
                        <td>${esc(r.beneficiaryName)}</td>
                        <td style="text-align: right; font-weight: 700; color: #10b981;">RM ${Number(r.cost || 0).toFixed(0)}</td>
                    </tr>
                `;
            }).join('');
        }
    }

    // Intercept form submissions across Welfare Requests, Approvals, Director Reviews, and User Registration
    document.addEventListener('submit', async event => {
        const form = event.target;

        // 1. Staff Submit New Welfare Request (#modal_staff_create_request on /staff/welfare-requests)
        if (form.closest('#modal_staff_create_request')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (form.dataset.saving) return;

            const rawBeneficiary = (document.getElementById('req_child_select')?.value || '').trim();
            const childParts = rawBeneficiary.includes('|') ? rawBeneficiary.split('|') : [rawBeneficiary, 'ORPH-HOME', rawBeneficiary];
            const childName = childParts[0] || 'IOWRMS Orphanage';
            const childId = childParts[1] || 'ORPH-HOME';
            const dorm = childParts[2] || childName;

            const title = document.getElementById('req_title_input')?.value?.trim() || '';
            const category = document.getElementById('req_cat_input')?.value || 'Medical / Surgical';
            const urgency = document.getElementById('req_urgency_input')?.value || 'High';
            const justification = document.getElementById('req_justification_input')?.value?.trim() || '';

            const lineItems = [];
            let totalCost = 0;
            document.querySelectorAll('#requisition_items_container .req-line-item-row').forEach(row => {
                const name = row.querySelector('.line-item-name')?.value?.trim() || '';
                const cost = parseFloat(row.querySelector('.line-item-cost')?.value) || 0;
                if (name) {
                    lineItems.push({
                        item: name,
                        qty: Math.max(1, Math.round(cost / 15) || 1),
                        cost: cost
                    });
                    totalCost += cost;
                }
            });

            if (!title || lineItems.length === 0) {
                notify('Please enter a request title and at least one item.', false);
                return;
            }

            form.dataset.saving = 'true';
            const btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                const res = await db.save('request', {
                    title: title,
                    category: category,
                    beneficiary_name: childName,
                    beneficiary_id: childId,
                    dorm: dorm,
                    urgency: urgency,
                    cost: totalCost,
                    justification: justification,
                    requested_by: document.body?.dataset?.portalUserName || 'Staff',
                    line_items: lineItems
                });

                window.closeStaffWelfareModal?.('modal_staff_create_request');
                form.reset();
                const childInput = document.getElementById('req_child_select');
                if (childInput && rawBeneficiary) {
                    childInput.value = rawBeneficiary;
                }
                const reqId = res.request?.Request_Id || '';
                notify(`Support request #WR-2026-${String(reqId).padStart(3, '0')} (RM ${totalCost.toFixed(2)}) sent to Director for review.`, true);
                broadcastSync();
                await db.refresh();
            } catch (err) {
                notify(err.message, false);
            } finally {
                delete form.dataset.saving;
                if (btn) btn.disabled = false;
            }
            return;
        }

        // 1b. Director Approve Welfare Request -> Forward to Admin (#modal_director_welfare_approve)
        if (form.closest('#modal_director_welfare_approve')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (form.dataset.saving) return;

            const ticketId = document.getElementById('dir_approve_ticket_id')?.value || '';
            const remarks = document.getElementById('dir_approve_remarks')?.value?.trim() || 'Approved by Director and forwarded to Admin.';
            const directorName = document.getElementById('dir_approve_name')?.value || currentPortalUserLabel();
            const dbReqId = extractDbRequestId(ticketId);

            if (!dbReqId) {
                notify('Invalid Welfare Request ID.', false);
                return;
            }

            form.dataset.saving = 'true';
            const btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                await db.save('decision', {
                    request_id: dbReqId,
                    stage: 'director',
                    decision: 'Approved',
                    approved_by: directorName,
                    remarks: remarks
                });

                window.closeDirectorWelfareModal?.('modal_director_welfare_approve');
                notify(`Request #${ticketId} approved and forwarded to Admin.`, true);
                broadcastSync();
                await db.refresh();
            } catch (err) {
                notify(err.message, false);
            } finally {
                delete form.dataset.saving;
                if (btn) btn.disabled = false;
            }
            return;
        }

        // 1c. Director Reject Welfare Request (#modal_director_welfare_reject)
        if (form.closest('#modal_director_welfare_reject')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (form.dataset.saving) return;

            const ticketId = document.getElementById('dir_reject_ticket_id')?.value || '';
            const reason = document.getElementById('dir_reject_reason')?.value?.trim() || 'Rejected during Director review.';
            const directorName = document.getElementById('dir_reject_name')?.value || currentPortalUserLabel();
            const dbReqId = extractDbRequestId(ticketId);

            if (!dbReqId) {
                notify('Invalid Welfare Request ID.', false);
                return;
            }

            form.dataset.saving = 'true';
            const btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                await db.save('decision', {
                    request_id: dbReqId,
                    stage: 'director',
                    decision: 'Rejected',
                    approved_by: directorName,
                    remarks: reason
                });

                window.closeDirectorWelfareModal?.('modal_director_welfare_reject');
                notify(`Request #${ticketId} rejected by Director.`, false);
                broadcastSync();
                await db.refresh();
            } catch (err) {
                notify(err.message, false);
            } finally {
                delete form.dataset.saving;
                if (btn) btn.disabled = false;
            }
            return;
        }

        // 2. Admin Approve Welfare Request (#modal_admin_approve on /welfare-requests) -> redirect to Billplz payment gateway
        if (form.closest('#modal_admin_approve')) {
            event.preventDefault();
            event.stopImmediatePropagation();

            const ticketId = document.getElementById('approve_ticket_id')?.value || '';
            const fundSource = document.getElementById('approve_fund_source')?.value || 'General Orphanage Welfare Allocation';
            const remarks = document.getElementById('approve_remarks')?.value?.trim() || 'Approved by Admin and paid via Billplz payment gateway.';
            const adminName = document.getElementById('approve_admin_name')?.value || currentPortalUserLabel();
            const btn = form.querySelector('[type="submit"]');

            if (typeof window.initiateWelfarePayment === 'function') {
                window.initiateWelfarePayment(ticketId, btn, {
                    adminName: adminName,
                    fundingSource: fundSource,
                    remarks: remarks
                });
            } else {
                notify('Payment gateway handler is not available on this page.', false);
            }
            return;
        }

        // 3. Admin Reject Welfare Request (#modal_admin_reject on /welfare-requests)
        if (form.closest('#modal_admin_reject')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (form.dataset.saving) return;

            const ticketId = document.getElementById('reject_ticket_id')?.value || '';
            const reason = document.getElementById('reject_reason')?.value?.trim() || 'Rejected after Admin review.';
            const adminName = document.getElementById('reject_admin_name')?.value || currentPortalUserLabel();
            const dbReqId = extractDbRequestId(ticketId);

            if (!dbReqId) {
                notify('Invalid Welfare Request ID.', false);
                return;
            }

            form.dataset.saving = 'true';
            const btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                await db.save('decision', {
                    request_id: dbReqId,
                    stage: 'admin',
                    decision: 'Rejected',
                    approved_by: adminName,
                    funding_source: 'N/A',
                    remarks: reason
                });

                window.closeAdminModal?.('modal_admin_reject');
                notify(`Welfare Request #${ticketId} rejected. Decision published to Director and Staff.`, false);
                broadcastSync();
                await db.refresh();
            } catch (err) {
                notify(err.message, false);
            } finally {
                delete form.dataset.saving;
                if (btn) btn.disabled = false;
            }
            return;
        }

        // 4. Staff Supply Request Modal (#modal_staff_request_supplies on /staff/inventory) -> also saves to SQL Server Welfare_Request + Request_Item
        if (form.closest('#modal_staff_request_supplies')) {
            const cat = document.getElementById('req_category_select')?.value || 'Medical';
            const itemName = document.getElementById('req_item_input')?.value?.trim() || '';
            const qty = parseInt(document.getElementById('req_qty_input')?.value, 10) || 1;
            const dest = document.getElementById('req_destination_input')?.value?.trim() || 'Rumah Anak Yatim Kasih';
            const priority = document.getElementById('req_priority_select')?.value || 'Normal';
            const notes = document.getElementById('req_notes_input')?.value?.trim() || 'Routine supply request';

            if (itemName) {
                db.save('request', {
                    title: `${itemName} (${qty} units)`,
                    category: cat,
                    beneficiary_name: dest,
                    dorm: dest,
                    urgency: priority === 'Critical' ? 'Emergency' : (priority === 'Urgent' ? 'High' : 'Standard'),
                    cost: qty * 15,
                    justification: notes,
                    requested_by: document.body?.dataset?.portalUserName || 'Staff',
                    line_items: [{item: itemName, qty: qty, cost: qty * 15}]
                }).then(() => {
                    broadcastSync();
                    return db.refresh();
                }).catch(() => {});
            }
            return;
        }

        // 5. Admin Provision Form (#admin_provision_form on /register) -> saves Admin to SQL Server dbo.[User] & dbo.Notification
        if (form.id === 'admin_provision_form') {
            const fullName = document.getElementById('admin_full_name')?.value?.trim() || '';
            const email = document.getElementById('admin_email')?.value?.trim() || '';
            const adminId = document.getElementById('admin_id')?.value?.trim() || '';
            const pw = document.getElementById('admin_password')?.value || '';
            const pwConfirm = document.getElementById('admin_password_confirmation')?.value || '';

            if (fullName && pw && pw === pwConfirm) {
                db.save('user', {
                    username: fullName,
                    role: 'Admin',
                    email: email,
                    password: pw,
                    admin_id: adminId
                }).then(() => {
                    broadcastSync();
                    return db.refresh();
                }).catch(err => console.warn('SQL Server user save error:', err.message));
            }
            return;
        }

        // 5b. Director Provision Form (#director_provision_form on /register-director) -> saves Director + Orphanage to dbo.[User]
        if (form.id === 'director_provision_form') {
            const orphanageName = document.getElementById('director_orphanage_name')?.value?.trim() || '';
            const normalizedHomeInput = orphanageName.toLowerCase();
            const matchedHome = (db.data.orphanage || []).find(h => {
                const base = String(h.Name || '').trim().toLowerCase();
                const full = h.Address ? `${base} (${String(h.Address).trim().toLowerCase()})` : base;
                return base === normalizedHomeInput || full === normalizedHomeInput;
            });
            const orphanageId = matchedHome ? Number(matchedHome.Orphanage_Id) : null;
            const fullName = document.getElementById('director_full_name')?.value?.trim() || '';
            const email = document.getElementById('director_email')?.value?.trim() || '';
            const directorId = document.getElementById('director_id')?.value?.trim() || '';
            const pw = document.getElementById('director_password')?.value || '';
            const pwConfirm = document.getElementById('director_password_confirmation')?.value || '';

            if (fullName && orphanageName && pw && pw === pwConfirm) {
                db.save('user', {
                    username: fullName,
                    role: 'Director',
                    email: email,
                    password: pw,
                    admin_id: directorId,
                    orphanage_id: orphanageId,
                    orphanage_name: orphanageName
                }).then(() => {
                    broadcastSync();
                    return db.refresh();
                }).catch(err => console.warn('SQL Server director save error:', err.message));
            }
            return;
        }
    }, true);

    function applyWelfareOverrides() {
        // Wrap Director Broadcast Directive to persist into SQL Server dbo.Notification
        if (typeof window.directEmergencyNotice === 'function' && !window.directEmergencyNotice._sqlsrvWrapped) {
            const wrappedNotice = async function () {
                const notice = prompt('Broadcast Directive to All Caregivers & Staff on Duty:\n(Saved to SQL Server Notification Ledger)', 'Urgent Advisory: Review evening ward check-in and medical supplies.');
                if (!notice || !notice.trim()) return;
                const users = db.data.user || [];
                let activeDir = null;
                try {
                    const savedId = localStorage.getItem('hopehaven_active_director_id');
                    if (savedId) activeDir = users.find(u => String(u.User_Id) === String(savedId));
                } catch (_) {}
                if (!activeDir) activeDir = users.find(u => /director/i.test(String(u.Role || ''))) || users[0];

                try {
                    await db.save('notification', {
                        Message: `[Director Directive] ${notice.trim()}`.slice(0, 500),
                        Status: 'Unread',
                        User_Id: Number(activeDir?.User_Id || 1)
                    });
                    notify(`Director Directive saved & broadcast: "${notice.trim()}"`, true);
                    broadcastSync();
                    await db.refresh();
                } catch (err) {
                    notify(err.message, false);
                }
            };
            wrappedNotice._sqlsrvWrapped = true;
            window.directEmergencyNotice = wrappedNotice;
        }

        // Staff Child Welfare Storeroom Supply Request modal (#modal_storeroom_request) -> SQL Server Welfare_Request + Request_Item
        window.handleStoreroomRequestSubmit = async function (event) {
            event.preventDefault();
            const cat = document.getElementById('storeroom_req_category')?.value?.trim() || 'Ward Supplies';
            const desc = document.getElementById('storeroom_req_desc')?.value?.trim() || '';
            const priority = document.getElementById('storeroom_req_priority')?.value || 'Standard';
            if (!desc) {
                notify('Please enter the supply item description and quantity.', false);
                return;
            }

            let activeOrphId = 1;
            try {
                activeOrphId = Number(localStorage.getItem('hopehaven_active_staff_orphanage_id') || 1) || 1;
            } catch (_) {}
            const home = (db.data.orphanage || []).find(h => Number(h.Orphanage_Id) === activeOrphId);
            const homeName = home ? home.Name : 'Rumah Anak Yatim Kasih';

            try {
                const res = await db.save('request', {
                    title: `Storeroom Supply: ${desc}`.slice(0, 150),
                    category: cat,
                    beneficiary_name: 'Residential Ward',
                    dorm: homeName,
                    urgency: priority,
                    cost: 50,
                    justification: `Category: ${cat} | Requested item: ${desc}`,
                    requested_by: document.body?.dataset?.portalUserName || 'Staff',
                    line_items: [{item: desc.slice(0, 150), qty: 1, cost: 50}]
                });
                event.target.reset();
                window.closeStaffModal?.('modal_storeroom_request');
                const reqId = res.request?.Request_Id || '';
                if (typeof window.notifyStaff === 'function') {
                    window.notifyStaff('Supply Request Saved', `Requisition WR-${reqId || 'SQL'} saved to database and routed to Director.`, 'warning', 'fas fa-dolly');
                } else {
                    notify(`Supply Request WR-${reqId || 'SQL'} saved to SQL Server.`, true);
                }
                broadcastSync();
                await db.refresh();
            } catch (err) {
                notify(err.message, false);
            }
        };
    }

    document.addEventListener('care-data-loaded', populateReqChildSelect);

    document.addEventListener('DOMContentLoaded', () => {
        populateReqChildSelect();
        setTimeout(applyWelfareOverrides, 250);

        // Hook markAllNotificationsRead in topbar to update SQL Server dbo.Notification
        const origMarkRead = window.markAllNotificationsRead;
        window.markAllNotificationsRead = async function (e) {
            if (typeof origMarkRead === 'function') origMarkRead(e);
            try {
                await db.save('notifications/read', {});
                broadcastSync();
                await db.refresh();
            } catch (_) {}
        };

        // Hook Director Inventory Sign & Reject buttons on /director/inventory-requests to also save to SQL Server Approval_History & Welfare_Request
        const origSubmitDirectorSign = window.submitDirectorSign;
        if (typeof origSubmitDirectorSign === 'function') {
            window.submitDirectorSign = async function () {
                const reqIdText = document.getElementById('sign_req_id')?.textContent || '';
                const remarks = document.getElementById('director_approval_remarks')?.value || 'Approved by Director';
                const checked = document.getElementById('director_auth_check')?.checked;
                origSubmitDirectorSign();
                if (!checked) return;
                const dbReqId = extractDbRequestId(reqIdText);
                if (dbReqId) {
                    try {
                        await db.save('decision', {
                            request_id: dbReqId,
                            stage: 'director_inventory',
                            decision: 'Approved',
                            approved_by: currentPortalUserLabel(),
                            funding_source: 'Central Storeroom Inventory Allocation',
                            remarks: remarks
                        });
                        broadcastSync();
                        await db.refresh();
                    } catch (_) {}
                }
            };
        }

        const origSubmitDirectorReject = window.submitDirectorReject;
        if (typeof origSubmitDirectorReject === 'function') {
            window.submitDirectorReject = async function () {
                const reqIdText = document.getElementById('reject_req_id_input')?.value || '';
                const reason = document.getElementById('director_reject_reason')?.value?.trim() || '';
                origSubmitDirectorReject();
                if (!reason) return;
                const dbReqId = extractDbRequestId(reqIdText);
                if (dbReqId) {
                    try {
                        await db.save('decision', {
                            request_id: dbReqId,
                            stage: 'director_inventory',
                            decision: 'Rejected',
                            approved_by: currentPortalUserLabel(),
                            funding_source: 'N/A',
                            remarks: reason
                        });
                        broadcastSync();
                        await db.refresh();
                    } catch (_) {}
                }
            };
        }

        if (window.HopeHavenSync) {
            window.HopeHavenSync.subscribe(SYNC_KEY, () => db.refresh().catch(() => {}));
        }
    });

    db.ready = db.refresh();
    db.ready.catch(err => console.warn('SQL Server welfare sync notice:', err.message));
})();
