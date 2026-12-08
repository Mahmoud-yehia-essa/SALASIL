@extends('admin.master_admin')
@section('admin')

<style>
:root {
    --ota-cyan:    #06B6D4;
    --ota-border:  rgba(255,255,255,0.08);
    --ota-android: #10B981;
    --ota-ios:     #38BDF8;
    --ota-danger:  #F43F5E;
}

/* KPI Cards */
.kpi-card {
    background: linear-gradient(135deg, rgba(30,41,59,0.92) 0%, rgba(15,23,42,0.96) 100%);
    border: 1px solid var(--ota-border);
    border-radius: 16px;
    padding: 20px 22px;
    display: flex;
    align-items: center;
    gap: 16px;
    transition: all 0.25s ease;
    box-shadow: 0 10px 28px rgba(0,0,0,0.22);
}
.kpi-card:hover {
    transform: translateY(-3px);
    border-color: rgba(6,182,212,0.35);
}
.kpi-icon-wrap {
    width: 52px; height: 52px;
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 26px; color: #fff; flex-shrink: 0;
}
.kpi-icon-wrap.total     { background: linear-gradient(135deg, #06B6D4, #38BDF8); box-shadow: 0 8px 20px rgba(6,182,212,0.3); }
.kpi-icon-wrap.android   { background: linear-gradient(135deg, #10B981, #34D399); box-shadow: 0 8px 20px rgba(16,185,129,0.3); }
.kpi-icon-wrap.ios       { background: linear-gradient(135deg, #3B82F6, #60A5FA); box-shadow: 0 8px 20px rgba(59,130,246,0.3); }
.kpi-icon-wrap.downloads { background: linear-gradient(135deg, #8B5CF6, #A78BFA); box-shadow: 0 8px 20px rgba(139,92,246,0.3); }

.kpi-label { font-size: 0.78rem; font-weight: 700; color: #94A3B8; text-transform: uppercase; letter-spacing: 0.5px; }
.kpi-value { font-size: 1.65rem; font-weight: 800; color: #F8FAFC; margin-top: 2px; }

/* Filter Bar */
.filter-card {
    background: rgba(30,41,59,0.75);
    border: 1px solid var(--ota-border);
    border-radius: 16px;
    padding: 18px 22px;
    margin-bottom: 22px;
}
.platform-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 18px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 700;
    text-decoration: none;
    color: #94A3B8;
    background: rgba(255,255,255,0.04);
    border: 1px solid rgba(255,255,255,0.1);
    transition: all 0.2s ease;
}
.platform-tab:hover { color: #F8FAFC; border-color: rgba(6,182,212,0.4); }
.platform-tab.active-all     { background: linear-gradient(135deg, #06B6D4, #0284C7); color: #fff; border-color: transparent; }
.platform-tab.active-android { background: linear-gradient(135deg, #10B981, #059669); color: #fff; border-color: transparent; }
.platform-tab.active-ios     { background: linear-gradient(135deg, #3B82F6, #2563EB); color: #fff; border-color: transparent; }

/* Table Card */
.ota-table-card {
    background: linear-gradient(135deg, rgba(30,41,59,0.95) 0%, rgba(15,23,42,0.98) 100%);
    border: 1px solid var(--ota-border);
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 20px 50px rgba(0,0,0,0.32);
}
.ota-table {
    width: 100%;
    margin-bottom: 0;
    color: #CBD5E1;
}
.ota-table thead th {
    background: rgba(15,23,42,0.85);
    color: #94A3B8;
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    padding: 15px 18px;
    border-bottom: 1px solid var(--ota-border);
    white-space: nowrap;
}
.ota-table tbody td {
    padding: 16px 18px;
    vertical-align: middle;
    border-bottom: 1px solid rgba(255,255,255,0.05);
}
.ota-table tbody tr:hover {
    background: rgba(6,182,212,0.05);
}

.platform-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border-radius: 50px;
    font-size: 0.78rem;
    font-weight: 700;
}
.platform-badge.android { background: rgba(16,185,129,0.16); color: #34D399; border: 1px solid rgba(16,185,129,0.35); }
.platform-badge.ios     { background: rgba(56,189,248,0.16); color: #38BDF8; border: 1px solid rgba(56,189,248,0.35); }

.share-link-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,255,255,0.12);
    border-radius: 10px;
    padding: 6px 10px;
    max-width: 260px;
}
.share-link-pill a {
    color: #38BDF8;
    font-size: 0.8rem;
    font-weight: 600;
    text-decoration: none;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.share-link-pill a:hover { text-decoration: underline; }

.btn-action {
    width: 36px; height: 36px;
    border-radius: 10px;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid var(--ota-border);
    background: rgba(255,255,255,0.04);
    color: #CBD5E1;
    transition: all 0.2s;
    text-decoration: none;
    cursor: pointer;
}
.btn-action:hover { background: rgba(6,182,212,0.15); border-color: #06B6D4; color: #38BDF8; transform: translateY(-2px); }
.btn-action.btn-copy:hover { background: rgba(139,92,246,0.18); border-color: #8B5CF6; color: #A78BFA; }
.btn-action.btn-wa:hover   { background: rgba(37,211,102,0.18); border-color: #25D366; color: #25D366; }
.btn-action.btn-del:hover  { background: rgba(244,63,94,0.18);  border-color: #F43F5E; color: #F43F5E; }

/* Light Mode Overrides */
html.light-theme .kpi-card { background: #FFFFFF !important; border-color: #E2E8F0 !important; box-shadow: 0 8px 25px rgba(0,0,0,0.04) !important; }
html.light-theme .kpi-label { color: #64748B !important; }
html.light-theme .kpi-value { color: #0F172A !important; }
html.light-theme .filter-card { background: #FFFFFF !important; border-color: #E2E8F0 !important; }
html.light-theme .platform-tab { background: #F1F5F9; border-color: #CBD5E1; color: #475569; }
html.light-theme .platform-tab.active-all,
html.light-theme .platform-tab.active-android,
html.light-theme .platform-tab.active-ios { color: #FFFFFF !important; }
html.light-theme .ota-table-card { background: #FFFFFF !important; border-color: #E2E8F0 !important; box-shadow: 0 15px 40px rgba(0,0,0,0.05) !important; }
html.light-theme .ota-table { color: #334155 !important; }
html.light-theme .ota-table thead th { background: #F8FAFC !important; color: #475569 !important; border-bottom: 2px solid #E2E8F0 !important; }
html.light-theme .ota-table tbody td { border-bottom-color: #F1F5F9 !important; }
html.light-theme .ota-table tbody tr:hover { background: #F0F9FF !important; }
html.light-theme .share-link-pill { background: #F8FAFC !important; border-color: #CBD5E1 !important; }
html.light-theme .share-link-pill a { color: #0284C7 !important; }
html.light-theme .btn-action { background: #F1F5F9 !important; border-color: #CBD5E1 !important; color: #475569 !important; }
</style>

{{-- Page Header --}}
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold mb-1 header-title">
            <i class="bx bx-mobile-alt text-info me-2"></i>App Distribution (OTA Builds)
        </h3>
        <p class="text-muted mb-0 small">Manage uploaded Android (.apk) & iOS (.ipa) builds, copy direct install links, generate QR codes, or remove builds.</p>
    </div>
    <a href="{{ route('upload.app.distribution') }}" class="btn btn-info text-white fw-bold rounded-pill px-4 shadow-sm">
        <i class="bx bx-cloud-upload me-1"></i> Upload New App (APK / IPA)
    </a>
</div>

{{-- KPI Cards --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="kpi-icon-wrap total"><i class="bx bx-layer"></i></div>
            <div>
                <div class="kpi-label">Total Apps</div>
                <div class="kpi-value">{{ $totalCount }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="kpi-icon-wrap android"><i class="bx bxl-android"></i></div>
            <div>
                <div class="kpi-label">Android (.APK)</div>
                <div class="kpi-value">{{ $androidCount }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="kpi-icon-wrap ios"><i class="bx bxl-apple"></i></div>
            <div>
                <div class="kpi-label">iOS (.IPA)</div>
                <div class="kpi-value">{{ $iosCount }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="kpi-icon-wrap downloads"><i class="bx bx-download"></i></div>
            <div>
                <div class="kpi-label">Total Downloads</div>
                <div class="kpi-value">{{ number_format($totalDownloads) }}</div>
            </div>
        </div>
    </div>
</div>

{{-- Filter Tabs & Search --}}
<div class="filter-card">
    <div class="row g-3 align-items-center">
        <div class="col-lg-7 d-flex flex-wrap gap-2">
            <a href="{{ route('all.app.distributions', ['platform' => 'all', 'search' => $search]) }}"
               class="platform-tab {{ $platform === 'all' ? 'active-all' : '' }}">
                <i class="bx bx-grid-alt"></i> All ({{ $totalCount }})
            </a>
            <a href="{{ route('all.app.distributions', ['platform' => 'android', 'search' => $search]) }}"
               class="platform-tab {{ $platform === 'android' ? 'active-android' : '' }}">
                <i class="bx bxl-android fs-5"></i> Android ({{ $androidCount }})
            </a>
            <a href="{{ route('all.app.distributions', ['platform' => 'ios', 'search' => $search]) }}"
               class="platform-tab {{ $platform === 'ios' ? 'active-ios' : '' }}">
                <i class="bx bxl-apple fs-5"></i> iOS ({{ $iosCount }})
            </a>
        </div>
        <div class="col-lg-5">
            <form method="GET" action="{{ route('all.app.distributions') }}" class="d-flex gap-2">
                <input type="hidden" name="platform" value="{{ $platform }}">
                <input type="text" name="search" value="{{ $search }}" class="form-control rounded-pill" placeholder="Search by app name, version, bundle ID, token...">
                <button type="submit" class="btn btn-info text-white rounded-pill px-3"><i class="bx bx-search"></i></button>
                @if($search !== '')
                    <a href="{{ route('all.app.distributions', ['platform' => $platform]) }}" class="btn btn-outline-secondary rounded-pill px-3" title="Clear"><i class="bx bx-x"></i></a>
                @endif
            </form>
        </div>
    </div>
</div>

{{-- Uploaded Apps Table --}}
<div class="ota-table-card">
    <div class="table-responsive">
        <table class="ota-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Platform</th>
                    <th>Application Info</th>
                    <th>Version & Size</th>
                    <th>Install Link</th>
                    <th>Downloads</th>
                    <th>Status</th>
                    <th>Uploaded</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($apps as $index => $app)
                <tr>
                    <td class="fw-semibold text-muted">{{ $index + 1 }}</td>
                    <td>
                        @if($app->platform === 'android')
                            <span class="platform-badge android">
                                <i class="bx bxl-android fs-5"></i> Android
                            </span>
                        @else
                            <span class="platform-badge ios">
                                <i class="bx bxl-apple fs-5"></i> iOS
                            </span>
                        @endif
                    </td>
                    <td>
                        <div class="fw-bold d-flex align-items-center gap-2">
                            <span>{{ $app->app_name }}</span>
                            @if($app->has_password)
                                <span class="badge bg-warning bg-opacity-25 text-warning rounded-pill" title="Password Protected">
                                    <i class="bx bx-lock-alt"></i>
                                </span>
                            @endif
                        </div>
                        @if($app->bundle_identifier)
                            <div class="small text-info font-monospace">{{ $app->bundle_identifier }}</div>
                        @endif
                        <div class="small text-muted text-truncate" style="max-width: 240px;" title="{{ $app->original_filename }}">
                            <i class="bx bx-file me-1"></i>{{ $app->original_filename }}
                        </div>
                        @if($app->notes)
                            <div class="small text-muted fst-italic text-truncate mt-1" style="max-width: 240px;" title="{{ $app->notes }}">
                                "{{ $app->notes }}"
                            </div>
                        @endif
                    </td>
                    <td>
                        <div class="fw-semibold">
                            {{ $app->version ? 'v' . $app->version : '—' }}
                            @if($app->build_number)
                                <span class="text-muted small">({{ $app->build_number }})</span>
                            @endif
                        </div>
                        <div class="small text-muted">{{ $app->formatted_size }}</div>
                    </td>
                    <td>
                        <div class="share-link-pill">
                            <a href="{{ $app->share_url }}" target="_blank" title="{{ $app->share_url }}">
                                {{ $app->share_url }}
                            </a>
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-primary bg-opacity-25 text-info rounded-pill px-3 py-2 fw-bold">
                            <i class="bx bx-download me-1"></i>{{ number_format($app->downloads_count) }}
                        </span>
                    </td>
                    <td>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input ota-status-toggle" type="checkbox" role="switch"
                                   data-id="{{ $app->id }}" {{ $app->is_active ? 'checked' : '' }}
                                   style="cursor: pointer; width: 42px; height: 22px;">
                        </div>
                    </td>
                    <td>
                        <div class="small fw-semibold">{{ $app->created_at->format('Y-m-d') }}</div>
                        <div class="small text-muted">{{ $app->created_at->format('H:i') }}</div>
                    </td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1">
                            {{-- Copy Share Link --}}
                            <button type="button" class="btn-action btn-copy js-copy-link"
                                    data-url="{{ $app->share_url }}" title="Copy Direct Install Link">
                                <i class="bx bx-copy fs-5"></i>
                            </button>

                            {{-- QR Code Modal --}}
                            <button type="button" class="btn-action js-show-qr"
                                    data-url="{{ $app->share_url }}"
                                    data-name="{{ $app->app_name }}"
                                    data-platform="{{ strtoupper($app->platform) }}"
                                    title="Show QR Code">
                                <i class="bx bx-qr fs-5"></i>
                            </button>

                            {{-- WhatsApp Share --}}
                            <a href="https://wa.me/?text={{ urlencode('Install ' . $app->app_name . ' (' . strtoupper($app->platform) . '): ' . $app->share_url) }}"
                               target="_blank" class="btn-action btn-wa" title="Share via WhatsApp">
                                <i class="bx bxl-whatsapp fs-5"></i>
                            </a>

                            {{-- Open Public Page --}}
                            <a href="{{ $app->share_url }}" target="_blank" class="btn-action" title="Open Install Page">
                                <i class="bx bx-link-external fs-5"></i>
                            </a>

                            {{-- Delete Build --}}
                            <a href="{{ route('delete.app.distribution', $app->id) }}"
                               class="btn-action btn-del js-delete-app"
                               data-name="{{ $app->app_name }}"
                               title="Delete Build Permanently">
                                <i class="bx bx-trash fs-5"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="text-center py-5">
                        <i class="bx bx-cloud-upload fs-1 text-info opacity-50 d-block mb-2"></i>
                        <h6 class="fw-bold mb-1">No uploaded applications found</h6>
                        <p class="text-muted small mb-3">Upload your first Android (.apk) or iOS (.ipa) build to generate an instant install link.</p>
                        <a href="{{ route('upload.app.distribution') }}" class="btn btn-info text-white rounded-pill px-4 btn-sm fw-semibold">
                            <i class="bx bx-plus me-1"></i> Upload App Now
                        </a>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- QR Code Modal --}}
<div class="modal fade" id="qrCodeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content rounded-4 border border-secondary border-opacity-25">
            <div class="modal-header border-bottom border-secondary border-opacity-25">
                <h6 class="modal-title fw-bold" id="qrModalTitle">Scan to Install</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div id="qrModalBox" class="d-inline-flex p-3 bg-white rounded-4 shadow-sm mb-3"></div>
                <div class="small text-muted mb-2" id="qrModalSubtitle"></div>
                <div class="input-group input-group-sm">
                    <input type="text" id="qrModalLink" class="form-control" readonly>
                    <button type="button" id="qrModalCopyBtn" class="btn btn-info text-white fw-semibold">
                        <i class="bx bx-copy"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. One-click Copy Share Link
    document.querySelectorAll('.js-copy-link').forEach(btn => {
        btn.addEventListener('click', function () {
            const url = this.getAttribute('data-url');
            navigator.clipboard.writeText(url).then(() => {
                const icon = this.querySelector('i');
                icon.className = 'bx bx-check fs-5 text-success';
                if (typeof toastr !== 'undefined') toastr.success('Install link copied to clipboard!');
                setTimeout(() => { icon.className = 'bx bx-copy fs-5'; }, 1800);
            });
        });
    });

    // 2. QR Code Modal
    const qrModalEl = document.getElementById('qrCodeModal');
    const qrModal   = qrModalEl ? new bootstrap.Modal(qrModalEl) : null;

    document.querySelectorAll('.js-show-qr').forEach(btn => {
        btn.addEventListener('click', function () {
            const url      = this.getAttribute('data-url');
            const name     = this.getAttribute('data-name');
            const platform = this.getAttribute('data-platform');

            document.getElementById('qrModalTitle').textContent = name;
            document.getElementById('qrModalSubtitle').textContent = 'Platform: ' + platform + ' — Scan with phone camera';
            document.getElementById('qrModalLink').value = url;

            const box = document.getElementById('qrModalBox');
            box.innerHTML = '';
            if (typeof QRCode !== 'undefined') {
                new QRCode(box, {
                    text: url,
                    width: 190,
                    height: 190,
                    colorDark: '#0F172A',
                    colorLight: '#FFFFFF',
                    correctLevel: QRCode.CorrectLevel.M
                });
            }
            if (qrModal) qrModal.show();
        });
    });

    document.getElementById('qrModalCopyBtn')?.addEventListener('click', function () {
        const val = document.getElementById('qrModalLink').value;
        navigator.clipboard.writeText(val).then(() => {
            if (typeof toastr !== 'undefined') toastr.success('Install link copied!');
        });
    });

    // 3. AJAX Active/Inactive Status Toggle
    document.querySelectorAll('.ota-status-toggle').forEach(toggle => {
        toggle.addEventListener('change', function () {
            const id = this.getAttribute('data-id');
            fetch("{{ route('toggle.app.distribution.status') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': "{{ csrf_token() }}"
                },
                body: JSON.stringify({ id: id })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status && typeof toastr !== 'undefined') {
                    toastr.success(data.message);
                }
            })
            .catch(() => {
                if (typeof toastr !== 'undefined') toastr.error('Failed to update status.');
            });
        });
    });

    // 4. SweetAlert2 Delete Confirmation
    document.querySelectorAll('.js-delete-app').forEach(link => {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            const href = this.getAttribute('href');
            const name = this.getAttribute('data-name') || 'this build';
            const isLight = document.documentElement.classList.contains('light-theme');

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Delete Application Build?',
                    text: 'Are you sure you want to permanently delete "' + name + '"? The file and install link will stop working immediately.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#F43F5E',
                    cancelButtonColor: '#64748B',
                    confirmButtonText: '<i class="bx bx-trash me-1"></i> Yes, Delete Permanently',
                    cancelButtonText: 'Cancel',
                    background: isLight ? '#FFFFFF' : '#1E293B',
                    color: isLight ? '#0F172A' : '#F8FAFC'
                }).then((res) => {
                    if (res.isConfirmed) {
                        window.location.href = href;
                    }
                });
            } else if (confirm('Delete "' + name + '" permanently?')) {
                window.location.href = href;
            }
        });
    });
});
</script>

@endsection
