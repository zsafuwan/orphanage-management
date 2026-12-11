@extends('layouts.portal')

@section('title', 'Inventory & Supply Management')
@section('breadcrumb', 'Inventory & Supplies')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/inventory.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/inventory.css')), 0, 12) }}">
@endpush

@section('content')
<!-- Subsystem Header -->
<div class="page-header-card">
    <div>
        
        <h1 class="page-title">Inventory Balances, Suppliers & Welfare Distribution</h1>
        <p class="page-desc">
            Monitor storeroom inventory levels and minimum reorder thresholds, record delivery receipts & issues, manage certified suppliers, and trace supplies distributed to approved welfare requests.
        </p>
    </div>
    <div class="header-action-group">
        <button class="btn-primary" onclick="openModal('modal_stock_receipt')">
            <i class="fas fa-arrow-down"></i> Record Stock Receipt
        </button>
        <button class="btn-outline" onclick="openModal('modal_stock_issue')">
            <i class="fas fa-arrow-up"></i> Record Stock Issue
        </button>
        <button class="btn-outline" onclick="openModal('modal_add_supplier')">
            <i class="fas fa-truck"></i> Add Supplier
        </button>
    </div>
</div>

<!-- Metric KPI Cards -->
<div class="metrics-grid">
    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Total Stock Balance</span>
            <div class="metric-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="fas fa-warehouse"></i>
            </div>
        </div>
        <div class="metric-val">0 Units</div>
        <div class="metric-sub">0 active SKU lines in storeroom</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Low Stock Alerts</span>
            <div class="metric-icon" style="background: rgba(239, 68, 68, 0.12); color: #ef4444;">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #ef4444;">0 Items</div>
        <div class="metric-sub">Below minimum reorder threshold</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Welfare Request Links</span>
            <div class="metric-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="fas fa-hands-helping"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #10b981;">0 Distributions</div>
        <div class="metric-sub">Traceable to approved welfare tickets</div>
    </div>

    <div class="metric-card">
        <div class="metric-header">
            <span class="metric-label">Contracted Suppliers</span>
            <div class="metric-icon" style="background: rgba(59, 130, 246, 0.12); color: #3b82f6;">
                <i class="fas fa-truck-loading"></i>
            </div>
        </div>
        <div class="metric-val">0 Vendors</div>
        <div class="metric-sub">Food, Medical, Linen &amp; Stationery</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container">
    <button class="tab-btn active" data-tab="tab_stock">
        <i class="fas fa-boxes"></i> Stock Balances &amp; Reorder Thresholds
    </button>
    <button class="tab-btn" data-tab="tab_movements">
        <i class="fas fa-exchange-alt"></i> Receipts &amp; Issues Ledger
    </button>
    <button class="tab-btn" data-tab="tab_welfare_link">
        <i class="fas fa-clipboard-check"></i> Welfare Request Associations (0)
    </button>
    <button class="tab-btn" data-tab="tab_suppliers">
        <i class="fas fa-truck"></i> Suppliers & Categories
    </button>
</div>

<!-- Search & Filter Bar -->
<div class="filter-bar">
    <div class="search-box-wrapper">
        <i class="fas fa-search"></i>
        <input type="text" class="portal-input search-input" data-search-target=".searchable-item" placeholder="Search by item name, SKU code, or supplier...">
    </div>
    <div style="display: flex; gap: 10px;">
        <select class="portal-select category-filter" data-filter-target=".searchable-item">
            <option value="All">All Categories</option>
            <option value="Food & Nutrition">Food & Nutrition</option>
            <option value="Medical & Hygiene">Medical & Hygiene</option>
            <option value="School Supplies">School Supplies</option>
            <option value="Clothing & Bedding">Clothing & Bedding</option>
        </select>
    </div>
</div>

<!-- TAB 1: STOCK BALANCES & THRESHOLDS -->
<div id="tab_stock" class="tab-pane">
    <div class="portal-card">
        <div class="table-responsive">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Item Description & SKU</th>
                        <th>Category</th>
                        <th>Current Stock Balance</th>
                        <th>Min Threshold / Reorder</th>
                        <th>Health Status</th>
                        <th>Storage Location</th>
                        <th class="action-column" style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No inventory items recorded in PostgreSQL yet.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 2: RECEIPTS & ISSUES LEDGER -->
<div id="tab_movements" class="tab-pane" style="display: none;">
    <div class="portal-card">
        <div class="table-responsive">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Movement Type</th>
                        <th>Reference #</th>
                        <th>Item Description</th>
                        <th>Quantity Change</th>
                        <th>Date</th>
                        <th>Source / Destination</th>
                        <th>Welfare Association</th>
                    </tr>
                </thead>
                <tbody id="movements_tbody">
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No stock receipts or issues recorded yet.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 3: WELFARE REQUEST ASSOCIATIONS -->
<div id="tab_welfare_link" class="tab-pane" style="display: none;">
    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid #86efac; border-radius: var(--radius-md); padding: 16px; margin-bottom: 20px; font-size: 12.5px; color: #166534;">
        <i class="fas fa-info-circle"></i> <strong>Audit Traceability Standard:</strong> All relief goods, bedding, and specialized medical items issued from central inventory must be associated directly with an approved Welfare Assistance Ticket ID.
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px;">
        <div class="portal-card" style="padding: 24px; color: #64748b; text-align: center;">
            No welfare request stock distributions recorded yet.
        </div>
    </div>
</div>

<!-- TAB 4: SUPPLIERS & CATEGORIES -->
<div id="tab_suppliers" class="tab-pane" style="display: none;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px;">
        <div class="portal-card" style="padding: 24px; color: #64748b; text-align: center;">
            No suppliers registered yet.
        </div>
    </div>
</div>

<!-- MODAL 1: RECORD STOCK RECEIPT -->
<div id="modal_stock_receipt" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Record Stock Receipt (Inbound)</h3>
                <p class="modal-sub">Log delivery from supplier or donation receipt into warehouse.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_stock_receipt')">&times;</button>
        </div>

        <form onsubmit="handleStockReceiptSubmit(event)">
            <div class="form-group">
                <label class="form-label">Inventory Item</label>
                <select id="receipt_item_select" class="form-control" required>
                    <option>Fortified Jasmine Rice (25kg Bag)</option>
                    <option>Pediatric Paracetamol 250mg</option>
                    <option>Thermal Fleece Blankets (Single)</option>
                    <option>Ruled Exercise Notebooks (Pack of 10)</option>
                    <option>High-Calcium UHT Milk (1L)</option>
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Quantity Received</label>
                    <input type="number" id="receipt_qty_input" class="form-control" value="25" min="1" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Supplier / Merchant</label>
                    <input type="text" id="receipt_supplier_input" class="form-control" value="Evergreen Food Staples Ltd">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Delivery Note / Condition</label>
                <input type="text" class="form-control" placeholder="Invoice #, batch expiry, sealed condition">
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_stock_receipt')">Cancel</button>
                <button type="submit" class="btn-primary">Confirm Inbound Stock</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: RECORD STOCK ISSUE -->
<div id="modal_stock_issue" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Record Stock Issue (Outbound)</h3>
                <p class="modal-sub">Distribute supplies to dormitory cottages or approved welfare tickets.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_stock_issue')">&times;</button>
        </div>

        <form onsubmit="event.preventDefault(); closeModal('modal_stock_issue'); showPortalToast('Goods issued from inventory successfully!', true);">
            <div class="form-group">
                <label class="form-label">Item to Disburse</label>
                <select class="form-control">
                    <option>Fortified Jasmine Rice (25kg Bag)</option>
                    <option>Pediatric Paracetamol 250mg</option>
                    <option>Thermal Fleece Blankets (Single)</option>
                    <option>Ruled Exercise Notebooks (Pack of 10)</option>
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Quantity to Issue</label>
                    <input type="number" class="form-control" value="5" min="1" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Destination</label>
                    <select class="form-control">
                        <option>St. Clare Cottage (Girls)</option>
                        <option>St. Francis Boys Hall</option>
                        <option>Orphanage Dining Hall / Kitchen</option>
                        <option>Clinic Dispensary</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Associated Welfare Request Ticket ID (Optional)</label>
                <input type="text" class="form-control" placeholder="e.g. WR-2026-042" style="font-family: monospace;">
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_stock_issue')">Cancel</button>
                <button type="submit" class="btn-primary">Approve Payment</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: ADD SUPPLIER -->
<div id="modal_add_supplier" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Register Certified Supplier</h3>
                <p class="modal-sub">Add a verified wholesaler or institutional merchant.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_add_supplier')">&times;</button>
        </div>

        <form onsubmit="event.preventDefault(); closeModal('modal_add_supplier'); showPortalToast('Supplier registered in catalog!', true);">
            <div class="form-group">
                <label class="form-label">Supplier / Company Name</label>
                <input type="text" class="form-control" placeholder="e.g. Beacon Medical Logistics" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Supply Category</label>
                    <input type="text" class="form-control" placeholder="Medical / Food / Linen">
                </div>
                <div class="form-group">
                    <label class="form-label">Contact Person</label>
                    <input type="text" class="form-control" placeholder="Account Manager">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Phone</label>
                    <input type="text" class="form-control" placeholder="+1 (555) 000-0000">
                </div>
                <div class="form-group">
                    <label class="form-label">Lead Time (Days)</label>
                    <input type="number" class="form-control" value="3">
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_add_supplier')">Cancel</button>
                <button type="submit" class="btn-primary">Save Supplier</button>
            </div>
        </form>
    </div>
</div>
@endsection
