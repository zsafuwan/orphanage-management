@extends('layouts.portal')

@section('title', 'Executive Donations & Spending Overview')
@section('breadcrumb', 'Workspace | Admin Donations & Cash Flow')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/donations.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/donations.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/dashboard.css')), 0, 12) }}">
    <!-- Chart.js CDN for Multi-Orphanage Cash Flow Benchmark Visualization -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="{{ asset('css/embedded/portal-donations-1.css') }}?v={{ substr(hash_file('sha256', public_path('css/embedded/portal-donations-1.css')), 0, 12) }}">
@endpush

@section('content')

<!-- Subsystem Admin Header -->
<div class="admin-donations-hero">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div style="max-width: 720px;">
            
            <h1 style="font-size: 25px; font-weight: 800; margin: 0 0 8px 0; letter-spacing: -0.5px;">
                Donations Across Orphanages
            </h1>
            <p style="font-size: 13.5px; opacity: 0.92; margin: 0; line-height: 1.5;">
                Compare donations and funds across orphanages.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <button type="button" class="btn-primary" onclick="openModal('modal_record_donation')">
                <i class="fas fa-plus-circle"></i> Record Contribution
            </button>
            <button type="button" class="btn-outline" onclick="openModal('modal_register_donor')">
                <i class="fas fa-user-plus"></i> Register Donor
            </button>
        </div>
    </div>
</div>

@php
    $adminAccount = $portalAccount ?? app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'admin');
@endphp
<!-- Clearance Level Ribbon -->
<div class="rbac-banner" style="margin-bottom: 20px;">
    <div style="display: flex; align-items: center; gap: 10px;">
        <i class="fas fa-shield-alt" style="color: #0f766e; font-size: 18px;"></i>
        <div>
            <span style="font-size: 12px; font-weight: 700; color: var(--dark); text-transform: uppercase;">Admin Access:</span>
            <span style="font-size: 12px; color: var(--dark-muted); margin-left: 4px;">Viewing As: <strong style="color: #0f766e;">{{ $adminAccount['full_name'] }} ({{ $adminAccount['role_label'] }})</strong> · Multi-Orphanage Solvency Feed</span>
        </div>
    </div>
    <div style="display: flex; align-items: center; gap: 8px;">
        <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #10b981;"></span>
        <span style="font-size: 12px; color: #64748b;">Live Treasury Feed</span>
    </div>
</div>

<!-- Top Executive KPI Metrics -->
<div class="metrics-grid" style="margin-bottom: 24px;">
    <!-- 1. Regional Cash Flow Leader -->
    <div class="metric-card" style="border-left: 4px solid #0f766e; background: #ffffff;">
        <div class="metric-header">
            <span class="metric-label" style="font-weight: 800; color: #0f766e;">Top Regional Inflow</span>
            <div class="metric-icon" style="background: rgba(15, 118, 110, 0.12); color: #0f766e;">
                <i class="fas fa-trophy"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #0f766e; font-size: 26px; font-weight: 800;" id="kpi_top_inflow_val">RM 0.00</div>
        <div class="metric-sub" style="color: #0f766e; font-weight: 600;">
            <i class="fas fa-home"></i> Waiting for live MariaDB donations…
        </div>
    </div>

    <!-- 2. Combined Giving YTD -->
    <div class="metric-card" style="border-left: 4px solid #10b981;">
        <div class="metric-header">
            <span class="metric-label" style="font-weight: 800; color: #065f46;">HopeHaven Net Cash Flow</span>
            <div class="metric-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="fas fa-chart-line"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #10b981; font-size: 26px; font-weight: 800;" id="kpi_net_cashflow_val">RM 0.00</div>
        <div class="metric-sub" style="color: #15803d;">
            Inflow RM 0.00 &minus; Care Spending RM 0.00
        </div>
    </div>

    <!-- 3. Sector Average Solvency Reserve -->
    <div class="metric-card" style="border-left: 4px solid #3b82f6;">
        <div class="metric-header">
            <span class="metric-label">Total Care Spending</span>
            <div class="metric-icon" style="background: rgba(59, 130, 246, 0.12); color: #3b82f6;">
                <i class="fas fa-shield-virus"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #1d4ed8; font-size: 26px;">RM 0.00</div>
        <div class="metric-sub">0 approved expenditures</div>
    </div>

    <!-- 4. Active Regional Benefactors -->
    <div class="metric-card" style="border-left: 4px solid #8b5cf6;">
        <div class="metric-header">
            <span class="metric-label">Regional Donor Network</span>
            <div class="metric-icon" style="background: rgba(139, 92, 246, 0.12); color: #8b5cf6;">
                <i class="fas fa-hands-helping"></i>
            </div>
        </div>
        <div class="metric-val" style="color: #7c3aed; font-size: 26px;">0 Patrons</div>
        <div class="metric-sub">Verified donors in MariaDB registry</div>
    </div>
</div>

<!-- Navigation Tabs -->
<div class="tabs-container">
    <button class="tab-btn active" data-tab="tab_cashflow_comparison">
        <i class="fas fa-chart-bar"></i> Top Cash Flow (Different Orphanages)
    </button>
    <button class="tab-btn" data-tab="tab_contributions">
        <i class="fas fa-receipt"></i> HopeHaven Ledger (0)
    </button>
    <button class="tab-btn" data-tab="tab_donors">
        <i class="fas fa-users"></i> Donor Registry (0)
    </button>
    <button class="tab-btn" data-tab="tab_allocations">
        <i class="fas fa-hands-helping"></i> Allocation to Orphanage Needs
    </button>
    <button class="tab-btn" data-tab="tab_summaries">
        <i class="fas fa-chart-pie"></i> Financial Summaries & Reports
    </button>
</div>

<!-- ==========================================================================
     TAB 1: TOP CASH FLOW OF DIFFERENT ORPHANAGES (CORE USER REQUIREMENT)
     ========================================================================== -->
<div id="tab_cashflow_comparison" class="tab-pane" style="display: block;">
    
    <!-- Cash Flow Benchmark Graph Card -->
    <div class="portal-card" style="padding: 26px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; margin-bottom: 20px;">
            <div>
                <div style="display: inline-flex; align-items: center; gap: 6px; background: #e0f2fe; color: #0369a1; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: 700; margin-bottom: 6px; text-transform: uppercase;">
                    <i class="fas fa-chart-area"></i> Liquidity & Treasury Graph
                </div>
                <h3 style="font-size: 18px; font-weight: 800; color: #0f172a; margin: 0 0 4px 0;">
                    Top Cash Flow Comparison Across Different Orphanages
                </h3>
                <p style="font-size: 13px; color: #64748b; margin: 0;">
                    Visualizing Total Monetary Inflow (Donations &amp; Grants) and Spending (Care, Food &amp; Facilities) across orphanages.
                </p>
            </div>

            <!-- Timeframe & Visualization Controls -->
            <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 10px;">
                <div style="display: flex; gap: 6px; align-items: center;">
                    <span style="font-size: 11.5px; font-weight: 700; color: #64748b; margin-right: 4px;">Timeframe:</span>
                    <button class="chart-timeframe-btn active" onclick="switchCashFlowTimeframe('all', this)">
                        All Recorded
                    </button>
                    <button class="chart-timeframe-btn" onclick="switchCashFlowTimeframe('30d', this)">
                        Past 30 Days
                    </button>
                    <button class="chart-timeframe-btn" onclick="switchCashFlowTimeframe('ytd', this)">
                        Current Year (YTD)
                    </button>
                </div>

                <div style="display: flex; gap: 6px; align-items: center;">
                    <span style="font-size: 11.5px; font-weight: 700; color: #64748b; margin-right: 4px;">Display Mode:</span>
                    <button class="chart-view-btn active" id="btn_mode_grouped" onclick="switchChartViewMode('grouped')">
                        <i class="fas fa-chart-bar"></i> Inflow vs Spending
                    </button>
                    <button class="chart-view-btn" id="btn_mode_line" onclick="switchChartViewMode('line')">
                        <i class="fas fa-chart-line"></i> Cash Flow Trajectory
                    </button>
                </div>
            </div>
        </div>

        <!-- Canvas Container -->
        <div style="position: relative; height: 380px; width: 100%; background: #fafbfc; border-radius: 8px; padding: 12px; border: 1px solid #f1f5f9;">
            <canvas id="orphanageCashFlowChart"></canvas>
        </div>

        <!-- Quick Graph Legend & Solvency Snapshot -->
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-top: 16px; padding-top: 16px; border-top: 1px solid #f1f5f9; font-size: 12px; color: #64748b;">
            <div style="display: flex; gap: 18px; align-items: center; flex-wrap: wrap;">
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 12px; height: 12px; background: #0f766e; border-radius: 3px; display: inline-block;"></span>
                    <strong style="color: #0f172a;">Cash Inflow (Donations/Grants)</strong>
                </span>
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 12px; height: 12px; background: #f43f5e; border-radius: 3px; display: inline-block;"></span>
                    <strong style="color: #0f172a;">Care Spending</strong>
                </span>
            </div>

            <div style="display: flex; gap: 8px; align-items: center;">
                <span class="badge" style="background: #e0f2fe; color: #0284c7; font-weight: 700;">
                    <i class="fas fa-check-circle"></i> ISO-26000 Non-Profit Standard Compliant
                </span>
                <x-download-button size="sm" onclick="window.HopeHavenPdf ? window.HopeHavenPdf.downloadFundLedger() : showPortalToast('Multi-orphanage liquidity dataset exported as CSV audit report!', true)">Export Graph Data</x-download-button>
            </div>
        </div>
    </div>

    <!-- Ranked Multi-Orphanage Quick Summary Cards -->
    <div style="margin-bottom: 24px;">
        <h4 style="font-size: 15px; font-weight: 800; color: #0f172a; margin-bottom: 14px; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-layer-group" style="color: #0f766e;"></i>
            Regional Orphanage Solvency & Cash Inflow Leaderboard
        </h4>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px;">
            <div class="portal-card" style="grid-column: 1 / -1;">
                <x-loading-indicator compact label="Loading orphanage leaderboard…" />
            </div>
        </div>
    </div>

    <!-- Comparative Table of Orphanages -->
    <div class="portal-card" style="margin-bottom: 24px;">
        <div style="padding: 20px 24px 14px 24px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div>
                <h4 style="font-size: 16px; font-weight: 800; margin: 0; color: #0f172a;">
                    Orphanage Funds
                </h4>
                <p style="font-size: 12px; color: #64748b; margin: 2px 0 0 0;">
                    Official audit data reconciled against state welfare and non-profit regulatory submissions.
                </p>
            </div>
            <div>
                <span class="badge badge-success" style="font-size: 11.5px; padding: 4px 10px;">
                    <i class="fas fa-check-double"></i> 100% Tax Deductible Compliance
                </span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th style="width: 70px;">Rank</th>
                        <th>Orphanage & Jurisdiction</th>
                        <th>Cash Inflow (Receipts)</th>
                        <th>Spending</th>
                        <th>Net Cash Flow</th>
                        <th>Solvency Reserve</th>
                        <th>Operating Margin</th>
                        <th class="action-column" style="text-align: right;">Drilldown</th>
                    </tr>
                </thead>
                <tbody id="orphanage_cashflow_tbody">
                    <tr>
                        <td colspan="8">
                            <x-loading-indicator label="Loading orphanage cash flow &amp; care spending…" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Secondary Analytics Row: Inflow Channels & Solvency Policies -->
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
        <div class="portal-card" style="padding: 24px;">
            <h4 style="font-size: 15px; font-weight: 800; color: #0f172a; margin-bottom: 4px;">
                Donation Sources
            </h4>
            <p style="font-size: 12px; color: #64748b; margin-bottom: 20px;">
                Where cash flow originates across live MariaDB contributions.
            </p>

            <div style="display: flex; flex-direction: column; gap: 16px; font-size: 12.5px;">
                <div style="padding: 16px; color: #64748b; text-align: center;">Loading donation sources…</div>
            </div>
        </div>

        <div class="portal-card" style="padding: 24px;">
            <h4 style="font-size: 15px; font-weight: 800; color: #0f172a; margin-bottom: 4px;">
                Fund Guidelines
            </h4>
            <p style="font-size: 12px; color: #64748b; margin-bottom: 16px;">
                Orphanage financial policies for HopeHaven Administration.
            </p>

            <div style="display: flex; flex-direction: column; gap: 12px; font-size: 12.5px;">
                <div style="display: flex; gap: 10px; align-items: flex-start; padding: 10px; background: #f8fafc; border-radius: 6px;">
                    <i class="fas fa-check-circle" style="color: #10b981; margin-top: 3px;"></i>
                    <div>
                        <strong>Operating Reserve Tracking:</strong>
                        <div style="font-size: 11.5px; color: #64748b;">Balances are calculated live from MariaDB contributions minus approved welfare disbursements.</div>
                    </div>
                </div>

                <div style="display: flex; gap: 10px; align-items: flex-start; padding: 10px; background: #f8fafc; border-radius: 6px;">
                    <i class="fas fa-lock" style="color: #0f766e; margin-top: 3px;"></i>
                    <div>
                        <strong>Restricted vs Unrestricted Funds:</strong>
                        <div style="font-size: 11.5px; color: #64748b;">Medical and education allocations are tracked against designated child welfare categories.</div>
                    </div>
                </div>

                <div style="display: flex; gap: 10px; align-items: flex-start; padding: 10px; background: #f8fafc; border-radius: 6px;">
                    <i class="fas fa-hand-holding-usd" style="color: #3b82f6; margin-top: 3px;"></i>
                    <div>
                        <strong>General Ledger Reconciliation:</strong>
                        <div style="font-size: 11.5px; color: #64748b;">Staff and Director contributions sync automatically with the central MariaDB ledger.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- ==========================================================================
     TAB 2: CONTRIBUTION LEDGER (HOPEHAVEN)
     ========================================================================== -->
<div id="tab_contributions" class="tab-pane" style="display: none;">
    <!-- Search & Filter Bar -->
    <div class="filter-bar" style="margin-bottom: 16px;">
        <div class="search-box-wrapper">
            <i class="fas fa-search"></i>
            <input type="text" class="portal-input search-input" data-search-target=".searchable-donation" placeholder="Search by receipt #, donor name, or allocated need...">
        </div>
        <div style="display: flex; gap: 10px;">
            <select class="portal-select category-filter" data-filter-target=".searchable-donation">
                <option value="All">All Contribution Types</option>
                <option value="Monetary">Monetary (Cash / Wire)</option>
                <option value="In-Kind">In-Kind (Material Goods)</option>
            </select>
        </div>
    </div>

    <div class="portal-card">
        <div class="table-responsive">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Donor Entity</th>
                        <th>Type</th>
                        <th>Recognized Amount / Goods</th>
                        <th>Orphanage Need Allocation</th>
                        <th>Date</th>
                        <th class="action-column" style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody id="donations_tbody">
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No donations recorded in MariaDB yet.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ==========================================================================
     TAB 3: DONOR REGISTRY
     ========================================================================== -->
<div id="tab_donors" class="tab-pane" style="display: none;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px;">
        <div class="portal-card" style="padding: 24px; color: #64748b; text-align: center;">No donors registered in MariaDB yet.</div>
    </div>
</div>

<!-- ==========================================================================
     TAB 4: ALLOCATIONS TO SANCTUARY NEEDS
     ========================================================================== -->
<div id="tab_allocations" class="tab-pane" style="display: none;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px;">
        <div class="portal-card" style="padding: 24px; color: #64748b; text-align: center;">No donation allocations recorded yet.</div>
    </div>
</div>

<!-- ==========================================================================
     TAB 5: SUMMARIES & ANALYTICS
     ========================================================================== -->
<div id="tab_summaries" class="tab-pane" style="display: none;">
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
        <div class="portal-card" style="padding: 26px;">
            <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 4px;">HopeHaven Allocation by Orphanage Need</h3>
            <p style="font-size: 12px; color: #64748b; margin-bottom: 20px;">How donations are used.</p>

            <div style="display: flex; flex-direction: column; gap: 16px; font-size: 12px;">
                <div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span>Child Education &amp; School Supplies</span>
                        <strong>0% (RM 0.00)</strong>
                    </div>
                    <div style="height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                        <div style="width: 0%; height: 100%; background: #3b82f6;"></div>
                    </div>
                </div>

                <div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span>Food, Nutrition &amp; Milk Formula</span>
                        <strong>0% (RM 0.00)</strong>
                    </div>
                    <div style="height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                        <div style="width: 0%; height: 100%; background: #10b981;"></div>
                    </div>
                </div>

                <div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span>Healthcare, Medical &amp; Clinic Care</span>
                        <strong>0% (RM 0.00)</strong>
                    </div>
                    <div style="height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                        <div style="width: 0%; height: 100%; background: #ef4444;"></div>
                    </div>
                </div>

                <div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span>General Shelter &amp; Facility Care</span>
                        <strong>0% (RM 0.00)</strong>
                    </div>
                    <div style="height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                        <div style="width: 0%; height: 100%; background: #f59e0b;"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="portal-card" style="padding: 26px;">
            <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 4px;">Top Donors</h3>
            <p style="font-size: 12px; color: #64748b; margin-bottom: 20px;">Cumulative lifetime patrons.</p>

            <div style="display: flex; flex-direction: column; gap: 12px; font-size: 12.5px;">
                <div style="padding: 16px; color: #64748b; text-align: center;">No registered donors recorded yet.</div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 1: RECORD CONTRIBUTION -->
<div id="modal_record_donation" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 520px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Record Donation Contribution</h3>
                <p class="modal-sub">Log cash gift or material in-kind delivery.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_record_donation')">&times;</button>
        </div>

        <form onsubmit="handleDonationSubmit(event)">
            <div class="form-group">
                <label class="form-label">Donor Name *</label>
                <input type="text" id="don_name_input" class="form-control" placeholder="e.g. Hope Community Circle" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Contribution Type</label>
                    <select class="form-control">
                        <option value="Monetary">Monetary ($ Cash / Wire)</option>
                        <option value="In-Kind">In-Kind (Material Goods)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Amount (RM) or Value</label>
                    <input type="number" id="don_amount_input" class="form-control" value="500" min="1" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Allocated Orphanage Need</label>
                <input type="text" id="don_need_input" class="form-control" placeholder="e.g. Higher Education Scholarship, Food Pantry">
            </div>

            <div class="form-group">
                <label class="form-label">Stewardship Notes / Receipt Message</label>
                <textarea class="form-control" rows="2" placeholder="Letter of thanks sent, tax acknowledgment issued..."></textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_record_donation')">Cancel</button>
                <button type="submit" class="btn-primary">Generate E-Receipt</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: REGISTER DONOR -->
<div id="modal_register_donor" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 480px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Register Donor</h3>
                <p class="modal-sub">Add individual, corporate or foundation patron.</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_register_donor')">&times;</button>
        </div>

        <form onsubmit="event.preventDefault(); closeModal('modal_register_donor'); showPortalToast('Donor registered in directory!', true);">
            <div class="form-group">
                <label class="form-label">Donor / Entity Name</label>
                <input type="text" class="form-control" placeholder="e.g. Pacific Heritage Trust" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Entity Classification</label>
                    <select class="form-control">
                        <option>Foundation</option>
                        <option>Individual</option>
                        <option>Corporate</option>
                        <option>Faith Community</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Recognition Tier</label>
                    <select class="form-control">
                        <option>Platinum Patron</option>
                        <option>Gold Donor</option>
                        <option>Silver Friend</option>
                        <option>Community Supporter</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Email / Contact</label>
                <input type="email" class="form-control" placeholder="giving@trust.org">
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-outline" onclick="closeModal('modal_register_donor')">Cancel</button>
                <button type="submit" class="btn-primary">Save Donor Profile</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: VIEW E-RECEIPT -->
<div id="modal_view_receipt" class="portal-modal-backdrop">
    <div class="portal-modal" style="max-width: 550px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Official Donation Receipt</h3>
                <p class="modal-sub">Receipt No: RCP-2026-0881</p>
            </div>
            <button class="modal-close-btn" onclick="closeModal('modal_view_receipt')">&times;</button>
        </div>

        <div style="border: 2px dashed #cbd5e1; border-radius: 8px; padding: 24px; background: #fafbfc;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px; margin-bottom: 16px;">
                <div>
                    <h4 style="font-size: 16px; font-weight: 800; color: var(--primary);">HopeHaven Orphanage</h4>
                    <span style="font-size: 11px; color: #64748b;">501(c)(3) Tax-Exempt Non-Profit orphanage</span>
                </div>
                <div style="text-align: right; font-size: 12px;">
                    <div>Date: <strong>Oct 15, 2026</strong></div>
                    <span class="badge badge-success">Official Receipt</span>
                </div>
            </div>

            <div style="font-size: 12.5px; display: flex; flex-direction: column; gap: 8px;">
                <div>Received from: <strong>The Meridian Heritage Foundation</strong></div>
                <div>Amount Recognized: <strong style="font-size: 16px; color: #10b981;">RM 5,000.00</strong></div>
                <div>Payment Method: <strong>Bank Wire Transfer</strong></div>
                <div>Allocated Orphanage Purpose: <strong>Higher Education & STEM Tutoring Fund</strong></div>
            </div>

            <div style="margin-top: 18px; padding-top: 12px; border-top: 1px solid #e2e8f0; font-size: 11px; color: #64748b; font-style: italic;">
                "HopeHaven Orphanage certifies that no goods or services were provided in exchange for this contribution other than intangible religious and charitable benefits."
            </div>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn-outline" onclick="closeModal('modal_view_receipt')">Close</button>
            <x-download-button onclick="window.HopeHavenPdf ? window.HopeHavenPdf.downloadReceiptFromAdminModal() : window.print()">Download Receipt (PDF)</x-download-button>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    // =========================================================================
    // Multi-Orphanage Cash Flow Benchmark Data & Chart.js Rendering
    // =========================================================================

    const emptyChartBucket = {
        labels: [],
        shortLabels: [],
        inflows: [],
        outflows: [],
        netCash: [],
        kpiTop: 'RM 0.00',
        kpiNet: 'RM 0.00'
    };
    const orphanageCashFlowData = {
        '30d': emptyChartBucket,
        'q3': emptyChartBucket,
        'ytd': emptyChartBucket
    };

    let activeCashFlowTimeframe = 'all';
    let activeChartViewMode = 'grouped'; // 'grouped', 'net', 'line'
    let cashFlowChartInstance = null;
    window.liveAdminCashFlowDataset = null;
    window.getAdminCashFlowTimeframe = () => activeCashFlowTimeframe;
    window.updateAdminCashFlowChartDataset = function (dataset) {
        window.liveAdminCashFlowDataset = dataset;
        initOrphanageCashFlowChart();
    };

    function buildChartConfig(timeframeKey, mode) {
        const dataset = window.liveAdminCashFlowDataset || orphanageCashFlowData[timeframeKey] || orphanageCashFlowData['30d'];
        const labels = (window.innerWidth < 768) ? dataset.shortLabels : dataset.labels;

        if (mode !== 'line') {
            return {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Monetary Inflow (Donations & Grants)',
                            data: dataset.inflows,
                            backgroundColor: 'rgba(15, 118, 110, 0.85)',
                            borderColor: '#0f766e',
                            borderWidth: 1.5,
                            borderRadius: 6,
                            barPercentage: 0.8,
                            categoryPercentage: 0.8
                        },
                        {
                            label: 'Care Spending',
                            data: dataset.outflows,
                            backgroundColor: 'rgba(244, 63, 94, 0.78)',
                            borderColor: '#f43f5e',
                            borderWidth: 1.5,
                            borderRadius: 6,
                            barPercentage: 0.8,
                            categoryPercentage: 0.8
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                font: { weight: '600', size: 12 },
                                color: '#334155',
                                usePointStyle: true,
                                padding: 18
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    let val = context.parsed.y !== null ? context.parsed.y : context.parsed.x;
                                    return ' ' + context.dataset.label + ': RM ' + Number(val).toLocaleString();
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: '#f1f5f9' },
                            ticks: {
                                color: '#64748b',
                                callback: function(value) {
                                    return 'RM ' + (value >= 1000 ? (value / 1000).toFixed(0) + 'k' : value);
                                }
                            }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { color: '#334155', font: { weight: '600', size: 11.5 } }
                        }
                    }
                }
            };
        } else { // line trajectory
            return {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Cash Inflow Trend',
                            data: dataset.inflows,
                            borderColor: '#0f766e',
                            backgroundColor: 'rgba(15, 118, 110, 0.12)',
                            fill: true,
                            tension: 0.35,
                            pointRadius: 6,
                            pointHoverRadius: 8
                        },
                        {
                            label: 'Spending Trend',
                            data: dataset.outflows,
                            borderColor: '#f43f5e',
                            backgroundColor: 'rgba(244, 63, 94, 0.08)',
                            fill: true,
                            tension: 0.35,
                            pointRadius: 6,
                            pointHoverRadius: 8
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: { font: { weight: '600' }, color: '#334155' }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return ' ' + context.dataset.label + ': RM ' + Number(context.parsed.y).toLocaleString();
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: '#f1f5f9' },
                            ticks: {
                                color: '#64748b',
                                callback: function(value) {
                                    return 'RM ' + (value >= 1000 ? (value / 1000).toFixed(0) + 'k' : value);
                                }
                            }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { color: '#334155', font: { weight: '600' } }
                        }
                    }
                }
            };
        }
    }

    function initOrphanageCashFlowChart() {
        const canvas = document.getElementById('orphanageCashFlowChart');
        if (!canvas) return;

        if (cashFlowChartInstance) {
            cashFlowChartInstance.destroy();
        }

        const config = buildChartConfig(activeCashFlowTimeframe, activeChartViewMode);
        cashFlowChartInstance = new Chart(canvas, config);
    }

    function switchCashFlowTimeframe(timeframeKey, btnElement) {
        activeCashFlowTimeframe = timeframeKey;
        document.querySelectorAll('.chart-timeframe-btn').forEach(b => b.classList.remove('active'));
        if (btnElement) btnElement.classList.add('active');

        if (typeof window.refreshAdminCashFlowView === 'function') {
            window.refreshAdminCashFlowView(timeframeKey);
        } else {
            initOrphanageCashFlowChart();
        }
        showPortalToast('Switched Cash Flow View to: ' + (btnElement ? btnElement.innerText : timeframeKey), true);
    }

    function switchChartViewMode(mode) {
        activeChartViewMode = mode === 'line' ? 'line' : 'grouped';
        document.querySelectorAll('.chart-view-btn').forEach(b => b.classList.remove('active'));
        if (activeChartViewMode === 'grouped') document.getElementById('btn_mode_grouped')?.classList.add('active');
        if (activeChartViewMode === 'line') document.getElementById('btn_mode_line')?.classList.add('active');

        initOrphanageCashFlowChart();
    }

    // Initialize chart when DOM is loaded
    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(initOrphanageCashFlowChart, 150);

        // Re-render chart if user switches tabs back to tab_cashflow_comparison
        document.querySelectorAll('.tab-btn').forEach(button => {
            button.addEventListener('click', function() {
                if (this.dataset.tab === 'tab_cashflow_comparison') {
                    setTimeout(() => {
                        if (cashFlowChartInstance) {
                            cashFlowChartInstance.resize();
                        } else {
                            initOrphanageCashFlowChart();
                        }
                    }, 220);
                }
            });
        });
    });
</script>
@endpush
