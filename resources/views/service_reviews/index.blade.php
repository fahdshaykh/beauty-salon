@extends('layouts.admin')

@section('title', 'Customer Reviews | ' . Session::get('site_name'))

@section('content')
<div class="main-panel">
    <div class="content-wrapper">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h3 class="page-title font-weight-bold mb-1">
                    <i class="fas fa-star text-warning mr-2"></i> Customer Reviews &amp; Ratings
                </h3>
                <p class="text-muted small mb-0">
                    Review customer feedback across your services and the staff members who performed them.
                </p>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="{{ route('review_builder.index') }}" class="btn btn-primary font-weight-bold mr-2">
                    <i class="fas fa-magic mr-1"></i> Customize Review Form
                </a>
                <a href="{{ route('theme.settings') }}" class="btn btn-outline-secondary font-weight-bold">
                    <i class="fas fa-cog mr-1"></i> Review Email Toggle
                </a>
            </div>
        </div>

        <!-- KPI Summary Row -->
        <div class="row mb-4">
            <div class="col-md-3 col-sm-6 grid-margin stretch-card">
                <div class="card border-0 shadow-sm w-100" style="border-radius: 12px;">
                    <div class="card-body">
                        <div class="text-muted small font-weight-bold text-uppercase mb-1">Total Reviews</div>
                        <h3 class="font-weight-bold mb-0">{{ (int) ($kpiRow->total_reviews ?? 0) }}</h3>
                        <small class="text-muted">Submitted via review links</small>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-sm-6 grid-margin stretch-card">
                <div class="card border-0 shadow-sm w-100" style="border-radius: 12px;">
                    <div class="card-body">
                        <div class="text-muted small font-weight-bold text-uppercase mb-1">Avg Overall Rating</div>
                        <h3 class="font-weight-bold mb-0 text-warning">
                            {{ $kpiRow && $kpiRow->avg_overall ? number_format((float) $kpiRow->avg_overall, 1) : '—' }}
                            <small class="text-muted" style="font-size: 14px;">/ 5.0</small>
                        </h3>
                        <small class="text-muted">
                            @if($topService)
                                Top service: <strong>{{ $topService->service_name }}</strong> ({{ number_format((float) $topService->avg_rating, 1) }}★)
                            @else
                                No service ratings yet
                            @endif
                        </small>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-sm-6 grid-margin stretch-card">
                <div class="card border-0 shadow-sm w-100" style="border-radius: 12px;">
                    <div class="card-body">
                        <div class="text-muted small font-weight-bold text-uppercase mb-1">Avg Staff Rating</div>
                        <h3 class="font-weight-bold mb-0 text-primary">
                            {{ $kpiRow && $kpiRow->avg_staff ? number_format((float) $kpiRow->avg_staff, 1) : '—' }}
                            <small class="text-muted" style="font-size: 14px;">/ 5.0</small>
                        </h3>
                        <small class="text-muted">
                            @if($topStaff)
                                Top performer: <strong>{{ $topStaff->staff_name }}</strong> ({{ number_format((float) $topStaff->avg_staff_rating, 1) }}★)
                            @else
                                No staff ratings yet
                            @endif
                        </small>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-sm-6 grid-margin stretch-card">
                <div class="card border-0 shadow-sm w-100" style="border-radius: 12px;">
                    <div class="card-body">
                        <div class="text-muted small font-weight-bold text-uppercase mb-1">Recommend Rate</div>
                        <h3 class="font-weight-bold mb-0 text-success">
                            {{ $recommendRate !== null ? $recommendRate . '%' : '—' }}
                        </h3>
                        <small class="text-muted">Customers who would refer friends</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-body py-3">
                <form action="{{ route('service_reviews.index') }}" method="GET">
                    <div class="row align-items-end">
                        <div class="col-md-2 col-sm-6 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">Service</label>
                            <select name="service_id" class="form-control form-control-sm">
                                <option value="">All Services</option>
                                @foreach($services as $svc)
                                    <option value="{{ $svc->id }}" {{ (string) request('service_id') === (string) $svc->id ? 'selected' : '' }}>
                                        {{ $svc->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-2 col-sm-6 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">Performed By (Staff)</label>
                            <select name="user_id" class="form-control form-control-sm">
                                <option value="">All Staff</option>
                                @foreach($staffMembers as $staff)
                                    <option value="{{ $staff->id }}" {{ (string) request('user_id') === (string) $staff->id ? 'selected' : '' }}>
                                        {{ $staff->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-2 col-sm-4 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">Overall Rating</label>
                            <select name="rating" class="form-control form-control-sm">
                                <option value="">All Stars</option>
                                @for($r = 5; $r >= 1; $r--)
                                    <option value="{{ $r }}" {{ (string) request('rating') === (string) $r ? 'selected' : '' }}>
                                        {{ $r }} Star{{ $r > 1 ? 's' : '' }}
                                    </option>
                                @endfor
                            </select>
                        </div>

                        <div class="col-md-2 col-sm-4 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">From Date</label>
                            <input type="date" name="start_date" class="form-control form-control-sm" value="{{ request('start_date') }}">
                        </div>

                        <div class="col-md-2 col-sm-4 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">To Date</label>
                            <input type="date" name="end_date" class="form-control form-control-sm" value="{{ request('end_date') }}">
                        </div>

                        <div class="col-md-2 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">Search</label>
                            <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Customer, invoice, note...">
                        </div>
                    </div>

                    <div class="mt-3 d-flex justify-content-end" style="gap: 8px;">
                        <a href="{{ route('service_reviews.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                        <button type="submit" class="btn btn-sm btn-primary font-weight-bold px-3">
                            <i class="fas fa-filter mr-1"></i> Apply Filter
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Tabs: All Reviews / By Service / By Staff -->
        <div class="card border-0 shadow-sm" style="border-radius: 12px;">
            <div class="card-body">
                <ul class="nav nav-tabs mb-4" id="reviewsTabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active font-weight-bold" data-toggle="tab" href="#tab-all-reviews" role="tab">
                            All Reviews <span class="badge badge-primary ml-1">{{ $reviews->total() }}</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold" data-toggle="tab" href="#tab-service-breakdown" role="tab">
                            By Service <span class="badge badge-light border ml-1">{{ $serviceBreakdown->count() }}</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold" data-toggle="tab" href="#tab-staff-breakdown" role="tab">
                            By Staff Performer <span class="badge badge-light border ml-1">{{ $staffBreakdown->count() }}</span>
                        </a>
                    </li>
                </ul>

                <div class="tab-content border-0 p-0">
                    <!-- TAB 1: All Reviews -->
                    <div class="tab-pane fade show active" id="tab-all-reviews" role="tabpanel">
                        @if($reviews->isEmpty())
                            <div class="text-center py-5 text-muted">
                                <i class="far fa-comment-dots fa-3x mb-3"></i>
                                <h5 class="font-weight-bold">No Customer Reviews Found</h5>
                                <p class="small mb-0">When completed bookings receive feedback through your email review link, they will appear here.</p>
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Submitted</th>
                                            <th>Booking &amp; Customer</th>
                                            <th>Performed By</th>
                                            <th>Services Rated</th>
                                            <th>Ratings</th>
                                            <th>Comment &amp; Form Answers</th>
                                            <th class="text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($reviews as $rev)
                                            @php
                                                $custName = $rev->customer
                                                    ? trim(($rev->customer->first_name ?? '') . ' ' . ($rev->customer->last_name ?? ''))
                                                    : 'Customer';
                                                $invoiceLabel = $rev->booking && $rev->booking->invoice
                                                    ? $rev->booking->invoice
                                                    : ('BK-' . $rev->booking_id);
                                            @endphp
                                            <tr>
                                                <td class="small text-muted" style="white-space: nowrap;">
                                                    {{ $rev->submitted_at ? $rev->submitted_at->format('d M Y') : $rev->created_at->format('d M Y') }}<br>
                                                    <span>{{ $rev->submitted_at ? $rev->submitted_at->format('h:i A') : '' }}</span>
                                                </td>
                                                <td>
                                                    @if($rev->booking)
                                                        <a href="{{ route('service-bookings.show', $rev->booking->id) }}" class="font-weight-bold text-primary d-block">
                                                            #{{ $invoiceLabel }}
                                                        </a>
                                                    @else
                                                        <span class="font-weight-bold">#{{ $invoiceLabel }}</span>
                                                    @endif
                                                    <span class="small font-weight-bold text-dark">{{ $custName }}</span>
                                                    @if($rev->customer && $rev->customer->primary_phone)
                                                        <div class="small text-muted">{{ $rev->customer->primary_phone }}</div>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($rev->performer)
                                                        <div class="font-weight-bold text-dark">{{ $rev->performer->name }}</div>
                                                        <small class="text-muted">{{ $rev->performer->position ?? 'Specialist' }}</small>
                                                    @else
                                                        <span class="text-muted small">Unassigned</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($rev->items->isNotEmpty())
                                                        @foreach($rev->items as $item)
                                                            <span class="badge badge-light border text-dark mb-1 d-inline-block">
                                                                {{ optional($item->service)->name ?? 'Service' }}
                                                                <strong class="text-warning ml-1">{{ $item->rating }}★</strong>
                                                            </span>
                                                        @endforeach
                                                    @else
                                                        <span class="text-muted small">—</span>
                                                    @endif
                                                </td>
                                                <td style="white-space: nowrap;">
                                                    <div class="text-warning font-weight-bold">
                                                        @for($i = 1; $i <= 5; $i++)
                                                            <i class="{{ $i <= $rev->overall_rating ? 'fas' : 'far' }} fa-star"></i>
                                                        @endfor
                                                        <span class="text-dark small ml-1">{{ $rev->overall_rating }}/5</span>
                                                    </div>
                                                    @if(!empty($rev->staff_rating))
                                                        <div class="small text-muted">
                                                            Staff: <strong class="text-primary">{{ $rev->staff_rating }}/5 ★</strong>
                                                        </div>
                                                    @endif
                                                    @if($rev->would_recommend !== null)
                                                        <div class="mt-1">
                                                            @if($rev->would_recommend)
                                                                <span class="badge badge-success">Recommends</span>
                                                            @else
                                                                <span class="badge badge-danger">Would Not Recommend</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </td>
                                                <td style="max-width: 280px;">
                                                    @if(!empty($rev->comment))
                                                        <p class="small mb-1 text-dark">{{ $rev->comment }}</p>
                                                    @else
                                                        <span class="small text-muted">No written comment</span>
                                                    @endif

                                                    @if(is_array($rev->custom_responses) && count($rev->custom_responses) > 0)
                                                        <div class="mt-1 pt-1 border-top">
                                                            @foreach($rev->custom_responses as $cr)
                                                                <div class="small text-muted">
                                                                    <strong>{{ $cr['label'] ?? 'Field' }}:</strong> {{ $cr['value'] ?? '' }}
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </td>
                                                <td class="text-right" style="white-space: nowrap;">
                                                    <button type="button"
                                                            class="btn btn-sm {{ $rev->is_published ? 'btn-outline-success' : 'btn-outline-secondary' }} btn-toggle-review-vis mr-1"
                                                            data-url="{{ route('service_reviews.toggle_visibility', $rev->id) }}"
                                                            title="Toggle Published Status">
                                                        <i class="fas {{ $rev->is_published ? 'fa-eye' : 'fa-eye-slash' }}"></i>
                                                    </button>
                                                    <form action="{{ route('service_reviews.destroy', $rev->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this customer review?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Review">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="mt-3">
                                {{ $reviews->links() }}
                            </div>
                        @endif
                    </div>

                    <!-- TAB 2: By Service -->
                    <div class="tab-pane fade" id="tab-service-breakdown" role="tabpanel">
                        @if($serviceBreakdown->isEmpty())
                            <div class="text-center py-5 text-muted">No per-service ratings recorded yet.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Service Name</th>
                                            <th>Reviews Count</th>
                                            <th>Average Rating</th>
                                            <th>5-Star Reviews</th>
                                            <th class="text-right">View</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($serviceBreakdown as $row)
                                            @php $avg = round((float) $row->avg_rating, 1); @endphp
                                            <tr>
                                                <td class="font-weight-bold text-dark">{{ $row->service_name }}</td>
                                                <td><span class="badge badge-light border px-2 py-1">{{ $row->review_count }}</span></td>
                                                <td>
                                                    <span class="text-warning font-weight-bold mr-2">{{ number_format($avg, 1) }} ★</span>
                                                    <div class="progress d-inline-flex align-middle" style="width: 110px; height: 7px;">
                                                        <div class="progress-bar bg-warning" style="width: {{ ($avg / 5) * 100 }}%;"></div>
                                                    </div>
                                                </td>
                                                <td>{{ $row->five_star_count }}</td>
                                                <td class="text-right">
                                                    <a href="{{ route('service_reviews.index', ['service_id' => $row->service_id]) }}" class="btn btn-sm btn-outline-primary">
                                                        Filter Reviews
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <!-- TAB 3: By Staff Performer -->
                    <div class="tab-pane fade" id="tab-staff-breakdown" role="tabpanel">
                        @if($staffBreakdown->isEmpty())
                            <div class="text-center py-5 text-muted">No staff performer reviews recorded yet.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Staff Member</th>
                                            <th>Reviews Count</th>
                                            <th>Avg Staff Rating</th>
                                            <th>Avg Overall Booking</th>
                                            <th>Recommend Rate</th>
                                            <th class="text-right">View</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($staffBreakdown as $row)
                                            @php
                                                $sAvg = round((float) $row->avg_staff_rating, 1);
                                                $recPct = ((int) $row->recommend_total > 0)
                                                    ? round(((int) $row->recommend_yes / (int) $row->recommend_total) * 100, 1) . '%'
                                                    : '—';
                                            @endphp
                                            <tr>
                                                <td>
                                                    <div class="font-weight-bold text-dark">{{ $row->staff_name }}</div>
                                                    <small class="text-muted">{{ $row->staff_position ?? 'Specialist' }}</small>
                                                </td>
                                                <td><span class="badge badge-light border px-2 py-1">{{ $row->review_count }}</span></td>
                                                <td>
                                                    <span class="text-primary font-weight-bold">{{ number_format($sAvg, 1) }} / 5 ★</span>
                                                </td>
                                                <td>{{ number_format((float) $row->avg_overall_rating, 1) }} / 5 ★</td>
                                                <td>{{ $recPct }}</td>
                                                <td class="text-right">
                                                    <a href="{{ route('service_reviews.index', ['user_id' => $row->user_id]) }}" class="btn btn-sm btn-outline-primary">
                                                        Filter Reviews
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function() {
    $('.btn-toggle-review-vis').on('click', function() {
        var $btn = $(this);
        $.ajax({
            url: $btn.data('url'),
            type: 'POST',
            data: { _token: "{{ csrf_token() }}" },
            success: function(res) {
                if (res.is_published) {
                    $btn.removeClass('btn-outline-secondary').addClass('btn-outline-success')
                        .find('i').removeClass('fa-eye-slash').addClass('fa-eye');
                } else {
                    $btn.removeClass('btn-outline-success').addClass('btn-outline-secondary')
                        .find('i').removeClass('fa-eye').addClass('fa-eye-slash');
                }
                if (typeof showSuccessToast === 'function') {
                    showSuccessToast(res.message);
                }
            },
            error: function() {
                if (typeof showDangerToast === 'function') {
                    showDangerToast('Failed to update review visibility.');
                }
            }
        });
    });
});
</script>
@endpush
