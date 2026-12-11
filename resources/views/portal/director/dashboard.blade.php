@extends('layouts.portal')

@section('title', 'Director Dashboard')
@section('breadcrumb', 'Director Portal')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/director-dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/director-dashboard.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/record-actions.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/record-actions.css')), 0, 12) }}">
@endpush

@section('content')
@php
    $directorAccount = app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'director');
@endphp
<div class="portal-container">
    <!-- Executive Welcome Banner -->
    <div class="director-hero-card portal-dashboard-hero">
        <div class="portal-hero-copy">
        <div>
            <div class="director-hero-badge">
                <i class="fas fa-crown"></i> Orphanage Management · Q{{ now()->quarter }} {{ now()->year }}
            </div>
            <h1 class="director-hero-title">Welcome back, {{ $directorAccount['username'] }}</h1>
        </div>
        <div class="director-hero-actions">
            <button type="button" class="director-btn-light" onclick="directEmergencyNotice()">
                <i class="fas fa-bullhorn"></i> Broadcast Directive
            </button>
            <x-download-button onclick="exportDirectorateReport()">Download Report (PDF)</x-download-button>
        </div>
        </div>
        @include('portal.partials.workspace-art')
    </div>

    @include('portal.partials.care-shortcuts')

    <!-- 1. Money Available & Sanctuary Treasury Reserves -->
    <div class="treasury-overview-card">
        <div class="treasury-main-balance">
            <span class="treasury-label-tag">
                <i class="fas fa-vault"></i> Available Funds
            </span>
            <div class="treasury-balance-amount">RM 0.00</div>
            <div class="treasury-sub-desc">
                <i class="fas fa-shield-check" style="color: #059669;"></i>
                <span>Loading verified donation reserves…</span>
            </div>
        </div>

        <div class="treasury-fund-pills">
            <!-- Fund 1: General Operations -->
            <div class="fund-pill-box">
                <div class="fund-pill-title">
                    <i class="fas fa-house-chimney-window" style="color: #4f46e5;"></i>
                    <span>Operations, Food &amp; General</span>
                </div>
                <div class="fund-pill-amount">RM 0.00</div>
                <div class="fund-pill-note">0.0% of verified donations</div>
            </div>

            <!-- Fund 2: Medical Reserve -->
            <div class="fund-pill-box">
                <div class="fund-pill-title">
                    <i class="fas fa-heart-pulse" style="color: #059669;"></i>
                    <span>Medical &amp; Clinical</span>
                </div>
                <div class="fund-pill-amount" style="color: #059669;">RM 0.00</div>
                <div class="fund-pill-note">0.0% of verified donations</div>
            </div>

            <!-- Fund 3: Education Endowment -->
            <div class="fund-pill-box">
                <div class="fund-pill-title">
                    <i class="fas fa-graduation-cap" style="color: #7c3aed;"></i>
                    <span>Education Fund</span>
                </div>
                <div class="fund-pill-amount" style="color: #7c3aed;">RM 0.00</div>
                <div class="fund-pill-note">0.0% of verified donations</div>
            </div>
        </div>
    </div>

    <!-- Strategic Directorate KPI Grid -->
    <div class="director-kpi-grid">
        <!-- KPI 1: Active Health Conditions -->
        <div class="director-kpi-card">
            <div class="kpi-header">
                <div class="kpi-icon-box kpi-icon-rose">
                    <i class="fas fa-head-side-cough"></i>
                </div>
                <span class="kpi-badge kpi-badge-rose">0 Enrolled</span>
            </div>
            <div>
                <div class="kpi-value">0 Children</div>
                <div class="kpi-title">Active Health Conditions</div>
            </div>
            <div class="kpi-footer-note">
                <i class="fas fa-notes-medical" style="color: #e11d48;"></i> Loading shared child registry…
            </div>
        </div>

        <!-- KPI 2: Clinic & Hospital Appointments -->
        <div class="director-kpi-card">
            <div class="kpi-header">
                <div class="kpi-icon-box kpi-icon-amber">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <span class="kpi-badge kpi-badge-amber">0 Recorded</span>
            </div>
            <div>
                <div class="kpi-value">0 Upcoming</div>
                <div class="kpi-title">Medical Appointments</div>
            </div>
            <div class="kpi-footer-note">
                <i class="fas fa-check-circle" style="color: #10b981;"></i> 0 attended
            </div>
        </div>

        <!-- KPI 3: Approved Welfare & Supply Aid -->
        <div class="director-kpi-card">
            <div class="kpi-header">
                <div class="kpi-icon-box kpi-icon-indigo">
                    <i class="fas fa-chart-pie"></i>
                </div>
                <span class="kpi-badge kpi-badge-indigo" id="dir_kpi_spend_badge">0 Approved</span>
            </div>
            <div>
                <div class="kpi-value" id="dir_kpi_spend_val">RM 0.00</div>
                <div class="kpi-title">Approved Welfare &amp; Supply Aid</div>
            </div>
            <div class="kpi-footer-note" id="dir_kpi_spend_note">
                <i class="fas fa-clipboard-check" style="color: #4f46e5;"></i> Loading welfare request ledger…
            </div>
        </div>

        <!-- KPI 4: Verified Donator Inflow -->
        <div class="director-kpi-card">
            <div class="kpi-header">
                <div class="kpi-icon-box kpi-icon-emerald">
                    <i class="fas fa-hand-holding-dollar"></i>
                </div>
                <span class="kpi-badge kpi-badge-emerald">0 Receipts</span>
            </div>
            <div>
                <div class="kpi-value">RM 0.00</div>
                <div class="kpi-title">Verified Donations (Total)</div>
            </div>
            <div class="kpi-footer-note">
                <i class="fas fa-file-invoice" style="color: #059669;"></i> Loading donation ledger…
            </div>
        </div>
    </div>

    <!-- 2. Graph of Month Spending & Staff Requisitions -->
    <div class="director-two-col">
        <!-- Left: Graph of Month Spending -->
        <div class="director-card">
            <div class="director-card-head">
                <div class="director-card-title">
                    <i class="fas fa-chart-line"></i>
                    <span>Monthly Donations &amp; Aid Spending</span>
                </div>
                <div class="chart-toggle-group">
                    <button type="button" class="chart-toggle-btn active" id="btn_chart_trend" onclick="toggleSpendingChart('trend')">
                        Monthly Trend (6 Mo)
                    </button>
                    <button type="button" class="chart-toggle-btn" id="btn_chart_category" onclick="toggleSpendingChart('category')">
                        Category Breakdown
                    </button>
                </div>
            </div>
            <div class="spending-chart-container">
                <div class="chart-summary-strip">
                    <div class="chart-stat-item">
                        <span class="chart-stat-lbl" id="dir_chart_stat_1_lbl">Approved Aid Spending</span>
                        <span class="chart-stat-val" id="dir_chart_stat_1_val" style="color: #4f46e5;">RM 0.00</span>
                    </div>
                    <div class="chart-stat-item">
                        <span class="chart-stat-lbl" id="dir_chart_stat_2_lbl">Verified Donations</span>
                        <span class="chart-stat-val" id="dir_chart_stat_2_val" style="color: #d97706;">RM 0.00</span>
                    </div>
                    <div class="chart-stat-item">
                        <span class="chart-stat-lbl" id="dir_chart_stat_3_lbl">Net Balance</span>
                        <span class="chart-stat-val" id="dir_chart_stat_3_val" style="color: #059669;">RM 0.00</span>
                    </div>
                </div>

                <div class="canvas-wrapper">
                    <canvas id="directorSpendingChart"></canvas>
                </div>
            </div>
        </div>

        <div class="director-card requisition-actions-panel">
            <div class="director-card-head"><div><h2 class="director-card-title" id="director_inventory_pending_title">Staff Supply Requests</h2><p id="director_inventory_stock_note" class="inventory-panel-note"></p></div><a href="{{ route('director.inventory-requests') }}" class="director-link-action">View Inventory <i class="fas fa-arrow-right" aria-hidden="true"></i></a></div>
            <div class="director-card-body" id="director_inventory_pending_list" data-review-url="{{ route('director.inventory-requests') }}"></div>
        </div>
    </div>

    <!-- 3. Monthly Students Sickness & Clinic Appointments Log -->
    <div class="director-card" style="margin-bottom: 24px;">
        <div class="director-card-head">
            <div class="director-card-title">
                <i class="fas fa-hospital-user" style="color: #e11d48;"></i>
                <span class="sickness-table-caption">Health & Appointments</span>
            </div>
            <div class="chart-toggle-group">
                <button type="button" class="chart-toggle-btn sickness-tab-btn active" data-sickness-filter="all">
                    All Records (0)
                </button>
                <button type="button" class="chart-toggle-btn sickness-tab-btn" data-sickness-filter="sickness">
                    Active Conditions (0)
                </button>
                <button type="button" class="chart-toggle-btn sickness-tab-btn" data-sickness-filter="scheduled">
                    Upcoming (0)
                </button>
                <button type="button" class="chart-toggle-btn sickness-tab-btn" data-sickness-filter="attended">
                    Attended (0)
                </button>
            </div>
        </div>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Monthly sickness and clinic appointments">
            <table class="sickness-table">
                <thead>
                    <tr>
                        <th scope="col">Child / Student</th>
                        
                        
                        <th scope="col">Attending Doctor & Clinic</th>
                        <th scope="col">Appointment Date & Time</th>
                        <th scope="col">Status for Month</th>
                        <th class="action-column" scope="col" style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="5">
                            <div class="hh-table-loader" role="status" aria-live="polite">
                                <div class="hh-loader-stage" aria-hidden="true">
                                    <div class="hh-uiverse-loader"></div>
                                </div>
                                <span>Loading shared child registry…</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 4. Donator Proof of Donation & Verification Ledger -->
    <div class="director-card">
        <div class="director-card-head">
            <div class="director-card-title">
                <i class="fas fa-receipt" style="color: #059669;"></i>
                <span>Donation Receipts &amp; Verification Ledger</span>
            </div>
        </div>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Donation proofs and director audit">
            <table class="donor-table">
                <thead>
                    <tr>
                        <th>Donor Name / Entity</th>
                        <th>Amount Contributed</th>
                        <th>Channel & Reference</th>
                        <th>Designated Purpose</th>
                        <th>Date & Time</th>
                        <th>Payment Receipt</th>
                        <th>Director Review</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="7">
                            <div class="hh-table-loader" role="status" aria-live="polite">
                                <div class="hh-loader-stage" aria-hidden="true">
                                    <div class="hh-uiverse-loader"></div>
                                </div>
                                <span>Loading donation receipts…</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Include Dedicated Modals Partial -->
@include('portal.director.partials.dashboard-modals')
@endsection

@push('scripts')
    <script src="{{ asset('js/portal/inventory-dashboard.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/inventory-dashboard.js')), 0, 12) }}"></script>
    <!-- Chart.js CDN for Interactive Monthly Spending Graph -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="{{ asset('js/portal/director-dashboard.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/director-dashboard.js')), 0, 12) }}"></script>
@endpush
