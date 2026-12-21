@extends('admin.master_admin')
@section('admin')

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold header-title mb-0">
            <i class="bx bx-cloud-download text-info me-2"></i>App Updates Management
        </h3>
    </div>
</div>

@php
    $apps = [
        'customer' => [
            'label' => 'Customer App',
            'icon' => 'bx-user',
            'active_count' => (($records['customer_ios']->is_active ?? false) ? 1 : 0) + (($records['customer_android']->is_active ?? false) ? 1 : 0),
        ],
        'driver' => [
            'label' => 'Driver App',
            'icon' => 'bxs-truck',
            'active_count' => (($records['driver_ios']->is_active ?? false) ? 1 : 0) + (($records['driver_android']->is_active ?? false) ? 1 : 0),
        ],
    ];
@endphp

<!-- App Switcher Tabs (Customer App vs Driver App) -->
<ul class="nav nav-pills mb-4 gap-2" id="appUpdateTabs" role="tablist">
    @foreach($apps as $appKey => $appMeta)
        <li class="nav-item" role="presentation">
            <button
                class="nav-link rounded-3 px-4 py-2 fw-bold d-flex align-items-center gap-2 {{ $activeTab === $appKey ? 'active bg-info text-dark shadow-sm' : 'bg-opacity-10 border border-secondary border-opacity-25' }}"
                id="tab-{{ $appKey }}"
                data-bs-toggle="pill"
                data-bs-target="#pane-{{ $appKey }}"
                type="button"
                role="tab"
            >
                <i class="bx {{ $appMeta['icon'] }} fs-5"></i>
                <span>{{ $appMeta['label'] }}</span>
                @if($appMeta['active_count'] > 0)
                    <span class="badge rounded-pill bg-success text-white ms-1">{{ $appMeta['active_count'] }} Active</span>
                @endif
            </button>
        </li>
    @endforeach
</ul>

<div class="tab-content" id="appUpdateTabsContent">
    @foreach(['customer', 'driver'] as $appKey)
        <div class="tab-pane fade {{ $activeTab === $appKey ? 'show active' : '' }}" id="pane-{{ $appKey }}" role="tabpanel">
            <div class="row g-4">
                @foreach(['ios' => ['label' => 'iOS', 'icon' => 'bxl-apple', 'iconClass' => '', 'bg' => 'rgba(148, 163, 184, 0.14)', 'border' => 'rgba(148, 163, 184, 0.28)', 'placeholder' => 'https://apps.apple.com/app/id...'], 'android' => ['label' => 'Android', 'icon' => 'bxl-android', 'iconClass' => 'text-success', 'bg' => 'rgba(34, 197, 94, 0.14)', 'border' => 'rgba(34, 197, 94, 0.28)', 'placeholder' => 'https://play.google.com/store/apps/details?id=...']] as $platformKey => $pMeta)
                    @php
                        $item = $records[$appKey . '_' . $platformKey] ?? null;
                        $uid = $appKey . '_' . $platformKey;
                        $isActive = (bool) ($item->is_active ?? false);
                        $isForce = (bool) ($item->is_force_update ?? false);
                    @endphp

                    <div class="col-12 col-xl-6">
                        <form method="POST" action="{{ route('admin.app.updates.save') }}">
                            @csrf
                            <input type="hidden" name="app_type" value="{{ $appKey }}">
                            <input type="hidden" name="platform" value="{{ $platformKey }}">

                            <div class="card border-0 shadow-sm rounded-4 p-4 h-100" style="background-color: var(--card-bg, #1e293b);">
                                <!-- Card Header: Platform + Enable Switch -->
                                <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom border-secondary border-opacity-25">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: {{ $pMeta['bg'] }}; border: 1px solid {{ $pMeta['border'] }};">
                                            <i class="bx {{ $pMeta['icon'] }} {{ $pMeta['iconClass'] }}" style="font-size: 1.85rem;"></i>
                                        </div>
                                        <div>
                                            <h5 class="fw-bold mb-1">{{ $pMeta['label'] }}</h5>
                                            <span
                                                id="status-badge-{{ $uid }}"
                                                class="badge rounded-pill px-2 py-1 {{ !$isActive ? 'bg-secondary bg-opacity-25 text-secondary' : ($isForce ? 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' : 'bg-success bg-opacity-10 text-success border border-success border-opacity-25') }}"
                                            >
                                                @if(!$isActive)
                                                    <i class="bx bx-pause-circle me-1"></i>Inactive
                                                @elseif($isForce)
                                                    <i class="bx bx-lock-alt me-1"></i>Active · Mandatory
                                                @else
                                                    <i class="bx bx-check-circle me-1"></i>Active · Optional
                                                @endif
                                            </span>
                                        </div>
                                    </div>

                                    <div class="form-check form-switch m-0">
                                        <input
                                            class="form-check-input app-update-active-toggle"
                                            type="checkbox"
                                            role="switch"
                                            id="active_{{ $uid }}"
                                            name="is_active"
                                            value="1"
                                            data-app="{{ $appKey }}"
                                            data-platform="{{ $platformKey }}"
                                            data-uid="{{ $uid }}"
                                            style="width: 3.2rem; height: 1.65rem; cursor: pointer;"
                                            {{ $isActive ? 'checked' : '' }}
                                        >
                                    </div>
                                </div>

                                <!-- Update Type (Optional vs Mandatory) -->
                                <div class="mb-3">
                                    <label class="form-label fw-semibold small mb-2">Update Mode</label>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <input
                                                type="radio"
                                                class="btn-check update-mode-radio"
                                                name="is_force_update"
                                                id="mode_optional_{{ $uid }}"
                                                value="0"
                                                data-uid="{{ $uid }}"
                                                {{ !$isForce ? 'checked' : '' }}
                                            >
                                            <label class="btn btn-outline-info w-100 rounded-3 py-2 fw-semibold" for="mode_optional_{{ $uid }}">
                                                <i class="bx bx-time-five me-1"></i>Optional (Later)
                                            </label>
                                        </div>
                                        <div class="col-6">
                                            <input
                                                type="radio"
                                                class="btn-check update-mode-radio"
                                                name="is_force_update"
                                                id="mode_force_{{ $uid }}"
                                                value="1"
                                                data-uid="{{ $uid }}"
                                                {{ $isForce ? 'checked' : '' }}
                                            >
                                            <label class="btn btn-outline-danger w-100 rounded-3 py-2 fw-semibold" for="mode_force_{{ $uid }}">
                                                <i class="bx bx-lock-alt me-1"></i>Mandatory (Force)
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- Version & Store URL -->
                                <div class="row g-3 mb-3">
                                    <div class="col-md-5">
                                        <label class="form-label fw-semibold small">Latest Version <span class="text-danger">*</span></label>
                                        <input
                                            type="text"
                                            name="latest_version"
                                            class="form-control rounded-3"
                                            value="{{ $item->latest_version ?? '1.0.0' }}"
                                            placeholder="1.0.1"
                                            required
                                        >
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label fw-semibold small">Store URL</label>
                                        <input
                                            type="url"
                                            name="store_url"
                                            class="form-control rounded-3"
                                            value="{{ $item->store_url ?? '' }}"
                                            placeholder="{{ $pMeta['placeholder'] }}"
                                        >
                                    </div>
                                </div>

                                <!-- Multilingual Title & Description -->
                                <ul class="nav nav-tabs border-secondary border-opacity-25 mb-3" role="tablist">
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link active py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#lang-en-{{ $uid }}" type="button" role="tab">English</button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#lang-ar-{{ $uid }}" type="button" role="tab">Arabic</button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#lang-ur-{{ $uid }}" type="button" role="tab">Urdu</button>
                                    </li>
                                </ul>

                                <div class="tab-content mb-3">
                                    <!-- English -->
                                    <div class="tab-pane fade show active" id="lang-en-{{ $uid }}" role="tabpanel">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold">Update Title (English)</label>
                                            <input type="text" name="title_en" class="form-control rounded-3" value="{{ $item->title_en ?? 'New Update Available' }}" placeholder="New Update Available">
                                        </div>
                                        <div>
                                            <label class="form-label small fw-semibold">Update Description (English)</label>
                                            <textarea name="description_en" rows="3" class="form-control rounded-3" placeholder="What's new in this update...">{{ $item->description_en ?? '' }}</textarea>
                                        </div>
                                    </div>

                                    <!-- Arabic -->
                                    <div class="tab-pane fade" id="lang-ar-{{ $uid }}" role="tabpanel">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold">Update Title (Arabic)</label>
                                            <input type="text" name="title_ar" dir="rtl" class="form-control rounded-3" value="{{ $item->title_ar ?? 'يتوفر تحديث جديد' }}" placeholder="Enter Arabic update title">
                                        </div>
                                        <div>
                                            <label class="form-label small fw-semibold">Update Description (Arabic)</label>
                                            <textarea name="description_ar" dir="rtl" rows="3" class="form-control rounded-3" placeholder="Enter Arabic update description...">{{ $item->description_ar ?? '' }}</textarea>
                                        </div>
                                    </div>

                                    <!-- Urdu -->
                                    <div class="tab-pane fade" id="lang-ur-{{ $uid }}" role="tabpanel">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold">Update Title (Urdu)</label>
                                            <input type="text" name="title_ur" dir="rtl" class="form-control rounded-3" value="{{ $item->title_ur ?? 'نیا اپ ڈیٹ دستیاب ہے' }}" placeholder="Enter Urdu update title">
                                        </div>
                                        <div>
                                            <label class="form-label small fw-semibold">Update Description (Urdu)</label>
                                            <textarea name="description_ur" dir="rtl" rows="3" class="form-control rounded-3" placeholder="Enter Urdu update description...">{{ $item->description_ur ?? '' }}</textarea>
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

    function refreshBadge(uid) {
        const activeEl = document.getElementById('active_' + uid);
        const forceEl = document.getElementById('mode_force_' + uid);
        const badge = document.getElementById('status-badge-' + uid);
        if (!activeEl || !badge) return;

        const isActive = activeEl.checked;
        const isForce = forceEl ? forceEl.checked : false;

        if (!isActive) {
            badge.className = 'badge rounded-pill px-2 py-1 bg-secondary bg-opacity-25 text-secondary';
            badge.innerHTML = '<i class="bx bx-pause-circle me-1"></i>Inactive';
        } else if (isForce) {
            badge.className = 'badge rounded-pill px-2 py-1 bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
            badge.innerHTML = '<i class="bx bx-lock-alt me-1"></i>Active · Mandatory';
        } else {
            badge.className = 'badge rounded-pill px-2 py-1 bg-success bg-opacity-10 text-success border border-success border-opacity-25';
            badge.innerHTML = '<i class="bx bx-check-circle me-1"></i>Active · Optional';
        }
    }

    document.querySelectorAll('.update-mode-radio').forEach(function (radio) {
        radio.addEventListener('change', function () {
            refreshBadge(radio.dataset.uid);
        });
    });

    document.querySelectorAll('.app-update-active-toggle').forEach(function (toggle) {
        toggle.addEventListener('change', function () {
            const uid = toggle.dataset.uid;
            refreshBadge(uid);

            fetch('{{ route("admin.app.updates.toggle.ajax") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    app_type: toggle.dataset.app,
                    platform: toggle.dataset.platform,
                    is_active: toggle.checked ? 1 : 0,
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
                    toastr.error('Could not save toggle. Please click Save.');
                }
            });
        });
    });
});
</script>

@endsection
