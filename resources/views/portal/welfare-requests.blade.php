@extends('layouts.portal')

@section('title', 'Welfare Requests & Multi-Tier Approvals (Admin Review)')
@section('breadcrumb', 'Welfare Approvals & Review')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/welfare-requests.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/welfare-requests.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/dashboard.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/embedded/portal-welfare-requests-1.css') }}?v={{ substr(hash_file('sha256', public_path('css/embedded/portal-welfare-requests-1.css')), 0, 12) }}">
@endpush

@section('content')

<!-- Admin Header -->
<div class="admin-welfare-hero">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div style="max-width: 680px;">
            
            <h1 style="font-size: 24px; font-weight: 800; margin: 0 0 8px 0; letter-spacing: -0.5px;">
                Welfare Requests & Request Approvals
            </h1>
            <p style="font-size: 13.5px; opacity: 0.92; margin: 0; line-height: 1.5;">
                Review staff support requests after Director approval. Approve or reject forwarded requests; your final decision appears to both Director and Staff.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <button class="btn-primary" style="background: #10b981; border-color: #10b981; font-weight: 700;" onclick="filterAdminRequestsByTab('Pending Admin Approval', $('.tab-btn[data-filter=\'Pending Admin Approval\']'))">
                <i class="fas fa-stamp"></i> Review Pending Queue
            </button>
        </div>
    </div>
</div>

@if(session('welfare_payment_status'))
    @php
        $wpStatus = (array) session('welfare_payment_status');
        $wpPaid = ! empty($wpStatus['paid']);
    @endphp
    <div id="welfare_payment_status_banner" style="background: {{ $wpPaid ? '#f0fdf4' : '#fef2f2' }}; border: 1px solid {{ $wpPaid ? '#bbf7d0' : '#fecaca' }}; border-radius: 10px; padding: 14px 18px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; color: {{ $wpPaid ? '#166534' : '#991b1b' }};">
        <div style="display: flex; gap: 12px; align-items: flex-start;">
            <i class="fas {{ $wpPaid ? 'fa-check-circle' : 'fa-exclamation-circle' }}" style="font-size: 20px; margin-top: 2px;"></i>
            <div>
                <div style="font-weight: 800; font-size: 14px; margin-bottom: 4px;">
                    {{ $wpPaid ? 'Billplz Payment Confirmed & Welfare Request Approved' : 'Billplz Payment Not Completed' }}
                </div>
                @if($wpPaid)
                    <div style="font-size: 13px; line-height: 1.5;">
                        <strong>{{ $wpStatus['ticket_id'] ?? ('WR #' . ($wpStatus['request_id'] ?? '')) }}</strong>
                        @if(! empty($wpStatus['title']))
                            &bull; {{ $wpStatus['title'] }}
                        @endif
                        &bull; Amount Paid: <strong>RM {{ number_format((float) ($wpStatus['amount_rm'] ?? 0), 2) }}</strong>
                        @if(! empty($wpStatus['receipt_ref']))
                            &bull; Receipt Ref: <code>{{ $wpStatus['receipt_ref'] }}</code>
                        @endif
                        @if(! empty($wpStatus['bill_id']))
                            &bull; Bill ID: <code>{{ $wpStatus['bill_id'] }}</code>
                        @endif
                    </div>
                @else
                    <div style="font-size: 13px; line-height: 1.5;">
                        {{ $wpStatus['error'] ?? 'The Billplz payment was cancelled or left unpaid. The welfare request remains pending Admin approval.' }}
                        @if(! empty($wpStatus['ticket_id']))
                            (<strong>{{ $wpStatus['ticket_id'] }}</strong>)
                        @endif
                    </div>
                @endif
            </div>
        </div>
        <button type="button" onclick="document.getElementById('welfare_payment_status_banner').remove()" aria-label="Dismiss payment notice" style="background: transparent; border: none; color: inherit; font-size: 18px; line-height: 1; cursor: pointer; padding: 2px 6px;">&times;</button>
    </div>
@endif


<!-- Metric KPI Cards -->
<div class="metrics-grid" style="margin-bottom: 24px;">
    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Awaiting My Decision</span>
            <div class="metric-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="fas fa-clock"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #d97706;" id="kpi_admin_pending">0 Pending</div>
        <div class="metric-sub">Forwarded by Director for Admin decision</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Approved Aid Value</span>
            <div class="metric-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="fas fa-dollar-sign"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #059669;" id="kpi_admin_approved_value">RM 0.00</div>
        <div class="metric-sub">Allocated from healthcare & tuition funds</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">In Fulfillment Pipeline</span>
            <div class="metric-icon" style="background: rgba(59, 130, 246, 0.12); color: #3b82f6;">
                <i class="fas fa-truck-loading"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #2563eb;" id="kpi_admin_approved_count">0 Tickets</div>
        <div class="metric-sub">Approved by Admin for disbursement</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Director-Forwarded Total</span>
            <div class="metric-icon" style="background: rgba(139, 92, 246, 0.12); color: #8b5cf6;">
                <i class="fas fa-history"></i>
            </div>
        </div>
        <div class="metric-val" id="kpi_admin_total">0 Logged</div>
        <div class="metric-sub">Requests received after Director approval</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container" style="margin-bottom: 20px;">
    <button class="tab-btn active" data-filter="Pending Admin Approval" onclick="filterAdminRequestsByTab('Pending Admin Approval', this)">
        <i class="fas fa-stamp"></i> Review & Approval Queue (<span id="admin_count_pending">0</span>)
    </button>
    <button class="tab-btn" data-filter="all" onclick="filterAdminRequestsByTab('all', this)">
        <i class="fas fa-list-alt"></i> All Forwarded (<span id="admin_count_all">0</span>)
    </button>
    <button class="tab-btn" data-filter="Approved" onclick="filterAdminRequestsByTab('Approved', this)">
        <i class="fas fa-check-circle"></i> Approved (<span id="admin_count_approved">0</span>)
    </button>
    <button class="tab-btn" data-filter="Rejected by Admin" onclick="filterAdminRequestsByTab('Rejected by Admin', this)">
        <i class="fas fa-times-circle"></i> Rejected (<span id="admin_count_rejected">0</span>)
    </button>
</div>

<!-- Search & Category Filters -->
<div class="filter-bar admin-welfare-filters" role="search" aria-label="Welfare requests">
    <div class="search-box-wrapper">
        <i class="fas fa-search search-icon" aria-hidden="true"></i>
        <input type="text" id="admin_req_search" class="search-input" aria-label="Search welfare requests" placeholder="Search by ticket #, child recipient, or staff originator..." oninput="renderAdminRequests()">
    </div>

    <div class="filter-select-wrapper">
        <select id="admin_req_urgency_filter" class="filter-select" aria-label="Filter by urgency" onchange="renderAdminRequests()">
            <option value="all">All Urgency Tiers</option>
            <option value="Emergency">Emergency (Immediate 24h)</option>
            <option value="High">High Urgency</option>
            <option value="Standard">Standard Routine</option>
        </select>
    </div>

    <div class="filter-select-wrapper">
        <select id="admin_req_cat_filter" class="filter-select" aria-label="Filter by aid category" onchange="renderAdminRequests()">
            <option value="all">All Aid Categories</option>
            <option value="Medical / Surgical">Medical / Surgical</option>
            <option value="Education & Tuition">Education & Tuition</option>
            <option value="Clothing & Bedding">Clothing & Bedding</option>
            <option value="Nutrition & Diet">Nutrition & Diet</option>
        </select>
    </div>
</div>

<!-- Admin Requests List Container -->
<div id="admin_requests_container">
    <div class="portal-card">
        <x-loading-indicator label="Loading welfare requests…" />
    </div>
</div>

<!-- ==========================================================================
     MODAL 1: AUTHORIZE / APPROVE REQUISITION
     ========================================================================== -->
<div id="modal_admin_approve" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 520px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title" style="color: #065f46;">Approve Welfare Request</h3>
                <p class="modal-sub" id="approve_modal_sub">Ticket WR-2026-044 &bull; Elijah Liam Ramos</p>
            </div>
            <button class="modal-close-btn" onclick="closeAdminModal('modal_admin_approve')">&times;</button>
        </div>

        <form onsubmit="handleAdminApproveSubmit(event)">
            <input type="hidden" id="approve_ticket_id">

            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 12px 14px; margin-bottom: 16px;">
                <div style="font-size: 11px; color: #166534; font-weight: 700; text-transform: uppercase;">Request Total Amount</div>
                <div style="font-size: 20px; font-weight: 800; color: #15803d;" id="approve_modal_cost">RM 117.00</div>
                <div style="font-size: 12px; color: #166534; margin-top: 2px;" id="approve_modal_title">Secondary School Exam Review Books</div>
            </div>

            <div class="form-group">
                <label class="form-label">Funding Source Allocation *</label>
                <select id="approve_fund_source" class="form-control" required>
                    <option value="Sanctuary Emergency Healthcare Endowment">Orphanage Emergency Healthcare Fund</option>
                    <option value="Hope Memorial Education Scholarship Fund">Hope Memorial Education Scholarship Fund</option>
                    <option value="General Orphanage Welfare Allocation">General Orphanage Welfare Allocation</option>
                    <option value="Rotary Club Pediatric Medical Grant">Rotary Club Pediatric Medical Grant</option>
                    <option value="Central Storeroom Inventory Allocation">Central Storeroom Inventory Allocation</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Authorizing Admin</label>
                <input type="text" id="approve_admin_name" class="form-control" value="{{ ($portalAccount ?? app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'admin'))['full_name'] }} ({{ ($portalAccount ?? app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'admin'))['role_label'] }})" readonly style="background: #f1f5f9; font-weight: 700;">
            </div>

            <div class="form-group">
                <label class="form-label">Administrative Approval Remarks & Directives *</label>
                <textarea id="approve_remarks" class="form-control" rows="2" placeholder="e.g. Approved for procurement. Receipt voucher issued to storeroom Manager..." required>Approved unconditionally for beneficiary welfare.</textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeAdminModal('modal_admin_approve')">Cancel</button>
                <button type="submit" class="btn-primary" style="background: #10b981; border-color: #10b981;">
                    <i class="fas fa-stamp"></i> Confirm Official Approval
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 2: REJECT / DECLINE REQUISITION
     ========================================================================== -->
<div id="modal_admin_reject" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title" style="color: #991b1b;">Decline Welfare Request</h3>
                <p class="modal-sub" id="reject_modal_sub">Ticket WR-2026-044 &bull; Elijah Liam Ramos</p>
            </div>
            <button class="modal-close-btn" onclick="closeAdminModal('modal_admin_reject')">&times;</button>
        </div>

        <form onsubmit="handleAdminRejectSubmit(event)">
            <input type="hidden" id="reject_ticket_id">

            <div class="form-group">
                <label class="form-label">Reason for Declining / Modification Request *</label>
                <textarea id="reject_reason" class="form-control" rows="3" placeholder="Explain why the request cannot be approved (e.g. Draw existing inventory stock from Storeroom Bay 3 first, or wait for next budget cycle)..." required></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Reviewing Admin</label>
                <input type="text" id="reject_admin_name" class="form-control" value="{{ ($portalAccount ?? app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'admin'))['full_name'] }} ({{ ($portalAccount ?? app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'admin'))['role_label'] }})" readonly style="background: #f1f5f9; font-weight: 700;">
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeAdminModal('modal_admin_reject')">Cancel</button>
                <button type="submit" class="btn-primary" style="background: #ef4444; border-color: #ef4444;">
                    <i class="fas fa-times"></i> Decline Request
                </button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script>
    let adminFilterTab = 'Pending Admin Approval';

    function openAdminModal(id) {
        $('#' + id).css('display', 'flex').hide().fadeIn(200);
    }

    function closeAdminModal(id) {
        $('#' + id).fadeOut(150);
    }

    function filterAdminRequestsByTab(status, btn) {
        adminFilterTab = status;
        $('.tab-btn').removeClass('active');
        $(btn).addClass('active');
        renderAdminRequests();
    }

    function renderAdminRequests() {
        if (!window.HopeHavenWelfareStore) return;
        if (window.HopeHavenSqlsrvWelfare && !window.HopeHavenSqlsrvWelfare.loaded) {
            const container = document.getElementById('admin_requests_container');
            if (container) {
                container.innerHTML = `<div class="portal-card">${window.HopeHavenLoader ? window.HopeHavenLoader.inlineHtml('Loading welfare requests…') : '<div style="padding:32px;text-align:center;color:#64748b;">Loading welfare requests…</div>'}</div>`;
            }
            return;
        }

        // Admin only receives requests after Director approval (Pending Admin Approval, Approved, Rejected by Admin)
        const all = window.HopeHavenWelfareStore.getAll()
            .filter(r => ['Pending Admin Approval', 'Approved', 'Rejected by Admin', 'Rejected'].includes(r.status));
        const search = ($('#admin_req_search').val() || '').toLowerCase().trim();
        const urgencyFilter = $('#admin_req_urgency_filter').val() || 'all';
        const categoryFilter = $('#admin_req_cat_filter').val() || 'all';

        const pendingList = all.filter(r => r.status === 'Pending Admin Approval');
        const approvedList = all.filter(r => r.status === 'Approved');
        const rejectedList = all.filter(r => r.status === 'Rejected by Admin' || r.status === 'Rejected');

        $('#admin_count_all').text(all.length);
        $('#admin_count_pending').text(pendingList.length);
        $('#admin_count_approved').text(approvedList.length);
        $('#admin_count_rejected').text(rejectedList.length);

        $('#kpi_admin_pending').text(pendingList.length + ' Pending');
        $('#kpi_admin_approved_count').text(approvedList.length + ' Tickets');
        $('#kpi_admin_total').text(all.length + ' Logged');

        // Sum approved aid value
        let approvedValue = 0;
        approvedList.forEach(r => approvedValue += (parseFloat(r.cost) || 0));
        $('#kpi_admin_approved_value').text('RM ' + approvedValue.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));

        const filtered = all.filter(r => {
            const matchesTab = adminFilterTab === 'all'
                || r.status === adminFilterTab
                || (adminFilterTab === 'Rejected by Admin' && r.status === 'Rejected');
            const matchesSearch = !search || 
                r.id.toLowerCase().includes(search) || 
                r.title.toLowerCase().includes(search) || 
                r.beneficiaryName.toLowerCase().includes(search) || 
                r.requestedBy.toLowerCase().includes(search);
            const matchesUrgency = urgencyFilter === 'all' || r.urgency === urgencyFilter;
            const matchesCategory = categoryFilter === 'all' || r.category === categoryFilter;
            return matchesTab && matchesSearch && matchesUrgency && matchesCategory;
        });

        let html = '';
        if (filtered.length === 0) {
            html = `
                <div class="portal-card" style="padding: 40px; text-align: center; color: #94a3b8;">
                    <i class="fas fa-check-circle" style="font-size: 32px; margin-bottom: 12px; color: #10b981;"></i>
                    <h4 style="font-size: 15px; color: #475569; margin-bottom: 4px;">Queue Clear</h4>
                    <p style="font-size: 12.5px; margin: 0;">Requests appear here only after the Director approves and forwards them to Admin.</p>
                </div>
            `;
        } else {
            filtered.forEach(r => {
                let statusBadge = '';
                let borderHighlight = '';
                let actionControls = '';

                if (r.status === 'Pending Admin Approval') {
                    statusBadge = `<span class="req-status-pill status-pending-admin"><i class="fas fa-clock"></i> Director Approved · Awaiting Admin</span>`;
                    borderHighlight = 'border-left: 4px solid #f59e0b;';
                    actionControls = `
                        <div style="display: flex; gap: 8px;">
                            <button type="button" class="btn-primary btn-sm" style="background: #10b981; border-color: #10b981;" onclick="initiateWelfarePayment('${escapeHtml(r.id)}', this)">
                                <i class="fas fa-check"></i> Approve Request
                            </button>
                            <button type="button" class="btn-outline btn-sm" style="color: #ef4444; border-color: #ef4444;" onclick="openRejectModal('${escapeHtml(r.id)}')">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        </div>
                    `;
                } else if (r.status === 'Approved') {
                    statusBadge = `<span class="req-status-pill status-approved-admin"><i class="fas fa-check-double"></i> Approved by Admin</span>`;
                    borderHighlight = 'border-left: 4px solid #10b981;';
                    const dec = r.adminDecision || {};
                    actionControls = `
                        <div style="text-align: right;">
                            <span class="badge badge-success"><i class="fas fa-lock"></i> Approved & Shared</span>
                            <div style="font-size: 11px; color: #64748b; font-family: monospace; margin-top: 4px;">Ref: ${escapeHtml(dec.disbursementRef || 'DISB-2026')}</div>
                        </div>
                    `;
                } else {
                    statusBadge = `<span class="req-status-pill status-rejected-admin"><i class="fas fa-times-circle"></i> Rejected by Admin</span>`;
                    borderHighlight = 'border-left: 4px solid #ef4444;';
                    actionControls = `
                        <div style="text-align: right;">
                            <span class="badge badge-danger">Rejected by Admin</span>
                        </div>
                    `;
                }

                // Line items
                let linesPreview = '';
                if (r.lineItems && r.lineItems.length > 0) {
                    linesPreview = '<div style="display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px;">';
                    r.lineItems.forEach(li => {
                        linesPreview += `<span style="background: #f1f5f9; padding: 2px 8px; border-radius: 4px; font-size: 11.5px; color: #475569;">&bull; ${escapeHtml(li.item)} (RM ${li.cost})</span>`;
                    });
                    linesPreview += '</div>';
                }

                // Director endorsement & Admin decision banners
                let decisionBanner = '';
                if (r.directorDecision) {
                    const dd = r.directorDecision;
                    decisionBanner += `
                        <div style="background: #f4f7f2; border: 1px solid #d5e1cf; border-radius: 8px; padding: 10px 14px; margin-top: 12px; font-size: 12px; color: #2b4438;">
                            <div><strong>Director Endorsement:</strong> ${escapeHtml(dd.reviewedBy)} &bull; ${escapeHtml(dd.decisionDate || '')}</div>
                            <div style="margin-top: 3px; font-style: italic;">"${escapeHtml(dd.remarks)}"</div>
                        </div>
                    `;
                }
                if (r.adminDecision) {
                    const dec = r.adminDecision;
                    if (r.status === 'Approved') {
                        decisionBanner += `
                            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 10px 14px; margin-top: 10px; font-size: 12px; color: #166534;">
                                <div><strong>Admin Decision (Approved):</strong> ${escapeHtml(dec.approvedBy)} &bull; <strong>Funding Source:</strong> ${escapeHtml(dec.fundingSource)}</div>
                                <div style="margin-top: 3px; font-style: italic;">"${escapeHtml(dec.remarks)}"</div>
                            </div>
                        `;
                    } else if (r.status === 'Rejected by Admin' || r.status === 'Rejected') {
                        decisionBanner += `
                            <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 10px 14px; margin-top: 10px; font-size: 12px; color: #991b1b;">
                                <div><strong>Admin Decision (Rejected):</strong> ${escapeHtml(dec.approvedBy)} &bull; <strong>Reason:</strong> ${escapeHtml(dec.remarks)}</div>
                            </div>
                        `;
                    }
                }

                html += `
                    <div class="admin-ticket-card" style="${borderHighlight}">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
                            <div style="flex: 1; min-width: 280px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px; flex-wrap: wrap;">
                                    <span class="badge badge-secondary" style="font-family: monospace; font-size: 11px;">${r.id}</span>
                                    <span class="badge ${r.urgency === 'Emergency' ? 'badge-danger' : (r.urgency === 'High' ? 'badge-warning' : 'badge-secondary')}">
                                        <i class="fas ${r.urgency === 'Emergency' ? 'fa-bolt' : 'fa-clock'}"></i> ${r.urgency}
                                    </span>
                                    ${statusBadge}
                                    <span style="font-size: 11.5px; color: #64748b;">Originated by ${escapeHtml(r.requestedBy)} &bull; ${r.requestedDate}</span>
                                </div>

                                <h3 style="font-size: 16.5px; font-weight: 800; color: #0f172a; margin: 4px 0 6px 0;">
                                    ${escapeHtml(r.title)}
                                </h3>

                                <div style="display: flex; gap: 18px; font-size: 12.5px; margin-bottom: 8px; flex-wrap: wrap;">
                                    <div><span style="color: #64748b;">Beneficiary:</span> <strong style="color: #0f172a;">${escapeHtml(r.beneficiaryName)} (${r.beneficiaryId})</strong></div>
                                    <div><span style="color: #64748b;">Category:</span> <strong>${escapeHtml(r.category)}</strong></div>
                                    <div><span style="color: #64748b;">Dorm:</span> <strong>${escapeHtml(r.dorm)}</strong></div>
                                    <div><span style="color: #64748b;">Requested Budget:</span> <strong style="color: #059669; font-size: 14.5px;">RM ${parseFloat(r.cost).toFixed(2)}</strong></div>
                                </div>

                                <div style="font-size: 12.5px; color: #475569; background: #f8fafc; padding: 10px 14px; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 6px;">
                                    <strong>Caregiver Justification:</strong> "${escapeHtml(r.justification)}"
                                </div>

                                ${linesPreview}
                                ${decisionBanner}
                            </div>

                            <div style="align-self: center;">
                                ${actionControls}
                            </div>
                        </div>
                    </div>
                `;
            });
        }

        $('#admin_requests_container').html(html);
    }

    function openApproveModal(ticketId) {
        const ticket = window.HopeHavenWelfareStore.getById(ticketId);
        if (!ticket) return;

        $('#approve_ticket_id').val(ticket.id);
        $('#approve_modal_sub').text(`Ticket ${ticket.id} · Beneficiary: ${ticket.beneficiaryName} (${ticket.dorm})`);
        $('#approve_modal_cost').text(`RM ${parseFloat(ticket.cost).toFixed(2)}`);
        $('#approve_modal_title').text(ticket.title);

        openAdminModal('modal_admin_approve');
    }

    function openRejectModal(ticketId) {
        const ticket = window.HopeHavenWelfareStore.getById(ticketId);
        if (!ticket) return;

        $('#reject_ticket_id').val(ticket.id);
        $('#reject_modal_sub').text(`Ticket ${ticket.id} · Beneficiary: ${ticket.beneficiaryName}`);
        openAdminModal('modal_admin_reject');
    }

    function defaultFundingSourceForCategory(category) {
        if (category === 'Medical / Surgical') return 'Orphanage Emergency Healthcare Fund';
        if (category === 'Education & Tuition') return 'Hope Memorial Education Scholarship Fund';
        return 'General Orphanage Welfare Allocation';
    }

    function resolveNumericRequestId(ticket) {
        if (!ticket) return null;
        if (ticket.dbId) return Number(ticket.dbId);
        const m = String(ticket.id || '').match(/(?:WR|REQ)-(?:\d{4}-)?0*(\d+)$/i);
        if (m) return Number(m[1]);
        if (/^\d+$/.test(String(ticket.id || ''))) return Number(ticket.id);
        return null;
    }

    window.initiateWelfarePayment = async function(ticketId, triggerBtn, options = {}) {
        const ticket = window.HopeHavenWelfareStore && window.HopeHavenWelfareStore.getById(ticketId);
        if (!ticket) {
            showPortalToast('Welfare request record could not be found.', false, 'Payment Gateway Error', 'Billplz');
            return;
        }
        if (ticket.status !== 'Pending Admin Approval') {
            showPortalToast('Director approval is required before Admin can approve and pay this request.', false, 'Approval Blocked', 'Billplz');
            return;
        }

        const dbReqId = resolveNumericRequestId(ticket);
        if (!dbReqId) {
            showPortalToast('Invalid welfare request database ID.', false, 'Payment Gateway Error', 'Billplz');
            return;
        }

        const amount = parseFloat(ticket.cost) || 0;
        if (amount < 1) {
            showPortalToast('Minimum online payment amount is RM 1.00.', false, 'Invalid Amount', 'Billplz');
            return;
        }

        const fundingSource = options.fundingSource || defaultFundingSourceForCategory(ticket.category);
        const adminName = options.adminName || (document.getElementById('approve_admin_name')?.value || 'Orphanage Admin');
        const remarks = options.remarks || 'Approved by Admin and paid via Billplz payment gateway.';

        let origHtml = null;
        if (triggerBtn) {
            origHtml = triggerBtn.innerHTML;
            triggerBtn.disabled = true;
            triggerBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Redirecting to Billplz...';
        }
        if (window.HopeHavenLoader && typeof window.HopeHavenLoader.show === 'function') {
            window.HopeHavenLoader.show();
        }

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const response = await fetch('{{ route('billplz.welfare.create') }}', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {})
                },
                body: JSON.stringify({
                    request_id: dbReqId,
                    ticket_id: ticket.id,
                    amount: amount,
                    title: ticket.title,
                    beneficiary_name: ticket.beneficiaryName,
                    approved_by: adminName,
                    funding_source: fundingSource,
                    remarks: remarks
                })
            });

            const res = await response.json().catch(() => ({}));
            if (!response.ok || !res.bill_url) {
                const errMsg = response.status === 422
                    ? (res.message || Object.values(res.errors || {}).flat().join(' ') || 'Unable to create Billplz payment bill.')
                    : (res.message || 'Unable to connect to Billplz payment gateway.');
                throw new Error(errMsg);
            }

            window.location.href = res.bill_url;
        } catch (err) {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                if (origHtml !== null) triggerBtn.innerHTML = origHtml;
            }
            if (window.HopeHavenLoader && typeof window.HopeHavenLoader.hide === 'function') {
                window.HopeHavenLoader.hide();
            }
            showPortalToast(err.message || 'Unable to redirect to Billplz payment gateway.', false, 'Payment Gateway Error', 'Billplz');
        }
    };

    function handleAdminApproveSubmit(e) {
        e.preventDefault();
        const ticketId = $('#approve_ticket_id').val();
        const fundSource = $('#approve_fund_source').val();
        const remarks = $('#approve_remarks').val().trim();
        const adminName = $('#approve_admin_name').val();
        const submitBtn = e.target && e.target.querySelector ? e.target.querySelector('[type="submit"]') : null;

        window.initiateWelfarePayment(ticketId, submitBtn, {
            adminName: adminName,
            fundingSource: fundSource,
            remarks: remarks
        });
    }

    function handleAdminRejectSubmit(e) {
        e.preventDefault();
        const ticketId = $('#reject_ticket_id').val();
        const reason = $('#reject_reason').val().trim();
        const adminName = $('#reject_admin_name').val() || 'Orphanage Admin';

        const updated = window.HopeHavenWelfareStore.rejectRequest(ticketId, adminName, reason);
        if (!updated) {
            showPortalToast('Director approval is required before Admin can review this request.', false);
            return;
        }
        closeAdminModal('modal_admin_reject');
        renderAdminRequests();

        showPortalToast(
            `Welfare Request #${ticketId} rejected. Result published to Director and Staff.`,
            false,
            'Request Rejected',
            'Admin Review'
        );
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    $(document).ready(function() {
        renderAdminRequests();

        @if(session('welfare_payment_status'))
            @php $wpReady = (array) session('welfare_payment_status'); @endphp
            @if(! empty($wpReady['paid']))
                if (window.HopeHavenSync && typeof window.HopeHavenSync.write === 'function') {
                    window.HopeHavenSync.write('hopehaven_sqlsrv_welfare_sync_ts', String(Date.now()));
                }
                filterAdminRequestsByTab('Approved', $('.tab-btn[data-filter="Approved"]'));
                if (typeof showPortalToast === 'function') {
                    showPortalToast(
                        @json(($wpReady['ticket_id'] ?? 'Welfare Request') . ' paid via Billplz (RM ' . number_format((float) ($wpReady['amount_rm'] ?? 0), 2) . ') and approved.'),
                        true,
                        'Payment Confirmed',
                        'Billplz Gateway'
                    );
                }
            @elseif(! empty($wpReady['error']))
                if (typeof showPortalToast === 'function') {
                    showPortalToast(@json($wpReady['error']), false, 'Payment Not Completed', 'Billplz Gateway');
                }
            @endif
        @endif

        window.HopeHavenSync.subscribe('hopehaven_welfare_requests_v2', function() {
            window.HopeHavenSync.refreshView(renderAdminRequests);
        });
    });
</script>
@endpush
