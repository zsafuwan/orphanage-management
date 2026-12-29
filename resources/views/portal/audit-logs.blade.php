@extends('layouts.portal')
@section('title', 'Audit Logs')
@section('breadcrumb', 'Security & Audit Logs')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/audit-logs.css') }}?v={{ file_exists(public_path('css/portal/audit-logs.css')) ? substr(hash_file('sha256', public_path('css/portal/audit-logs.css')), 0, 12) : '1' }}">
@endpush

@section('content')
<div class="portal-container mono-ops-page" id="audit_logs_page">
    <!-- Mono Ops Header -->
    <header class="mo-header">
        <div>
            <div class="mo-eyebrow">
                <span class="mo-live-dot" aria-hidden="true"></span>
                <span>ACTIVITY HISTORY &middot; SECURITY LOGS</span>
            </div>
            <h1 class="mo-title">Audit Logs</h1>
            <p class="mo-subtitle">A clear record of sign-ins and changes made across the system.</p>
        </div>
        <div class="mo-header-actions">
            <button type="button" class="mo-btn" id="mo_refresh_btn">
                <i class="fas fa-rotate-right" aria-hidden="true"></i>
                <span>Refresh</span>
            </button>
            <button type="button" class="mo-btn mo-btn-primary" id="mo_export_btn">
                <i class="fas fa-file-export" aria-hidden="true"></i>
                <span id="mo_export_label">Export CSV</span>
            </button>
        </div>
    </header>

    <!-- Integrity & Retention Status Bar -->
    <div class="mo-retention-bar">
        <div class="mo-retention-left">
            <i class="fas fa-lock" aria-hidden="true"></i>
            <span><strong>Protected Log:</strong> Entries are saved automatically and cannot be edited or deleted.</span>
        </div>
        <div class="mo-source-pills" id="mo_source_pills">
            <span class="mo-source-pill" id="mo_src_pgsql"><i class="fas fa-database" aria-hidden="true"></i> PostgreSQL: checking…</span>
            <span class="mo-source-pill" id="mo_src_sqlsrv"><i class="fas fa-server" aria-hidden="true"></i> SQL Server: checking…</span>
        </div>
    </div>

    <!-- Compact Ops Metric Strip -->
    <div class="mo-ops-strip">
        <div class="mo-metric">
            <div class="mo-metric-label">Total Logs</div>
            <div class="mo-metric-val" id="mo_stat_total">0</div>
        </div>
        <div class="mo-metric">
            <div class="mo-metric-label">Sign-Ins</div>
            <div class="mo-metric-val" id="mo_stat_auth">0</div>
        </div>
        <div class="mo-metric">
            <div class="mo-metric-label">Data Changes</div>
            <div class="mo-metric-val" id="mo_stat_mutations">0</div>
        </div>
        <div class="mo-metric">
            <div class="mo-metric-label">Failed Attempts</div>
            <div class="mo-metric-val is-danger" id="mo_stat_failed">0</div>
        </div>
    </div>

    <!-- High-Density Forensic Table Card -->
    <section class="mo-card" aria-label="Audit events table">
        <div class="mo-toolbar">
            <div class="mo-search-box">
                <i class="fas fa-search" aria-hidden="true"></i>
                <input type="search" id="mo_search_input" class="mo-input" placeholder="Search user, section, record ID, or IP…" aria-label="Search audit logs">
            </div>

            <select id="mo_action_filter" class="mo-select" aria-label="Filter by action">
                <option value="all">All Actions</option>
                <option value="LOGIN">LOGIN</option>
                <option value="CREATED">CREATED</option>
                <option value="UPDATED">UPDATED</option>
                <option value="DELETED">DELETED</option>
                <option value="LOCKED">LOCKED</option>
            </select>

            <select id="mo_resource_filter" class="mo-select" aria-label="Filter by module">
                <option value="all">All Modules</option>
            </select>

            <select id="mo_outcome_filter" class="mo-select" aria-label="Filter by status">
                <option value="all">All Statuses</option>
                <option value="Success">Success</option>
                <option value="Failed">Failed</option>
                <option value="Denied">Denied</option>
            </select>

            <select id="mo_range_filter" class="mo-select" aria-label="Filter by date range">
                <option value="all">All Time</option>
                <option value="24h">Last 24 Hours</option>
                <option value="7d">Last 7 Days</option>
                <option value="30d">Last 30 Days</option>
            </select>

            <div class="mo-date-group">
                <input type="date" id="mo_date_from" class="mo-input" aria-label="From date">
                <span class="mo-date-sep">to</span>
                <input type="date" id="mo_date_to" class="mo-input" aria-label="To date">
            </div>

            <button type="button" class="mo-btn" id="mo_reset_btn">Reset</button>
        </div>

        <div class="mo-table-wrap">
            <table class="mo-table">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Section</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>IP Address</th>
                    </tr>
                </thead>
                <tbody id="mo_audit_tbody">
                    <tr>
                        <td colspan="7">
                            <x-loading-indicator label="Loading activity history…" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="mo-footer">
            <div id="mo_summary_text">Loading events…</div>
            <div class="mo-pagination">
                <button type="button" class="mo-btn" id="mo_prev_btn" disabled>Previous</button>
                <span class="mo-mono" id="mo_page_label">Page 1 / 1</span>
                <button type="button" class="mo-btn" id="mo_next_btn" disabled>Next</button>
            </div>
        </div>
    </section>
</div>

<!-- Mono Ops Slide-Over Event Detail Drawer -->
<div class="mo-drawer-backdrop" id="mo_drawer_backdrop" aria-hidden="true"></div>
<aside class="mo-drawer" id="mo_event_drawer" role="dialog" aria-modal="true" aria-labelledby="mo_drawer_title" aria-hidden="true">
    <div class="mo-drawer-head">
        <div>
            <div class="mo-eyebrow" style="margin-bottom:2px;" id="mo_drawer_id">EVENT #—</div>
            <h2 class="mo-drawer-title" id="mo_drawer_title">Activity Details</h2>
        </div>
        <button type="button" class="mo-drawer-close" id="mo_drawer_close" aria-label="Close event details">&times;</button>
    </div>
    <div class="mo-drawer-body" id="mo_drawer_body"></div>
</aside>
@endsection

@push('scripts')
    <script src="{{ asset('js/portal/audit-logs.js') }}?v={{ file_exists(public_path('js/portal/audit-logs.js')) ? substr(hash_file('sha256', public_path('js/portal/audit-logs.js')), 0, 12) : '1' }}"></script>
@endpush
