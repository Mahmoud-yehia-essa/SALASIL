@extends('admin.master_admin')
@section('admin')

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold header-title mb-0">
            <i class="bx bx-credit-card-front text-info me-2"></i>Payment Controls
        </h3>
    </div>
</div>

<div class="row">
    <div class="col-12 col-xl-9 mx-auto">

        <form method="POST" action="{{ route('admin.payment.controls.update') }}">
            @csrf

            <div class="row g-4 mb-4">
                <!-- iOS Card -->
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(148, 163, 184, 0.14); border: 1px solid rgba(148, 163, 184, 0.28);">
                                    <i class="bx bxl-apple" style="font-size: 1.85rem;"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0">iOS</h5>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0">
                                <input
                                    class="form-check-input payment-platform-toggle"
                                    type="checkbox"
                                    role="switch"
                                    id="toggleIos"
                                    name="enable_online_payments_ios"
                                    value="1"
                                    data-platform="ios"
                                    style="width: 3.4rem; height: 1.75rem; cursor: pointer;"
                                    {{ $settings['enable_online_payments_ios'] ? 'checked' : '' }}
                                >
                            </div>
                        </div>

                        <div>
                            <span id="badge-ios" class="badge rounded-pill px-3 py-2 {{ $settings['enable_online_payments_ios'] ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' }}">
                                <i class="bx {{ $settings['enable_online_payments_ios'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1"></i>
                                <span id="badge-text-ios">
                                    {{ $settings['enable_online_payments_ios'] ? 'Enabled' : 'Disabled' }}
                                </span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Android Card -->
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(34, 197, 94, 0.14); border: 1px solid rgba(34, 197, 94, 0.28);">
                                    <i class="bx bxl-android text-success" style="font-size: 1.85rem;"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0">Android</h5>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0">
                                <input
                                    class="form-check-input payment-platform-toggle"
                                    type="checkbox"
                                    role="switch"
                                    id="toggleAndroid"
                                    name="enable_online_payments_android"
                                    value="1"
                                    data-platform="android"
                                    style="width: 3.4rem; height: 1.75rem; cursor: pointer;"
                                    {{ $settings['enable_online_payments_android'] ? 'checked' : '' }}
                                >
                            </div>
                        </div>

                        <div>
                            <span id="badge-android" class="badge rounded-pill px-3 py-2 {{ $settings['enable_online_payments_android'] ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' }}">
                                <i class="bx {{ $settings['enable_online_payments_android'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1"></i>
                                <span id="badge-text-android">
                                    {{ $settings['enable_online_payments_android'] ? 'Enabled' : 'Disabled' }}
                                </span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Save Button -->
            <div class="d-flex justify-content-end gap-2">
                <button type="submit" class="btn btn-info px-4 py-2 rounded-3 fw-bold text-dark shadow-sm">
                    <i class="bx bx-save me-1"></i>Save
                </button>
            </div>
        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggles = document.querySelectorAll('.payment-platform-toggle');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    toggles.forEach(function (el) {
        el.addEventListener('change', function () {
            const platform = el.dataset.platform;
            const enabled = el.checked;
            const badge = document.getElementById('badge-' + platform);
            const badgeText = document.getElementById('badge-text-' + platform);
            const badgeIcon = badge ? badge.querySelector('i') : null;

            if (badge && badgeText) {
                if (enabled) {
                    badge.className = 'badge rounded-pill px-3 py-2 bg-success bg-opacity-10 text-success border border-success border-opacity-25';
                    badgeText.textContent = 'Enabled';
                    if (badgeIcon) badgeIcon.className = 'bx bx-check-circle me-1';
                } else {
                    badge.className = 'badge rounded-pill px-3 py-2 bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
                    badgeText.textContent = 'Disabled';
                    if (badgeIcon) badgeIcon.className = 'bx bx-x-circle me-1';
                }
            }

            fetch('{{ route("admin.payment.controls.toggle.ajax") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    platform: platform,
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
});
</script>

@endsection
