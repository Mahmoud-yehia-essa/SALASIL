@extends('admin.master_admin')
@section('admin')

<style>
    .reason-expensive {
        background-color: rgba(239, 68, 68, 0.16) !important;
        color: #F87171 !important;
        border: 1px solid rgba(239, 68, 68, 0.35) !important;
    }
    .reason-not_ready {
        background-color: rgba(245, 158, 11, 0.16) !important;
        color: #FBBF24 !important;
        border: 1px solid rgba(245, 158, 11, 0.35) !important;
    }
    .reason-just_checking {
        background-color: rgba(56, 189, 248, 0.16) !important;
        color: #38BDF8 !important;
        border: 1px solid rgba(56, 189, 248, 0.35) !important;
    }
    .reason-other {
        background-color: rgba(148, 163, 184, 0.16) !important;
        color: #CBD5E1 !important;
        border: 1px solid rgba(148, 163, 184, 0.35) !important;
    }
</style>

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold header-title mb-1">
            <i class="bx bx-message-square-error text-warning me-2"></i>Rate Feedback &amp; Quote Inquiries (ملاحظات العملاء على الأسعار)
        </h3>
        <p class="text-slate-400 mb-0" style="font-size: 0.95rem;">
            Track customer responses when they tap &ldquo;Not the right option?&rdquo; on search results to optimize pricing and follow up directly.
        </p>
    </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 rounded-4 p-3 shadow-sm" style="background-color: var(--card-bg, #1e293b);">
            <span class="text-muted small fw-semibold">Total Feedbacks</span>
            <h3 class="fw-bold text-white mb-0 mt-1">{{ $counts['total'] }}</h3>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 rounded-4 p-3 shadow-sm" style="background-color: var(--card-bg, #1e293b);">
            <span class="text-warning small fw-semibold">New / Unreviewed</span>
            <h3 class="fw-bold text-warning mb-0 mt-1">{{ $counts['new'] }}</h3>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 rounded-4 p-3 shadow-sm" style="background-color: var(--card-bg, #1e293b);">
            <span class="text-danger small fw-semibold">Price Too High (السعر مرتفع)</span>
            <h3 class="fw-bold text-danger mb-0 mt-1">{{ $counts['expensive'] }}</h3>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 rounded-4 p-3 shadow-sm" style="background-color: var(--card-bg, #1e293b);">
            <span class="text-info small fw-semibold">Not Ready / Inquiring</span>
            <h3 class="fw-bold text-info mb-0 mt-1">{{ $counts['not_ready'] + $counts['just_checking'] }}</h3>
        </div>
    </div>
</div>

<!-- Table Card -->
<div class="card border-0 shadow-sm rounded-4 overflow-hidden" style="background-color: var(--card-bg, #1e293b);">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-nowrap">
                <thead class="table-dark">
                    <tr>
                        <th class="ps-4">#</th>
                        <th>Customer / Contact</th>
                        <th>Trip &amp; Route</th>
                        <th>Quoted Price</th>
                        <th>Selected Reason</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Date</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($feedbacks as $item)
                    @php
                        $reasonClass = match($item->reason_code) {
                            'expensive'     => 'reason-expensive',
                            'not_ready'     => 'reason-not_ready',
                            'just_checking' => 'reason-just_checking',
                            default         => 'reason-other',
                        };
                        $senderName = $item->user_name ?: ($item->user ? trim(($item->user->fname ?? '') . ' ' . ($item->user->lname ?? '')) : 'Guest Customer');
                        $senderContact = $item->user_phone ?: ($item->user_email ?: ($item->user?->phone ?: $item->user?->email));
                    @endphp
                    <tr>
                        <td class="ps-4 fw-bold text-info">#{{ $item->id }}</td>
                        <td>
                            <div class="fw-semibold text-white">{{ $senderName }}</div>
                            <div class="text-muted small">{{ $senderContact ?: '—' }}</div>
                        </td>
                        <td>
                            <div class="fw-semibold text-white">
                                {{ $item->from_city ?: '—' }} &rarr; {{ $item->to_city ?: '—' }}
                            </div>
                            <div class="text-muted small">
                                @if($item->scheduled_trip_id)
                                    Trip #{{ $item->scheduled_trip_id }}
                                @endif
                                @if($item->truck_type)
                                    &bull; {{ $item->truck_type }}
                                @endif
                            </div>
                        </td>
                        <td class="fw-bold text-success">
                            {{ $item->quoted_price !== null ? number_format((float)$item->quoted_price, 3) . ' ' . ($item->currency ?: 'KWD') : '—' }}
                        </td>
                        <td style="white-space: normal; min-width: 190px;">
                            <span class="badge {{ $reasonClass }} rounded-pill px-3 py-1">
                                {{ $item->reason_label }}
                            </span>
                            <div class="text-muted small mt-1">Lang: {{ strtoupper($item->locale ?: 'ar') }}</div>
                        </td>
                        <td class="text-center">
                            <select class="form-select form-select-sm feedback-status-select"
                                    data-id="{{ $item->id }}"
                                    style="min-width: 130px; background-color: #0f172a; color: #e2e8f0; border-color: #334155;">
                                <option value="new" {{ $item->status === 'new' ? 'selected' : '' }}>New</option>
                                <option value="reviewed" {{ $item->status === 'reviewed' ? 'selected' : '' }}>Reviewed</option>
                                <option value="contacted" {{ $item->status === 'contacted' ? 'selected' : '' }}>Contacted</option>
                                <option value="closed" {{ $item->status === 'closed' ? 'selected' : '' }}>Closed</option>
                            </select>
                        </td>
                        <td class="text-center text-muted small">
                            {{ $item->created_at ? $item->created_at->format('Y-m-d H:i') : '—' }}
                        </td>
                        <td class="text-end pe-4">
                            <a href="{{ route('delete.quote.feedback', $item->id) }}"
                               onclick="return confirm('Delete this feedback permanently?');"
                               class="btn btn-sm btn-outline-danger rounded-3">
                                <i class="bx bx-trash"></i>
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="bx bx-message-square-check fs-1 d-block mb-2 opacity-50"></i>
                            No quote feedbacks submitted yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.feedback-status-select').forEach(function (select) {
        select.addEventListener('change', function () {
            var id = this.getAttribute('data-id');
            var status = this.value;
            fetch('{{ route("quote.feedback.status.ajax") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ id: id, status: status })
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res.status === 'success' && typeof toastr !== 'undefined') {
                    toastr.success(res.message);
                }
            }).catch(function () {});
        });
    });
});
</script>

@endsection
