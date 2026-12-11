/* Connect Donor, Donation, Donation Item, Donation Allocation, and Donation Receipt views & forms to MariaDB (iowrms_db). */
(() => {
    'use strict';

    const SYNC_KEY = 'hopehaven_mariadb_donations_sync_ts';
    const esc = value => window.HopeHavenSync ? window.HopeHavenSync.escape(value) : String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const today = () => new Date().toLocaleDateString('en-CA');
    const initials = name => {
        const words = String(name || 'Donor').trim().split(/\s+/).filter(Boolean);
        if (words.length >= 2) return (words[0][0] + words[1][0]).toUpperCase();
        return (words[0] || 'DN').substring(0, 2).toUpperCase();
    };
    const fmtMoney = val => 'RM ' + (Number(val) || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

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
                : (result.message || 'Could not save or load MariaDB donation records.');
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

    const db = window.HopeHavenMariadbDonations = {
        loaded: false,
        data: {
            donor: [],
            donation: [],
            'donation-item': [],
            'donation-allocation': [],
            'donation-receipt': []
        },
        save: (endpoint, payload) => api('/donation-data/' + endpoint, payload),
        async refresh() {
            const snapshot = await api('/donation-data');
            db.data = Object.assign({}, db.data, snapshot);
            db.loaded = true;
            renderAll();
            document.dispatchEvent(new CustomEvent('mariadb-donations-loaded', {detail: db.data}));
            return db.data;
        }
    };

    function getEnrichedDonations() {
        const donors = db.data.donor || [];
        const donations = db.data.donation || [];
        const items = db.data['donation-item'] || [];
        const allocations = db.data['donation-allocation'] || [];
        const receipts = db.data['donation-receipt'] || [];

        return donations.map(don => {
            const donor = donors.find(d => Number(d.Donor_Id) === Number(don.Donor_Id));
            const receipt = receipts.find(r => Number(r.Donation_Id) === Number(don.Donation_Id));
            const donItems = items.filter(i => Number(i.Donation_id) === Number(don.Donation_Id));
            const primaryItem = donItems[0];
            const alloc = primaryItem
                ? allocations.find(a => Number(a.Donation_Item_Id) === Number(primaryItem.Donation_Item_Id))
                : null;
            const rawType = String(don.Donation_Type || 'Monetary');
            const isInKind = /in-kind|goods|material|item/i.test(rawType);
            const normType = isInKind ? 'In-Kind' : 'Monetary';
            const rcpRef = receipt?.Receipt_reference || ('RCP-' + new Date().getFullYear() + '-' + String(don.Donation_Id).padStart(4, '0'));

            return {
                donationId: don.Donation_Id,
                receiptNo: rcpRef,
                receiptDate: receipt?.Receipt_date || don.Donation_Date || today(),
                date: don.Donation_Date || today(),
                donorId: don.Donor_Id,
                donor: donor ? donor.Donor_name : ('Donor #' + don.Donor_Id),
                donorEmail: donor?.Email || '',
                donorPhone: donor?.Contact_number || '',
                type: normType,
                rawType: rawType,
                amount: Number(don.Amount) || 0,
                channel: rawType.includes('·') ? rawType.split('·')[1].trim() : (isInKind ? 'Hand-Delivered Goods' : 'Direct Contribution'),
                fund: primaryItem ? primaryItem.Item_name : 'General Orphanage Welfare',
                quantity: primaryItem ? Number(primaryItem.Quantity) || 1 : 1,
                allocatedQty: alloc ? Number(alloc.Quantity_Allocated) || 1 : (primaryItem ? Number(primaryItem.Quantity) || 1 : 1),
                orphanageId: alloc ? alloc.Orphanage_Id : 1,
                allocationDate: alloc ? alloc.Allocation_date : (don.Donation_Date || today()),
                staff: document.body?.dataset?.portalUserName || 'Portal User',
                notes: primaryItem
                    ? `${primaryItem.Item_name} (Qty: ${primaryItem.Quantity}${alloc ? ' · Allocated to Orphanage #' + alloc.Orphanage_Id : ''})`
                    : 'Verified contribution'
            };
        });
    }

    function getEnrichedDonors() {
        const donors = db.data.donor || [];
        const donations = db.data.donation || [];

        return donors.map(d => {
            const donorDonations = donations.filter(don => Number(don.Donor_Id) === Number(d.Donor_Id));
            const totalAmount = donorDonations.reduce((sum, don) => sum + (Number(don.Amount) || 0), 0);
            const tier = totalAmount >= 10000
                ? 'Platinum Patron'
                : totalAmount >= 3000
                    ? 'Gold Donor'
                    : totalAmount > 0
                        ? 'Silver Friend'
                        : 'Registered Patron';
            return {
                donorId: d.Donor_Id,
                code: 'DNR-' + String(1000 + Number(d.Donor_Id)),
                name: d.Donor_name,
                contact: d.Email || d.Contact_number || 'Not provided',
                email: d.Email || '',
                phone: d.Contact_number || '',
                category: 'Verified Donor',
                tier: tier,
                totalNumeric: totalAmount,
                total: fmtMoney(totalAmount),
                count: donorDonations.length
            };
        });
    }

    function getKnownOrphanages() {
        const merged = new Map();
        const addHome = row => {
            if (!row) return;
            const id = Number(row.Orphanage_Id ?? row.orphanage_id);
            const name = row.Name || row.Orphanage_Name || row.name;
            const address = row.Address || row.Orphanage_Address || row.address || 'Malaysia';
            if (!id || !name) return;
            if (!merged.has(id)) {
                merged.set(id, { Orphanage_Id: id, Name: name, Address: address });
            }
        };
        (window.HopeHavenSqlsrvWelfare?.data?.orphanage || []).forEach(addHome);
        (window.HopeHavenDatabase?.data?.orphanage || []).forEach(addHome);
        return Array.from(merged.values());
    }

    function getOrphanageName(id) {
        const home = getKnownOrphanages().find(h => Number(h.Orphanage_Id) === Number(id));
        return home ? home.Name : `Orphanage #${id}`;
    }

    function categorizeNeed(text) {
        const t = String(text || '').toLowerCase();
        if (/med|dental|clinic|surg|health|asthma|therap|pharm|hospital/.test(t)) return 'medical';
        if (/edu|school|tuition|stem|book|scholar|laptop|uniform/.test(t)) return 'education';
        if (/food|nutri|rice|grain|milk|formula|meal|pantry|kitchen/.test(t)) return 'nutrition';
        return 'general';
    }

    function getRecentSixMonths() {
        const list = [];
        const now = new Date();
        for (let i = 5; i >= 0; i--) {
            const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
            const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
            const label = d.toLocaleDateString('en-US', {month: 'short', year: '2-digit'});
            list.push({key, label});
        }
        return list;
    }

    let sqlsrvLoadedForDonations = false;

    function getApprovedRequests() {
        const sqlsrvReqs = window.HopeHavenSqlsrvWelfare?.data?.['welfare-request'];
        const isLoaded = Boolean(sqlsrvLoadedForDonations || window.HopeHavenSqlsrvWelfare?.loaded);
        let requests = [];
        if (isLoaded && Array.isArray(sqlsrvReqs) && sqlsrvReqs.length === 0) {
            requests = [];
        } else if (Array.isArray(sqlsrvReqs) && sqlsrvReqs.length > 0 && window.HopeHavenWelfareStore) {
            requests = window.HopeHavenWelfareStore.getAll();
        }
        return requests.filter(r => ['Approved', 'Approved by Director', 'Received'].includes(r?.status));
    }

    function resolveRequestOrphanageId(req) {
        const explicitId = Number(req?.orphanageId);
        if (explicitId > 0) return explicitId;
        const benMatch = String(req?.beneficiaryId || '').match(/^ORM-0*(\d+)$/i);
        if (benMatch) return Number(benMatch[1]);
        const dormText = String(req?.dorm || req?.beneficiaryName || '').toLowerCase();
        if (dormText) {
            const matched = getKnownOrphanages().find(h => dormText.includes(String(h.Name || '').toLowerCase()));
            if (matched) return Number(matched.Orphanage_Id);
        }
        return 1;
    }

    function matchesTimeframe(dateStr, timeframeKey) {
        if (!timeframeKey || timeframeKey === 'all') return true;
        const iso = String(dateStr || '').trim().slice(0, 10);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return false;
        if (timeframeKey === 'ytd') {
            return iso.startsWith(String(new Date().getFullYear()));
        }
        if (timeframeKey === '30d') {
            const parsed = new Date(iso + 'T12:00:00');
            if (Number.isNaN(parsed.getTime())) return false;
            const now = new Date();
            const cutoff = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 30);
            return parsed >= cutoff;
        }
        return true;
    }

    function getApprovedAidSummary() {
        const approved = getApprovedRequests();
        const totalApprovedSpend = approved.reduce((sum, r) => sum + (Number(r.cost) || 0), 0);
        return { approvedCount: approved.length, totalApprovedSpend };
    }

    function renderStaffAndDirectorDonations() {
        const enrichedDonations = getEnrichedDonations();
        const enrichedDonors = getEnrichedDonors();
        const isDirector = document.body?.dataset?.portalRole === 'director';

        const tbody = document.getElementById('staff_donations_table_tbody');
        const donorsGrid = document.getElementById('staff_donors_grid');
        const cashLogList = document.getElementById('staff_cash_log_list');

        const totalMoney = enrichedDonations.reduce((sum, item) => sum + (Number(item.amount) || 0), 0);
        const { approvedCount, totalApprovedSpend } = getApprovedAidSummary();
        const netBalance = totalMoney - totalApprovedSpend;

        const setElText = (id, text) => { const el = document.getElementById(id); if (el) el.textContent = text; };
        setElText('kpi_total_money_owned', fmtMoney(totalMoney));
        setElText('kpi_total_donations_count', `${enrichedDonations.length} ${enrichedDonations.length === 1 ? 'Gift' : 'Gifts'}`);
        setElText('tab_donations_count', String(enrichedDonations.length));
        setElText('kpi_total_donors_count', `${enrichedDonors.length} ${enrichedDonors.length === 1 ? 'Patron' : 'Patrons'}`);
        setElText('tab_donors_count', String(enrichedDonors.length));
        setElText('roster_badge_count', `${enrichedDonors.length} Registered Patrons`);

        // Staff Donations KPI 4 (Recent Month Inflow) & Fund Allocation Breakdown cards (/staff/donations)
        const staffMetricCards = document.querySelectorAll('.metrics-grid .metric-card');
        if (staffMetricCards.length >= 4 && document.getElementById('kpi_total_money_owned')) {
            const latestYM = enrichedDonations.map(d => String(d.date || '').slice(0, 7)).filter(Boolean).sort().pop() || today().slice(0, 7);
            const recentRows = enrichedDonations.filter(d => String(d.date || '').startsWith(latestYM));
            const recentTotal = recentRows.reduce((sum, d) => sum + (Number(d.amount) || 0), 0);
            const kpi4Val = staffMetricCards[3].querySelector('.metric-val');
            const kpi4Sub = staffMetricCards[3].querySelector('.metric-sub');
            if (kpi4Val) kpi4Val.textContent = recentTotal > 0 ? `+${fmtMoney(recentTotal)}` : fmtMoney(0);
            if (kpi4Sub) kpi4Sub.textContent = enrichedDonations.length > 0 ? `${recentRows.length} contributions in ${latestYM}` : 'No contributions recorded yet';
        }

        const fundCards = document.querySelectorAll('.fund-allocation-card');
        if (fundCards.length >= 4) {
            const sums = {medical: 0, education: 0, nutrition: 0, general: 0};
            enrichedDonations.forEach(d => {
                sums[categorizeNeed(d.fund + ' ' + d.notes)] += Number(d.amount) || 0;
            });
            const buckets = ['medical', 'education', 'nutrition', 'general'];
            buckets.forEach((b, idx) => {
                const card = fundCards[idx];
                if (!card) return;
                const amt = sums[b];
                const pct = totalMoney > 0 ? Math.round((amt / totalMoney) * 100) : 0;
                const badge = card.querySelector('.badge');
                const fill = card.querySelector('.fund-progress-fill');
                const note = card.querySelector('div:last-child');
                if (badge) badge.textContent = fmtMoney(amt);
                if (fill) fill.style.width = `${pct}%`;
                if (note && note !== card.querySelector('.fund-progress-bar')) {
                    note.textContent = `${pct}% of live MariaDB contributions`;
                }
            });
        }

        // Director Donations KPIs (.dir-don-kpi-card) & Grants/Contributions Ledger (/director/donations)
        const dirKpiCards = document.querySelectorAll('.dir-don-kpi-card');
        if (dirKpiCards.length > 0) {
            setElText('dir_don_kpi_total', fmtMoney(totalMoney));
            setElText('dir_don_kpi_total_lbl', `Verified Donations (${enrichedDonations.length} ${enrichedDonations.length === 1 ? 'Receipt' : 'Receipts'})`);
            setElText('dir_don_kpi_donors', `${enrichedDonors.length} ${enrichedDonors.length === 1 ? 'Patron' : 'Patrons'}`);
            setElText('dir_don_kpi_donors_lbl', 'Verified Donors & Grantors');
            setElText('dir_don_kpi_spend', fmtMoney(totalApprovedSpend));
            setElText('dir_don_kpi_spend_lbl', `Approved Aid Spending (${approvedCount} Approved)`);
            const balEl = document.getElementById('dir_don_kpi_balance');
            if (balEl) {
                balEl.textContent = netBalance === 0
                    ? fmtMoney(0)
                    : `${netBalance > 0 ? '+' : '-'}${fmtMoney(Math.abs(netBalance))}`;
                balEl.style.color = netBalance >= 0 ? '#059669' : '#dc2626';
            }
        }

        const dirDonTable = document.querySelector('.dir-don-table');
        if (dirDonTable) {
            const thead = dirDonTable.querySelector('thead tr');
            if (thead) {
                thead.innerHTML = `
                    <th>Donor / Grantor</th>
                    <th>Purpose &amp; Allocation</th>
                    <th>Contribution</th>
                    <th>Allocated Qty</th>
                    <th>Receipt Ref</th>
                    <th>Status</th>
                    <th class="action-column" style="text-align: right;">Director Action</th>
                `;
            }
            const headBadge = document.getElementById('dir_don_ledger_badge')
                || dirDonTable.closest('.dir-don-table-card')?.querySelector('.director-card-head .badge');
            if (headBadge) {
                headBadge.innerHTML = enrichedDonations.length > 0
                    ? `<i class="fas fa-check-double"></i> ${enrichedDonations.length} Ledger Entries Reconciled`
                    : `<i class="fas fa-check-double"></i> 0 Ledger Entries`;
            }
            const dirTbody = dirDonTable.querySelector('tbody');
            if (dirTbody) {
                dirTbody.innerHTML = enrichedDonations.length > 0
                    ? enrichedDonations.map(d => `
                        <tr>
                            <td>
                                <strong>${esc(d.donor)}</strong><br>
                                <span style="font-size: 11px; color: #64748b;">${esc(d.donorEmail || d.donorPhone || getOrphanageName(d.orphanageId))}</span>
                            </td>
                            <td>
                                ${esc(d.fund)}<br>
                                <span style="font-size: 11px; color: #4f46e5;">${esc(getOrphanageName(d.orphanageId))} &middot; ${esc(d.date)}</span>
                            </td>
                            <td><strong style="color: #059669;">${esc(fmtMoney(d.amount))}</strong><br><span style="font-size: 11px; color: #64748b;">${esc(d.type)}</span></td>
                            <td><strong>${esc(d.allocatedQty)}</strong></td>
                            <td style="font-family: monospace; font-size: 12px;">${esc(d.receiptNo)}</td>
                            <td><span class="status-pill" style="background:#ecfdf5; color:#047857; font-size:11px; font-weight:700;"><i class="fas fa-check-circle"></i> Verified</span></td>
                            <td style="text-align: right;">
                                <button type="button" class="btn-director-review" onclick="viewDonationReceipt('${esc(d.receiptNo).replace(/'/g, "\\'")}')">
                                    <i class="fas fa-file-invoice-dollar"></i> E-Receipt
                                </button>
                            </td>
                        </tr>
                    `).join('')
                    : '<tr><td colspan="7" style="text-align: center; color: #64748b; padding: 28px;">No donation or grant entries recorded in the database yet.</td></tr>';
            }
        }

        if (tbody) {
            const search = (document.getElementById('staff_donation_search')?.value || '').toLowerCase().trim();
            const typeFilter = document.getElementById('staff_donation_type_filter')?.value || 'all';
            const fundFilter = document.getElementById('staff_donation_fund_filter')?.value || 'all';

            const filtered = enrichedDonations.filter(item => {
                const matchesSearch = !search ||
                    item.donor.toLowerCase().includes(search) ||
                    item.receiptNo.toLowerCase().includes(search) ||
                    item.fund.toLowerCase().includes(search);
                const matchesType = typeFilter === 'all' || item.type === typeFilter;
                const matchesFund = fundFilter === 'all' || item.fund.toLowerCase().includes(fundFilter.toLowerCase());
                return matchesSearch && matchesType && matchesFund;
            });

            if (filtered.length === 0) {
                const emptyText = enrichedDonations.length === 0
                    ? 'No contributions recorded in the database yet.'
                    : 'No donation records matching your filter criteria.';
                const colSpan = isDirector ? 6 : 7;
                tbody.innerHTML = `<tr><td colspan="${colSpan}" style="text-align: center; padding: 30px; color: #64748b;">${emptyText}</td></tr>`;
            } else if (isDirector) {
                tbody.innerHTML = filtered.map(d => `
                    <tr>
                        <td>${esc(d.date)}</td>
                        <td><strong style="color: #0f172a; font-size: 13.5px;">${esc(d.donor)}</strong></td>
                        <td><span class="badge ${d.type === 'Monetary' ? 'badge-success' : 'badge-warning'}">${esc(d.type)}</span></td>
                        <td><strong style="font-size: 14.5px; color: #065f46;">${fmtMoney(d.amount)}</strong></td>
                        <td>
                            <span class="badge badge-secondary" style="font-size: 11px;">
                                <i class="fas fa-user-check"></i> ${esc(d.staff)}
                            </span>
                        </td>
                        <td class="staff-receipt-column" style="white-space: nowrap; text-align: center;">
                            <button type="button" class="staff-receipt-btn" onclick="viewDonationReceipt('${esc(d.receiptNo).replace(/'/g, "\\'")}')" title="View Official Receipt" aria-label="View receipt ${esc(d.receiptNo)}">
                                <i class="fas fa-file-invoice-dollar" aria-hidden="true"></i><span>E-Receipt</span>
                            </button>
                        </td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = filtered.map(d => `
                    <tr>
                        <td>
                            <strong style="color: #0f172a; font-family: monospace;">${esc(d.receiptNo)}</strong>
                            <div style="font-size: 11px; color: #64748b;">${esc(d.date)}</div>
                        </td>
                        <td>
                            <strong style="color: #0f172a; font-size: 13.5px;">${esc(d.donor)}</strong>
                            <div style="font-size: 11px; color: #64748b;">${esc(d.notes)}</div>
                        </td>
                        <td>
                            <span class="badge ${d.type === 'Monetary' ? 'badge-success' : 'badge-warning'}">${esc(d.type)}</span>
                            <div style="font-size: 11px; color: #64748b; margin-top: 2px;">${esc(d.channel)}</div>
                        </td>
                        <td>
                            <strong style="font-size: 14.5px; color: #065f46;">${fmtMoney(d.amount)}</strong>
                        </td>
                        <td>
                            <span style="font-size: 12px; font-weight: 700; color: #1e40af;">${esc(d.fund)} (Qty: ${esc(d.allocatedQty)})</span>
                        </td>
                        <td>
                            <span class="badge badge-secondary" style="font-size: 11px;">
                                <i class="fas fa-user-check"></i> ${esc(d.staff)}
                            </span>
                        </td>
                        <td class="staff-receipt-column" style="white-space: nowrap;">
                            <button type="button" class="table-action-btn staff-receipt-btn" onclick="viewDonationReceipt('${esc(d.receiptNo).replace(/'/g, "\\'")}')" title="View Official Receipt" aria-label="View receipt ${esc(d.receiptNo)}">
                                <i class="fas fa-file-invoice-dollar" aria-hidden="true"></i><span>E-Receipt</span>
                            </button>
                        </td>
                    </tr>
                `).join('');
            }
        }

        if (donorsGrid) {
            donorsGrid.innerHTML = enrichedDonors.length > 0
                ? enrichedDonors.map(d => `
                    <div style="background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; box-shadow: var(--shadow-sm);">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                            <span class="badge badge-info">${esc(d.code)}</span>
                            <span class="badge badge-success">${esc(d.tier)}</span>
                        </div>
                        <h4 style="font-size: 14.5px; font-weight: 800; color: #0f172a; margin: 0 0 4px 0;">${esc(d.name)}</h4>
                        <div style="font-size: 11.5px; color: #64748b; margin-bottom: 12px;">Contact: ${esc(d.contact)}</div>
                        <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #f1f5f9; padding-top: 10px;">
                            <span style="font-size: 11px; color: #64748b; font-weight: 600;">Lifetime Giving (${d.count}):</span>
                            <strong style="color: #065f46; font-size: 14px;">${esc(d.total)}</strong>
                        </div>
                    </div>
                `).join('')
                : '<div style="color: #64748b; padding: 12px 4px;">No registered donors recorded in the database yet.</div>';
        }

        if (cashLogList) {
            cashLogList.innerHTML = enrichedDonations.length > 0
                ? enrichedDonations.map(c => `
                    <div style="display: flex; justify-content: space-between; align-items: center; background: #f8fafc; padding: 12px 16px; border-radius: 8px; border: 1px solid #e2e8f0;">
                        <div>
                            <strong style="color: #0f172a; font-size: 13.5px;">${esc(c.donor)} &bull; ${fmtMoney(c.amount)}</strong>
                            <div style="font-size: 11.5px; color: #64748b;">${esc(c.date)} &bull; Receipt ${esc(c.receiptNo)} &bull; Purpose: ${esc(c.fund)}</div>
                        </div>
                        <span class="badge badge-success"><i class="fas fa-lock"></i> Verified</span>
                    </div>
                `).join('')
                : '<div style="padding: 20px; text-align: center; color: #64748b;">No contributions logged yet.</div>';
        }
    }

    // 2. Render Admin Donations & Cash Flow Page (/donations)
    function renderAdminDonationsPage() {
        const donationsTbody = document.getElementById('donations_tbody');
        const tabDonorsGrid = document.querySelector('#tab_donors > div');
        const tabAllocationsGrid = document.querySelector('#tab_allocations > div');

        const enrichedDonations = getEnrichedDonations();
        const enrichedDonors = getEnrichedDonors();
        const allocations = db.data['donation-allocation'] || [];
        const items = db.data['donation-item'] || [];

        if (donationsTbody) {
            donationsTbody.innerHTML = enrichedDonations.length > 0
                ? enrichedDonations.map(d => `
                    <tr class="searchable-donation" data-category="${esc(d.type)}">
                        <td style="font-family: monospace; font-weight: 700;">${esc(d.receiptNo)}</td>
                        <td>
                            <strong>${esc(d.donor)}</strong>
                            <div style="font-size: 11px; color: #64748b;">${esc(d.donorEmail || d.donorPhone || 'Registered Patron')}</div>
                        </td>
                        <td><span class="badge ${d.type === 'Monetary' ? 'badge-success' : 'badge-warning'}">${esc(d.type)}</span></td>
                        <td>
                            <strong style="color: #10b981; font-size: 15px;">${fmtMoney(d.amount)}</strong>
                            <div style="font-size: 11px; color: #64748b;">${esc(d.rawType)}</div>
                        </td>
                        <td>
                            <strong>${esc(d.fund)} (Qty: ${esc(d.quantity)})</strong>
                            <div style="margin-top: 2px;"><span class="badge badge-info">Allocated to Orphanage #${esc(d.orphanageId)}</span></div>
                        </td>
                        <td style="font-size: 12px; color: #64748b;">${esc(d.date)}</td>
                        <td style="text-align: right;">
                            <button class="btn-outline btn-sm" onclick="openAdminReceiptModal('${esc(d.receiptNo).replace(/'/g, "\\'")}')">
                                <i class="fas fa-print"></i> E-Receipt
                            </button>
                        </td>
                    </tr>
                `).join('')
                : '<tr><td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No donations recorded in MariaDB yet.</td></tr>';

            const contribTabBtn = document.querySelector('.tab-btn[data-tab="tab_contributions"]');
            if (contribTabBtn) {
                contribTabBtn.innerHTML = `<i class="fas fa-receipt"></i> HopeHaven Ledger (${enrichedDonations.length})`;
            }
        }

        if (tabDonorsGrid) {
            tabDonorsGrid.innerHTML = enrichedDonors.length > 0
                ? enrichedDonors.map(d => `
                    <div class="portal-card" style="padding: 24px;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                            <span class="badge badge-purple">${esc(d.tier)}</span>
                            <span style="font-family: monospace; font-size: 11px; color: #64748b;">${esc(d.code)}</span>
                        </div>
                        <h4 style="font-size: 16px; font-weight: 800; margin-top: 10px;">${esc(d.name)}</h4>
                        <span style="font-size: 12px; color: #14b8a6; font-weight: 600;">${esc(d.contact)}</span>
                        <div style="margin-top: 16px; font-size: 12px; display: flex; flex-direction: column; gap: 6px; border-top: 1px solid #f1f5f9; padding-top: 12px;">
                            <div style="display: flex; justify-content: space-between;">
                                <span>Lifetime Giving:</span> <strong style="color: #10b981;">${esc(d.total)}</strong>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span>Contribution Count:</span> <strong>${esc(d.count)} Donations</strong>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span>Phone / Email:</span> <span style="font-family: monospace;">${esc(d.phone || d.email || 'Verified')}</span>
                            </div>
                        </div>
                    </div>
                `).join('')
                : '<div class="portal-card" style="padding: 24px; color: #64748b; text-align: center;">No donors registered in MariaDB yet.</div>';

            const donorsTabBtn = document.querySelector('.tab-btn[data-tab="tab_donors"]');
            if (donorsTabBtn) {
                donorsTabBtn.innerHTML = `<i class="fas fa-users"></i> Donor Registry (${enrichedDonors.length})`;
            }
        }

        if (tabAllocationsGrid) {
            const allocCards = allocations.map(alloc => {
                const item = items.find(i => Number(i.Donation_Item_Id) === Number(alloc.Donation_Item_Id));
                const don = item ? enrichedDonations.find(d => Number(d.donationId) === Number(item.Donation_id)) : null;
                return `
                    <div class="portal-card" style="padding: 24px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <span class="badge badge-info">Allocation #${esc(alloc.Allocation_Id)}</span>
                            <span class="badge badge-success">Qty: ${esc(alloc.Quantity_Allocated)} Deployed</span>
                        </div>
                        <h4 style="font-size: 16px; font-weight: 800;">${esc(item ? item.Item_name : 'Donation Item #' + alloc.Donation_Item_Id)}</h4>
                        <p style="font-size: 12.5px; color: #64748b; margin-top: 4px;">
                            ${don ? `Funded via ${fmtMoney(don.amount)} (${don.type}) from ${esc(don.donor)} (Receipt ${esc(don.receiptNo)}).` : 'Allocated from donation item inventory.'}
                        </p>
                        <div style="background: #f8fafc; padding: 12px; border-radius: 6px; margin-top: 12px; font-size: 12px;">
                            <div>Target Orphanage: <strong>${esc(getOrphanageName(alloc.Orphanage_Id))}</strong></div>
                            <div>Allocation Date: <strong style="font-family: monospace;">${esc(alloc.Allocation_date)}</strong></div>
                        </div>
                    </div>
                `;
            });
            tabAllocationsGrid.innerHTML = allocCards.length > 0
                ? allocCards.join('')
                : '<div class="portal-card" style="padding: 24px; color: #64748b; text-align: center;">No donation allocations recorded yet.</div>';
        }

        // Hydrate Top 4 KPIs, Tab 1 Comparison & Tab 5 Summaries on /donations
        const tabCashflow = document.getElementById('tab_cashflow_comparison');
        if (tabCashflow && (db.loaded || sqlsrvLoadedForDonations || enrichedDonations.length > 0 || enrichedDonors.length > 0)) {
            const timeframe = typeof window.getAdminCashFlowTimeframe === 'function' ? window.getAdminCashFlowTimeframe() : 'all';
            const scopedDonations = enrichedDonations.filter(d => matchesTimeframe(d.date, timeframe));
            const scopedSpending = getApprovedRequests().filter(r =>
                matchesTimeframe(r.adminDecision?.decisionDate || r.directorDecision?.decisionDate || r.requestedDate, timeframe)
            );

            const homeMap = new Map();
            const ensureHome = (hid, fallbackName = null) => {
                if (!homeMap.has(hid)) {
                    homeMap.set(hid, {
                        id: hid,
                        name: fallbackName || getOrphanageName(hid),
                        address: 'Malaysia',
                        inflow: 0,
                        spending: 0,
                        spendCount: 0,
                        gifts: 0,
                        allocQty: 0,
                        donorTotals: {}
                    });
                }
                return homeMap.get(hid);
            };
            getKnownOrphanages().forEach(h => {
                const hid = Number(h.Orphanage_Id);
                homeMap.set(hid, {
                    id: hid,
                    name: h.Name || `Orphanage #${hid}`,
                    address: h.Address || 'HopeHaven Network',
                    inflow: 0,
                    spending: 0,
                    spendCount: 0,
                    gifts: 0,
                    allocQty: 0,
                    donorTotals: {}
                });
            });
            scopedDonations.forEach(d => {
                const hid = Number(d.orphanageId || 1);
                const entry = ensureHome(hid);
                entry.inflow += Number(d.amount) || 0;
                entry.gifts += 1;
                entry.allocQty += Number(d.allocatedQty) || 0;
                entry.donorTotals[d.donor] = (entry.donorTotals[d.donor] || 0) + (Number(d.amount) || 0);
            });
            scopedSpending.forEach(r => {
                const hid = resolveRequestOrphanageId(r);
                const entry = ensureHome(hid);
                entry.spending += Number(r.cost) || 0;
                entry.spendCount += 1;
            });

            const rankedHomes = Array.from(homeMap.values())
                .map(h => {
                    const net = h.inflow - h.spending;
                    const marginPct = h.inflow > 0 ? (net / h.inflow) * 100 : (h.spending > 0 ? -100 : 0);
                    return { ...h, net, marginPct };
                })
                .sort((a, b) => (b.inflow - a.inflow) || (b.spending - a.spending));

            const totalInflow = rankedHomes.reduce((s, h) => s + h.inflow, 0);
            const totalSpending = rankedHomes.reduce((s, h) => s + h.spending, 0);
            const totalSpendCount = rankedHomes.reduce((s, h) => s + h.spendCount, 0);
            const totalNet = totalInflow - totalSpending;
            const leader = rankedHomes[0] || {name: 'Rumah Anak Yatim Kasih', inflow: totalInflow};

            const topValEl = document.getElementById('kpi_top_inflow_val');
            const netValEl = document.getElementById('kpi_net_cashflow_val');
            if (topValEl) {
                topValEl.textContent = fmtMoney(leader.inflow);
                const sub = topValEl.parentElement?.querySelector('.metric-sub');
                if (sub) sub.innerHTML = `<i class="fas fa-home"></i> ${esc(leader.name)} (Rank #1 Verified Inflow)`;
            }
            if (netValEl) {
                netValEl.textContent = `${totalNet >= 0 ? '+' : '-'}${fmtMoney(Math.abs(totalNet))}`;
                netValEl.style.color = totalNet >= 0 ? '#10b981' : '#e11d48';
                const sub = netValEl.parentElement?.querySelector('.metric-sub');
                if (sub) {
                    sub.textContent = `Inflow ${fmtMoney(totalInflow)} − Care Spending ${fmtMoney(totalSpending)}`;
                    sub.style.color = totalNet >= 0 ? '#15803d' : '#be123c';
                }
            }

            const topMetricCards = document.querySelectorAll('.metrics-grid .metric-card');
            if (topMetricCards.length >= 4) {
                const k3l = topMetricCards[2].querySelector('.metric-label');
                const k3v = topMetricCards[2].querySelector('.metric-val');
                const k3s = topMetricCards[2].querySelector('.metric-sub');
                if (k3l) k3l.textContent = 'Total Care Spending';
                if (k3v) {
                    k3v.textContent = fmtMoney(totalSpending);
                    k3v.style.color = '#e11d48';
                }
                if (k3s) k3s.textContent = `${totalSpendCount} approved ${totalSpendCount === 1 ? 'expenditure' : 'expenditures'} across ${rankedHomes.length} homes`;
                const k4v = topMetricCards[3].querySelector('.metric-val');
                const k4s = topMetricCards[3].querySelector('.metric-sub');
                if (k4v) k4v.textContent = `${enrichedDonors.length} Patrons`;
                if (k4s) k4s.textContent = 'Verified donors in MariaDB registry';
            }

            // Tab 1 Ranked Cards Grid
            const cardsGrid = tabCashflow.querySelector('div[style*="grid-template-columns: repeat(auto-fit"]');
            if (cardsGrid) {
                cardsGrid.innerHTML = rankedHomes.map((h, i) => {
                    const topDonor = Object.entries(h.donorTotals).sort((a, b) => b[1] - a[1])[0]?.[0] || 'Open Community Giving';
                    const rankCls = i === 0 ? 'rank-gold' : (i === 1 ? 'rank-silver' : (i === 2 ? 'rank-bronze' : 'rank-standard'));
                    const netStr = `${h.net >= 0 ? '+' : '-'}${fmtMoney(Math.abs(h.net))} Net`;
                    const netPillStyle = h.net >= 0 ? '' : 'background: #ffe4e6; color: #be123c;';
                    const statusColor = h.net > 0 ? '#10b981' : (h.net < 0 ? '#e11d48' : '#64748b');
                    const statusLabel = h.net > 0 ? 'Surplus' : (h.net < 0 ? 'Deficit' : 'Balanced');
                    return `
                        <div class="orphanage-rank-card ${i === 0 ? 'is-our-home' : ''}">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span class="rank-number-badge ${rankCls}">#${i + 1}</span>
                                    <div>
                                        <h4 style="font-size: 15px; font-weight: 800; margin: 0; color: ${i === 0 ? '#0f766e' : '#0f172a'};">${esc(h.name)}</h4>
                                        <span style="font-size: 11px; color: #64748b;">${esc(h.address)}</span>
                                    </div>
                                </div>
                                <span class="benchmark-pill positive" style="${netPillStyle}">${esc(netStr)}</span>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; font-size: 12px; background: #f8fafc; padding: 10px; border-radius: 6px; margin-bottom: 10px;">
                                <div>Inflow: <strong style="color: #0f766e;">${esc(fmtMoney(h.inflow))}</strong></div>
                                <div>Care Spending: <strong style="color: #e11d48;">${esc(fmtMoney(h.spending))}</strong></div>
                                <div>Receipts: <strong>${esc(String(h.gifts))} Receipts</strong></div>
                                <div>Expenditures: <strong>${esc(String(h.spendCount))} Approved</strong></div>
                            </div>
                            <div style="font-size: 11.5px; color: #64748b; display: flex; justify-content: space-between; align-items: center;">
                                <span>Top Patron: <em>${esc(topDonor)}</em></span>
                                <span style="color: ${statusColor}; font-weight: 700;">${esc(statusLabel)}</span>
                            </div>
                        </div>
                    `;
                }).join('');
            }

            // Tab 1 Comparative Table (#orphanage_cashflow_tbody)
            const cashflowTbody = document.getElementById('orphanage_cashflow_tbody');
            if (cashflowTbody) {
                cashflowTbody.innerHTML = rankedHomes.map((h, i) => {
                    const rankCls = i === 0 ? 'rank-gold' : (i === 1 ? 'rank-silver' : (i === 2 ? 'rank-bronze' : 'rank-standard'));
                    const inflowStr = fmtMoney(h.inflow);
                    const spendingStr = fmtMoney(h.spending);
                    const netStr = `${h.net >= 0 ? '+' : '-'}${fmtMoney(Math.abs(h.net))}`;
                    const netPillStyle = h.net >= 0 ? 'font-size: 12px;' : 'font-size: 12px; background: #ffe4e6; color: #be123c;';
                    const solvencyStr = h.spending > 0 ? `${(h.inflow / h.spending).toFixed(1)}x Cover` : (h.inflow > 0 ? '100% Reserve' : '—');
                    const marginBadgeCls = h.net >= 0 ? 'badge-success' : 'badge-danger';
                    const marginText = `${Math.abs(h.marginPct).toFixed(1)}% ${h.net >= 0 ? 'Surplus' : 'Deficit'}`;
                    return `
                        <tr ${i === 0 ? 'style="background: rgba(15, 118, 110, 0.04); font-weight: 600;"' : ''}>
                            <td><span class="rank-number-badge ${rankCls}">#${i + 1}</span></td>
                            <td>
                                <strong>${esc(h.name)}</strong>
                                <div style="font-size: 11px; color: #64748b;">${esc(h.address)} &middot; Home #${esc(String(h.id))}</div>
                            </td>
                            <td>
                                <strong style="color: #0f766e; font-size: 14px;">${esc(inflowStr)}</strong>
                                <div style="font-size: 11px; color: #64748b;">${esc(String(h.gifts))} ${h.gifts === 1 ? 'receipt' : 'receipts'}</div>
                            </td>
                            <td>
                                <strong style="color: #e11d48; font-size: 13.5px;">${esc(spendingStr)}</strong>
                                <div style="font-size: 11px; color: #64748b;">${esc(String(h.spendCount))} approved</div>
                            </td>
                            <td><span class="benchmark-pill positive" style="${netPillStyle}">${esc(netStr)}</span></td>
                            <td><strong>${esc(solvencyStr)}</strong></td>
                            <td><span class="badge ${marginBadgeCls}">${esc(marginText)}</span></td>
                            <td style="text-align: right;">
                                <button type="button" class="hh-download-btn hh-download-btn-sm" onclick="window.HopeHavenPdf && window.HopeHavenPdf.downloadOrphanageAudit('${esc(h.name).replace(/'/g, "\\'")}', '${esc(inflowStr)}', '${esc(spendingStr)}', '${esc(netStr)}', '${esc(String(h.spendCount))} Approved')">
                                    <span class="hh-download-docs"><svg viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg><span>Audit</span></span>
                                    <span class="hh-download-tray" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg></span>
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');
            }

            // Tab 1 Donation Sources Card
            const sourcesCard = tabCashflow.querySelector('div[style*="grid-template-columns: 1fr 1fr"] > .portal-card:first-child > div:last-child');
            if (sourcesCard) {
                if (scopedDonations.length === 0) {
                    sourcesCard.innerHTML = '<div style="padding: 16px; color: #64748b; text-align: center;">No donations recorded yet.</div>';
                } else {
                    const channelTotals = new Map();
                    scopedDonations.forEach(d => {
                        const ch = d.channel || d.type || 'Direct Contribution';
                        channelTotals.set(ch, (channelTotals.get(ch) || 0) + (Number(d.amount) || 0));
                    });
                    const colors = ['#0f766e', '#10b981', '#3b82f6', '#f59e0b', '#8b5cf6'];
                    sourcesCard.innerHTML = Array.from(channelTotals.entries())
                        .sort((a, b) => b[1] - a[1])
                        .map(([label, amt], idx) => {
                            const pct = totalInflow > 0 ? Math.round((amt / totalInflow) * 100) : 0;
                            return `
                                <div>
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
                                        <span>${esc(label)}</span>
                                        <strong>${pct}% (${esc(fmtMoney(amt))})</strong>
                                    </div>
                                    <div style="height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                                        <div style="width: ${pct}%; height: 100%; background: ${colors[idx % colors.length]};"></div>
                                    </div>
                                </div>
                            `;
                        }).join('');
                }
            }

            // Tab 1 Chart (#orphanageCashFlowChart)
            const liveChartPayload = {
                labels: rankedHomes.map(h => h.name),
                shortLabels: rankedHomes.map(h => h.name.split(/\s+/).slice(0, 2).join(' ')),
                inflows: rankedHomes.map(h => h.inflow),
                outflows: rankedHomes.map(h => h.spending),
                netCash: rankedHomes.map(h => h.net)
            };
            if (typeof window.updateAdminCashFlowChartDataset === 'function') {
                window.updateAdminCashFlowChartDataset(liveChartPayload);
            } else {
                const cashCanvas = document.getElementById('orphanageCashFlowChart');
                if (cashCanvas && typeof Chart !== 'undefined') {
                    const existing = Chart.getChart(cashCanvas);
                    if (existing) {
                        existing.data.labels = liveChartPayload.labels;
                        existing.data.datasets = [
                            {
                                label: 'Monetary Inflow (Donations & Grants)',
                                data: liveChartPayload.inflows,
                                backgroundColor: 'rgba(15, 118, 110, 0.85)',
                                borderColor: '#0f766e',
                                borderWidth: 1.5,
                                borderRadius: 6
                            },
                            {
                                label: 'Care Spending',
                                data: liveChartPayload.outflows,
                                backgroundColor: 'rgba(244, 63, 94, 0.78)',
                                borderColor: '#f43f5e',
                                borderWidth: 1.5,
                                borderRadius: 6
                            }
                        ];
                        existing.update();
                    }
                }
            }
        }

        // Tab 5 (#tab_summaries): Allocation by Need & Top Donors
        const tabSummaries = document.getElementById('tab_summaries');
        if (tabSummaries) {
            const summaryCards = tabSummaries.querySelectorAll('.portal-card');
            if (summaryCards.length >= 2) {
                const totalInflow = enrichedDonations.reduce((sum, d) => sum + (Number(d.amount) || 0), 0);
                const sums = {education: 0, nutrition: 0, medical: 0, general: 0};
                enrichedDonations.forEach(d => {
                    sums[categorizeNeed(d.fund + ' ' + d.notes)] += Number(d.amount) || 0;
                });
                const needRows = [
                    {label: 'Child Education & School Supplies', val: sums.education, color: '#3b82f6'},
                    {label: 'Food, Nutrition & Milk Formula', val: sums.nutrition, color: '#10b981'},
                    {label: 'Healthcare, Medical & Clinic Care', val: sums.medical, color: '#ef4444'},
                    {label: 'General Shelter & Facility Care', val: sums.general, color: '#f59e0b'}
                ];
                const needBox = summaryCards[0].querySelector('div[style*="flex-direction: column"]');
                if (needBox) {
                    needBox.innerHTML = needRows.map(r => {
                        const pct = totalInflow > 0 ? Math.round((r.val / totalInflow) * 100) : 0;
                        return `
                            <div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                                    <span>${esc(r.label)}</span>
                                    <strong>${pct}% (${esc(fmtMoney(r.val))})</strong>
                                </div>
                                <div style="height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                                    <div style="width: ${pct}%; height: 100%; background: ${r.color};"></div>
                                </div>
                            </div>
                        `;
                    }).join('');
                }

                const topDonorsBox = summaryCards[1].querySelector('div[style*="flex-direction: column"]');
                if (topDonorsBox) {
                    if (enrichedDonors.length === 0) {
                        topDonorsBox.innerHTML = '<div style="padding: 16px; color: #64748b; text-align: center;">No registered donors recorded yet.</div>';
                    } else {
                        const topList = enrichedDonors.slice().sort((a, b) => b.totalNumeric - a.totalNumeric).slice(0, 5);
                        topDonorsBox.innerHTML = topList.map((d, i) => `
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px; background: #f8fafc; border-radius: 8px;">
                                <div>
                                    <strong>#${i + 1} ${esc(d.name)}</strong>
                                    <div style="font-size: 11px; color: #64748b;">${esc(d.tier)} &middot; ${d.count} Donations</div>
                                </div>
                                <strong style="color: #10b981; font-size: 14px;">${esc(d.total)}</strong>
                            </div>
                        `).join('');
                    }
                }
            }
        }
    }

    // 3. Render Director Dashboard Donor Proof Table (/director) & Admin Dashboard (/dashboard)
    function renderDashboardDonations() {
        const enrichedDonations = getEnrichedDonations();
        const enrichedDonors = getEnrichedDonors();
        const totalMoney = enrichedDonations.reduce((sum, item) => sum + (Number(item.amount) || 0), 0);
        const months = getRecentSixMonths();

        if (db.loaded) {
            const recentListEl = document.getElementById('admin_recent_donations_list');
            if (recentListEl) {
                const sorted = [...enrichedDonations].sort((a, b) =>
                    String(b.date || '').localeCompare(String(a.date || '')) ||
                    (Number(b.donationId || 0) - Number(a.donationId || 0))
                );
                if (sorted.length === 0) {
                    recentListEl.innerHTML = '<div class="admin-feed-empty">No donations recorded yet.</div>';
                } else {
                    recentListEl.innerHTML = sorted.slice(0, 5).map(d => {
                        const isInKind = d.type === 'In-Kind';
                        const badgeClass = isInKind ? 'is-inkind' : 'is-monetary';
                        return `
                            <div class="admin-feed-item">
                                <div class="admin-feed-main">
                                    <div class="admin-feed-title-row">
                                        <span class="admin-feed-title">${esc(d.donor)}</span>
                                        <span class="admin-feed-badge ${badgeClass}">${esc(d.type)}</span>
                                    </div>
                                    <div class="admin-feed-sub">${esc(d.receiptNo)} · ${esc(d.date)} · ${esc(d.fund)}</div>
                                </div>
                                <div class="admin-feed-right">
                                    <span class="admin-feed-amount">${esc(fmtMoney(d.amount))}</span>
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            }

            const stripCells = document.querySelectorAll('.monthly-strip .stat-cell');
            if (stripCells.length >= 4) {
                const monOnly = enrichedDonations.filter(d => d.type === 'Monetary').reduce((s, d) => s + d.amount, 0);
                const inKindOnly = enrichedDonations.filter(d => d.type === 'In-Kind').reduce((s, d) => s + d.amount, 0);
                const receiptCount = Math.max((db.data['donation-receipt'] || []).length, enrichedDonations.length);
                const setCell = (idx, lbl, val) => {
                    const l = stripCells[idx].querySelector('.stat-cell-label');
                    const v = stripCells[idx].querySelector('.stat-cell-value');
                    if (l) l.textContent = lbl;
                    if (v) v.textContent = val;
                };
                setCell(0, 'Total Donations', fmtMoney(totalMoney));
                setCell(1, 'Receipts Issued', String(receiptCount));
                setCell(2, 'Monetary Total', fmtMoney(monOnly));
                setCell(3, 'In-Kind Value', fmtMoney(inKindOnly));
            }
        }

        if (document.body?.dataset?.portalRole === 'admin') {
            // Admin Dashboard subsystem meta + KPI 3 (.kpi-card.c-primary)
            const donMeta = document.querySelector('.subsystem-admin-card.s-donations .s-meta');
            if (donMeta) {
                donMeta.innerHTML = `<i class="fas fa-donate"></i> ${fmtMoney(totalMoney)} Inflows (${enrichedDonations.length})`;
            }

            const adminKpiPrimary = document.querySelector('.kpi-card.c-primary');
            if (adminKpiPrimary) {
                const valEl = adminKpiPrimary.querySelector('.kpi-value');
                const subEl = adminKpiPrimary.querySelector('.kpi-compare');
                const pillEl = adminKpiPrimary.querySelector('.kpi-pill');
                if (valEl) valEl.textContent = fmtMoney(totalMoney);
                if (pillEl) pillEl.innerHTML = `<i class="fas fa-heart"></i> ${enrichedDonations.length} ${enrichedDonations.length === 1 ? 'Receipt' : 'Receipts'}`;
                if (subEl) {
                    subEl.innerHTML = enrichedDonations.length > 0 || enrichedDonors.length > 0
                        ? `<i class="fas fa-check-circle" style="color: #3b82f6;"></i> ${enrichedDonors.length} registered patrons <span class="sep">&middot;</span> MariaDB ledger`
                        : 'No donations recorded yet';
                }
            }
        }

        // Director Dashboard KPI 4, Treasury Card & Monthly Chart (/director)
        const dirDashKpis = document.querySelectorAll('.director-kpi-grid .director-kpi-card');
        if (dirDashKpis.length >= 4) {
            const k4 = dirDashKpis[3];
            const vEl = k4.querySelector('.kpi-value');
            const bEl = k4.querySelector('.kpi-badge');
            const fEl = k4.querySelector('.kpi-footer-note');
            if (vEl) vEl.textContent = totalMoney > 0 ? `+${fmtMoney(totalMoney)}` : fmtMoney(0);
            if (bEl) bEl.textContent = `${enrichedDonations.length} ${enrichedDonations.length === 1 ? 'Receipt' : 'Receipts'}`;
            if (fEl) {
                fEl.innerHTML = enrichedDonations.length > 0
                    ? `<i class="fas fa-file-invoice" style="color: #059669;"></i> ${enrichedDonors.length} registered patrons verified`
                    : `<i class="fas fa-file-invoice" style="color: #059669;"></i> No donations recorded yet`;
            }
        }

        const treasuryAmtEl = document.querySelector('.treasury-balance-amount');
        if (treasuryAmtEl) {
            treasuryAmtEl.textContent = fmtMoney(totalMoney);
            const subDesc = document.querySelector('.treasury-sub-desc span');
            if (subDesc) {
                subDesc.innerHTML = `MariaDB Verified Donations Pool &middot; <strong>${enrichedDonations.length}</strong> ${enrichedDonations.length === 1 ? 'receipt' : 'receipts'} across <strong>${getKnownOrphanages().length}</strong> homes`;
            }
            const sums = {medical: 0, education: 0, nutrition: 0, general: 0};
            enrichedDonations.forEach(d => {
                sums[categorizeNeed(d.fund + ' ' + d.notes)] += Number(d.amount) || 0;
            });
            const opsAmt = sums.nutrition + sums.general;
            const pillBoxes = document.querySelectorAll('.treasury-fund-pills .fund-pill-box');
            const pillsData = [
                {amt: opsAmt, label: 'Operations, Food & General'},
                {amt: sums.medical, label: 'Medical & Clinical'},
                {amt: sums.education, label: 'Education Fund'}
            ];
            pillsData.forEach((p, idx) => {
                const box = pillBoxes[idx];
                if (!box) return;
                const amtEl = box.querySelector('.fund-pill-amount');
                const noteEl = box.querySelector('.fund-pill-note');
                const pct = totalMoney > 0 ? ((p.amt / totalMoney) * 100).toFixed(1) : '0.0';
                if (amtEl) amtEl.textContent = fmtMoney(p.amt);
                if (noteEl) noteEl.textContent = `${pct}% of verified donations`;
            });
        }

        if (typeof window.refreshDirectorDashboardStats === 'function') {
            window.refreshDirectorDashboardStats();
        }

        // Director Dashboard Donation Receipts & Review table (.donor-table tbody)
        const donorTableTbody = document.querySelector('.donor-table tbody');
        if (donorTableTbody) {
            donorTableTbody.innerHTML = enrichedDonations.length > 0
                ? enrichedDonations.map(d => {
                    const av = initials(d.donor);
                    const amtStr = 'RM ' + d.amount.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    return `
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="donor-avatar">${esc(av)}</div>
                                    <div>
                                        <strong>${esc(d.donor)}</strong>
                                        <div style="font-size: 11px; color: #64748b;">${esc(d.donorEmail || d.donorPhone || 'Registered Patron')}</div>
                                    </div>
                                </div>
                            </td>
                            <td><strong style="color: #059669; font-size: 14px;">${esc(amtStr)}</strong></td>
                            <td>${esc(d.rawType)}<br><span style="font-size: 11px; font-family: monospace; color: #475569;">#${esc(d.receiptNo)}</span></td>
                            <td>${esc(d.fund)} (Qty: ${esc(d.allocatedQty)})</td>
                            <td>${esc(d.date)}<br><span style="font-size: 11px; color: #64748b;">Verified Ledger</span></td>
                            <td>
                                <button type="button" class="proof-pill-btn" onclick="openDonationProofModal('${esc(d.donor).replace(/'/g, "\\'")}', '${esc(amtStr)}', '${esc(d.channel).replace(/'/g, "\\'")}', '${esc(d.receiptNo).replace(/'/g, "\\'")}', '${esc(d.date)}', '${esc(d.fund).replace(/'/g, "\\'")}', 'Verified')">
                                    <i class="fas fa-file-pdf"></i> View Receipt
                                </button>
                            </td>
                            <td class="donor-status-cell">
                                <span class="status-pill" style="background:#ecfdf5; color:#047857; font-size: 11px; font-weight: 700;">
                                    <i class="fas fa-check-circle"></i> Verified
                                </span>
                            </td>
                        </tr>
                    `;
                }).join('')
                : '<tr><td colspan="7" style="text-align: center; color: #64748b; padding: 28px;">No donation receipts recorded in the database yet.</td></tr>';
        }
    }

    function renderAll() {
        applyRuntimeOverrides();
        renderStaffAndDirectorDonations();
        renderAdminDonationsPage();
        renderDashboardDonations();
    }

    function openMariaReceiptModal(receiptNo) {
        const list = getEnrichedDonations();
        const item = list.find(d => d.receiptNo === receiptNo);
        if (item) {
            const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
            setTxt('receipt_modal_ref', `Receipt No: ${item.receiptNo}`);
            setTxt('receipt_modal_date', `Date: ${item.receiptDate}`);
            setTxt('receipt_modal_donor', item.donor);
            setTxt('receipt_modal_amount', `${fmtMoney(item.amount)}`);
            setTxt('receipt_modal_method', `${item.channel} (${item.type})`);
            setTxt('receipt_modal_fund', `${item.fund} (Allocated Qty: ${item.allocatedQty})`);
            setTxt('receipt_modal_staff', `${item.staff} (Orphanage Caregiver)`);
            window.openStaffDonationModal?.('modal_staff_view_receipt');
            return true;
        }
        return false;
    }

    let origViewDonationReceipt = null;
    let origToggleSpendingChart = null;
    function applyRuntimeOverrides() {
        if (typeof window.viewDonationReceipt === 'function' && !window.viewDonationReceipt._mariaWrapped) {
            origViewDonationReceipt = window.viewDonationReceipt;
        }
        if (!window.viewDonationReceipt || !window.viewDonationReceipt._mariaWrapped) {
            const wrapped = function (receiptNo) {
                if (openMariaReceiptModal(receiptNo)) return;
                if (typeof origViewDonationReceipt === 'function') origViewDonationReceipt(receiptNo);
            };
            wrapped._mariaWrapped = true;
            window.viewDonationReceipt = wrapped;
        }

        if (!window.renderStaffDonations || !window.renderStaffDonations._mariaWrapped) {
            const wrappedRender = function () {
                renderStaffAndDirectorDonations();
            };
            wrappedRender._mariaWrapped = true;
            window.renderStaffDonations = wrappedRender;
        }

        if (typeof window.toggleSpendingChart === 'function' && !window.toggleSpendingChart._mariaWrapped) {
            origToggleSpendingChart = window.toggleSpendingChart;
            const wrappedToggle = function (mode) {
                origToggleSpendingChart(mode);
                setTimeout(() => renderDashboardDonations(), 0);
            };
            wrappedToggle._mariaWrapped = true;
            window.toggleSpendingChart = wrappedToggle;
        }
    }

    // Receipt Modal Viewer on /donations
    window.openAdminReceiptModal = function (receiptNo) {
        const list = getEnrichedDonations();
        const item = list.find(d => d.receiptNo === receiptNo) || list[0];
        const modal = document.getElementById('modal_view_receipt');
        if (modal && item) {
            const sub = modal.querySelector('.modal-sub');
            if (sub) sub.textContent = `Receipt No: ${item.receiptNo}`;
            const strongs = modal.querySelectorAll('strong');
            if (strongs.length >= 5) {
                strongs[0].textContent = item.receiptDate;
                strongs[1].textContent = item.donor;
                strongs[2].textContent = `${fmtMoney(item.amount)}`;
                strongs[3].textContent = `${item.channel} (${item.type})`;
                strongs[4].textContent = `${item.fund} (Qty: ${item.allocatedQty})`;
            }
        }
        window.openModal?.('modal_view_receipt');
    };

    // Intercept form submissions for all Donor & Donation modals
    document.addEventListener('submit', async event => {
        const form = event.target;

        // 1. Staff & Director Record Donation Modal (#modal_staff_record_donation)
        if (form.closest('#modal_staff_record_donation')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (form.dataset.saving) return;

            const donor = document.getElementById('staff_don_name')?.value?.trim() || '';
            const type = document.getElementById('staff_don_type')?.value || 'Monetary';
            const amount = parseFloat(document.getElementById('staff_don_amount')?.value) || 0;
            const channel = document.getElementById('staff_don_channel')?.value || 'Cash at Front Desk';
            const contact = document.getElementById('staff_don_contact')?.value?.trim() || '';
            const itemNameInput = document.getElementById('staff_don_item_name')?.value?.trim() || '';
            const itemQtyInput = parseInt(document.getElementById('staff_don_item_qty')?.value, 10) || 1;
            const notes = document.getElementById('staff_don_notes')?.value?.trim() || '';

            if (!donor || amount <= 0) {
                notify('Enter a donor name and a positive amount.', false);
                return;
            }

            form.dataset.saving = 'true';
            const btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                const res = await db.save('contribution', {
                    Donor_name: donor,
                    Contact_number: contact || null,
                    Donation_Date: today(),
                    Donation_Type: `${type} · ${channel}`.slice(0, 50),
                    Amount: amount,
                    Item_name: (itemNameInput || notes || 'General Orphanage Operations').slice(0, 100),
                    Quantity: Math.max(1, itemQtyInput),
                    Orphanage_Id: 1
                });

                const rcpNo = res.receipt?.Receipt_reference || 'RCP';
                form.reset();
                window.closeStaffDonationModal?.('modal_staff_record_donation');
                notify(`Contribution of ${fmtMoney(amount)} from ${donor} saved. Receipt #${rcpNo} generated.`, true);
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

        // 2. Admin Record Donation Modal (#modal_record_donation on /donations)
        if (form.closest('#modal_record_donation')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (form.dataset.saving) return;

            const donor = document.getElementById('don_name_input')?.value?.trim() || '';
            const typeSelect = form.querySelector('select');
            const type = typeSelect ? typeSelect.value : 'Monetary';
            const amount = parseFloat(document.getElementById('don_amount_input')?.value) || 0;
            const need = document.getElementById('don_need_input')?.value?.trim() || 'General Orphanage Welfare';
            const notes = form.querySelector('textarea')?.value?.trim() || '';

            if (!donor || amount <= 0) {
                notify('Enter a donor name and a positive amount.', false);
                return;
            }

            form.dataset.saving = 'true';
            const btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                const res = await db.save('contribution', {
                    Donor_name: donor,
                    Donation_Date: today(),
                    Donation_Type: type,
                    Amount: amount,
                    Item_name: (need || notes || 'General Orphanage Welfare').slice(0, 100),
                    Quantity: 1,
                    Orphanage_Id: 1
                });

                const rcpNo = res.receipt?.Receipt_reference || 'RCP';
                form.reset();
                window.closeModal?.('modal_record_donation');
                notify(`Donation of ${fmtMoney(amount)} saved. E-Receipt #${rcpNo} generated.`, true);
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

        // 3. Register Donor Modal (#modal_register_donor on /staff/donations, /director/donations, /donations)
        if (form.closest('#modal_register_donor')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (form.dataset.saving) return;

            const inputs = form.querySelectorAll('input');
            const name = (form.querySelector('input[name="name"]')?.value || inputs[0]?.value || '').trim();
            const contact = (form.querySelector('input[name="contact"]')?.value || inputs[1]?.value || '').trim();

            if (!name) {
                notify('Please enter the donor name.', false);
                return;
            }

            form.dataset.saving = 'true';
            const btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                await db.save('donor', {
                    Donor_name: name,
                    Contact_number: contact || null,
                    Email: contact.includes('@') ? contact : null
                });

                form.reset();
                window.closeStaffDonationModal?.('modal_register_donor');
                window.closeModal?.('modal_register_donor');
                notify(`Donor "${name}" saved.`, true);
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
    }, true);

    window.refreshAdminCashFlowView = () => renderAll();

    document.addEventListener('sqlsrv-welfare-loaded', () => {
        sqlsrvLoadedForDonations = true;
        renderAll();
    });
    document.addEventListener('care-data-loaded', () => renderAll());

    document.addEventListener('DOMContentLoaded', () => {
        // Defer once after @push('scripts') handlers run (donation-entry.js, charts, etc.)
        setTimeout(() => {
            applyRuntimeOverrides();
            renderAll();
        }, 250);

        // Wire #btn_modal_verify_action / acknowledgeDonationLetter to SQL Server dbo.Notification
        const origAck = window.acknowledgeDonationLetter;
        window.acknowledgeDonationLetter = async function () {
            const donor = document.getElementById('proof_donor_name')?.textContent?.trim() || 'Donor';
            const txRef = document.getElementById('proof_tx_ref')?.textContent?.trim() || 'RCP';
            if (typeof origAck === 'function') origAck();
            if (window.HopeHavenSqlsrvWelfare?.save) {
                try {
                    const users = window.HopeHavenSqlsrvWelfare.data?.user || [];
                    const dirUser = users.find(u => /director|admin/i.test(String(u.Role || ''))) || users[0];
                    await window.HopeHavenSqlsrvWelfare.save('notification', {
                        Message: `Donation acknowledgment & verification logged for ${donor} (Ref: ${txRef}).`,
                        Status: 'Unread',
                        User_Id: Number(dirUser?.User_Id || 1)
                    });
                    window.HopeHavenSqlsrvWelfare.refresh?.().catch(() => {});
                } catch (_) {}
            }
        };

        // Re-render when search/filter inputs change on /staff/donations
        ['staff_donation_search', 'staff_donation_type_filter', 'staff_donation_fund_filter'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', () => renderStaffAndDirectorDonations());
                el.addEventListener('change', () => renderStaffAndDirectorDonations());
            }
        });

        // Director Grant Release button inside #modal_grant_release
        window.confirmGrantRelease = async function () {
            const grantor = window.activeGrantor || document.getElementById('grant_release_grantor')?.innerText?.trim() || 'Institutional Grantor';
            const trancheRaw = document.getElementById('grant_release_tranche')?.innerText || '10000';
            const amount = parseFloat(String(trancheRaw).replace(/[^0-9.]/g, '')) || 10000;
            const directive = document.getElementById('grant_director_notes')?.value?.trim() || 'Approved Institutional Grant Tranche';

            window.closeDirectorModal?.('modal_grant_release');
            try {
                const res = await db.save('contribution', {
                    Donor_name: grantor,
                    Donation_Date: today(),
                    Donation_Type: 'Institutional Grant',
                    Amount: amount,
                    Item_name: directive.slice(0, 100),
                    Quantity: 1,
                    Orphanage_Id: 1
                });
                notify(`Grant payment (${fmtMoney(amount)}) from ${grantor} saved (Receipt #${res.receipt?.Receipt_reference || 'RCP'}).`, true);
                broadcastSync();
                await db.refresh();
            } catch (err) {
                notify(err.message, false);
            }
        };

        // Director Dashboard Verify Donation button
        window.verifyDonation = async function (donorName, amountStr, buttonEl) {
            if (buttonEl) {
                buttonEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                buttonEl.disabled = true;
            }
            const amount = parseFloat(String(amountStr).replace(/[^0-9.]/g, '')) || 1200;
            try {
                await db.save('contribution', {
                    Donor_name: donorName,
                    Donation_Date: today(),
                    Donation_Type: 'Verified Online Transfer',
                    Amount: amount,
                    Item_name: 'Director Verified Contribution',
                    Quantity: 1,
                    Orphanage_Id: 1
                });
                notify(`Donation of ${amountStr} from ${donorName} verified and saved.`, true);
                broadcastSync();
                await db.refresh();
            } catch (err) {
                if (buttonEl) {
                    buttonEl.innerHTML = 'Retry';
                    buttonEl.disabled = false;
                }
                notify(err.message, false);
            }
        };

        if (window.HopeHavenSync) {
            window.HopeHavenSync.subscribe(SYNC_KEY, () => db.refresh().catch(() => {}));
            window.HopeHavenSync.subscribe(['hopehaven_welfare_requests_v2', 'hopehaven_sqlsrv_welfare_sync_ts'], () => renderAll());
        }
    });

    db.ready = db.refresh();
    db.ready.catch(err => console.warn('MariaDB donations sync notice:', err.message));
})();
