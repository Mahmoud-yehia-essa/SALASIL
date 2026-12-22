@extends('admin.master_admin')
@section('admin')

<!-- Page Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold header-title mb-1">
            <i class="bx bx-credit-card-front text-info me-2"></i>Payment & Store Review Controls
        </h3>
        <p class="text-muted small mb-0">
            Remotely control all payment methods (KNET, Visa/Mastercard, Apple Pay, Wallet Top-Up, Pay to Driver) and Driver Wallet/Withdrawals across iOS & Android without publishing a new store build.
        </p>
    </div>

    <!-- 1-Click Presets -->
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-warning btn-sm px-3 py-2 rounded-3 fw-bold text-dark shadow-sm preset-action-btn" data-preset="store_review">
            <i class="bx bx-shield-quarter me-1"></i>1-Click: Store Review Mode (Apple & Google)
        </button>
        <button type="button" class="btn btn-success btn-sm px-3 py-2 rounded-3 fw-bold text-white shadow-sm preset-action-btn" data-preset="live_production">
            <i class="bx bx-check-shield me-1"></i>1-Click: Restore All Live Payments
        </button>
    </div>
</div>

<div class="row">
    <div class="col-12 col-xl-10 mx-auto">

        <form method="POST" action="{{ route('admin.payment.controls.update') }}">
            @csrf

            <!-- SECTION 1: CUSTOMER APP MASTER PLATFORM SWITCHES -->
            <div class="mb-3">
                <h5 class="fw-bold mb-1">
                    <i class="bx bx-mobile-alt text-info me-1"></i>1. Customer App — Online Payment Methods (Master Switch per OS)
                </h5>
                <p class="text-muted small mb-0">
                    One unified switch per platform to show or hide <strong>all</strong> external payment methods together (KNET, Visa/Mastercard, Apple Pay, Add Card, Online Wallet Top-Up, Pay to Driver quick card, and payment gateway mentions in FAQs & Terms).
                </p>
            </div>

            <div class="row g-4 mb-4">
                <!-- iOS Master Switch -->
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(148, 163, 184, 0.14); border: 1px solid rgba(148, 163, 184, 0.28);">
                                    <i class="bx bxl-apple" style="font-size: 1.85rem;"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0">iOS (App Store)</h5>
                                    <small class="text-muted">KNET · Visa · Apple Pay · Top-Up</small>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0">
                                <input
                                    class="form-check-input payment-control-toggle"
                                    type="checkbox"
                                    role="switch"
                                    id="toggle_enable_online_payments_ios"
                                    name="enable_online_payments_ios"
                                    value="1"
                                    data-key="enable_online_payments_ios"
                                    style="width: 3.4rem; height: 1.75rem; cursor: pointer;"
                                    {{ $settings['enable_online_payments_ios'] ? 'checked' : '' }}
                                >
                            </div>
                        </div>

                        <div>
                            <span id="badge-enable_online_payments_ios" class="badge rounded-pill px-3 py-2 {{ $settings['enable_online_payments_ios'] ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' }}">
                                <i class="bx {{ $settings['enable_online_payments_ios'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1"></i>
                                <span id="badge-text-enable_online_payments_ios">
                                    {{ $settings['enable_online_payments_ios'] ? 'Enabled (Visible)' : 'Disabled (Hidden for Review)' }}
                                </span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Android Master Switch -->
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(34, 197, 94, 0.14); border: 1px solid rgba(34, 197, 94, 0.28);">
                                    <i class="bx bxl-android text-success" style="font-size: 1.85rem;"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0">Android (Google Play)</h5>
                                    <small class="text-muted">KNET · Visa · Top-Up</small>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0">
                                <input
                                    class="form-check-input payment-control-toggle"
                                    type="checkbox"
                                    role="switch"
                                    id="toggle_enable_online_payments_android"
                                    name="enable_online_payments_android"
                                    value="1"
                                    data-key="enable_online_payments_android"
                                    style="width: 3.4rem; height: 1.75rem; cursor: pointer;"
                                    {{ $settings['enable_online_payments_android'] ? 'checked' : '' }}
                                >
                            </div>
                        </div>

                        <div>
                            <span id="badge-enable_online_payments_android" class="badge rounded-pill px-3 py-2 {{ $settings['enable_online_payments_android'] ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' }}">
                                <i class="bx {{ $settings['enable_online_payments_android'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1"></i>
                                <span id="badge-text-enable_online_payments_android">
                                    {{ $settings['enable_online_payments_android'] ? 'Enabled (Visible)' : 'Disabled (Hidden for Review)' }}
                                </span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: STORE REVIEW ZERO-BALANCE BOOKING FALLBACK -->
            <div class="mb-3 mt-4">
                <h5 class="fw-bold mb-1">
                    <i class="bx bx-receipt text-warning me-1"></i>2. Customer App — Store Review Booking Mode (Zero-Balance Admin Settlement)
                </h5>
                <p class="text-muted small mb-0">
                    When enabled, if an Apple or Google reviewer tests booking with a new account whose wallet balance is <code>0.000 KWD</code>, they can seamlessly complete the order under <strong>Admin Billing / Settlement (تسوية وفوترة مع الإدارة)</strong> without getting blocked.
                </p>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-12">
                    <div class="card border-0 shadow-sm rounded-4 p-4" style="background-color: var(--card-bg, #1e293b);">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(245, 158, 11, 0.14); border: 1px solid rgba(245, 158, 11, 0.28);">
                                    <i class="bx bx-check-double text-warning" style="font-size: 1.75rem;"></i>
                                </div>
                                <div>
                                    <h6 class="fw-bold mb-1">Allow Order Completion via Admin Settlement When Wallet Balance is Zero</h6>
                                    <small class="text-muted d-block">Turn <strong>ON</strong> during Apple/Google store review so reviewers can test full booking flows without wallet top-up. Turn <strong>OFF</strong> after approval.</small>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-3">
                                <span id="badge-allow_review_settlement_booking" class="badge rounded-pill px-3 py-2 {{ $settings['allow_review_settlement_booking'] ? 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25' }}">
                                    <i class="bx {{ $settings['allow_review_settlement_booking'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1"></i>
                                    <span id="badge-text-allow_review_settlement_booking">
                                        {{ $settings['allow_review_settlement_booking'] ? 'Review Settlement Active' : 'Disabled (Strict Wallet Balance)' }}
                                    </span>
                                </span>

                                <div class="form-check form-switch m-0">
                                    <input
                                        class="form-check-input payment-control-toggle"
                                        type="checkbox"
                                        role="switch"
                                        id="toggle_allow_review_settlement_booking"
                                        name="allow_review_settlement_booking"
                                        value="1"
                                        data-key="allow_review_settlement_booking"
                                        data-review-style="1"
                                        style="width: 3.4rem; height: 1.75rem; cursor: pointer;"
                                        {{ $settings['allow_review_settlement_booking'] ? 'checked' : '' }}
                                    >
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 3: DRIVER APP FINANCIAL CONTROLS -->
            <div class="mb-3 mt-4">
                <h5 class="fw-bold mb-1">
                    <i class="bx bxs-truck text-primary me-1"></i>3. Driver App — Bank Withdrawal & Wallet / Earnings Controls
                </h5>
                <p class="text-muted small mb-0">
                    Two independent switches to control financial features in the Salasil Driver App during store review.
                </p>
            </div>

            <div class="row g-4 mb-4">
                <!-- Driver Switch 1: Withdraw to Bank (IBAN) -->
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(59, 130, 246, 0.14); border: 1px solid rgba(59, 130, 246, 0.28);">
                                    <i class="bx bxs-bank text-primary" style="font-size: 1.7rem;"></i>
                                </div>
                                <div>
                                    <h6 class="fw-bold mb-0">Withdraw Earnings to Bank (IBAN)</h6>
                                    <small class="text-muted">Show/Hide IBAN bank withdrawal button & sheet</small>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0">
                                <input
                                    class="form-check-input payment-control-toggle"
                                    type="checkbox"
                                    role="switch"
                                    id="toggle_enable_driver_bank_withdrawal"
                                    name="enable_driver_bank_withdrawal"
                                    value="1"
                                    data-key="enable_driver_bank_withdrawal"
                                    style="width: 3.4rem; height: 1.75rem; cursor: pointer;"
                                    {{ $settings['enable_driver_bank_withdrawal'] ? 'checked' : '' }}
                                >
                            </div>
                        </div>

                        <div>
                            <span id="badge-enable_driver_bank_withdrawal" class="badge rounded-pill px-3 py-2 {{ $settings['enable_driver_bank_withdrawal'] ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' }}">
                                <i class="bx {{ $settings['enable_driver_bank_withdrawal'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1"></i>
                                <span id="badge-text-enable_driver_bank_withdrawal">
                                    {{ $settings['enable_driver_bank_withdrawal'] ? 'Enabled (Visible)' : 'Disabled (Hidden for Review)' }}
                                </span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Driver Switch 2: Entire Wallet & Earnings Section -->
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(16, 185, 129, 0.14); border: 1px solid rgba(16, 185, 129, 0.28);">
                                    <i class="bx bx-wallet text-success" style="font-size: 1.7rem;"></i>
                                </div>
                                <div>
                                    <h6 class="fw-bold mb-0">Driver Wallet & Earnings Section</h6>
                                    <small class="text-muted">Show/Hide entire Earnings card, menu & payouts</small>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0">
                                <input
                                    class="form-check-input payment-control-toggle"
                                    type="checkbox"
                                    role="switch"
                                    id="toggle_enable_driver_earnings_wallet"
                                    name="enable_driver_earnings_wallet"
                                    value="1"
                                    data-key="enable_driver_earnings_wallet"
                                    style="width: 3.4rem; height: 1.75rem; cursor: pointer;"
                                    {{ $settings['enable_driver_earnings_wallet'] ? 'checked' : '' }}
                                >
                            </div>
                        </div>

                        <div>
                            <span id="badge-enable_driver_earnings_wallet" class="badge rounded-pill px-3 py-2 {{ $settings['enable_driver_earnings_wallet'] ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' }}">
                                <i class="bx {{ $settings['enable_driver_earnings_wallet'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1"></i>
                                <span id="badge-text-enable_driver_earnings_wallet">
                                    {{ $settings['enable_driver_earnings_wallet'] ? 'Enabled (Visible)' : 'Disabled (Hidden for Review)' }}
                                </span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Save Button -->
            <div class="d-flex justify-content-end gap-2 mt-2">
                <button type="submit" class="btn btn-info px-4 py-2 rounded-3 fw-bold text-dark shadow-sm">
                    <i class="bx bx-save me-1"></i>Save All Changes
                </button>
            </div>
        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    const ajaxUrl = '{{ route("admin.payment.controls.toggle.ajax") }}';

    function updateBadgeUi(key, enabled) {
        const badge = document.getElementById('badge-' + key);
        const badgeText = document.getElementById('badge-text-' + key);
        const badgeIcon = badge ? badge.querySelector('i') : null;
        if (!badge || !badgeText) return;

        if (key === 'allow_review_settlement_booking') {
            badge.className = enabled
                ? 'badge rounded-pill px-3 py-2 bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25'
                : 'badge rounded-pill px-3 py-2 bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25';
            badgeText.textContent = enabled ? 'Review Settlement Active' : 'Disabled (Strict Wallet Balance)';
            if (badgeIcon) badgeIcon.className = enabled ? 'bx bx-check-circle me-1' : 'bx bx-x-circle me-1';
            return;
        }

        badge.className = enabled
            ? 'badge rounded-pill px-3 py-2 bg-success bg-opacity-10 text-success border border-success border-opacity-25'
            : 'badge rounded-pill px-3 py-2 bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
        badgeText.textContent = enabled ? 'Enabled (Visible)' : 'Disabled (Hidden for Review)';
        if (badgeIcon) badgeIcon.className = enabled ? 'bx bx-check-circle me-1' : 'bx bx-x-circle me-1';
    }

    document.querySelectorAll('.payment-control-toggle').forEach(function (el) {
        el.addEventListener('change', function () {
            const key = el.dataset.key;
            const enabled = el.checked;
            updateBadgeUi(key, enabled);

            fetch(ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    key: key,
                    enabled: enabled ? 1 : 0,
                }),
            })
            .then(res => res.json())
            .then(data => {
                if (data.status && typeof toastr !== 'undefined') {
                    toastr.success(data.message);
                }
            })
            .catch(() => {
                if (typeof toastr !== 'undefined') {
                    toastr.error('Failed to update setting.');
                }
            });
        });
    });

    document.querySelectorAll('.preset-action-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const preset = btn.dataset.preset;
            btn.disabled = true;

            fetch(ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ preset: preset }),
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                if (data.status && data.settings) {
                    Object.keys(data.settings).forEach(function (k) {
                        const val = !!data.settings[k];
                        const input = document.getElementById('toggle_' + k);
                        if (input) input.checked = val;
                        updateBadgeUi(k, val);
                    });
                    if (typeof toastr !== 'undefined') {
                        toastr.success(data.message);
                    }
                }
            })
            .catch(() => {
                btn.disabled = false;
                if (typeof toastr !== 'undefined') {
                    toastr.error('Failed to apply preset.');
                }
            });
        });
    });
});
</script>

@endsection
