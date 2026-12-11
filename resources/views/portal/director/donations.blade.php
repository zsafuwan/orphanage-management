@extends('layouts.portal')

@section('title', 'Orphanage Donations & Grants Management')
@section('breadcrumb', 'Donations & Grants')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/director-donations.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/director-donations.css')), 0, 12) }}">
@endpush

@section('content')
<div class="portal-container">
    <!-- Header -->
    <div class="dir-don-header">
        <div>
            <h1><i class="fas fa-hand-holding-usd" style="color: #059669;"></i> Donations & Grants</h1>
            <p>Manage contributions, donors and grants.</p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <button type="button" class="btn-primary" onclick="openStaffDonationModal('modal_staff_record_donation')"><i class="fas fa-plus-circle"></i> Record Contribution</button>
            <x-download-button onclick="window.HopeHavenPdf ? window.HopeHavenPdf.downloadFundLedger() : showPortalToast('Orphanage Donation Records (LHDN Form) exported.', 'info')">Export Fund Ledger (PDF)</x-download-button>
        </div>
    </div>

    <!-- Financial Governance KPIs -->
    <div class="dir-don-kpis">
        <div class="dir-don-kpi-card">
            <div class="dir-don-kpi-icon" style="background:#ecfdf5; color:#059669;">
                <i class="fas fa-coins"></i>
            </div>
            <div>
                <div class="dir-don-kpi-val" id="dir_don_kpi_total">RM 0.00</div>
                <div class="dir-don-kpi-lbl" id="dir_don_kpi_total_lbl">Verified Donations (0 Receipts)</div>
            </div>
        </div>

        <div class="dir-don-kpi-card">
            <div class="dir-don-kpi-icon" style="background:#eef2ff; color:#4f46e5;">
                <i class="fas fa-building-columns"></i>
            </div>
            <div>
                <div class="dir-don-kpi-val" id="dir_don_kpi_donors">0 Patrons</div>
                <div class="dir-don-kpi-lbl" id="dir_don_kpi_donors_lbl">Verified Donors &amp; Grantors</div>
            </div>
        </div>

        <div class="dir-don-kpi-card">
            <div class="dir-don-kpi-icon" style="background:#f5f3ff; color:#7c3aed;">
                <i class="fas fa-chart-pie"></i>
            </div>
            <div>
                <div class="dir-don-kpi-val" id="dir_don_kpi_spend">RM 0.00</div>
                <div class="dir-don-kpi-lbl" id="dir_don_kpi_spend_lbl">Approved Aid Spending (0 Approved)</div>
            </div>
        </div>

        <div class="dir-don-kpi-card">
            <div class="dir-don-kpi-icon" style="background:#fef3c7; color:#d97706;">
                <i class="fas fa-vault"></i>
            </div>
            <div>
                <div class="dir-don-kpi-val" id="dir_don_kpi_balance">RM 0.00</div>
                <div class="dir-don-kpi-lbl" id="dir_don_kpi_balance_lbl">Net Available Balance</div>
            </div>
        </div>
    </div>
</div>

@include('portal.partials.donation-entry-ledger')
@include('portal.partials.donation-entry-modals')
@include('portal.director.partials.donations-modals')
@endsection

@push('scripts')
    <script src="{{ asset('js/portal/donation-entry.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/donation-entry.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/director-donations.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/director-donations.js')), 0, 12) }}"></script>
@endpush
