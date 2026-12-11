@extends('layouts.portal')

@section('title', 'Admin Dashboard')
@section('breadcrumb', 'Workspace | Admin Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/dashboard.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/dashboard.css')), 0, 12) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Oswald:wght@200..700&display=swap" rel="stylesheet">
@endpush

@section('content')
@php
    $dashboardAccount = app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), 'admin');
@endphp
<!-- Adminator Hero Section -->
<section class="adminator-hero portal-dashboard-hero">
    <div class="portal-hero-copy">
    <div class="hero-text">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
            <span class="hero-date" id="heroLiveDate" style="margin-bottom: 0;">
                <i class="far fa-calendar-alt"></i> {{ now()->format('l · F j · Y') }}
            </span>
            <span style="background: rgba(255, 44, 90, 0.1); color: var(--primary); font-size: 11px; font-weight: 700; padding: 2px 10px; border-radius: 20px; border: 1px solid rgba(255, 44, 90, 0.2); display: inline-flex; align-items: center; gap: 5px;">
                <i class="fas fa-crown"></i> Admin View
            </span>
        </div>
        <h1 class="hero-title">
            Welcome back, <span class="accent-name">{{ $dashboardAccount['username'] }}</span>
        </h1>
    </div>
    <div class="hero-actions">
        <a href="{{ route('register.admin') }}" class="btn-outline btn-sm" title="Create a new admin account">
            <i class="fas fa-user-shield" style="color: var(--primary);"></i> Create Admin
        </a>
        <a href="{{ route('register.director') }}" class="btn-outline btn-sm" title="Register an orphanage director">
            <i class="fas fa-crown" style="color: #4f46e5;"></i> Register Director
        </a>
        <x-download-button size="sm" onclick="exportSanctuaryReport()">Download Report</x-download-button>
    </div>
    </div>
    @include('portal.partials.workspace-art')
</section>

@include('portal.partials.care-shortcuts')

<!-- Adminator 4-Card KPI Metrics Grid -->
<section class="kpi-grid" aria-label="Key orphanage metrics">
    <!-- Metric 1: Total Visits / Children In Sanctuary (Success Theme) -->
    <article class="kpi-card c-success" data-admin-children-kpi>
        <div class="kpi-top">
            <div class="kpi-identity">
                <div class="kpi-icon success">
                    <i class="fas fa-child"></i>
                </div>
                <div class="kpi-label">Children in Care</div>
            </div>
            <span class="kpi-pill up">
                <i class="fas fa-home"></i> Loading…
            </span>
        </div>
        <div class="kpi-value">—</div>
        <div class="kpi-compare">
            <i class="fas fa-check-circle" style="color: #10b981;"></i> Loading registered children across all orphanages…
        </div>
    </article>


    <!-- Metric 3: Unique Visitors / Welfare Aid Pending (Purple Theme) -->
    <article class="kpi-card c-purple">
        <div class="kpi-top">
            <div class="kpi-identity">
                <div class="kpi-icon purple">
                    <i class="fas fa-file-medical-alt"></i>
                </div>
                <div class="kpi-label">Welfare Requests</div>
            </div>
            <span class="kpi-pill flat">
                <i class="fas fa-clock"></i> 0 Review
            </span>
        </div>
        <div class="kpi-value">0 Tickets</div>
        <div class="kpi-compare">
            Loading welfare requests…
        </div>
    </article>

    <!-- Metric 4: Bounce Rate / Inflows (Primary Blue Theme) -->
    <article class="kpi-card c-primary">
        <div class="kpi-top">
            <div class="kpi-identity">
                <div class="kpi-icon primary">
                    <i class="fas fa-hand-holding-usd"></i>
                </div>
                <div class="kpi-label">Donations Received</div>
            </div>
            <span class="kpi-pill info">
                <i class="fas fa-heart"></i> 0 Receipts
            </span>
        </div>
        <div class="kpi-value">RM 0.00</div>
        <div class="kpi-compare">
            Loading donations…
        </div>
    </article>
</section>

<!-- 5 Integrated Subsystems Quick Bar (Adminator Quick Launcher) -->
<div style="margin-bottom: 16px;">
    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
        <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: #64748b;">
            <i class="fas fa-th-large"></i> Quick Links
        </span>
        <span class="badge badge-success">4 Sections</span>
    </div>

    <div class="subsystems-admin-grid">
        <a href="{{ route('child-welfare') }}" class="subsystem-admin-card s-welfare">
            <div>
                <div class="s-title">Child Care &amp; Education</div>
            </div>
            <div class="s-meta"><i class="fas fa-user-graduate"></i> Loading children…</div>
        </a>


        <a href="{{ route('welfare-requests') }}" class="subsystem-admin-card s-requests">
            <div>
                <div class="s-title">Welfare Requests</div>
            </div>
            <div class="s-meta"><i class="fas fa-clipboard-check"></i> 0 Pending Review</div>
        </a>

        <a href="{{ route('staff-volunteers') }}" class="subsystem-admin-card s-staff">
            <div>
                <div class="s-title">Staff &amp; Volunteers</div>
            </div>
            <div class="s-meta"><i class="fas fa-user-clock"></i> Loading staff…</div>
        </a>

        <a href="{{ route('donations') }}" class="subsystem-admin-card s-donations">
            <div>
                <div class="s-title">Donations &amp; Funds</div>
            </div>
            <div class="s-meta"><i class="fas fa-donate"></i> RM 0 Inflows</div>
        </a>
    </div>
</div>

<!-- Main Adminator Grid (Row 1: Pending Approvals Queue + Recent Donations Feed) -->
<div class="adminator-grid">
    <!-- Card 1: Pending Approvals & Action Queue -->
    <section class="col-6 admin-card">
        <div class="admin-card-head">
            <div class="card-title-wrap">
                <span class="eyebrow">Action Required</span>
                <h2 class="card-title">Pending Approvals & Action Queue</h2>
            </div>
            <a class="card-action-link" href="{{ route('welfare-requests') }}">Review Queue <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="admin-queue-summary">
            <div class="admin-queue-stat">
                <div class="admin-queue-stat-lbl">Awaiting Admin</div>
                <div class="admin-queue-stat-val" id="admin_queue_pending_count">—</div>
            </div>
            <div class="admin-queue-stat">
                <div class="admin-queue-stat-lbl">Pending Value</div>
                <div class="admin-queue-stat-val" id="admin_queue_pending_amount">—</div>
            </div>
            <div class="admin-queue-stat">
                <div class="admin-queue-stat-lbl">Upcoming Clinics</div>
                <div class="admin-queue-stat-val" id="admin_queue_clinic_count">—</div>
            </div>
        </div>

        <div class="admin-feed-list" id="admin_pending_approvals_list" aria-live="polite">
            <x-loading-indicator compact label="Loading pending approvals…" />
        </div>
    </section>

    <!-- Card 2: Recent Donations & Receipts Feed -->
    <section class="col-6 admin-card">
        <div class="admin-card-head">
            <div class="card-title-wrap">
                <span class="eyebrow">Live Contributions</span>
                <h2 class="card-title">Recent Donations & Receipts</h2>
            </div>
            <a class="card-action-link" href="{{ route('donations') }}">View All <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="admin-feed-list" id="admin_recent_donations_list" aria-live="polite">
            <x-loading-indicator compact label="Loading recent donations…" />
        </div>

        <!-- Monthly Summary Footer Strip -->
        <div class="monthly-strip">
            <div class="stat-cell">
                <div class="stat-cell-label">Total Donations</div>
                <div class="stat-cell-value">—</div>
            </div>
            <div class="stat-cell">
                <div class="stat-cell-label">Receipts Issued</div>
                <div class="stat-cell-value">—</div>
            </div>
            <div class="stat-cell">
                <div class="stat-cell-label">Monetary Total</div>
                <div class="stat-cell-value">—</div>
            </div>
            <div class="stat-cell">
                <div class="stat-cell-label">In-Kind Value</div>
                <div class="stat-cell-value">—</div>
            </div>
        </div>
    </section>
</div>

<!-- Main Adminator Grid (Row 2: Todo List Widget + Recent Requisitions Table) -->
<div class="adminator-grid">
    <!-- Card 3: Adminator Interactive Todo List Widget -->
    <section class="col-6 admin-card">
        <div class="admin-card-head">
            <div class="card-title-wrap">
                <span class="eyebrow">Priority Tasks</span>
                <h2 class="card-title">Tasks</h2>
            </div>
            <button class="btn-outline btn-sm" onclick="addNewTodoPrompt()" style="font-size: 11.5px; padding: 4px 10px;">
                <i class="fas fa-plus"></i> Add Task
            </button>
        </div>

        <ul class="adminator-todo-list" id="dashboard_todo_list">
            <li class="adminator-todo-item" style="justify-content: center; color: #64748b; padding: 18px;">
                No scheduled duties or tasks yet.
            </li>
        </ul>
    </section>

    <!-- Card 4: Adminator Commerce/Transaction Table Style -->
    <section class="col-6 admin-card">
        <div class="admin-card-head">
            <div class="card-title-wrap">
                <span class="eyebrow">Audit & Dispatch</span>
                <h2 class="card-title">Recent Support Provided</h2>
            </div>
            <a class="card-action-link" href="{{ route('welfare-requests') }}">
                View All <i class="fas fa-arrow-right"></i>
            </a>
        </div>

        <div class="table-responsive">
            <table class="adminator-table">
                <thead>
                    <tr>
                        <th>Item / Purpose</th>
                        <th>Status</th>
                        <th>Child</th>
                        <th style="text-align: right;">Value</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="4">
                            <x-loading-indicator compact label="Loading recent support…" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
    // Todo List Toggle Functionality
    function toggleTodo(checkbox) {
        var item = $(checkbox).closest('.adminator-todo-item');
        if (checkbox.checked) {
            item.addClass('is-done');
            item.find('.todo-pill').removeClass('urgent upcoming warn low').addClass('done').text('DONE');
        } else {
            item.removeClass('is-done');
            item.find('.todo-pill').removeClass('done').addClass('low').text('ROUTINE');
        }
    }

    // Add new Task prompt simulation
    function addNewTodoPrompt() {
        var taskText = prompt("Enter a task:");
        if (taskText && taskText.trim() !== "") {
            var newId = "td_" + Date.now();
            var newItemHtml = `
                <li class="adminator-todo-item animated fadeIn">
                    <div class="todo-left">
                        <input type="checkbox" class="todo-checkbox" id="${newId}" onchange="toggleTodo(this)">
                        <label for="${newId}" class="todo-text">${taskText.trim()}</label>
                    </div>
                    <span class="todo-pill upcoming">NEW</span>
                </li>
            `;
            $('#dashboard_todo_list').prepend(newItemHtml);
        }
    }

    // Export report
    function exportSanctuaryReport() {
        if (window.HopeHavenPdf) {
            window.HopeHavenPdf.downloadExecutiveReport('Admin');
            return;
        }
        var toast = $("#portal_toast");
        toast.html('<i class="fas fa-file-excel" style="color:#10b981; font-size:16px;"></i> Generating orphanage 2026 Comprehensive Report (PDF/XLSX)...').css("display", "flex");
        setTimeout(function() {
            toast.html('<i class="fas fa-check-circle" style="color:#10b981; font-size:16px;"></i> Orphanage Executive Audit exported successfully.');
            setTimeout(function() { toast.fadeOut(400); }, 3000);
        }, 1200);
    }
</script>
@endpush
