@extends('admin.master_admin')
@section('admin')

<style>
.push-card {
    background: linear-gradient(135deg, rgba(30,41,59,0.95) 0%, rgba(15,23,42,0.98) 100%);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 18px;
    padding: 24px;
    box-shadow: 0 16px 40px rgba(0,0,0,0.28);
}
.push-kpi {
    background: linear-gradient(135deg, rgba(30,41,59,0.9) 0%, rgba(15,23,42,0.95) 100%);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 16px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 14px;
}
.push-kpi-icon {
    width: 48px; height: 48px;
    border-radius: 13px;
    display: flex; align-items: center; justify-content: center;
    font-size: 24px; color: #fff; flex-shrink: 0;
}
.push-kpi-icon.c1 { background: linear-gradient(135deg, #06B6D4, #38BDF8); }
.push-kpi-icon.c2 { background: linear-gradient(135deg, #10B981, #34D399); }
.push-kpi-icon.c3 { background: linear-gradient(135deg, #3B82F6, #60A5FA); }
.push-kpi-icon.c4 { background: linear-gradient(135deg, #F59E0B, #FBBF24); color: #0F172A; }

.push-card .form-label { font-size: 0.82rem; font-weight: 700; color: #CBD5E1; margin-bottom: 6px; }
.push-card .form-control,
.push-card .form-select {
    background: rgba(255,255,255,0.05) !important;
    border: 1px solid rgba(255,255,255,0.12) !important;
    color: #F8FAFC !important;
    border-radius: 12px !important;
    padding: 10px 14px !important;
}
.push-card .form-select option { background: #1E293B; color: #F8FAFC; }

.push-table { width: 100%; color: #CBD5E1; }
.push-table thead th {
    background: rgba(15,23,42,0.85);
    color: #94A3B8;
    font-size: 0.74rem;
    font-weight: 700;
    text-transform: uppercase;
    padding: 13px 16px;
    border-bottom: 1px solid rgba(255,255,255,0.08);
}
.push-table tbody td {
    padding: 14px 16px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
    vertical-align: middle;
}

/* Light Mode Overrides */
html.light-theme .push-card,
html.light-theme .push-kpi {
    background: #FFFFFF !important;
    border-color: #E2E8F0 !important;
    box-shadow: 0 8px 25px rgba(0,0,0,0.04) !important;
}
html.light-theme .push-card .form-label { color: #334155 !important; }
html.light-theme .push-card .form-control,
html.light-theme .push-card .form-select {
    background: #F8FAFC !important;
    border-color: #CBD5E1 !important;
    color: #0F172A !important;
}
html.light-theme .push-card .form-select option { background: #FFFFFF !important; color: #0F172A !important; }
html.light-theme .push-table { color: #334155 !important; }
html.light-theme .push-table thead th { background: #F8FAFC !important; color: #475569 !important; border-bottom-color: #E2E8F0 !important; }
html.light-theme .push-table tbody td { border-bottom-color: #F1F5F9 !important; }
</style>

{{-- Header --}}
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold mb-1 header-title">
            <i class="bx bx-bell-plus text-info me-2"></i>Push Notifications Center (Firebase FCM)
        </h3>
        <p class="text-muted mb-0 small">
            Send real-time external Push Notifications + App Icon Badge counts to Customer &amp; Driver mobile apps (Android &amp; iOS).
        </p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        @if($fcmStatus['configured'])
            <span class="badge bg-success bg-opacity-20 text-success border border-success border-opacity-40 rounded-pill px-3 py-2 fw-semibold">
                <i class="bx bx-check-circle me-1"></i>Firebase Connected: {{ $fcmStatus['project_id'] }}
            </span>
        @else
            <span class="badge bg-danger bg-opacity-20 text-danger border border-danger border-opacity-40 rounded-pill px-3 py-2 fw-semibold">
                <i class="bx bx-error-circle me-1"></i>Firebase Key Missing on Server
            </span>
        @endif
        <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-3 fw-semibold" data-bs-toggle="collapse" data-bs-target="#fcmCredentialsCollapse">
            <i class="bx bx-key me-1"></i> {{ $fcmStatus['configured'] ? 'Update Firebase Key' : 'Upload Firebase Key' }}
        </button>
        <button type="button" id="btnTestFcmConn" class="btn btn-sm btn-outline-info rounded-pill px-3 fw-semibold">
            <i class="bx bx-wifi me-1"></i> Test FCM Connection
        </button>
    </div>
</div>

{{-- Firebase Service Account Credentials Upload Panel (cPanel Git ignores storage/app/firebase/) --}}
<div class="collapse {{ !$fcmStatus['configured'] ? 'show' : '' }} mb-4" id="fcmCredentialsCollapse">
    <div class="push-card border-warning border-opacity-50">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
                <h6 class="fw-bold mb-1 text-warning">
                    <i class="bx bx-shield-quarter me-1"></i>Firebase Service Account JSON Configuration
                </h6>
                <p class="small text-muted mb-0">
                    Because private keys are excluded from Git (<code>storage/app/firebase/</code>), upload your Firebase Service Account <code>.json</code> file once on the live server to activate external FCM HTTP v1 pushes.
                </p>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.push.notifications.credentials.upload') }}" enctype="multipart/form-data">
            @csrf
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label">Service Account JSON File (<code>firebase-credentials.json</code>)</label>
                    <input type="file" name="credentials_file" accept=".json,application/json" class="form-control">
                </div>
                <div class="col-md-5">
                    <label class="form-label">Or Paste JSON Content Directly</label>
                    <input type="text" name="credentials_json" class="form-control" placeholder='{"type":"service_account","project_id":"salasil-logistics",...}'>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-warning fw-bold w-100 rounded-3 py-2 text-dark">
                        <i class="bx bx-upload me-1"></i> Save &amp; Verify
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- KPIs --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="push-kpi">
            <div class="push-kpi-icon c1"><i class="bx bx-send"></i></div>
            <div>
                <div class="small text-muted fw-bold text-uppercase">Sent Campaigns</div>
                <div class="fs-4 fw-bold">{{ $stats['total_campaigns'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="push-kpi">
            <div class="push-kpi-icon c2"><i class="bx bx-devices"></i></div>
            <div>
                <div class="small text-muted fw-bold text-uppercase">Registered Devices</div>
                <div class="fs-4 fw-bold">{{ $stats['active_devices'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="push-kpi">
            <div class="push-kpi-icon c3"><i class="bx bx-user-check"></i></div>
            <div>
                <div class="small text-muted fw-bold text-uppercase">Customers Ready</div>
                <div class="fs-4 fw-bold">{{ $stats['customers_with_push'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="push-kpi">
            <div class="push-kpi-icon c4"><i class="bx bxs-truck"></i></div>
            <div>
                <div class="small text-muted fw-bold text-uppercase">Drivers Ready</div>
                <div class="fs-4 fw-bold">{{ $stats['drivers_with_push'] }}</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    {{-- Compose & Send Form --}}
    <div class="col-lg-5">
        <div class="push-card">
            <h5 class="fw-bold mb-3 d-flex align-items-center gap-2">
                <i class="bx bx-paper-plane text-info"></i> Send New Push Notification
            </h5>

            <form method="POST" action="{{ route('admin.push.notifications.send') }}">
                @csrf

                <div class="mb-3">
                    <label class="form-label">Target Audience <span class="text-danger">*</span></label>
                    <select name="target_audience" id="targetAudienceSelect" class="form-select" required>
                        <option value="all">All Users (Customers + Drivers)</option>
                        <option value="customers">All Customers Only</option>
                        <option value="drivers">All Drivers Only</option>
                        <option value="specific">Specific User (Customer or Driver)</option>
                    </select>
                </div>

                <div class="mb-3 d-none" id="specificUserWrap">
                    <label class="form-label">Select Recipient <span class="text-danger">*</span></label>
                    <select name="target_user_id" id="targetUserSelect" class="form-select">
                        <option value="">-- Choose User --</option>
                        @foreach($users as $u)
                            @php
                                $roleLabel = $u->role === 'driver' ? 'Driver' : ($u->role === 'company_customer' ? 'Company' : 'Customer');
                                $pushFlag  = $u->has_push_token ? '[Push Ready]' : '[Bell Only]';
                            @endphp
                            <option value="{{ $u->id }}">
                                {{ $u->client_code ? $u->client_code . ' · ' : '' }}{{ trim($u->fname . ' ' . $u->lname) }} ({{ $roleLabel }}) {{ $pushFlag }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Category / Type</label>
                        <select name="type" class="form-select">
                            <option value="system">System Announcement</option>
                            <option value="promo">Offer / Promotion</option>
                            <option value="order">Order / Trip Update</option>
                            <option value="payment">Wallet / Payment</option>
                            <option value="document">Document Request</option>
                            <option value="support">Support Message</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Tap Destination (Deep Link)</label>
                        <select name="action_route" class="form-select">
                            <option value="/notifications_screen">Notifications Screen</option>
                            <option value="/home_screen">Home Screen</option>
                            <option value="/orders_screen">Orders / Trips Screen</option>
                            <option value="/driver_trip_requests_screen">Driver Trip Requests</option>
                            <option value="/profile_screen">Profile &amp; Wallet</option>
                        </select>
                    </div>
                </div>

                {{-- Language Tabs --}}
                <ul class="nav nav-tabs border-secondary border-opacity-25 mb-3" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#pushLangEn" type="button">English *</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#pushLangAr" type="button">Arabic (Optional)</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#pushLangUr" type="button">Urdu (Optional)</button>
                    </li>
                </ul>

                <div class="tab-content mb-3">
                    <div class="tab-pane fade show active" id="pushLangEn">
                        <div class="mb-2">
                            <label class="form-label">Title (English) <span class="text-danger">*</span></label>
                            <input type="text" name="title_en" class="form-control" placeholder="e.g. New Scheduled Trips Available!" value="{{ old('title_en') }}" required>
                        </div>
                        <div>
                            <label class="form-label">Message Body (English) <span class="text-danger">*</span></label>
                            <textarea name="body_en" rows="3" class="form-control" placeholder="Write the notification message..." required>{{ old('body_en') }}</textarea>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="pushLangAr">
                        <div class="mb-2">
                            <label class="form-label">Title (Arabic)</label>
                            <input type="text" name="title_ar" dir="rtl" class="form-control" placeholder="Leave empty for automatic translation" value="{{ old('title_ar') }}">
                        </div>
                        <div>
                            <label class="form-label">Message Body (Arabic)</label>
                            <textarea name="body_ar" dir="rtl" rows="3" class="form-control" placeholder="Leave empty for automatic translation">{{ old('body_ar') }}</textarea>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="pushLangUr">
                        <div class="mb-2">
                            <label class="form-label">Title (Urdu)</label>
                            <input type="text" name="title_ur" dir="rtl" class="form-control" placeholder="Leave empty for automatic translation" value="{{ old('title_ur') }}">
                        </div>
                        <div>
                            <label class="form-label">Message Body (Urdu)</label>
                            <textarea name="body_ur" dir="rtl" rows="3" class="form-control" placeholder="Leave empty for automatic translation">{{ old('body_ur') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="form-check form-switch mb-4">
                    <input class="form-check-input" type="checkbox" name="save_to_bell" value="1" id="saveToBellCheck" checked>
                    <label class="form-check-label small fw-semibold" for="saveToBellCheck">
                        Also save in user's in-app Bell Notifications &amp; increment external App Badge count
                    </label>
                </div>

                <button type="submit" class="btn btn-info text-white fw-bold w-100 py-2 rounded-pill shadow-sm">
                    <i class="bx bx-send me-1"></i> Send Push Notification Now
                </button>
            </form>
        </div>
    </div>

    {{-- History Table --}}
    <div class="col-lg-7">
        <div class="push-card p-0 overflow-hidden">
            <div class="px-4 py-3 border-bottom border-secondary border-opacity-25 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0"><i class="bx bx-history text-info me-2"></i>Recent Push History</h5>
                <span class="badge bg-info bg-opacity-20 text-info rounded-pill px-3">{{ count($logs) }} Records</span>
            </div>

            <div class="table-responsive">
                <table class="push-table">
                    <thead>
                        <tr>
                            <th>Notification</th>
                            <th>Audience</th>
                            <th>Delivery</th>
                            <th>Date</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td>
                                    <div class="fw-bold">{{ $log->title_en }}</div>
                                    <div class="small text-muted text-truncate" style="max-width: 240px;" title="{{ $log->body_en }}">{{ $log->body_en }}</div>
                                    <span class="badge bg-secondary bg-opacity-25 text-info rounded-pill mt-1" style="font-size:0.7rem;">{{ ucfirst($log->type) }}</span>
                                    @if($log->saved_to_bell)
                                        <span class="badge bg-primary bg-opacity-20 text-primary rounded-pill mt-1" style="font-size:0.7rem;">Bell + Push</span>
                                    @else
                                        <span class="badge bg-warning bg-opacity-20 text-warning rounded-pill mt-1" style="font-size:0.7rem;">Push Only</span>
                                    @endif
                                </td>
                                <td>
                                    @if($log->target_audience === 'specific' && $log->targetUser)
                                        <span class="badge bg-info bg-opacity-20 text-info rounded-pill">
                                            {{ trim($log->targetUser->fname . ' ' . $log->targetUser->lname) }}
                                        </span>
                                    @else
                                        <span class="badge bg-secondary bg-opacity-25 text-light rounded-pill text-uppercase" style="font-size:0.72rem;">
                                            {{ $log->target_audience }}
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="small fw-semibold">Users: {{ $log->total_recipients }}</div>
                                    <div class="small text-success">FCM Sent: {{ $log->fcm_sent_count }}</div>
                                    @if($log->fcm_failed_count > 0)
                                        <div class="small text-danger">Failed: {{ $log->fcm_failed_count }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="small fw-semibold">{{ $log->created_at->format('Y-m-d') }}</div>
                                    <div class="small text-muted">{{ $log->created_at->format('H:i') }}</div>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.push.notifications.delete', $log->id) }}" class="btn btn-sm btn-outline-danger rounded-2" onclick="return confirm('Delete this history log?')" title="Delete">
                                        <i class="bx bx-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="bx bx-bell-off fs-1 d-block mb-2 opacity-50"></i>
                                    No push notifications sent from the admin panel yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const audienceSel = document.getElementById('targetAudienceSelect');
    const userWrap    = document.getElementById('specificUserWrap');
    const userSel     = document.getElementById('targetUserSelect');

    function syncAudienceUI() {
        const isSpec = audienceSel.value === 'specific';
        userWrap.classList.toggle('d-none', !isSpec);
        userSel.required = isSpec;
    }
    audienceSel.addEventListener('change', syncAudienceUI);
    syncAudienceUI();

    document.getElementById('btnTestFcmConn').addEventListener('click', function () {
        const btn = this;
        const orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="bx bx-loader-alt bx-spin me-1"></i> Testing...';

        fetch("{{ route('admin.push.notifications.test') }}", {
            headers: { 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            if (data.configured && data.oauth_ok) {
                if (typeof toastr !== 'undefined') toastr.success(data.message);
                else alert(data.message);
            } else {
                if (typeof toastr !== 'undefined') toastr.error(data.message || 'FCM connection test failed.');
                else alert(data.message || 'FCM connection test failed.');
            }
        })
        .catch(() => {
            if (typeof toastr !== 'undefined') toastr.error('Network error while testing Firebase connection.');
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = orig;
        });
    });
});
</script>

@endsection
