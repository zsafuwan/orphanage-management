@extends('layouts.portal')

@section('title', 'Staff Support Requests (Director Review)')
@section('breadcrumb', 'Staff Support Requests')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/welfare-requests.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/welfare-requests.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/dashboard.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/embedded/portal-welfare-requests-1.css') }}?v={{ substr(hash_file('sha256', public_path('css/embedded/portal-welfare-requests-1.css')), 0, 12) }}">
@endpush

@section('content')
@php
    $directorAccount = app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'director');
@endphp

<!-- Director Header -->
<div class="admin-welfare-hero" style="background: #2b4438;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div style="max-width: 680px;">
            <h1 style="font-size: 24px; font-weight: 800; margin: 0 0 8px 0; letter-spacing: -0.5px;">
                Staff Support Requests
            </h1>
            <p style="font-size: 13.5px; opacity: 0.92; margin: 0; line-height: 1.5;">
                Review support requests registered by staff. Approve to forward a request to Admin for final decision, or reject it here. Admin decisions appear below once finalized.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <button class="btn-primary" style="background: #ffffff; color: #2b4438; border-color: #ffffff; font-weight: 700;" onclick="filterDirectorWelfareByTab('Pending Director Approval', $('.tab-btn[data-filter=\'Pending Director Approval\']'))">
                <i class="fas fa-clipboard-check"></i> Review Pending Queue
            </button>
        </div>
    </div>
</div>

<!-- Workflow Ribbon -->
<div style="background: #f4f7f2; border: 1px solid #d5e1cf; border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 12.5px; color: #2c4435;">
    <div style="display: flex; align-items: center; gap: 10px;">
        <i class="fas fa-route" style="font-size: 16px; color: #2f6145;"></i>
        <div>
            <strong>Approval Flow:</strong>
            1. Staff submits request &rarr; 2. <strong>Director ({{ $directorAccount['full_name'] }})</strong> approves to forward to Admin or rejects &rarr; 3. <strong>Admin Authorizer</strong> makes the final decision &rarr; 4. Result displays for Director and Staff.
        </div>
    </div>
    <span class="badge" style="background: #e5eee1; color: #2b4438; font-size: 11px;">Viewing as {{ $directorAccount['full_name'] }}</span>
</div>

<!-- Metric KPI Cards -->
<div class="metrics-grid" style="margin-bottom: 24px;">
    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Needs Director Review</span>
            <div class="metric-icon" style="background: rgba(245, 158, 11, 0.12); color: #d97706;">
                <i class="fas fa-hourglass-half"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #d97706;" id="kpi_dir_pending">0 Pending</div>
        <div class="metric-sub">Awaiting Director approval to send to Admin</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Sent to Admin</span>
            <div class="metric-icon" style="background: rgba(37, 99, 235, 0.12); color: #2563eb;">
                <i class="fas fa-paper-plane"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #2563eb;" id="kpi_dir_forwarded">0 With Admin</div>
        <div class="metric-sub">Director approved, awaiting Admin decision</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Approved by Admin</span>
            <div class="metric-icon" style="background: rgba(16, 185, 129, 0.12); color: #059669;">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #059669;" id="kpi_dir_admin_approved">0 Approved</div>
        <div class="metric-sub">Finalized and funded by Admin</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Rejected Requests</span>
            <div class="metric-icon" style="background: rgba(239, 68, 68, 0.12); color: #dc2626;">
                <i class="fas fa-times-circle"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #dc2626;" id="kpi_dir_rejected">0 Rejected</div>
        <div class="metric-sub">Declined by Director or Admin</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container" style="margin-bottom: 20px;">
    <button class="tab-btn active" data-filter="Pending Director Approval" onclick="filterDirectorWelfareByTab('Pending Director Approval', this)">
        <i class="fas fa-clock"></i> Needs Director Review (<span id="dir_count_pending">0</span>)
    </button>
    <button class="tab-btn" data-filter="all" onclick="filterDirectorWelfareByTab('all', this)">
        <i class="fas fa-list-alt"></i> All Requests (<span id="dir_count_all">0</span>)
    </button>
    <button class="tab-btn" data-filter="Pending Admin Approval" onclick="filterDirectorWelfareByTab('Pending Admin Approval', this)">
        <i class="fas fa-paper-plane"></i> Sent to Admin (<span id="dir_count_forwarded">0</span>)
    </button>
    <button class="tab-btn" data-filter="admin_decided" onclick="filterDirectorWelfareByTab('admin_decided', this)">
        <i class="fas fa-stamp"></i> Admin Decisions (<span id="dir_count_admin_decided">0</span>)
    </button>
    <button class="tab-btn" data-filter="Rejected by Director" onclick="filterDirectorWelfareByTab('Rejected by Director', this)">
        <i class="fas fa-ban"></i> Rejected by Director (<span id="dir_count_dir_rejected">0</span>)
    </button>
</div>

<!-- Search & Filters -->
<div class="filter-bar admin-welfare-filters" role="search" aria-label="Director staff support requests">
    <div class="search-box-wrapper">
        <i class="fas fa-search search-icon" aria-hidden="true"></i>
        <input type="text" id="dir_req_search" class="search-input" aria-label="Search support requests" placeholder="Search by ticket #, title, child, or staff member..." oninput="renderDirectorWelfareRequests()">
    </div>

    <div class="filter-select-wrapper">
        <select id="dir_req_urgency_filter" class="filter-select" aria-label="Filter by urgency" onchange="renderDirectorWelfareRequests()">
            <option value="all">All Urgency Tiers</option>
            <option value="Emergency">Emergency (Immediate 24h)</option>
            <option value="High">High Urgency</option>
            <option value="Standard">Standard Routine</option>
        </select>
    </div>

    <div class="filter-select-wrapper">
        <select id="dir_req_cat_filter" class="filter-select" aria-label="Filter by aid category" onchange="renderDirectorWelfareRequests()">
            <option value="all">All Aid Categories</option>
            <option value="Medical / Surgical">Medical / Surgical</option>
            <option value="Education & Tuition">Education & Tuition</option>
            <option value="Clothing & Bedding">Clothing & Bedding</option>
            <option value="Nutrition & Diet">Nutrition & Diet</option>
        </select>
    </div>
</div>

<!-- Director Requests List Container -->
<div id="director_welfare_container" class="support-cards-grid" aria-label="Director staff support requests">
    <div class="portal-card" style="grid-column: 1 / -1;">
        <x-loading-indicator label="Loading welfare requests…" />
    </div>
</div>

<!-- MODAL 1: DIRECTOR APPROVE & SEND TO ADMIN -->
<div id="modal_director_welfare_approve" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 520px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title" style="color: #065f46;">Approve & Forward to Admin</h3>
                <p class="modal-sub" id="dir_approve_modal_sub">Ticket</p>
            </div>
            <button class="modal-close-btn" onclick="closeDirectorWelfareModal('modal_director_welfare_approve')">&times;</button>
        </div>

        <form onsubmit="handleDirectorApproveSubmit(event)">
            <input type="hidden" id="dir_approve_ticket_id">

            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 12px 14px; margin-bottom: 16px;">
                <div style="font-size: 11px; color: #166534; font-weight: 700; text-transform: uppercase;">Requested Amount</div>
                <div style="font-size: 20px; font-weight: 800; color: #15803d;" id="dir_approve_modal_cost">RM 0.00</div>
                <div style="font-size: 12px; color: #166534; margin-top: 2px;" id="dir_approve_modal_title"></div>
            </div>

            <div class="form-group">
                <label class="form-label">Reviewing Director</label>
                <input type="text" id="dir_approve_name" class="form-control" value="{{ $directorAccount['full_name'] }} ({{ $directorAccount['role_label'] }})" readonly style="background: #f1f5f9; font-weight: 700;">
            </div>

            <div class="form-group">
                <label class="form-label">Director Endorsement Note for Admin *</label>
                <textarea id="dir_approve_remarks" class="form-control" rows="3" placeholder="Add verification notes for Admin review..." required>Verified caregiver request. Endorsed and forwarded to Admin for final decision.</textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeDirectorWelfareModal('modal_director_welfare_approve')">Cancel</button>
                <button type="submit" class="btn-primary" style="background: #2f6145; border-color: #2f6145;">
                    <i class="fas fa-paper-plane"></i> Approve & Send to Admin
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: DIRECTOR REJECT REQUEST -->
<div id="modal_director_welfare_reject" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title" style="color: #991b1b;">Reject Staff Support Request</h3>
                <p class="modal-sub" id="dir_reject_modal_sub">Ticket</p>
            </div>
            <button class="modal-close-btn" onclick="closeDirectorWelfareModal('modal_director_welfare_reject')">&times;</button>
        </div>

        <form onsubmit="handleDirectorRejectSubmit(event)">
            <input type="hidden" id="dir_reject_ticket_id">

            <div class="form-group">
                <label class="form-label">Reason for Rejection *</label>
                <textarea id="dir_reject_reason" class="form-control" rows="3" placeholder="Explain why this request is not being forwarded to Admin..." required></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Reviewing Director</label>
                <input type="text" id="dir_reject_name" class="form-control" value="{{ $directorAccount['full_name'] }} ({{ $directorAccount['role_label'] }})" readonly style="background: #f1f5f9; font-weight: 700;">
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeDirectorWelfareModal('modal_director_welfare_reject')">Cancel</button>
                <button type="submit" class="btn-primary" style="background: #ef4444; border-color: #ef4444;">
                    <i class="fas fa-times"></i> Reject Request
                </button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('js/portal/expandable-support-card.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/expandable-support-card.js')), 0, 12) }}"></script>
<script>
    let directorWelfareTab = 'Pending Director Approval';

    function openDirectorWelfareModal(id) {
        $('#' + id).css('display', 'flex').hide().fadeIn(200);
    }

    function closeDirectorWelfareModal(id) {
        $('#' + id).fadeOut(150);
    }

    function filterDirectorWelfareByTab(status, btn) {
        directorWelfareTab = status;
        $('.tab-btn').removeClass('active');
        $(btn).addClass('active');
        renderDirectorWelfareRequests();
    }

    function renderDirectorWelfareRequests() {
        if (!window.HopeHavenWelfareStore) return;
        if (window.HopeHavenSqlsrvWelfare && !window.HopeHavenSqlsrvWelfare.loaded) {
            const container = document.getElementById('director_welfare_container');
            if (container) {
                container.innerHTML = `<div class="portal-card" style="grid-column: 1 / -1;">${window.HopeHavenLoader ? window.HopeHavenLoader.inlineHtml('Loading welfare requests…') : '<div style="padding:32px;text-align:center;color:#64748b;">Loading welfare requests…</div>'}</div>`;
            }
            return;
        }

        const all = window.HopeHavenWelfareStore.getAll();
        const search = ($('#dir_req_search').val() || '').toLowerCase().trim();
        const urgencyFilter = $('#dir_req_urgency_filter').val() || 'all';
        const categoryFilter = $('#dir_req_cat_filter').val() || 'all';

        const pendingDirector = all.filter(r => r.status === 'Pending Director Approval');
        const sentToAdmin = all.filter(r => r.status === 'Pending Admin Approval');
        const adminApproved = all.filter(r => r.status === 'Approved');
        const adminRejected = all.filter(r => r.status === 'Rejected by Admin' || r.status === 'Rejected');
        const dirRejected = all.filter(r => r.status === 'Rejected by Director');
        const adminDecided = all.filter(r => r.status === 'Approved' || r.status === 'Rejected by Admin' || r.status === 'Rejected');

        $('#dir_count_pending').text(pendingDirector.length);
        $('#dir_count_all').text(all.length);
        $('#dir_count_forwarded').text(sentToAdmin.length);
        $('#dir_count_admin_decided').text(adminDecided.length);
        $('#dir_count_dir_rejected').text(dirRejected.length);

        $('#kpi_dir_pending').text(pendingDirector.length + ' Pending');
        $('#kpi_dir_forwarded').text(sentToAdmin.length + ' With Admin');
        $('#kpi_dir_admin_approved').text(adminApproved.length + ' Approved');
        $('#kpi_dir_rejected').text((dirRejected.length + adminRejected.length) + ' Rejected');

        const filtered = all.filter(r => {
            let matchesTab = false;
            if (directorWelfareTab === 'all') {
                matchesTab = true;
            } else if (directorWelfareTab === 'admin_decided') {
                matchesTab = r.status === 'Approved' || r.status === 'Rejected by Admin' || r.status === 'Rejected';
            } else {
                matchesTab = r.status === directorWelfareTab;
            }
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
                    <h4 style="font-size: 15px; color: #475569; margin-bottom: 4px;">No Requests in This View</h4>
                    <p style="font-size: 12.5px; margin: 0;">Staff support requests matching this filter will appear here.</p>
                </div>
            `;
        } else {
            filtered.forEach(r => {
                let statusBadge = '';

                if (r.status === 'Pending Director Approval') {
                    statusBadge = `<span class="req-status-pill status-pending-admin"><i class="fas fa-clock" aria-hidden="true"></i> Pending Director Review</span>`;
                } else if (r.status === 'Pending Admin Approval') {
                    statusBadge = `<span class="req-status-pill status-forwarded-admin"><i class="fas fa-paper-plane" aria-hidden="true"></i> Sent to Admin</span>`;
                } else if (r.status === 'Approved by Director') {
                    statusBadge = `<span class="req-status-pill status-approved-admin"><i class="fas fa-check-circle" aria-hidden="true"></i> Director Approved (Inventory)</span>`;
                } else if (r.status === 'Approved') {
                    statusBadge = `<span class="req-status-pill status-approved-admin"><i class="fas fa-check-double" aria-hidden="true"></i> Admin Approved</span>`;
                } else if (r.status === 'Rejected by Director') {
                    statusBadge = `<span class="req-status-pill status-rejected-admin"><i class="fas fa-ban" aria-hidden="true"></i> Rejected by Director</span>`;
                } else {
                    statusBadge = `<span class="req-status-pill status-rejected-admin"><i class="fas fa-times-circle" aria-hidden="true"></i> Rejected by Admin</span>`;
                }

                const hintLabel = r.status === 'Pending Director Approval' ? 'Review details' : 'View details';
                const lineItems = Array.isArray(r.lineItems) ? r.lineItems : [];
                const previewItemsHtml = lineItems.length > 0
                    ? `<ul class="support-compact-items" style="list-style: none; padding: 8px 10px; margin: 10px 0; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 12px; color: #334155; display: flex; flex-direction: column; gap: 4px;">
                        ${lineItems.slice(0, 3).map(li => `
                            <li style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><i class="fas fa-box-open" style="color: #64748b; margin-right: 6px; font-size: 11px;" aria-hidden="true"></i>${escapeHtml(li.item || li.rawItem || 'Requested Item')}</span>
                                <strong style="color: #0f172a; white-space: nowrap;">RM ${Number(li.cost || 0).toFixed(2)}</strong>
                            </li>
                        `).join('')}
                        ${lineItems.length > 3 ? `<li style="font-size: 11px; color: #64748b;">+${lineItems.length - 3} more item(s)</li>` : ''}
                    </ul>`
                    : '';

                html += `
                    <article class="support-compact-card" data-support-card-id="${escapeHtml(r.id)}" role="button" tabindex="0" aria-label="${escapeHtml(r.title)} - ${hintLabel}">
                        <div class="support-compact-top">
                            <span class="support-card-id">${escapeHtml(r.id)}</span>
                            ${statusBadge}
                        </div>
                        <h3 class="support-compact-title">${escapeHtml(r.title)}</h3>
                        <div class="support-compact-meta">
                            <span class="support-compact-child">${escapeHtml(r.beneficiaryName)}</span>
                            <span class="support-compact-urgency ${r.urgency === 'Emergency' ? 'is-emergency' : ''}">
                                <i class="fas ${r.urgency === 'Emergency' ? 'fa-bolt' : 'fa-clock'}" aria-hidden="true"></i> ${escapeHtml(r.urgency)}
                            </span>
                        </div>
                        ${previewItemsHtml}
                        <div class="support-compact-footer">
                            <strong class="support-compact-amount">RM ${parseFloat(r.cost || 0).toFixed(2)}</strong>
                            <span class="support-compact-hint">${hintLabel} <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                        </div>
                    </article>
                `;
            });
        }

        const directorOptions = {
            role: 'director',
            onDirectorApprove: id => openDirectorApproveModal(id),
            onDirectorReject: id => openDirectorRejectModal(id)
        };

        const containerEl = document.getElementById('director_welfare_container');
        if (containerEl) {
            containerEl.innerHTML = html;
            containerEl.querySelectorAll('.support-compact-card[data-support-card-id]').forEach(cardEl => {
                const openHandler = () => {
                    const ticketId = cardEl.getAttribute('data-support-card-id');
                    const ticket = window.HopeHavenWelfareStore.getById(ticketId);
                    if (ticket && window.HopeHavenExpandableSupportCard) {
                        window.HopeHavenExpandableSupportCard.open(cardEl, ticket, directorOptions);
                    }
                };
                cardEl.addEventListener('click', openHandler);
                cardEl.addEventListener('keydown', e => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        openHandler();
                    }
                });
            });
        }

        if (window.HopeHavenExpandableSupportCard) {
            window.HopeHavenExpandableSupportCard.refreshIfOpen(
                id => window.HopeHavenWelfareStore.getById(id),
                directorOptions
            );
        }
    }

    function openDirectorApproveModal(ticketId) {
        const ticket = window.HopeHavenWelfareStore.getById(ticketId);
        if (!ticket) return;

        $('#dir_approve_ticket_id').val(ticket.id);
        $('#dir_approve_modal_sub').text(`Ticket ${ticket.id} · Beneficiary: ${ticket.beneficiaryName} (${ticket.dorm})`);
        $('#dir_approve_modal_cost').text(`RM ${parseFloat(ticket.cost || 0).toFixed(2)}`);
        $('#dir_approve_modal_title').text(ticket.title);
        $('#dir_approve_remarks').val('Verified caregiver request. Endorsed and forwarded to Admin for final decision.');
        openDirectorWelfareModal('modal_director_welfare_approve');
    }

    function openDirectorRejectModal(ticketId) {
        const ticket = window.HopeHavenWelfareStore.getById(ticketId);
        if (!ticket) return;

        $('#dir_reject_ticket_id').val(ticket.id);
        $('#dir_reject_modal_sub').text(`Ticket ${ticket.id} · Beneficiary: ${ticket.beneficiaryName}`);
        $('#dir_reject_reason').val('');
        openDirectorWelfareModal('modal_director_welfare_reject');
    }

    function handleDirectorApproveSubmit(e) {
        e.preventDefault();
        const ticketId = $('#dir_approve_ticket_id').val();
        const remarks = $('#dir_approve_remarks').val().trim();
        const directorName = $('#dir_approve_name').val();

        const updated = window.HopeHavenWelfareStore.directorApproveRequest(ticketId, directorName, remarks);
        if (!updated) return;

        closeDirectorWelfareModal('modal_director_welfare_approve');
        renderDirectorWelfareRequests();
        showPortalToast(`Request #${ticketId} approved and sent to Admin for final decision.`, true);
    }

    function handleDirectorRejectSubmit(e) {
        e.preventDefault();
        const ticketId = $('#dir_reject_ticket_id').val();
        const reason = $('#dir_reject_reason').val().trim();
        const directorName = $('#dir_reject_name').val();

        const updated = window.HopeHavenWelfareStore.directorRejectRequest(ticketId, directorName, reason);
        if (!updated) return;

        closeDirectorWelfareModal('modal_director_welfare_reject');
        renderDirectorWelfareRequests();
        showPortalToast(`Request #${ticketId} rejected by Director. It was not sent to Admin.`, false);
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
        renderDirectorWelfareRequests();

        window.HopeHavenSync.subscribe('hopehaven_welfare_requests_v2', function() {
            window.HopeHavenSync.refreshView(renderDirectorWelfareRequests);
        });
    });
</script>
@endpush
