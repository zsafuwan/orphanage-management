@extends('layouts.portal')

@section('title', 'Inventory & Supplies')
@section('breadcrumb', 'Inventory & Supplies')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/inventory.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/inventory.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/dashboard.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/embedded/portal-staff-inventory-1.css') }}?v={{ substr(hash_file('sha256', public_path('css/embedded/portal-staff-inventory-1.css')), 0, 12) }}">
@endpush

@section('content')

<!-- Staff Hero Header -->
<div class="staff-inv-hero">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div style="max-width: 680px;">
            
            <h1 style="font-size: 24px; font-weight: 800; margin: 0 0 8px 0; letter-spacing: -0.5px;">
                Inventory & Supplies
            </h1>
            <p style="font-size: 13.5px; opacity: 0.92; margin: 0; line-height: 1.5;">
                Update stock and request supplies.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <button type="button" class="btn-primary" onclick="openStaffInvModal('modal_staff_add_stock')"><i class="fas fa-plus" aria-hidden="true"></i> Add Stock Item</button>
        </div>
    </div>
</div>

<!-- Metric KPI Cards -->
<div class="metrics-grid staff-inventory-summary" style="margin-bottom: 24px;">


    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Low Stock / Urgent</span>
            <div class="metric-icon" style="background: rgba(239, 68, 68, 0.12); color: #ef4444;">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #ef4444;" id="metric_low_stock">0 Items</div>
        <div class="metric-sub">Below minimum ward threshold</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Given Today</span>
            <div class="metric-icon" style="background: rgba(59, 130, 246, 0.12); color: #3b82f6;">
                <i class="fas fa-hand-holding-heart"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #2563eb;" id="metric_dispensed_today">0 Allocations</div>
        <div class="metric-sub">Logged to specific residential children</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Supply Requests</span>
            <div class="metric-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="fas fa-dolly"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #d97706;" id="metric_active_reqs">0 En Route</div>
        <div class="metric-sub">Sent to the director for approval</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container" style="margin-bottom: 20px;">
    <button class="tab-btn active" data-tab="tab_ward_balances">
        <i class="fas fa-boxes"></i> Stock Levels (<span id="tab_count_balances">0</span>)
    </button>
    <button class="tab-btn" data-tab="tab_child_dispensations">
        <i class="fas fa-history"></i> Supplies Given (<span id="tab_count_dispensations">0</span>)
    </button>
    <button class="tab-btn" data-tab="tab_storeroom_orders">
        <i class="fas fa-truck-loading"></i> Supply Requests & Tracking (<span id="tab_count_orders">0</span>)
    </button>
</div>

<!-- Search & Category Filters -->
<div class="filter-bar staff-record-filters" style="margin-bottom: 20px;">
    <div class="search-box-wrapper">
        <i class="fas fa-search search-icon"></i>
        <input type="text" id="staff_inv_search" class="search-input" placeholder="Search ward items by name, SKU, or cupboard location..." oninput="filterStaffInventory()">
    </div>

    <div class="filter-select-wrapper">
        <select id="staff_inv_cat_filter" class="filter-select" onchange="filterStaffInventory()">
            <option value="all">All Categories</option>
            <option value="Medical">Pediatric Medical & First Aid</option>
            <option value="Hygiene">Baby & Nursery Hygiene</option>
            <option value="Nutrition">Nutritional Food & Milk Formula</option>
            <option value="Education">Educational & Stationery</option>
            <option value="Linen">Bedding & Linens</option>
        </select>
    </div>

    <!-- Toggle View Mode: Cards vs Table -->
    <div class="view-mode-toggle staff-inventory-view-toggle" role="group" aria-label="Inventory display">
        <button type="button" class="view-mode-btn active" aria-pressed="true" id="btn_view_inv_cards" onclick="toggleStaffInvView('cards')">
            <i class="fas fa-th-large"></i> Cards
        </button>
        <button type="button" class="view-mode-btn" aria-pressed="false" id="btn_view_inv_table" onclick="toggleStaffInvView('table')">
            <i class="fas fa-list-ul"></i> Table
        </button>
    </div>
</div>

<!-- ==========================================================================
     TAB 1: WARD CABINET STOCK BALANCES
     ========================================================================== -->
<div class="tab-content-panel" id="tab_ward_balances">
    <!-- Cards View Grid -->
    <div class="staff-inv-grid" id="staff_inv_cards_container">
        <div class="portal-card" style="grid-column: 1 / -1;">
            <x-loading-indicator label="Loading inventory supplies…" />
        </div>
    </div>

    <!-- Table View Wrapper (Initially Hidden) -->
    <div class="portal-card" id="staff_inv_table_container" style="display: none; padding: 0; overflow: hidden; margin-bottom: 24px;">
        <div class="table-responsive">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Item Details & SKU</th>
                        <th>Category</th>
                        <th>Ward Location</th>
                        <th>On-Hand Qty</th>
                        <th>Min Threshold</th>
                        <th>Stock Health</th>
                        <th class="action-column" style="text-align: right;">Duty Actions</th>
                    </tr>
                </thead>
                <tbody id="staff_inv_table_tbody">
                    <tr>
                        <td colspan="7">
                            <x-loading-indicator label="Loading inventory supplies…" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ==========================================================================
     TAB 2: CHILD DISPENSATION LEDGER
     ========================================================================== -->
<div class="tab-content-panel" id="tab_child_dispensations" style="display: none;">
    <div class="supply-history-section">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 style="font-size: 16px; font-weight: 800; color: var(--dark); margin: 0;">Child Supply History</h3>
                <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">
                    Log of medicine, hygiene items, and educational materials allocated directly to resident children by shift staff.
                </p>
            </div>
            <button class="btn-primary btn-sm" onclick="openStaffInvModal('modal_dispense_to_child')">
                <i class="fas fa-plus"></i> New Child Supply Distribution
            </button>
        </div>

        <div id="staff_dispensation_cards" class="supply-history-grid" aria-label="Child supply history"></div>
    </div>
</div>

<!-- ==========================================================================
     TAB 3: STOREROOM REQUISITIONS & TRACKING
     ========================================================================== -->
<div class="tab-content-panel" id="tab_storeroom_orders" style="display: none;">
    <div class="portal-card" style="padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 style="font-size: 16px; font-weight: 800; color: var(--dark); margin: 0;">Staff Caregiver Requests to Storeroom</h3>
                <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">
                    Track supply requests sent to the director. Click "Confirm Received" once approved items arrive to update stock.
                </p>
            </div>
            <button class="btn-primary btn-sm" style="background: #f59e0b; border-color: #f59e0b;" onclick="openStaffInvModal('modal_staff_request_supplies')">
                <i class="fas fa-paper-plane"></i> Submit Request
            </button>
        </div>

        <div id="staff_requisitions_container">
            <!-- Rendered dynamically by JavaScript -->
        </div>
    </div>
</div>

<!-- ==========================================================================
     MODAL 1: REQUEST STOREROOM SUPPLIES (STAFF REQUISITION)
     ========================================================================== -->
<div id="modal_staff_request_supplies" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 580px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Request More Supplies</h3>
                <p class="modal-sub">Send a supply request to the director for approval.</p>
            </div>
            <button class="modal-close-btn" onclick="closeStaffInvModal('modal_staff_request_supplies')">&times;</button>
        </div>

        <form onsubmit="handleStaffRequisitionSubmit(event)">
            <div class="form-group">
                <label class="form-label">Supply Category *</label>
                <select id="req_category_select" class="form-control" required>
                    <option value="Medical">Pediatric Medical & First Aid</option>
                    <option value="Hygiene">Baby & Nursery Hygiene</option>
                    <option value="Nutrition">Nutritional Food & Milk Formula</option>
                    <option value="Education">Educational Stationery & Books</option>
                    <option value="Linen">Bedding, Towels & Ward Linens</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Item Needed *</label>
                <input type="text" id="req_item_input" class="form-control" placeholder="Enter the supply item needed" required>
            </div>

            <input type="hidden" id="req_destination_input" value="Rumah Anak Yatim Kasih">

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Quantity Needed *</label>
                    <input type="number" id="req_qty_input" class="form-control" value="2" min="1" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Priority *</label>
                    <select id="req_priority_select" class="form-control" required>
                        <option value="Normal">Normal</option>
                        <option value="Urgent">Urgent</option>
                        <option value="Critical">Critical Emergency</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Staff Notes</label>
                <textarea id="req_notes_input" class="form-control" rows="2" placeholder="e.g. 2 children with mild cough; nursery diaper stock down to last pack..."></textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeStaffInvModal('modal_staff_request_supplies')">Cancel</button>
                <button type="submit" class="btn-primary" style="background: #f59e0b; border-color: #f59e0b;">
                    <i class="fas fa-paper-plane"></i> Send Request for Approval
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 2: DISPENSE SUPPLY TO RESIDENT CHILD
     ========================================================================== -->
<div id="modal_dispense_to_child" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 580px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Give Supplies to a Child</h3>
                <p class="modal-sub">Log supplies, medicine, or hygiene essentials given to a ward.</p>
            </div>
            <button class="modal-close-btn" onclick="closeStaffInvModal('modal_dispense_to_child')">&times;</button>
        </div>

        <form onsubmit="handleChildDispenseSubmit(event)">
            @php
                $dispenseChildren = collect();
                try {
                    $staffOrphanageId = null;
                    if (auth()->check()) {
                        $uid = (int) auth()->id();
                        $snap = \App\Services\LocalBackupStore::read(
                            \App\Services\WelfareRequestRecords::BACKUP_KEY,
                            \App\Services\WelfareRequestRecords::defaultSnapshot()
                        );
                        foreach ($snap['user'] ?? [] as $uRow) {
                            if ((int) ($uRow['User_Id'] ?? 0) === $uid && ! empty($uRow['Orphanage_Id'])) {
                                $staffOrphanageId = (int) $uRow['Orphanage_Id'];
                                break;
                            }
                        }
                        if (! $staffOrphanageId) {
                            $mysqlSnap = \App\Services\LocalBackupStore::read(
                                \App\Services\StaffVolunteerRecords::BACKUP_KEY,
                                \App\Services\StaffVolunteerRecords::defaultSnapshot()
                            );
                            foreach ($mysqlSnap['staff'] ?? [] as $sRow) {
                                if ((int) ($sRow['User_Id'] ?? 0) === $uid && ! empty($sRow['Orphanage_Id'])) {
                                    $staffOrphanageId = (int) $sRow['Orphanage_Id'];
                                    break;
                                }
                            }
                        }
                    }

                    $childQuery = \Illuminate\Support\Facades\DB::connection('pgsql')
                        ->table('Child')
                        ->select('Child_Id', 'Child_Name')
                        ->orderBy('Child_Name');
                    if ($staffOrphanageId) {
                        $childQuery->where('Orphanage_Id', $staffOrphanageId);
                    }
                    $dispenseChildren = $childQuery->get();
                } catch (\Throwable) {
                }
            @endphp
            <div class="form-group">
                <label class="form-label" for="dispense_child_input">Child Name *</label>
                <select id="dispense_child_input" class="form-control" required>
                    <option value="">{{ $dispenseChildren->isEmpty() ? 'No children registered for your orphanage yet' : 'Select a registered child...' }}</option>
                    @foreach ($dispenseChildren as $cRow)
                        <option value="{{ $cRow->Child_Name }}">{{ $cRow->Child_Name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Ward Supply Item *</label>
                    <input type="text" id="dispense_item_input" class="form-control" placeholder="Enter an inventory item name or ID" oninput="updateDispenseAvailablePreview()" autocomplete="off" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Quantity Given *</label>
                    <input type="number" id="dispense_qty_input" class="form-control" value="1" min="1" max="20" required>
                </div>
            </div>

            <div id="dispense_avail_notice" style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 8px 12px; font-size: 12px; color: #1e40af; margin-bottom: 14px;">
                Available in ward cabinet: <strong id="dispense_avail_qty">0 units</strong>
            </div>

            <div class="form-group">
                <label class="form-label">Purpose / Dosage *</label>
                <input type="text" id="dispense_reason_input" class="form-control" placeholder="e.g. Prescribed bedtime dose, morning diaper change, school art class" required>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeStaffInvModal('modal_dispense_to_child')">Cancel</button>
                <button type="submit" class="btn-primary" style="background: #10b981; border-color: #10b981;">
                    <i class="fas fa-check"></i> Confirm Supplies Given
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 3: QUICK CUPBOARD STOCK COUNT ADJUSTMENT
     ========================================================================== -->
<div id="modal_quick_count" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Adjust Ward Cupboard Count</h3>
                <p class="modal-sub">Update physical count during morning inventory check.</p>
            </div>
            <button class="modal-close-btn" onclick="closeStaffInvModal('modal_quick_count')">&times;</button>
        </div>

        <form onsubmit="handleQuickCountSubmit(event)">
            <input type="hidden" id="count_item_id">
            
            <div class="form-group">
                <label class="form-label">Item Name</label>
                <input type="text" id="count_item_name" class="form-control" readonly style="background: #f1f5f9; font-weight: 700;">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Current System Count</label>
                    <input type="text" id="count_current_qty" class="form-control" readonly style="background: #f1f5f9;">
                </div>
                <div class="form-group">
                    <label class="form-label">Actual Physical Count *</label>
                    <input type="number" id="count_new_qty" class="form-control" min="0"  required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Adjustment Reason *</label>
                <select id="count_reason_select" class="form-control" required>
                    <option value="Routine Shift Physical Verification">Routine Shift Physical Verification</option>
                    <option value="Restocked from Earlier Requisition">Restocked from Earlier Request</option>
                    <option value="Damaged / Expired Container Discarded">Damaged / Expired Container Discarded</option>
                    <option value="Transferred to Other Ward">Transferred to Other Ward</option>
                </select>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeStaffInvModal('modal_quick_count')">Cancel</button>
                <button type="submit" class="btn-primary">Update Count</button>
            </div>
        </form>
    </div>
</div>

@include('portal.partials.stock-item-modal')
@endsection

@push('scripts')
<script>
    // Staff Ward Inventory Engine
    const STAFF_INV_STORAGE_KEY = window.HopeHavenInventory.keys.items;
    const STAFF_DISPENSE_STORAGE_KEY = window.HopeHavenInventory.keys.dispensations;
    const STAFF_REQ_STORAGE_KEY = window.HopeHavenInventory.keys.requests;
    const StaffInvStore = window.HopeHavenInventory;

    let currentViewMode = 'cards';

    function toggleStaffInvView(mode) {
        currentViewMode = mode;
        $('.view-mode-btn').removeClass('active').attr('aria-pressed', 'false');
        if (mode === 'cards') {
            $('#btn_view_inv_cards').addClass('active').attr('aria-pressed', 'true');
            $('#staff_inv_cards_container').show();
            $('#staff_inv_table_container').hide();
        } else {
            $('#btn_view_inv_table').addClass('active').attr('aria-pressed', 'true');
            $('#staff_inv_cards_container').hide();
            $('#staff_inv_table_container').show();
        }
    }

    function openStaffInvModal(id) {
        $('#' + id).css('display', 'flex').hide().fadeIn(200);
    }

    function closeStaffInvModal(id) {
        $('#' + id).fadeOut(150);
    }

    function renderAllStaffInventory() {
        renderWardInventoryItems();
        renderDispensationCards();
        renderRequisitionsList();
        updateStaffInvMetrics();
        populateItemSelectDropdowns();
    }

    function renderWardInventoryItems() {
        if (window.HopeHavenPgsqlInventory && !window.HopeHavenPgsqlInventory.loaded) {
            const loaderHtml = window.HopeHavenLoader ? window.HopeHavenLoader.inlineHtml('Loading inventory supplies…') : '<div style="padding:32px;text-align:center;color:#64748b;">Loading inventory supplies…</div>';
            $('#staff_inv_cards_container').html(`<div class="portal-card" style="grid-column: 1 / -1;">${loaderHtml}</div>`);
            $('#staff_inv_table_tbody').html(`<tr><td colspan="7">${loaderHtml}</td></tr>`);
            return;
        }
        const items = StaffInvStore.getItems();
        const search = ($('#staff_inv_search').val() || '').toLowerCase().trim();
        const catFilter = $('#staff_inv_cat_filter').val() || 'all';

        const filtered = items.filter(item => {
            const matchesSearch = !search || item.name.toLowerCase().includes(search) || item.id.toLowerCase().includes(search) || item.location.toLowerCase().includes(search);
            const matchesCat = catFilter === 'all' || item.category === catFilter;
            return matchesSearch && matchesCat;
        });

        // 1. Render Cards
        let cardsHtml = '';
        filtered.forEach(item => {
            const isLow = item.onHand <= item.minThreshold;
            const cardClass = isLow ? 'ward-inv-card low-stock' : 'ward-inv-card good-stock';
            
            let catColor = '#10b981';
            let catClass = 'category-hygiene';
            if (item.category === 'Medical') { catColor = '#ef4444'; catClass = 'category-medical'; }
            else if (item.category === 'Nutrition') { catColor = '#f59e0b'; catClass = 'category-food'; }
            else if (item.category === 'Education') { catColor = '#8b5cf6'; catClass = 'category-education'; }
            else if (item.category === 'Linen') { catColor = '#3b82f6'; catClass = 'category-clothing'; }

            cardsHtml += `
                <div class="${cardClass}">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                            <span class="category-pill ${catClass}">${item.category}</span>
                            <span class="stock-alert-box ${isLow ? 'stock-alert-critical' : 'stock-alert-normal'}">
                                <i class="fas ${isLow ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i>
                                ${isLow ? 'Restock Urgently' : 'Optimal Level'}
                            </span>
                        </div>

                        <h4 style="font-size: 15px; font-weight: 800; color: #0f172a; margin: 0 0 6px 0; line-height: 1.3;">
                            ${escapeHtml(item.name)}
                        </h4>
                        
                        <div style="margin-bottom: 12px;">
                            <span class="cabinet-loc-pill">
                                <i class="fas fa-map-marker-alt"></i> ${escapeHtml(item.location)}
                            </span>
                        </div>

                        <div style="display: flex; justify-content: space-between; align-items: flex-end; background: #f8fafc; padding: 12px 14px; border-radius: 8px; margin-bottom: 14px; border: 1px solid #e2e8f0;">
                            <div>
                                <div style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Ward Cupboard On-Hand</div>
                                <div class="qty-badge" style="color: ${isLow ? '#dc2626' : '#0f172a'};">
                                    ${item.onHand} <small>${escapeHtml(item.unit)}</small>
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <div style="font-size: 11px; color: #64748b; font-weight: 600;">Min Safe Buffer</div>
                                <div style="font-size: 13.5px; font-weight: 700; color: #475569;">${item.minThreshold} units</div>
                            </div>
                        </div>

                        <div style="font-size: 11.5px; color: #64748b; margin-bottom: 14px; display: flex; justify-content: space-between;">
                            <span>Code: <code>${item.id}</code></span>
                            <span>Exp: <strong>${item.expiry || 'N/A'}</strong></span>
                        </div>
                    </div>

                    <div style="display: flex; gap: 8px; border-top: 1px solid #f1f5f9; padding-top: 12px;">
                        <button class="action-icon-btn primary" style="flex: 1;" onclick="openDispenseModalForItem('${item.id}')" title="Give Supplies to Child">
                            <i class="fas fa-hand-holding-heart"></i> Give Supplies
                        </button>
                        <button class="action-icon-btn req" onclick="openRequisitionModalForItem('${item.id}')" title="Request Reorder from Storeroom">
                            <i class="fas fa-cart-plus"></i> Reorder
                        </button>
                        <button class="action-icon-btn" onclick="openCountModalForItem('${item.id}')" title="Update Stock Count" aria-label="Update stock count">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="action-icon-btn" style="color: #dc2626; border-color: #fecaca;" onclick="deleteStaffInventoryItem('${item.id}', ${Number(item.dbId) || 0}, '${escapeHtml(item.name).replace(/'/g, "\\'")}')" title="Delete Stock Item" aria-label="Delete stock item">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                </div>
            `;
        });
        $('#staff_inv_cards_container').html(cardsHtml || '<div style="grid-column: 1/-1; padding: 36px; text-align: center; color: #94a3b8;">No ward inventory items matched your search filters.</div>');

        // 2. Render Table
        let tableHtml = '';
        filtered.forEach(item => {
            const isLow = item.onHand <= item.minThreshold;
            tableHtml += `
                <tr>
                    <td>
                        <strong style="color: #0f172a; font-size: 13.5px;">${escapeHtml(item.name)}</strong>
                        <div style="font-size: 11px; color: #64748b; font-family: monospace;">${item.id} · Batch: ${item.batchNo || 'N/A'}</div>
                    </td>
                    <td><span class="category-pill">${item.category}</span></td>
                    <td><span class="cabinet-loc-pill">${escapeHtml(item.location)}</span></td>
                    <td><strong style="font-size: 15px; color: ${isLow ? '#dc2626' : '#0f172a'};">${item.onHand}</strong> <span style="font-size: 11px; color: #64748b;">${item.unit}</span></td>
                    <td>${item.minThreshold}</td>
                    <td>
                        <span class="stock-alert-box ${isLow ? 'stock-alert-critical' : 'stock-alert-normal'}">
                            ${isLow ? 'Low Stock' : 'Adequate'}
                        </span>
                    </td>
                    <td style="text-align: right; white-space: nowrap;">
                        <button class="action-icon-btn primary" onclick="openDispenseModalForItem('${item.id}')" style="padding: 4px 8px; font-size: 11px;">
                            <i class="fas fa-hand-holding-heart"></i> Give Supplies
                        </button>
                        <button class="action-icon-btn req" onclick="openRequisitionModalForItem('${item.id}')" style="padding: 4px 8px; font-size: 11px;">
                            <i class="fas fa-cart-plus"></i> Reorder
                        </button>
                        <button class="action-icon-btn" onclick="openCountModalForItem('${item.id}')" style="padding: 4px 8px; font-size: 11px;">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="action-icon-btn" onclick="deleteStaffInventoryItem('${item.id}', ${Number(item.dbId) || 0}, '${escapeHtml(item.name).replace(/'/g, "\\'")}')" style="padding: 4px 8px; font-size: 11px; color: #dc2626; border-color: #fecaca;" title="Delete Stock Item" aria-label="Delete stock item">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </td>
                </tr>
            `;
        });
        $('#staff_inv_table_tbody').html(tableHtml);
    }

    function renderDispensationCards() {
        const list = StaffInvStore.getDispensations();
        const html = list.map(d => `
            <article class="supply-history-card">
                <div class="supply-history-top"><span class="supply-history-icon" aria-hidden="true"><i class="fas fa-hand-holding-heart"></i></span><span class="supply-history-category">${escapeHtml(d.category || 'General')}</span></div>
                <span class="supply-history-label">Child Ward Recipient</span>
                <h4>${escapeHtml((d.childName || 'Not recorded').replace(/\s*\(CH-[^)]+\)\s*$/i, ''))}</h4>
                <div class="supply-history-item"><span class="supply-history-label">Supply Item & Quantity</span><h5>${escapeHtml(d.itemName || 'Not recorded')}</h5><strong>${escapeHtml(d.qty || 'Not recorded')}</strong></div>
                <div class="supply-history-reason"><span class="supply-history-label">Care Reason / Dosage Note</span><p>${escapeHtml(d.reason || 'Not recorded')}</p></div>
                <footer class="supply-history-footer"><div><span class="supply-history-label">Given By</span><span class="supply-history-person"><i class="fas fa-user-check" aria-hidden="true"></i> ${escapeHtml(d.dispensedBy || 'Not recorded')}</span></div><div><span class="supply-history-label">Date & Time</span><span>${escapeHtml(d.timestamp || 'Not recorded')}</span></div></footer>
            </article>
        `).join('');
        $('#staff_dispensation_cards').html(html || '<p class="supply-history-empty">No supplies given yet.</p>');
        $('#tab_count_dispensations').text(list.length);
    }

    function renderRequisitionsList() {
        const reqs = StaffInvStore.getRequisitions();
        let html = '';
        reqs.forEach((r, idx) => {
            let statusClass = 'req-pending';
            let icon = 'fa-clock';
            if (r.status === 'Dispatched') { statusClass = 'req-dispatched'; icon = 'fa-shipping-fast'; }
            if (r.status === 'Received') { statusClass = 'req-received'; icon = 'fa-check-circle'; }

            html += `
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                            <span class="req-status-pill ${statusClass}">
                                <i class="fas ${icon}"></i> ${escapeHtml(({Pending: 'Awaiting Director Approval', Approved: 'Approved by Director', Rejected: 'Returned by Director', Dispatched: 'Ready to Receive', Received: 'Stock Received'})[r.status] || r.status)}
                            </span>
                            <span style="font-size: 11.5px; font-family: monospace; font-weight: 700; color: #64748b;">${r.id}</span>
                            <span class="badge ${r.priority === 'Urgent' ? 'badge-danger' : 'badge-secondary'}" style="font-size: 10px;">${r.priority}</span>
                        </div>
                        <h4 style="font-size: 14.5px; font-weight: 800; color: #0f172a; margin: 0 0 4px 0;">
                            ${escapeHtml(r.item)} &bull; ${r.qty} Units
                        </h4>
                        <div style="font-size: 11.5px; color: #64748b;">
                            Destination: <strong>${escapeHtml(r.destination)}</strong> &bull; Ordered: ${escapeHtml(r.time)}
                        </div>
                        <div style="font-size: 11.5px; color: #475569; font-style: italic; margin-top: 4px;">
                            "${escapeHtml(r.notes || 'Routine restock')}"
                            ${r.directorRemarks ? '<br><strong>Director feedback:</strong> ' + escapeHtml(r.directorRemarks) : ''}
                        </div>
                    </div>

                    <div>
                        ${['Approved', 'Dispatched'].includes(r.status) ? `
                            <button class="btn-primary btn-sm" onclick="markRequisitionReceived(${idx})">
                                <i class="fas fa-box-open"></i> Confirm Stock Received
                            </button>
                        ` : (r.status === 'Received' ? `
                            <span style="font-size: 12px; color: #059669; font-weight: 700;"><i class="fas fa-check"></i> Stock Added to Cupboard</span>
                        ` : `
                            <span style="font-size: 12px; color: #b45309; font-style: italic;"><i class="fas fa-hourglass-half"></i> ${r.status === 'Rejected' ? 'Please review the director’s feedback.' : 'Waiting for the director’s approval.'}</span>
                        `)}
                    </div>
                </div>
            `;
        });
        $('#staff_requisitions_container').html(html);
        $('#tab_count_orders').text(reqs.length);
    }

    function updateStaffInvMetrics() {
        const items = StaffInvStore.getItems();
        const low = items.filter(i => i.onHand <= i.minThreshold).length;
        const dispensations = StaffInvStore.getDispensations().length;
        const reqs = StaffInvStore.getRequisitions().filter(r => ['Pending', 'Approved', 'Dispatched'].includes(r.status)).length;

        $('#metric_low_stock').text(low + ' Items');
        $('#metric_dispensed_today').text(dispensations + ' Allocations');
        $('#metric_active_reqs').text(reqs + ' Active');
        $('#tab_count_balances').text(items.length);
    }

    function filterStaffInventory() {
        renderWardInventoryItems();
    }

    function populateItemSelectDropdowns() {
        updateDispenseAvailablePreview();
    }

    function findDispenseItem() {
        const value = $('#dispense_item_input').val().trim().toLowerCase();
        const items = StaffInvStore.getItems();
        return items.find(item => item.id.toLowerCase() === value)
            || items.find(item => item.name.toLowerCase() === value);
    }

    function updateDispenseAvailablePreview() {
        document.getElementById('dispense_item_input').setCustomValidity('');
        const item = findDispenseItem();
        if (item) {
            $('#dispense_avail_qty').text(item.onHand + ' ' + item.unit + ' (' + item.location + ')');
            $('#dispense_qty_input').attr('max', item.onHand > 0 ? item.onHand : 1);
        } else {
            $('#dispense_avail_qty').text('Enter an existing item name or inventory ID to check stock');
            $('#dispense_qty_input').removeAttr('max');
        }
    }

    function openDispenseModalForItem(itemId) {
        const item = StaffInvStore.getItems().find(item => item.id === itemId);
        $('#dispense_item_input').val(item ? item.name : '');
        updateDispenseAvailablePreview();
        openStaffInvModal('modal_dispense_to_child');
    }

    function openRequisitionModalForItem(itemId) {
        const items = StaffInvStore.getItems();
        const item = items.find(i => i.id === itemId);
        if (item) {
            $('#req_category_select').val(item.category);
            $('#req_item_input').val(item.name);
            $('#req_destination_input').val(item.location);
        }
        openStaffInvModal('modal_staff_request_supplies');
    }

    async function deleteStaffInventoryItem(itemCode, dbId, itemName) {
        if (!confirm(`Delete "${itemName}" from inventory? This cannot be undone.`)) {
            return;
        }
        try {
            if (dbId && Number(dbId) > 0) {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch('/inventory-data/item/' + Number(dbId), {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    credentials: 'same-origin'
                });
                if (!res.ok) {
                    const err = await res.json().catch(() => ({}));
                    throw new Error(err.message || 'Unable to delete stock item.');
                }
            }

            if (typeof StaffInvStore !== 'undefined' && StaffInvStore.getItems) {
                const remaining = StaffInvStore.getItems().filter(i => String(i.id) !== String(itemCode) && Number(i.dbId || 0) !== Number(dbId || -1));
                if (window.HopeHavenSync) {
                    window.HopeHavenSync.write('hopehaven_staff_inventory_v2', JSON.stringify(remaining));
                }
            }

            if (window.HopeHavenPgsqlInventory && typeof window.HopeHavenPgsqlInventory.refresh === 'function') {
                await window.HopeHavenPgsqlInventory.refresh();
            }
            renderAllStaffInventory();
            showPortalToast(`"${itemName}" deleted from inventory.`, true);
        } catch (err) {
            showPortalToast(err.message || 'Failed to delete stock item.', false);
        }
    }

    function openCountModalForItem(itemId) {
        const item = StaffInvStore.getItems().find(item => item.id === itemId);
        if (!item) return;

        $('#count_item_id').val(item.id);
        $('#count_item_name').val(item.name);
        $('#count_current_qty').val(`${item.onHand} ${item.unit}`);
        $('#count_new_qty').val(item.onHand);
        openStaffInvModal('modal_quick_count');
    }

    // Form Handlers
    function handleAddStockItem(e) {
        e.preventDefault();
        try {
            const item = StaffInvStore.addItem({name: $('#stock_item_name').val(), category: $('#stock_item_category').val(),
                unit: $('#stock_item_unit').val(), onHand: $('#stock_item_qty').val(), minThreshold: $('#stock_item_min').val(),
                batchNo: $('#stock_item_batch').val(), expiry: $('#stock_item_expiry').val()});
            closeStaffInvModal('modal_staff_add_stock');
            e.target.reset();
            renderAllStaffInventory();
            showPortalToast(item.name + ' added to inventory.', true);
        } catch (error) { showPortalToast(error.message, false); }
    }

    function handleStaffRequisitionSubmit(e) {
        e.preventDefault();
        try {
            const request = StaffInvStore.createRequest({item: $('#req_item_input').val(), qty: $('#req_qty_input').val(),
                category: $('#req_category_select').val(), destination: ($('#req_destination_input').val() || '').trim() || 'Rumah Anak Yatim Kasih',
                priority: $('#req_priority_select').val(), notes: $('#req_notes_input').val(), requestedBy: document.body?.dataset?.portalUserName || 'Staff Member'});
            closeStaffInvModal('modal_staff_request_supplies');
            e.target.reset();
            renderAllStaffInventory();
            showPortalToast('Request ' + request.id + ' sent to the director for approval.', true);
        } catch (error) { showPortalToast(error.message, false); }
    }

    function handleChildDispenseSubmit(e) {
        e.preventDefault();
        const childName = $('#dispense_child_input').val().trim();
        if (!childName) { showPortalToast('Enter the child’s name.', false); return; }
        const selectedItem = findDispenseItem();
        const qty = Number($('#dispense_qty_input').val());
        const reason = $('#dispense_reason_input').val().trim();
        if (!Number.isInteger(qty) || qty < 1) {
            showPortalToast('Enter a positive whole quantity.', false);
            return;
        }

        const items = StaffInvStore.getItems();
        const item = selectedItem && items.find(i => i.id === selectedItem.id);
        if (!item) { showPortalToast('Enter an existing inventory item name or ID.', false); return; }

        if (item.onHand < qty) {
            alert(`Insufficient stock on hand in ${item.location}. Current quantity is ${item.onHand}.`);
            return;
        }

        // Deduct stock
        item.onHand -= qty;
        StaffInvStore.saveItems(items);

        // Record dispensation
        const dispensations = StaffInvStore.getDispensations();
        dispensations.unshift({
            id: window.HopeHavenSync.nextId(dispensations, 'DSP'),
            childName: childName,
            itemName: item.name,
            qty: `${qty} ${item.unit}`,
            category: item.category,
            reason: reason,
            dispensedBy: document.body?.dataset?.portalUserName || 'Staff Member',
            timestamp: 'Just now'
        });
        StaffInvStore.saveDispensations(dispensations);

        closeStaffInvModal('modal_dispense_to_child');
        e.target.reset();
        renderAllStaffInventory();

        showPortalToast(
            `Given ${qty}x ${item.name} directly to ${childName}. Ward stock updated!`,
            true,
            'Supply Given to Child',
            'Duty Log Entry'
        );
    }

    function handleQuickCountSubmit(e) {
        e.preventDefault();
        try {
            const item = StaffInvStore.updateCount($('#count_item_id').val(), $('#count_new_qty').val(), $('#count_reason_select').val());
            closeStaffInvModal('modal_quick_count');
            renderAllStaffInventory();
            showPortalToast('Stock count updated for ' + item.name + '.', true);
        } catch (error) { showPortalToast(error.message, false); }
    }

    function markRequisitionReceived(index) {
        const request = StaffInvStore.getRequisitions()[index];
        if (!request) return;
        try {
            StaffInvStore.receiveRequest(request.id);
            renderAllStaffInventory();
            showPortalToast('Received ' + request.qty + ' × ' + request.item + '. Inventory updated.', true);
        } catch (error) { showPortalToast(error.message, false); }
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

    // Tab switching
    $(document).ready(function() {
        $('.tab-btn').on('click', function() {
            const target = $(this).data('tab');
            $('.tab-btn').removeClass('active');
            $(this).addClass('active');
            $('.tab-content-panel').hide();
            $('#' + target).fadeIn(150);
        });

        renderAllStaffInventory();
        document.addEventListener('pgsql-inventory-loaded', renderAllStaffInventory);
        window.HopeHavenSync.subscribe([STAFF_INV_STORAGE_KEY, STAFF_DISPENSE_STORAGE_KEY, STAFF_REQ_STORAGE_KEY, 'hopehaven_children_registry_v2'], function() {
            window.HopeHavenSync.refreshView(renderAllStaffInventory);
        });
    });
</script>
@endpush
