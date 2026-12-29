<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Donate Online (Billplz) | IOWRMS</title>
    <link rel="stylesheet" href="{{ asset('css/donate.css') }}?v={{ file_exists(public_path('css/donate.css')) ? substr(hash_file('sha256', public_path('css/donate.css')), 0, 12) : '1' }}">
    @include('partials.global-loader-head')
</head>
<body>
    @include('partials.global-loader')
    <header>
        <a class="brand" href="{{ route('home') }}">IOWRMS<span>.</span></a>
        <a class="back" href="{{ route('home') }}">&larr; Back to home</a>
    </header>
    <main>
        <aside>
            <span class="eyebrow">ONLINE DONATION</span>
            @if($isSandbox)
                <span class="sandbox-pill">Billplz Sandbox Mode</span>
            @endif
            <div class="impact-badge" aria-hidden="true">
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                </svg>
            </div>
            <h1>Support children<br>in our care.</h1>
            <p>Every Malaysian Ringgit contribution goes toward school fees, clinic visits, and daily meals across our homes.</p>
            <ul class="impact-list">
                <li><span class="impact-dot"></span><span>FPX online banking and card checkout via Billplz</span></li>
                <li><span class="impact-dot"></span><span>Instant receipt number logged in our donation ledger</span></li>
            </ul>
            <span class="note">IOWRMS Direct Giving</span>
        </aside>
        <section aria-labelledby="donate-title">
            <span class="eyebrow">BILLPLZ CHECKOUT</span>
            <h2 id="donate-title">Make a donation</h2>
            <p class="intro">Choose an amount in RM and complete payment through Billplz.</p>

            @unless($isConfigured)
                <div class="setup-alert" role="status">
                    <strong>Billplz Sandbox setup needed:</strong> Add <code>BILLPLZ_API_KEY</code>, <code>BILLPLZ_COLLECTION_ID</code>, and <code>BILLPLZ_X_SIGNATURE_KEY</code> from your Billplz Sandbox account into <code>.env</code> to launch the checkout page.
                </div>
            @endunless

            @if(session('billplz_error'))
                <div class="error-alert" role="alert">{{ session('billplz_error') }}</div>
            @endif

            @if($errors->any())
                <div class="error-alert" role="alert">
                    <ul>
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('billplz.create') }}" id="billplz-donate-form">
                @csrf

                <div class="amount-presets" role="group" aria-label="Preset donation amounts">
                    <button type="button" class="preset-btn" data-amount="20">RM 20</button>
                    <button type="button" class="preset-btn active" data-amount="50">RM 50</button>
                    <button type="button" class="preset-btn" data-amount="100">RM 100</button>
                    <button type="button" class="preset-btn" data-amount="250">RM 250</button>
                </div>

                <label for="donate-amount">Amount (RM) <span>*</span></label>
                <input id="donate-amount" name="amount" type="number" min="1" max="100000" step="0.01" required value="{{ old('amount', '50.00') }}" placeholder="50.00">

                <label for="donate-orphanage">Beneficiary Orphanage <span>*</span></label>
                <select id="donate-orphanage" name="orphanage_id" class="form-control" required>
                    @forelse($orphanages as $home)
                        @php $homeId = (string) $home['Orphanage_Id']; @endphp
                        <option value="{{ $homeId }}" @selected((string) old('orphanage_id') === $homeId)>
                            {{ $home['Name'] ?? 'IOWRMS Home' }}@if(!empty($home['Address'])) ({{ $home['Address'] }})@endif
                        </option>
                    @empty
                        <option value="">No registered orphanages available</option>
                    @endforelse
                </select>

                <label for="donate-fund">Fund allocation <span>*</span></label>
                <select id="donate-fund" name="fund" required>
                    <option value="General Orphanage Welfare Fund" @selected(old('fund') === 'General Orphanage Welfare Fund')>General Orphanage Welfare Fund</option>
                    <option value="Medical & Pediatric Care Fund" @selected(old('fund') === 'Medical & Pediatric Care Fund')>Medical &amp; Pediatric Care Fund</option>
                    <option value="Education & Tuition Fund" @selected(old('fund') === 'Education & Tuition Fund')>Education &amp; Tuition Fund</option>
                    <option value="Daily Meals & Nutrition Fund" @selected(old('fund') === 'Daily Meals & Nutrition Fund')>Daily Meals &amp; Nutrition Fund</option>
                </select>

                <label for="donor-name">Full name <span>*</span></label>
                <input id="donor-name" name="name" type="text" maxlength="100" autocomplete="name" required value="{{ old('name') }}" placeholder="Your full name">

                <label for="donor-email">Email <span>*</span></label>
                <input id="donor-email" name="email" type="email" maxlength="100" autocomplete="email" required value="{{ old('email') }}" placeholder="you@example.com">

                <label for="donor-mobile">Mobile number (optional)</label>
                <input id="donor-mobile" name="mobile" type="tel" maxlength="20" autocomplete="tel" value="{{ old('mobile') }}" placeholder="e.g. +60123456789">

                <button type="submit" class="submit-btn" @disabled(!$isConfigured)>
                    <span>Proceed to Billplz Payment</span>
                    <span aria-hidden="true">&nearr;</span>
                </button>
            </form>
        </section>
    </main>
    <script>
        (function () {
            const amountInput = document.getElementById('donate-amount');
            const presetButtons = document.querySelectorAll('.preset-btn[data-amount]');
            if (!amountInput || !presetButtons.length) return;

            const syncActive = (val) => {
                presetButtons.forEach(btn => {
                    btn.classList.toggle('active', Number(btn.dataset.amount) === Number(val));
                });
            };

            presetButtons.forEach(btn => {
                btn.addEventListener('click', () => {
                    amountInput.value = Number(btn.dataset.amount).toFixed(2);
                    syncActive(btn.dataset.amount);
                });
            });

            amountInput.addEventListener('input', () => syncActive(amountInput.value));
            syncActive(amountInput.value);
        })();
    </script>
</body>
</html>
