@extends('admin.master_admin')
@section('admin')

<style>
.dsd-card {
    background: linear-gradient(135deg, rgba(30,41,59,0.92) 0%, rgba(15,23,42,0.96) 100%);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 16px;
}
.dsd-kpi {
    background: rgba(30,41,59,0.85);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 14px;
    padding: 16px 18px;
}
.dsd-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 11px;
    border-radius: 999px;
    font-size: 0.76rem;
    font-weight: 600;
    background: rgba(56,189,248,0.1);
    color: #38BDF8;
    border: 1px solid rgba(56,189,248,0.28);
    cursor: pointer;
    transition: all 0.18s;
}
.dsd-chip:hover {
    background: rgba(56,189,248,0.22);
}
html.light-theme .dsd-card,
html.light-theme .dsd-kpi {
    background: #FFFFFF !important;
    border-color: #E2E8F0 !important;
    color: #0F172A !important;
}
html.light-theme .dsd-title-txt {
    color: #0F172A !important;
}
</style>

{{-- Header --}}
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold mb-1 dsd-title-txt text-white">
            <i class="bx bx-folder-plus text-info me-2"></i>Send &amp; Track Driver Documents
        </h3>
        <p class="text-muted mb-0" style="font-size: 0.92rem;">
            Dispatch permits, customs documents, or images directly to any driver at any time with instant driver app alerts and live read-receipts.
        </p>
    </div>
    <div>
        <button type="button" class="btn btn-info rounded-3 px-4 py-2 fw-bold text-dark shadow-sm d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#newAdminDocModal">
            <i class="bx bx-paper-plane fs-5"></i>
            <span>Send Document to Driver</span>
        </button>
    </div>
</div>

{{-- KPI Cards --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="dsd-kpi">
            <div class="text-muted small fw-semibold">Total Shared Docs</div>
            <div class="fs-3 fw-bold text-info mt-1">{{ $stats['total'] }}</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="dsd-kpi">
            <div class="text-muted small fw-semibold">Sent by Administration</div>
            <div class="fs-3 fw-bold text-primary mt-1">{{ $stats['admin_sent'] }}</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="dsd-kpi">
            <div class="text-muted small fw-semibold">Seen by Driver ✓</div>
            <div class="fs-3 fw-bold text-success mt-1">{{ $stats['seen'] }}</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="dsd-kpi">
            <div class="text-muted small fw-semibold">Pending Driver View</div>
            <div class="fs-3 fw-bold text-warning mt-1">{{ $stats['unread'] }}</div>
        </div>
    </div>
</div>

{{-- Filter Bar --}}
<div class="dsd-card p-3 mb-4">
    <form method="GET" action="{{ route('admin.driver.shared.documents') }}" class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label class="form-label small text-muted mb-1">Search Title / Order / Driver</label>
            <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="e.g. Customs, STO-..., Driver name">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small text-muted mb-1">Driver</label>
            <select name="driver_id" class="form-select form-select-sm">
                <option value="">All Drivers</option>
                @foreach($drivers as $drv)
                    <option value="{{ $drv->id }}" {{ (string)request('driver_id') === (string)$drv->id ? 'selected' : '' }}>
                        {{ trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? '')) ?: ('Driver #' . $drv->id) }} {{ $drv->client_code ? '(' . $drv->client_code . ')' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small text-muted mb-1">Sender</label>
            <select name="sender_role" class="form-select form-select-sm">
                <option value="">All Senders</option>
                <option value="admin" {{ request('sender_role') === 'admin' ? 'selected' : '' }}>Administration</option>
                <option value="customer" {{ request('sender_role') === 'customer' ? 'selected' : '' }}>Customer</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small text-muted mb-1">Read Status</label>
            <select name="seen_status" class="form-select form-select-sm">
                <option value="">All</option>
                <option value="seen" {{ request('seen_status') === 'seen' ? 'selected' : '' }}>Seen ✓</option>
                <option value="unread" {{ request('seen_status') === 'unread' ? 'selected' : '' }}>Unread</option>
            </select>
        </div>
        <div class="col-6 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-info text-dark fw-semibold flex-grow-1">Filter</button>
            <a href="{{ route('admin.driver.shared.documents') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
        </div>
    </form>
</div>

{{-- Table --}}
<div class="dsd-card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr class="text-muted small">
                    <th>Document</th>
                    <th>Driver</th>
                    <th>Linked Order</th>
                    <th>Sent By</th>
                    <th>Driver Read Status</th>
                    <th>Sent At</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($documents as $doc)
                    @php
                        $ext = strtolower($doc->file_type ?: pathinfo($doc->file_name, PATHINFO_EXTENSION));
                        $isImg = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']);
                        $fileUrl = url(ltrim($doc->file_path, '/'));
                        $drv = $doc->driver;
                        $drvName = $drv ? (trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? '')) ?: ('Driver #' . $drv->id)) : 'Assigned Order Drivers';
                    @endphp
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div style="width:40px;height:40px;border-radius:10px;background:rgba(56,189,248,0.1);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;">
                                    <i class="bx {{ $ext === 'pdf' ? 'bxs-file-pdf text-danger' : ($isImg ? 'bxs-file-image text-success' : 'bxs-file-doc text-info') }}"></i>
                                </div>
                                <div>
                                    <div class="fw-bold dsd-title-txt text-white" style="font-size:0.9rem;">{{ $doc->title }}</div>
                                    @if($doc->note)
                                        <div class="text-info small" style="max-width:260px;white-space:normal;">{{ $doc->note }}</div>
                                    @endif
                                    <div class="text-muted" style="font-size:0.74rem;">{{ strtoupper($ext) }} {{ $doc->file_size ? '• ' . $doc->file_size : '' }}</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold dsd-title-txt text-white">{{ $drvName }}</div>
                            @if($drv && $drv->phone)
                                <div class="text-muted small">{{ $drv->phone }}</div>
                            @endif
                        </td>
                        <td>
                            @if($doc->order)
                                <a href="{{ route('all.scheduled.trip.orders', ['search' => $doc->order->order_number]) }}" class="badge bg-info bg-opacity-25 text-info border border-info border-opacity-25 text-decoration-none">
                                    #{{ $doc->order->order_number }}
                                </a>
                            @else
                                <span class="text-muted small">Direct (General)</span>
                            @endif
                        </td>
                        <td>
                            @if($doc->sender_role === 'admin')
                                <span class="badge rounded-pill" style="background:rgba(139,92,246,0.18);color:#C4B5FD;border:1px solid rgba(139,92,246,0.35);">
                                    <i class="bx bx-shield-quarter me-1"></i>Administration
                                </span>
                            @else
                                <span class="badge rounded-pill" style="background:rgba(56,189,248,0.16);color:#38BDF8;border:1px solid rgba(56,189,248,0.35);">
                                    <i class="bx bx-user me-1"></i>Customer
                                </span>
                            @endif
                        </td>
                        <td>
                            @if($doc->seen_at)
                                <span class="badge bg-success bg-opacity-25 text-success border border-success border-opacity-25">
                                    <i class="bx bx-check-double me-1"></i>Seen ✓
                                </span>
                                <div class="text-muted" style="font-size:0.72rem;">{{ $doc->seen_at->format('Y-m-d H:i') }}</div>
                            @else
                                <span class="badge bg-warning bg-opacity-25 text-warning border border-warning border-opacity-25">
                                    <i class="bx bx-time-five me-1"></i>Unread
                                </span>
                            @endif
                        </td>
                        <td class="text-muted small">
                            {{ $doc->created_at ? $doc->created_at->format('Y-m-d H:i') : '—' }}
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ $fileUrl }}" target="_blank" class="btn btn-sm btn-outline-info rounded-pill px-2 py-1" title="View Document">
                                    <i class="bx bx-link-external"></i>
                                </a>
                                <a href="{{ $fileUrl }}" download class="btn btn-sm btn-info rounded-pill px-2 py-1 text-dark" title="Download">
                                    <i class="bx bx-download"></i>
                                </a>
                                <a href="{{ route('admin.driver.shared.documents.delete', $doc->id) }}" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-1 confirm-delete" title="Delete">
                                    <i class="bx bx-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bx bx-folder-open fs-1 d-block mb-2"></i>
                            No shared documents found yet. Click <strong>Send Document to Driver</strong> to dispatch a permit or attachment.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">
        {{ $documents->links() }}
    </div>
</div>

{{-- Send Document to Driver Modal --}}
<div class="modal fade" id="newAdminDocModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="background:#0F172A;border:1px solid rgba(56,189,248,0.28);border-radius:18px;color:#F8FAFC;">
            <form method="POST" action="{{ route('admin.driver.shared.documents.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-header border-bottom border-secondary border-opacity-25">
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0">
                            <i class="bx bx-paper-plane text-info me-2"></i>Send Document / Image to Driver
                        </h5>
                        <small class="text-muted">The driver will immediately receive an alert on the home screen &amp; push notification.</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small">Select Target Driver <span class="text-danger">*</span></label>
                            <select name="driver_id" id="adminDocDriverSelect" class="form-select" required>
                                <option value="">— Choose Driver —</option>
                                <option value="order_drivers">All Assigned Drivers on Selected Order</option>
                                @foreach($drivers as $drv)
                                    <option value="{{ $drv->id }}" {{ (string)$preselectedDriverId === (string)$drv->id ? 'selected' : '' }}>
                                        {{ trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? '')) ?: ('Driver #' . $drv->id) }}
                                        {{ $drv->phone ? '— ' . $drv->phone : '' }}
                                        {{ optional($drv->driverProfile)->plate_number ? '[' . $drv->driverProfile->plate_number . ']' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small">Link to Scheduled Trip Order (Optional)</label>
                            <select name="order_id" class="form-select">
                                <option value="">— General Administrative Document (No Order) —</option>
                                @foreach($orders as $ord)
                                    <option value="{{ $ord->id }}" {{ (string)$preselectedOrderId === (string)$ord->id ? 'selected' : '' }}>
                                        #{{ $ord->order_number }} — {{ $ord->shipment_name ?: 'Order' }} ({{ strtoupper($ord->status) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small">Quick Document Titles</label>
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach(['Customs Clearance Permit', 'Gate Entry Permit', 'Border Transit Permit', 'Commercial Invoice', 'Cargo Manifest', 'Administrative Circular', 'Updated Delivery Instructions'] as $preset)
                                    <span class="dsd-chip" onclick="document.getElementById('adminDocTitleInput').value='{{ $preset }}'">
                                        <i class="bx bx-plus"></i>{{ $preset }}
                                    </span>
                                @endforeach
                            </div>
                            <label class="form-label fw-semibold small">Document Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="adminDocTitleInput" class="form-control" placeholder="Enter document title (auto-translated to Driver's language)" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small">File (PDF or Image — Max 20 MB) <span class="text-danger">*</span></label>
                            <input type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small">Instructions / Note for Driver (Optional)</label>
                            <textarea name="note" rows="2" class="form-control" placeholder="e.g. Please show this permit at the border gate (auto-translated to Driver's language)"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top border-secondary border-opacity-25">
                    <button type="button" class="btn btn-outline-secondary rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info rounded-3 px-4 fw-bold text-dark">
                        <i class="bx bx-send me-1"></i>Send &amp; Notify Driver Now
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@if($preselectedDriverId || $preselectedOrderId)
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('newAdminDocModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        new bootstrap.Modal(modalEl).show();
    }
});
</script>
@endif

@endsection
