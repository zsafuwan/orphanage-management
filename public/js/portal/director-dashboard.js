/**
 * Director Dashboard JavaScript Logic
 * Connects KPI cards, Treasury summary, and Monthly Donations & Aid Spending Chart
 * directly to live MariaDB Donations and SQL Server Welfare/Inventory databases.
 */

let spendingChartInstance = null;
let currentChartMode = 'trend'; // 'trend' or 'category'
let activeProofDonor = null;
let sqlsrvWelfareLoaded = false;

function fmtRm(amount) {
    return 'RM ' + (Number(amount) || 0).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function getRollingSixMonths() {
    const months = [];
    const now = new Date();
    for (let i = 5; i >= 0; i--) {
        const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
        const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
        const label = d.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
        months.push({ key, label });
    }
    return months;
}

function normalizeRequestMonthKey(rawDate, currentMonthKey) {
    const text = String(rawDate || '').trim();
    if (!text || /^today/i.test(text)) return currentMonthKey;
    const match = text.match(/^(\d{4}-\d{2})/);
    return match ? match[1] : currentMonthKey;
}

function getLiveDonations() {
    const data = window.HopeHavenMariadbDonations?.data || {};
    const donations = Array.isArray(data.donation) ? data.donation : [];
    const items = Array.isArray(data['donation-item']) ? data['donation-item'] : [];

    return donations.map(don => {
        const donItems = items.filter(i => Number(i.Donation_id) === Number(don.Donation_Id));
        const fundText = donItems.map(i => i.Item_name || '').join(' ');
        return {
            amount: Number(don.Amount) || 0,
            date: String(don.Donation_Date || '').slice(0, 10),
            fundText
        };
    });
}

function getLiveWelfareRequests() {
    const sqlsrvReqs = window.HopeHavenSqlsrvWelfare?.data?.['welfare-request'];
    const isLoaded = Boolean(sqlsrvWelfareLoaded || window.HopeHavenSqlsrvWelfare?.loaded);
    if (isLoaded && Array.isArray(sqlsrvReqs) && sqlsrvReqs.length === 0) {
        return [];
    }
    if (Array.isArray(sqlsrvReqs) && sqlsrvReqs.length > 0 && window.HopeHavenWelfareStore) {
        return window.HopeHavenWelfareStore.getAll();
    }
    return [];
}

function isApprovedRequest(req) {
    return ['Approved', 'Approved by Director', 'Received'].includes(req?.status);
}

function isPendingRequest(req) {
    return ['Pending Director Approval', 'Pending Admin Approval', 'Pending'].includes(req?.status);
}

function categorizeDonationNeed(text) {
    const t = String(text || '').toLowerCase();
    if (/med|dental|clinic|surg|health|asthma|therap|pharm|hospital/.test(t)) return 'Medical';
    if (/edu|school|tuition|stem|book|scholar|laptop|uniform/.test(t)) return 'Education';
    if (/food|nutri|rice|grain|milk|formula|meal|pantry|kitchen/.test(t)) return 'Nutrition';
    return 'Operations & General';
}

document.addEventListener('DOMContentLoaded', function () {
    initDashboardInteractions();
    initSicknessFilterTabs();
    window.refreshDirectorDashboardStats();

    if (window.HopeHavenSync) {
        window.HopeHavenSync.subscribe(
            ['hopehaven_welfare_requests_v2', 'hopehaven_sqlsrv_welfare_sync_ts'],
            () => window.refreshDirectorDashboardStats()
        );
    }
});

document.addEventListener('mariadb-donations-loaded', () => window.refreshDirectorDashboardStats());
document.addEventListener('care-data-loaded', () => window.refreshDirectorDashboardStats());
document.addEventListener('sqlsrv-welfare-loaded', () => {
    sqlsrvWelfareLoaded = true;
    window.refreshDirectorDashboardStats();
});

function initDashboardInteractions() {
    document.querySelectorAll('.btn-director-quick-approve').forEach(function (button) {
        button.addEventListener('click', function (e) {
            e.preventDefault();
            const reqId = this.getAttribute('data-req-id');
            const reqItem = this.getAttribute('data-req-item');
            quickApproveRequisition(reqId, reqItem, this);
        });
    });
}

window.refreshDirectorDashboardStats = function () {
    const donations = getLiveDonations();
    const requests = getLiveWelfareRequests();
    const approvedRequests = requests.filter(isApprovedRequest);
    const pendingRequests = requests.filter(isPendingRequest);

    const totalDonations = donations.reduce((sum, d) => sum + d.amount, 0);
    const totalApprovedSpend = approvedRequests.reduce((sum, r) => sum + (Number(r.cost) || 0), 0);
    const netBalance = totalDonations - totalApprovedSpend;

    const kpiBadge = document.getElementById('dir_kpi_spend_badge');
    const kpiVal = document.getElementById('dir_kpi_spend_val');
    const kpiNote = document.getElementById('dir_kpi_spend_note');
    if (kpiBadge) kpiBadge.textContent = `${approvedRequests.length} Approved`;
    if (kpiVal) kpiVal.textContent = fmtRm(totalApprovedSpend);
    if (kpiNote) {
        kpiNote.innerHTML = `<i class="fas fa-clipboard-check" style="color: #4f46e5;"></i> ${pendingRequests.length} pending &middot; ${requests.length} total requests`;
    }

    const stat1Lbl = document.getElementById('dir_chart_stat_1_lbl');
    const stat1Val = document.getElementById('dir_chart_stat_1_val');
    const stat2Lbl = document.getElementById('dir_chart_stat_2_lbl');
    const stat2Val = document.getElementById('dir_chart_stat_2_val');
    const stat3Lbl = document.getElementById('dir_chart_stat_3_lbl');
    const stat3Val = document.getElementById('dir_chart_stat_3_val');

    if (stat1Lbl) stat1Lbl.textContent = 'Approved Aid Spending';
    if (stat1Val) stat1Val.textContent = fmtRm(totalApprovedSpend);
    if (stat2Lbl) stat2Lbl.textContent = 'Verified Donations';
    if (stat2Val) stat2Val.textContent = fmtRm(totalDonations);
    if (stat3Lbl) stat3Lbl.textContent = 'Net Balance';
    if (stat3Val) {
        stat3Val.textContent = `${netBalance >= 0 ? '+' : '-'}${fmtRm(Math.abs(netBalance))}`;
        stat3Val.style.color = netBalance >= 0 ? '#059669' : '#dc2626';
    }

    renderDirectorSpendingChart(donations, approvedRequests);
};

function renderDirectorSpendingChart(donations, approvedRequests) {
    const ctx = document.getElementById('directorSpendingChart');
    if (!ctx || typeof Chart === 'undefined') return;

    const existing = Chart.getChart(ctx) || spendingChartInstance;
    if (existing) {
        existing.destroy();
    }

    const months = getRollingSixMonths();
    const currentMonthKey = months[months.length - 1].key;

    if (currentChartMode === 'trend') {
        const monthlyDonations = months.map(m =>
            donations
                .filter(d => d.date.startsWith(m.key))
                .reduce((sum, d) => sum + d.amount, 0)
        );
        const monthlyAidSpend = months.map(m =>
            approvedRequests
                .filter(r => normalizeRequestMonthKey(r.requestedDate, currentMonthKey) === m.key)
                .reduce((sum, r) => sum + (Number(r.cost) || 0), 0)
        );

        spendingChartInstance = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: months.map(m => m.label),
                datasets: [
                    {
                        label: 'Verified Donations (RM)',
                        data: monthlyDonations,
                        backgroundColor: 'rgba(5, 150, 105, 0.85)',
                        borderColor: '#059669',
                        borderWidth: 1.5,
                        borderRadius: 6,
                        barThickness: 26
                    },
                    {
                        label: 'Approved Aid Spending (RM)',
                        data: monthlyAidSpend,
                        type: 'line',
                        borderColor: '#4f46e5',
                        borderWidth: 2,
                        borderDash: [5, 5],
                        pointBackgroundColor: '#4f46e5',
                        pointRadius: 4,
                        fill: false,
                        tension: 0.2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            font: { family: 'Poppins', size: 12, weight: '600' },
                            color: '#475569',
                            boxWidth: 14
                        }
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        titleFont: { family: 'Poppins', size: 13, weight: 'bold' },
                        bodyFont: { family: 'Poppins', size: 12 },
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: function (context) {
                                return ` ${context.dataset.label}: ${fmtRm(context.raw)}`;
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: {
                            font: { family: 'Poppins', size: 11, weight: '500' },
                            color: '#64748b'
                        }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        ticks: {
                            font: { family: 'Poppins', size: 11 },
                            color: '#64748b',
                            callback: function (val) {
                                return val >= 1000 ? 'RM ' + (val / 1000).toFixed(val % 1000 === 0 ? 0 : 1) + 'k' : 'RM ' + val;
                            }
                        }
                    }
                }
            }
        });
        return;
    }

    let labels = [];
    let values = [];
    let colors = [];
    let isZeroState = false;

    const totalApprovedSpend = approvedRequests.reduce((sum, r) => sum + (Number(r.cost) || 0), 0);
    const totalDonations = donations.reduce((sum, d) => sum + d.amount, 0);

    if (totalApprovedSpend > 0) {
        const categories = {
            'Medical / Surgical': 0,
            'Education & Tuition': 0,
            'Clothing & Bedding': 0,
            'Nutrition & Diet': 0,
            'General': 0
        };
        approvedRequests.forEach(r => {
            const cat = Object.prototype.hasOwnProperty.call(categories, r.category) ? r.category : 'General';
            categories[cat] += Number(r.cost) || 0;
        });
        const palette = {
            'Medical / Surgical': '#059669',
            'Education & Tuition': '#8b5cf6',
            'Clothing & Bedding': '#f59e0b',
            'Nutrition & Diet': '#4f46e5',
            'General': '#06b6d4'
        };
        Object.entries(categories).forEach(([label, amt]) => {
            if (amt > 0) {
                labels.push(label);
                values.push(amt);
                colors.push(palette[label]);
            }
        });
    } else if (totalDonations > 0) {
        const categories = {
            'Operations & General': 0,
            'Education': 0,
            'Medical': 0,
            'Nutrition': 0
        };
        donations.forEach(d => {
            const key = categorizeDonationNeed(d.fundText);
            categories[key] += d.amount;
        });
        const palette = {
            'Operations & General': '#4f46e5',
            'Education': '#8b5cf6',
            'Medical': '#059669',
            'Nutrition': '#f59e0b'
        };
        Object.entries(categories).forEach(([label, amt]) => {
            if (amt > 0) {
                labels.push(label);
                values.push(amt);
                colors.push(palette[label]);
            }
        });
    }

    if (values.length === 0) {
        isZeroState = true;
        labels = ['No transactions recorded'];
        values = [1];
        colors = ['#e2e8f0'];
    }

    spendingChartInstance = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [
                {
                    data: values,
                    backgroundColor: colors,
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: isZeroState ? 0 : 6
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right',
                    labels: {
                        font: { family: 'Poppins', size: 11, weight: '600' },
                        color: '#334155',
                        padding: 12
                    }
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    titleFont: { family: 'Poppins', size: 12, weight: 'bold' },
                    bodyFont: { family: 'Poppins', size: 12 },
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        label: function (context) {
                            if (isZeroState) {
                                return ' RM 0.00 (0.0%)';
                            }
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const percentage = total > 0 ? ((context.raw / total) * 100).toFixed(1) : '0.0';
                            return ` ${fmtRm(context.raw)} (${percentage}%)`;
                        }
                    }
                }
            },
            cutout: '65%'
        }
    });
}

function initSpendingChart() {
    window.refreshDirectorDashboardStats();
}

/**
 * Switch Chart Display Mode (Monthly Trend vs Category Breakdown)
 */
function toggleSpendingChart(mode) {
    currentChartMode = mode;

    document.querySelectorAll('#btn_chart_trend, #btn_chart_category').forEach(btn => {
        btn.classList.remove('active');
    });

    const activeBtn = document.getElementById(`btn_chart_${mode}`);
    if (activeBtn) activeBtn.classList.add('active');

    window.refreshDirectorDashboardStats();
}

/**
 * Filter Student Sickness & Appointment Table
 */
function initSicknessFilterTabs() {
    const tabs = document.querySelectorAll('.sickness-tab-btn');
    tabs.forEach(tab => {
        tab.addEventListener('click', function () {
            tabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');

            const filter = this.getAttribute('data-sickness-filter');
            filterSicknessRows(filter);
        });
    });
}

function filterSicknessRows(filter) {
    const rows = document.querySelectorAll('.sickness-table tbody tr');
    rows.forEach(row => {
        const rowType = row.getAttribute('data-record-type'); // 'sickness', 'scheduled', 'attended'
        if (filter === 'all') {
            row.style.display = '';
        } else if (filter === 'sickness' && row.getAttribute('data-has-sickness') === 'true') {
            row.style.display = '';
        } else if (filter === 'scheduled' && rowType === 'scheduled') {
            row.style.display = '';
        } else if (filter === 'attended' && rowType === 'attended') {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

/**
 * Open Donator Proof of Payment Modal
 */
function openDonationProofModal(donorName, amount, bank, txRef, date, purpose, status) {
    activeProofDonor = donorName;

    document.getElementById('proof_donor_name').innerText = donorName;
    document.getElementById('proof_amount').innerText = amount;
    document.getElementById('proof_bank_name').innerText = bank;
    document.getElementById('proof_tx_ref').innerText = txRef;
    document.getElementById('proof_timestamp').innerText = date;
    document.getElementById('proof_purpose').innerText = `Designated: ${purpose}`;

    const stampBadge = document.getElementById('proof_stamp_badge');
    const statusText = document.getElementById('proof_status_text');
    const actionBtn = document.getElementById('btn_modal_verify_action');

    if (status === 'Verified') {
        stampBadge.innerHTML = '<i class="fas fa-shield-check"></i> Verified Digital Bank Slip';
        stampBadge.style.background = '#ecfdf5';
        stampBadge.style.color = '#047857';
        statusText.innerHTML = '<span style="color: #059669; font-weight: 800;"><i class="fas fa-check-circle"></i> Authenticated by Director</span>';
        if (actionBtn) actionBtn.innerText = 'Resend Confirmation';
    } else {
        stampBadge.innerHTML = '<i class="fas fa-clock"></i> Pending Verification Slip';
        stampBadge.style.background = '#fef3c7';
        stampBadge.style.color = '#b45309';
        statusText.innerHTML = '<span style="color: #d97706; font-weight: 800;"><i class="fas fa-hourglass-half"></i> Pending Director Review</span>';
        if (actionBtn) actionBtn.innerText = 'Approve & Verify Donation';
    }

    const modal = document.getElementById('modal_donation_proof');
    if (modal) modal.classList.add('active');
}

/**
 * Quick Verify donation from table row
 */
function verifyDonation(donorName, amount, buttonEl) {
    buttonEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    buttonEl.disabled = true;

    setTimeout(() => {
        const row = buttonEl.closest('tr');
        if (row) {
            const statusCell = row.querySelector('.donor-status-cell');
            if (statusCell) {
                statusCell.innerHTML = '<span class="status-pill" style="background:#ecfdf5; color:#047857; font-size:11px; font-weight:700;"><i class="fas fa-check-circle"></i> Verified</span>';
            }
            buttonEl.parentElement.innerHTML = '<span style="font-size:11px; color:#10b981; font-weight:700;"><i class="fas fa-check"></i> Verified</span>';
        }

        if (typeof showPortalToast === 'function') {
            showPortalToast(`Donation of ${amount} from ${donorName} authenticated and verified!`, 'success');
        } else {
            alert(`Donation of ${amount} from ${donorName} verified.`);
        }
    }, 500);
}

/**
 * Close any Director Modal
 */
function closeDirectorModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) modal.classList.remove('active');
}

/**
 * Download Official Tax Receipt
 */
function downloadOfficialTaxReceipt() {
    if (window.HopeHavenPdf) {
        window.HopeHavenPdf.downloadDonationReceiptFromProofModal();
        return;
    }
    if (typeof showPortalToast === 'function') {
        showPortalToast(`Generating LHDN Tax Exemption Receipt for ${activeProofDonor}...`, 'info');
    } else {
        alert(`Generating Tax Exemption Receipt for ${activeProofDonor}...`);
    }
}

/**
 * Acknowledge donation letter
 */
function acknowledgeDonationLetter() {
    closeDirectorModal('modal_donation_proof');
    if (typeof showPortalToast === 'function') {
        showPortalToast(`Official Orphanage Acknowledgment letter dispatched to ${activeProofDonor}.`, 'success');
    } else {
        alert(`Acknowledgment dispatched to ${activeProofDonor}.`);
    }
}

/**
 * Handle quick requisition approval from dashboard
 */
function quickApproveRequisition(reqId, itemName, buttonEl) {
    if (!confirm(`Confirm Director Approval for Request #${reqId} (${itemName})?\nFunds will be released from the Q4 Caregiver Supply Reserve.`)) {
        return;
    }

    // Visual loading state
    buttonEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Approving...';
    buttonEl.disabled = true;

    setTimeout(() => {
        const row = buttonEl.closest('.req-item-card');
        if (row) {
            row.style.background = '#f0fdf4';
            row.style.transition = 'all 0.5s ease';
            
            const actionsDiv = row.querySelector('.req-actions');
            if (actionsDiv) {
                actionsDiv.innerHTML = `<span class="badge" style="background:#ecfdf5; color:#047857; font-weight:700; padding:6px 12px; border-radius:6px;"><i class="fas fa-check-circle"></i> Approved by ${document.body?.dataset?.portalUserName || 'Director'}</span>`;
            }
        }

        const countBadge = document.getElementById('director_pending_req_count');
        if (countBadge) {
            let current = parseInt(countBadge.innerText, 10);
            if (!isNaN(current) && current > 0) {
                countBadge.innerText = (current - 1).toString();
            }
        }

        if (typeof showPortalToast === 'function') {
            showPortalToast(`Request #${reqId} (${itemName}) successfully authorized and ledger updated.`, 'success');
        } else {
            alert(`Request #${reqId} successfully approved.`);
        }
    }, 600);
}

/**
 * Trigger export of quarterly directorate report
 */
function exportDirectorateReport() {
    if (window.HopeHavenPdf) {
        window.HopeHavenPdf.downloadExecutiveReport('Directorate');
        return;
    }
    if (typeof showPortalToast === 'function') {
        showPortalToast('Generating Q4 2026 Executive Orphanage Management Audit (PDF)... Ready in seconds.', 'info');
    } else {
        alert('Generating Q4 2026 Executive Director Report...');
    }
}

/**
 * Trigger emergency notice broadcast modal
 */
function directEmergencyNotice() {
    const notice = prompt('Broadcast Directive to All Caregivers & Staff on Duty:\n(This will pin an executive priority alert across all shift terminals)', 'Urgent Weather Advisory: Ensure Ward Alpha & Beta storm shutters are latched.');
    if (notice && notice.trim() !== '') {
        if (typeof showPortalToast === 'function') {
            showPortalToast(`Director Directive broadcasted to 8 active staff on duty: "${notice}"`, 'success');
        } else {
            alert('Notice broadcasted to all active staff.');
        }
    }
}
