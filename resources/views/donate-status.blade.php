<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Donation Payment Status | HopeHaven</title>
    <link rel="stylesheet" href="{{ asset('css/donate.css') }}?v={{ file_exists(public_path('css/donate.css')) ? substr(hash_file('sha256', public_path('css/donate.css')), 0, 12) : '1' }}">
    @include('partials.global-loader-head')
</head>
<body>
    @include('partials.global-loader')
    <header>
        <a class="brand" href="{{ route('home') }}">HopeHaven<span>.</span></a>
        <a class="back" href="{{ route('home') }}">&larr; Back to home</a>
    </header>
    <main class="status-layout">
        <section aria-labelledby="payment-status-title">
            <div class="status-card-header">
                <div class="status-icon {{ $paid ? 'is-paid' : 'is-failed' }}" aria-hidden="true">
                    @if($paid)
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                    @else
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    @endif
                </div>
                <div>
                    <span class="eyebrow">{{ $isSandbox ? 'BILLPLZ SANDBOX' : 'BILLPLZ PAYMENT' }}</span>
                    <h2 id="payment-status-title" style="margin: 6px 0 4px;">
                        {{ $paid ? 'Thank you! Donation received.' : 'Payment was not completed.' }}
                    </h2>
                    <p class="intro" style="margin: 0;">
                        {{ $paid ? 'Your contribution has been verified with Billplz and recorded in the HopeHaven donation ledger.' : ($error ?? 'The Billplz transaction was cancelled or left unpaid.') }}
                    </p>
                </div>
            </div>

            @if($bill)
                <dl class="status-grid">
                    <div>
                        <dt>Receipt Reference</dt>
                        <dd>{{ $receiptRef ?? 'Not issued' }}</dd>
                    </div>
                    <div>
                        <dt>Amount Paid</dt>
                        <dd>RM {{ number_format($amountRm, 2) }}</dd>
                    </div>
                    <div>
                        <dt>Donor Name</dt>
                        <dd>{{ $bill['name'] ?? 'Online Donor' }}</dd>
                    </div>
                    <div>
                        <dt>Fund Purpose</dt>
                        <dd>{{ $bill['reference_1'] ?? 'General Orphanage Welfare Fund' }}</dd>
                    </div>
                    <div>
                        <dt>Billplz Bill ID</dt>
                        <dd>{{ $bill['id'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt>Status</dt>
                        <dd>{{ $paid ? 'Paid' : ucfirst((string) ($bill['state'] ?? 'Unpaid')) }}</dd>
                    </div>
                </dl>
            @endif

            <div class="status-actions">
                <a href="{{ route('donate') }}" class="btn-primary-link">{{ $paid ? 'Make Another Donation' : 'Try Again' }}</a>
                <a href="{{ route('home') }}" class="btn-secondary-link">Return to Homepage</a>
            </div>
        </section>
    </main>
</body>
</html>
