@extends('layouts.portal')

@section('title', 'Staff Support Requests & Requests')
@section('breadcrumb', 'Workspace | Staff Support Requests')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/welfare-requests.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/welfare-requests.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/dashboard.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/embedded/portal-staff-welfare-requests-1.css') }}?v={{ substr(hash_file('sha256', public_path('css/embedded/portal-staff-welfare-requests-1.css')), 0, 12) }}">
@endpush

@section('content')
@php
    $staffAccount = app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'staff');
@endphp

<!-- Staff Hero Header -->
<div class="staff-welfare-hero">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div style="max-width: 680px;">
            
            <h1 style="font-size: 24px; font-weight: 800; margin: 0 0 8px 0; letter-spacing: -0.5px;">
                Child Support Requests
            </h1>
            <p style="font-size: 13.5px; opacity: 0.92; margin: 0; line-height: 1.5;">
                Request support for children’s medical, education and daily needs.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <button class="btn-primary" style="background: #ffffff; color: #1e40af; border-color: #ffffff; font-weight: 700;" onclick="openStaffWelfareModal('modal_staff_create_request')">
                <i class="fas fa-plus"></i> Submit Welfare Request
            </button>
        </div>
    </div>
</div>

<!-- Workflow Notice Banner -->
<div class="rbac-workflow-ribbon">
    <div style="display: flex; align-items: center; gap: 10px;">
        <i class="fas fa-shield-alt" style="font-size: 18px; color: #2563eb;"></i>
        <div>
            <strong>Approval Flow:</strong>
            1. Staff submits request &rarr; 2. <strong style="color: #2f6145;">Director Authorizer</strong> approves to forward to Admin or rejects &rarr; 3. <strong style="color: #059669;">Admin Authorizer</strong> makes the final decision &rarr; 4. Decision displays here for Staff and Director.
        </div>
    </div>
    <span class="badge badge-info" style="font-size: 11px;">Viewing as {{ $staffAccount['full_name'] }}</span>
</div>

<!-- Metric KPI Cards -->
<div class="metrics-grid" style="margin-bottom: 24px;">
    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Submitted Requests</span>
            <div class="metric-icon" style="background: rgba(37, 99, 235, 0.12); color: #2563eb;">
                <i class="fas fa-file-invoice"></i>
            </div>
        </div>
        <div class="metric-val" id="kpi_staff_total_requests">0 Requests</div>
        <div class="metric-sub">Logged across residential wards</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Pending Director Review</span>
            <div class="metric-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="fas fa-hourglass-half"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #d97706;" id="kpi_staff_pending_director">0 Pending</div>
        <div class="metric-sub">Awaiting Director review</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Sent to Admin</span>
            <div class="metric-icon" style="background: rgba(139, 92, 246, 0.12); color: #8b5cf6;">
                <i class="fas fa-paper-plane"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #2563eb;" id="kpi_staff_pending_admin">0 With Admin</div>
        <div class="metric-sub">Director approved, awaiting Admin</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Approved by Admin</span>
            <div class="metric-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #059669;" id="kpi_staff_approved_requests">0 Approved</div>
        <div class="metric-sub">Final Admin approval completed</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container" style="margin-bottom: 20px;">
    <button class="tab-btn active" data-filter="all" onclick="filterStaffRequestsByTab('all', this)">
        <i class="fas fa-list-alt"></i> All Requests (<span id="count_tab_all">0</span>)
    </button>
    <button class="tab-btn" data-filter="Pending Director Approval" onclick="filterStaffRequestsByTab('Pending Director Approval', this)">
        <i class="fas fa-clock"></i> Pending Director (<span id="count_tab_pending_director">0</span>)
    </button>
    <button class="tab-btn" data-filter="Pending Admin Approval" onclick="filterStaffRequestsByTab('Pending Admin Approval', this)">
        <i class="fas fa-paper-plane"></i> Sent to Admin (<span id="count_tab_pending">0</span>)
    </button>
    <button class="tab-btn" data-filter="Approved" onclick="filterStaffRequestsByTab('Approved', this)">
        <i class="fas fa-check-double"></i> Approved by Admin (<span id="count_tab_approved">0</span>)
    </button>
    <button class="tab-btn" data-filter="rejected_any" onclick="filterStaffRequestsByTab('rejected_any', this)">
        <i class="fas fa-times-circle"></i> Rejected (<span id="count_tab_rejected">0</span>)
    </button>
</div>

<!-- Search & Urgency Filter Bar -->
<div class="filter-bar staff-record-filters" style="margin-bottom: 20px;">
    <div class="search-box-wrapper">
        <i class="fas fa-search search-icon" aria-hidden="true"></i>
        <input type="text" id="staff_req_search" class="search-input" aria-label="Search welfare requests" placeholder="Search by ticket #, child recipient, or aid title..." oninput="renderStaffRequests()">
    </div>

    <div class="filter-select-wrapper">
        <select id="staff_req_urgency_filter" class="filter-select" aria-label="Filter by urgency" onchange="renderStaffRequests()">
            <option value="all">All Urgency Tiers</option>
            <option value="Emergency">Emergency (Immediate 24h)</option>
            <option value="High">High Urgency</option>
            <option value="Standard">Standard Care</option>
        </select>
    </div>

    <div class="filter-select-wrapper">
        <select id="staff_req_category_filter" class="filter-select" aria-label="Filter by category" onchange="renderStaffRequests()">
            <option value="all">All Categories</option>
            <option value="Medical / Surgical">Medical / Surgical</option>
            <option value="Education & Tuition">Education & Schooling</option>
            <option value="Clothing & Bedding">Clothing & Bedding</option>
            <option value="Nutrition & Diet">Nutrition & Supplements</option>
        </select>
    </div>
</div>

<!-- Staff Requests Cards Container -->
<div id="staff_requests_container" class="support-cards-grid" aria-label="Staff support requests">
    <div class="portal-card" style="grid-column: 1 / -1;">
        <x-loading-indicator label="Loading welfare requests…" />
    </div>
</div>

<!-- ==========================================================================
     MODAL 1: SUBMIT NEW WELFARE REQUISITION (STAFF ORIGINATION)
     ========================================================================== -->
<div id="modal_staff_create_request" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 620px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Submit Child Welfare Request</h3>
                <p class="modal-sub">Submitted requests go to the Director for review before reaching Admin.</p>
            </div>
            <button class="modal-close-btn" onclick="closeStaffWelfareModal('modal_staff_create_request')">&times;</button>
        </div>

        <form onsubmit="handleStaffSubmitRequestForm(event)">
            @php
                $staffWelfareOrphanage = '';
                if (auth()->check()) {
                    $uid = (int) auth()->id();
                    $snap = \App\Services\LocalBackupStore::read(
                        \App\Services\WelfareRequestRecords::BACKUP_KEY,
                        \App\Services\WelfareRequestRecords::defaultSnapshot()
                    );
                    $orphId = null;
                    foreach ($snap['user'] ?? [] as $uRow) {
                        if ((int) ($uRow['User_Id'] ?? 0) === $uid) {
                            if (! empty($uRow['Orphanage_Id'])) {
                                $orphId = (int) $uRow['Orphanage_Id'];
                            }
                            if (! empty($uRow['Orphanage_Name'])) {
                                $staffWelfareOrphanage = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', (string) $uRow['Orphanage_Name']));
                            }
                            break;
                        }
                    }
                    if (! $orphId) {
                        $mysqlSnap = \App\Services\LocalBackupStore::read(
                            \App\Services\StaffVolunteerRecords::BACKUP_KEY,
                            \App\Services\StaffVolunteerRecords::defaultSnapshot()
                        );
                        foreach ($mysqlSnap['staff'] ?? [] as $sRow) {
                            if ((int) ($sRow['User_Id'] ?? 0) === $uid && ! empty($sRow['Orphanage_Id'])) {
                                $orphId = (int) $sRow['Orphanage_Id'];
                                break;
                            }
                        }
                    }
                    if ($orphId) {
                        foreach ($snap['orphanage'] ?? [] as $hRow) {
                            if ((int) ($hRow['Orphanage_Id'] ?? 0) === $orphId && ! empty($hRow['Name'])) {
                                $staffWelfareOrphanage = trim((string) $hRow['Name']);
                                break;
                            }
                        }
                    }
                    if ($staffWelfareOrphanage === '' && ! empty($snap['orphanage'][0]['Name'])) {
                        $staffWelfareOrphanage = trim((string) $snap['orphanage'][0]['Name']);
                    }
                }
            @endphp
            <div class="form-group">
                <label class="form-label" for="req_child_select">Orphanage *</label>
                <input type="text" id="req_child_select" class="form-control" value="{{ $staffWelfareOrphanage }}" placeholder="Assigned staff orphanage" readonly style="background: #f1f5f9; color: #0f172a; font-weight: 600; cursor: not-allowed;" required>
                <small style="display: block; margin-top: 4px; font-size: 11px; color: #64748b;"><i class="fas fa-lock"></i> Automatically follows your assigned orphanage</small>
            </div>

            <div class="form-group">
                <label class="form-label">Request Title *</label>
                <input type="text" id="req_title_input" class="form-control" placeholder="e.g. Specialized Vision Eyeglasses & Scratch-Resistant Lenses" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Welfare Category *</label>
                    <select id="req_cat_input" class="form-control" required>
                        <option value="Medical / Surgical">Medical & Pediatric Surgery</option>
                        <option value="Education & Tuition">Education, Books & Tuition</option>
                        <option value="Clothing & Bedding">Clothing, Footwear & Bedding</option>
                        <option value="Nutrition & Diet">Nutritional Therapy & Formula</option>
                        <option value="Assistive Equipment">Specialized Mobility & Assistive Tech</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Urgency Tier *</label>
                    <select id="req_urgency_input" class="form-control" required>
                        <option value="Emergency">Emergency (Immediate 24h Review)</option>
                        <option value="High" selected>High Urgency (Needs Action in 48h)</option>
                        <option value="Standard">Standard Routine Care (Within 7 Days)</option>
                    </select>
                </div>
            </div>

            <!-- Itemized Line Items -->
            <div style="margin: 16px 0;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label class="form-label" style="margin: 0;">
                        <i class="fas fa-list-ul"></i> Itemized Expense Breakdown (RM) *
                    </label>
                    <button type="button" class="btn-outline btn-sm" onclick="addRequisitionItemRow()" style="font-size: 11px;">
                        <i class="fas fa-plus"></i> Add Item
                    </button>
                </div>

                <div id="requisition_items_container">
                    <div class="req-line-item-row" style="display: grid; grid-template-columns: 3fr 1fr auto; gap: 8px; margin-bottom: 8px;">
                        <input type="text" class="form-control line-item-name" placeholder="Item description (e.g. Optometry prescription frame)" value="" required>
                        <input type="number" step="0.5" class="form-control line-item-cost" placeholder="Cost (RM) e.g. 65.00" value="" oninput="calculateRequisitionTotal()" required>
                        <button type="button" style="background: none; border: none; color: #ef4444; font-size: 18px; cursor: pointer;" onclick="$(this).closest('.req-line-item-row').remove(); calculateRequisitionTotal();">&times;</button>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; background: #eff6ff; padding: 10px 14px; border-radius: 8px; border: 1px solid #bfdbfe; margin-top: 10px;">
                    <span style="font-size: 12px; font-weight: 700; color: #1e40af;">Total Estimated Request Budget:</span>
                    <strong id="req_total_cost_preview" style="font-size: 16px; color: #2563eb;">RM 0.00</strong>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Reason for Request *</label>
                <textarea id="req_justification_input" class="form-control" rows="3" placeholder="Provide background circumstances, caregiver observation, and why this expenditure cannot be deferred..." required></textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeStaffWelfareModal('modal_staff_create_request')">Cancel</button>
                <button type="submit" class="btn-primary" style="background: #2563eb; border-color: #2563eb;">
                    <i class="fas fa-paper-plane"></i> Submit to Director for Review
                </button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('js/portal/expandable-support-card.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/expandable-support-card.js')), 0, 12) }}"></script>
<script>
    let activeFilterTab = 'all';

    function openStaffWelfareModal(id) {
        $('#' + id).css('display', 'flex').hide().fadeIn(200);
    }

    function closeStaffWelfareModal(id) {
        $('#' + id).fadeOut(150);
    }

    function filterStaffRequestsByTab(status, btn) {
        activeFilterTab = status;
        $('.tab-btn').removeClass('active');
        $(btn).addClass('active');
        renderStaffRequests();
    }

    function addRequisitionItemRow() {
        const html = `
            <div class="req-line-item-row" style="display: grid; grid-template-columns: 3fr 1fr auto; gap: 8px; margin-bottom: 8px;">
                <input type="text" class="form-control line-item-name" placeholder="Item description" required>
                <input type="number" step="0.5" class="form-control line-item-cost" placeholder="Cost (RM)" value="" oninput="calculateRequisitionTotal()" required>
                <button type="button" style="background: none; border: none; color: #ef4444; font-size: 18px; cursor: pointer;" onclick="$(this).closest('.req-line-item-row').remove(); calculateRequisitionTotal();">&times;</button>
            </div>
        `;
        $('#requisition_items_container').append(html);
        calculateRequisitionTotal();
    }

    function calculateRequisitionTotal() {
        let total = 0;
        $('#requisition_items_container .req-line-item-row').each(function() {
            const cost = parseFloat($(this).find('.line-item-cost').val()) || 0;
            total += cost;
        });
        $('#req_total_cost_preview').text('RM ' + total.toFixed(2));
    }

    function renderStaffRequests() {
        if (!window.HopeHavenWelfareStore) return;
        if (window.HopeHavenSqlsrvWelfare && !window.HopeHavenSqlsrvWelfare.loaded) {
            const container = document.getElementById('staff_requests_container');
            if (container) {
                container.innerHTML = `<div class="portal-card" style="grid-column: 1 / -1;">${window.HopeHavenLoader ? window.HopeHavenLoader.inlineHtml('Loading welfare requests…') : '<div style="padding:32px;text-align:center;color:#64748b;">Loading welfare requests…</div>'}</div>`;
            }
            return;
        }

        const all = window.HopeHavenWelfareStore.getAll();
        const search = ($('#staff_req_search').val() || '').toLowerCase().trim();
        const urgencyFilter = $('#staff_req_urgency_filter').val() || 'all';
        const categoryFilter = $('#staff_req_category_filter').val() || 'all';

        // Update counts
        const pendingDirectorCount = all.filter(r => r.status === 'Pending Director Approval').length;
        const pendingAdminCount = all.filter(r => r.status === 'Pending Admin Approval').length;
        const approvedCount = all.filter(r => r.status === 'Approved').length;
        const rejectedCount = all.filter(r => r.status === 'Rejected by Director' || r.status === 'Rejected by Admin' || r.status === 'Rejected').length;

        $('#count_tab_all').text(all.length);
        $('#count_tab_pending_director').text(pendingDirectorCount);
        $('#count_tab_pending').text(pendingAdminCount);
        $('#count_tab_approved').text(approvedCount);
        $('#count_tab_rejected').text(rejectedCount);

        $('#kpi_staff_total_requests').text(all.length + ' Requests');
        $('#kpi_staff_pending_director').text(pendingDirectorCount + ' Pending');
        $('#kpi_staff_pending_admin').text(pendingAdminCount + ' With Admin');
        $('#kpi_staff_approved_requests').text(approvedCount + ' Approved');

        const filtered = all.filter(r => {
            let matchesTab = false;
            if (activeFilterTab === 'all') {
                matchesTab = true;
            } else if (activeFilterTab === 'rejected_any') {
                matchesTab = r.status === 'Rejected by Director' || r.status === 'Rejected by Admin' || r.status === 'Rejected';
            } else {
                matchesTab = r.status === activeFilterTab;
            }
            const matchesSearch = !search || 
                r.id.toLowerCase().includes(search) || 
                r.title.toLowerCase().includes(search) || 
                r.beneficiaryName.toLowerCase().includes(search);
            const matchesUrgency = urgencyFilter === 'all' || r.urgency === urgencyFilter;
            const matchesCategory = categoryFilter === 'all' || r.category === categoryFilter;
            return matchesTab && matchesSearch && matchesUrgency && matchesCategory;
        });

        let html = '';
        if (filtered.length === 0) {
            html = `
                <div class="portal-card" style="padding: 40px; text-align: center; color: #94a3b8;">
                    <i class="fas fa-clipboard-list" style="font-size: 32px; margin-bottom: 12px; color: #cbd5e1;"></i>
                    <h4 style="font-size: 15px; color: #475569; margin-bottom: 4px;">No welfare requests found</h4>
                    <p style="font-size: 12.5px; margin: 0;">Try adjusting your search criteria or submit a new welfare request above.</p>
                </div>
            `;
        } else {
            filtered.forEach(r => {
                let statusBadge = '';

                if (r.status === 'Pending Director Approval') {
                    statusBadge = `<span class="req-status-pill status-pending-admin"><i class="fas fa-hourglass-half" aria-hidden="true"></i> Pending Director Review</span>`;
                } else if (r.status === 'Pending Admin Approval') {
                    statusBadge = `<span class="req-status-pill status-forwarded-admin"><i class="fas fa-paper-plane" aria-hidden="true"></i> Sent to Admin</span>`;
                } else if (r.status === 'Approved by Director') {
                    statusBadge = `<span class="req-status-pill status-approved-admin"><i class="fas fa-check-circle" aria-hidden="true"></i> Approved by Director</span>`;
                } else if (r.status === 'Approved') {
                    statusBadge = `<span class="req-status-pill status-approved-admin"><i class="fas fa-check-circle" aria-hidden="true"></i> Approved by Admin</span>`;
                } else if (r.status === 'Rejected by Director') {
                    statusBadge = `<span class="req-status-pill status-rejected-admin"><i class="fas fa-ban" aria-hidden="true"></i> Rejected by Director</span>`;
                } else {
                    statusBadge = `<span class="req-status-pill status-rejected-admin"><i class="fas fa-times-circle" aria-hidden="true"></i> Rejected by Admin</span>`;
                }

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
                    <article class="support-compact-card" data-support-card-id="${escapeHtml(r.id)}" role="button" tabindex="0" aria-label="${escapeHtml(r.title)} - View full request details">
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
                            <strong class="support-compact-amount">RM ${Number(r.cost || 0).toFixed(2)}</strong>
                            <span class="support-compact-hint">View details <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                        </div>
                    </article>
                `;
            });
        }

        const containerEl = document.getElementById('staff_requests_container');
        if (containerEl) {
            containerEl.innerHTML = html;
            containerEl.querySelectorAll('.support-compact-card[data-support-card-id]').forEach(cardEl => {
                const openHandler = () => {
                    const ticketId = cardEl.getAttribute('data-support-card-id');
                    const ticket = window.HopeHavenWelfareStore.getById(ticketId);
                    if (ticket && window.HopeHavenExpandableSupportCard) {
                        window.HopeHavenExpandableSupportCard.open(cardEl, ticket, { role: 'staff' });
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
                { role: 'staff' }
            );
        }
    }

    function populateChildSelect() {
        const el = $('#req_child_select');
        if (!el.length) return;
        const currentVal = String(el.val() || '').trim();
        if (!currentVal) {
            const assigned = (document.body?.dataset?.portalOrphanageName || '').trim();
            if (assigned) {
                el.val(assigned);
            }
        }
    }

    function handleStaffSubmitRequestForm(e) {
        e.preventDefault();

        const orphanageName = String($('#req_child_select').val() || '').trim();
        if (!orphanageName) {
            showPortalToast('Assigned orphanage could not be determined for this staff account.', false);
            return;
        }
        const childName = orphanageName;
        const childId = 'ORPH-HOME';
        const dorm = orphanageName;

        const title = $('#req_title_input').val().trim();
        const category = $('#req_cat_input').val();
        const urgency = $('#req_urgency_input').val();
        const justification = $('#req_justification_input').val().trim();

        const lineItems = [];
        let totalCost = 0;
        $('#requisition_items_container .req-line-item-row').each(function() {
            const name = $(this).find('.line-item-name').val().trim();
            const cost = parseFloat($(this).find('.line-item-cost').val()) || 0;
            if (name) {
                lineItems.push({ item: name, cost: cost });
                totalCost += cost;
            }
        });

        if (lineItems.length === 0) {
            showPortalToast('Add at least one item and its actual cost before submitting.', false);
            return;
        }

        const newRequest = window.HopeHavenWelfareStore.createRequest({
            title: title,
            category: category,
            beneficiaryName: childName,
            beneficiaryId: childId,
            dorm: dorm,
            urgency: urgency,
            cost: totalCost,
            lineItems: lineItems,
            justification: justification,
            requestedBy: {!! json_encode($staffAccount['full_name'] . ' (' . $staffAccount['role_label'] . ')', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}
        });

        closeStaffWelfareModal('modal_staff_create_request');
        e.target.reset();
        $('#req_child_select').val(orphanageName);
        renderStaffRequests();

        showPortalToast(
            `Welfare request #${newRequest.id} (RM ${totalCost.toFixed(2)}) submitted to Director for review.`,
            true,
            'Support Request Registered',
            'Staff Caregiver Desk'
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
        populateChildSelect();
        renderStaffRequests();

        document.addEventListener('care-data-loaded', populateChildSelect);
        document.addEventListener('sqlsrv-welfare-loaded', populateChildSelect);

        window.HopeHavenSync.subscribe('hopehaven_welfare_requests_v2', function() {
            window.HopeHavenSync.refreshView(renderStaffRequests);
        });
    });
</script>
@endpush
