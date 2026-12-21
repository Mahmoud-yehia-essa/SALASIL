@extends('admin.master_admin')
@section('admin')

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold header-title mb-0">
            <i class="bx bx-wrench text-warning me-2"></i>Maintenance Mode
        </h3>
    </div>
</div>

@php
    $apps = [
        'customer' => [
            'label' => 'Customer App',
            'icon' => 'bx-user',
            'active_count' => (($records['customer_ios']->is_maintenance ?? false) ? 1 : 0) + (($records['customer_android']->is_maintenance ?? false) ? 1 : 0),
        ],
        'driver' => [
            'label' => 'Driver App',
            'icon' => 'bxs-truck',
            'active_count' => (($records['driver_ios']->is_maintenance ?? false) ? 1 : 0) + (($records['driver_android']->is_maintenance ?? false) ? 1 : 0),
        ],
    ];
@endphp

<!-- App Switcher Tabs (Customer App vs Driver App) -->
<ul class="nav nav-pills mb-4 gap-2" id="maintenanceTabs" role="tablist">
    @foreach($apps as $appKey => $appMeta)
        <li class="nav-item" role="presentation">
            <button
                class="nav-link rounded-3 px-4 py-2 fw-bold d-flex align-items-center gap-2 {{ $activeTab === $appKey ? 'active bg-info text-dark shadow-sm' : 'bg-opacity-10 border border-secondary border-opacity-25' }}"
                id="tab-maint-{{ $appKey }}"
                data-bs-toggle="pill"
                data-bs-target="#pane-maint-{{ $appKey }}"
                type="button"
                role="tab"
            >
                <i class="bx {{ $appMeta['icon'] }} fs-5"></i>
                <span>{{ $appMeta['label'] }}</span>
                @if($appMeta['active_count'] > 0)
                    <span class="badge rounded-pill bg-danger text-white ms-1">{{ $appMeta['active_count'] }} Maintenance</span>
                @endif
            </button>
        </li>
    @endforeach
</ul>

<div class="tab-content" id="maintenanceTabsContent">
    @foreach(['customer', 'driver'] as $appKey)
        <div class="tab-pane fade {{ $activeTab === $appKey ? 'show active' : '' }}" id="pane-maint-{{ $appKey }}" role="tabpanel">
            <div class="row g-4">
                @foreach(['ios' => ['label' => 'iOS', 'icon' => 'bxl-apple', 'iconClass' => '', 'bg' => 'rgba(148, 163, 184, 0.14)', 'border' => 'rgba(148, 163, 184, 0.28)'], 'android' => ['label' => 'Android', 'icon' => 'bxl-android', 'iconClass' => 'text-success', 'bg' => 'rgba(34, 197, 94, 0.14)', 'border' => 'rgba(34, 197, 94, 0.28)']] as $platformKey => $pMeta)
                    @php
                        $item = $records[$appKey . '_' . $platformKey] ?? null;
                        $uid = $appKey . '_' . $platformKey;
                        $isMaintenance = (bool) ($item->is_maintenance ?? false);
                    @endphp

                    <div class="col-12 col-xl-6">
                        <form method="POST" action="{{ route('admin.app.maintenance.save') }}">
                            @csrf
                            <input type="hidden" name="app_type" value="{{ $appKey }}">
                            <input type="hidden" name="platform" value="{{ $platformKey }}">

                            <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                                <!-- Card Header: Platform + Emergency Maintenance Toggle -->
                                <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom border-secondary border-opacity-25">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: {{ $pMeta['bg'] }}; border: 1px solid {{ $pMeta['border'] }};">
                                            <i class="bx {{ $pMeta['icon'] }} {{ $pMeta['iconClass'] }}" style="font-size: 1.85rem;"></i>
                                        </div>
                                        <div>
                                            <h5 class="fw-bold mb-1">{{ $pMeta['label'] }}</h5>
                                            <span
                                                id="maint-badge-{{ $uid }}"
                                                class="badge rounded-pill px-2 py-1 {{ $isMaintenance ? 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' : 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' }}"
                                            >
                                                @if($isMaintenance)
                                                    <i class="bx bx-error-circle me-1"></i>Maintenance Mode
                                                @else
                                                    <i class="bx bx-check-circle me-1"></i>Online
                                                @endif
                                            </span>
                                        </div>
                                    </div>

                                    <div class="form-check form-switch m-0">
                                        <input
                                            class="form-check-input app-maint-toggle"
                                            type="checkbox"
                                            role="switch"
                                            id="maint_{{ $uid }}"
                                            name="is_maintenance"
                                            value="1"
                                            data-app="{{ $appKey }}"
                                            data-platform="{{ $platformKey }}"
                                            data-uid="{{ $uid }}"
                                            style="width: 3.2rem; height: 1.65rem; cursor: pointer;"
                                            {{ $isMaintenance ? 'checked' : '' }}
                                        >
                                    </div>
                                </div>

                                <!-- Optional Estimated Return -->
                                <div class="mb-3">
                                    <label class="form-label fw-semibold small">Estimated Return (Optional)</label>
                                    <input
                                        type="text"
                                        name="estimated_return"
                                        class="form-control rounded-3"
                                        value="{{ $item->estimated_return ?? '' }}"
                                        placeholder="e.g. 30 minutes / 15:00 KWT"
                                    >
                                </div>

                                <!-- Multilingual Title & Maintenance Message -->
                                <ul class="nav nav-tabs border-secondary border-opacity-25 mb-3" role="tablist">
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link active py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#maint-lang-en-{{ $uid }}" type="button" role="tab">English</button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#maint-lang-ar-{{ $uid }}" type="button" role="tab">Arabic</button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#maint-lang-ur-{{ $uid }}" type="button" role="tab">Urdu</button>
                                    </li>
                                </ul>

                                <div class="tab-content mb-3">
                                    <!-- English -->
                                    <div class="tab-pane fade show active" id="maint-lang-en-{{ $uid }}" role="tabpanel">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold">Maintenance Title (English)</label>
                                            <input type="text" name="title_en" class="form-control rounded-3" value="{{ $item->title_en ?? 'Under Scheduled Maintenance' }}">
                                        </div>
                                        <div>
                                            <label class="form-label small fw-semibold">Maintenance Message (English)</label>
                                            <textarea name="message_en" rows="3" class="form-control rounded-3">{{ $item->message_en ?? '' }}</textarea>
                                        </div>
                                    </div>

                                    <!-- Arabic -->
                                    <div class="tab-pane fade" id="maint-lang-ar-{{ $uid }}" role="tabpanel">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold">Maintenance Title (Arabic)</label>
                                            <input type="text" name="title_ar" dir="rtl" class="form-control rounded-3" value="{{ $item->title_ar ?? 'التطبيق تحت الصيانة حالياً' }}">
                                        </div>
                                        <div>
                                            <label class="form-label small fw-semibold">Maintenance Message (Arabic)</label>
                                            <textarea name="message_ar" dir="rtl" rows="3" class="form-control rounded-3">{{ $item->message_ar ?? '' }}</textarea>
                                        </div>
                                    </div>

                                    <!-- Urdu -->
                                    <div class="tab-pane fade" id="maint-lang-ur-{{ $uid }}" role="tabpanel">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold">Maintenance Title (Urdu)</label>
                                            <input type="text" name="title_ur" dir="rtl" class="form-control rounded-3" value="{{ $item->title_ur ?? 'ایپ فی الحال مرمت کے تحت ہے' }}">
                                        </div>
                                        <div>
                                            <label class="form-label small fw-semibold">Maintenance Message (Urdu)</label>
                                            <textarea name="message_ur" dir="rtl" rows="3" class="form-control rounded-3">{{ $item->message_ur ?? '' }}</textarea>
                                        </div>
                                    </div>
                                </div>

                                <!-- Save Button -->
                                <div class="d-flex justify-content-end mt-auto pt-2">
                                    <button type="submit" class="btn btn-info px-4 py-2 rounded-3 fw-bold text-dark shadow-sm">
                                        <i class="bx bx-save me-1"></i>Save {{ $pMeta['label'] }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    document.querySelectorAll('.app-maint-toggle').forEach(function (toggle) {
        toggle.addEventListener('change', function () {
            const uid = toggle.dataset.uid;
            const badge = document.getElementById('maint-badge-' + uid);
            const isMaint = toggle.checked;

            if (badge) {
                if (isMaint) {
                    badge.className = 'badge rounded-pill px-2 py-1 bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
                    badge.innerHTML = '<i class="bx bx-error-circle me-1"></i>Maintenance Mode';
                } else {
                    badge.className = 'badge rounded-pill px-2 py-1 bg-success bg-opacity-10 text-success border border-success border-opacity-25';
                    badge.innerHTML = '<i class="bx bx-check-circle me-1"></i>Online';
                }
            }

            fetch('{{ route("admin.app.maintenance.toggle.ajax") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    app_type: toggle.dataset.app,
                    platform: toggle.dataset.platform,
                    is_maintenance: isMaint ? 1 : 0,
                }),
            })
            .then(res => res.json())
            .then(data => {
                if (data.status && typeof toastr !== 'undefined') {
                    if (isMaint) {
                        toastr.warning(data.message);
                    } else {
                        toastr.success(data.message);
                    }
                }
            })
            .catch(() => {
                if (typeof toastr !== 'undefined') {
                    toastr.error('Could not save toggle. Please click Save.');
                }
            });
        });
    });
});
</script>

@endsection
