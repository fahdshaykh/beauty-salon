@section('pagescript')

    <script src="{{asset('js/x-editable.js')}}"></script>

@stop

@extends('layouts.admin')

@section('title', 'Service Bookings | '. (auth()->user()->companySetting->site_name ?? ''))

@section('content')

<style>
    /* Overdue row warning highlight */
    .booking-row-overdue td {
        background-color: #fff6f6 !important;
        border-top: 1px solid #ffdede !important;
        position: relative;
    }
    .booking-row-overdue:hover td {
        background-color: #feebeb !important;
    }
    .booking-row-overdue td:first-child {
        border-left: 4px solid #dc3545 !important;
    }

    /* Overdue modern alert badge */
    .badge-overdue-container {
        display: block;
    }
    .badge-overdue-alert {
        display: inline-flex;
        align-items: center;
        background: linear-gradient(135deg, #dc3545 0%, #b02a37 100%);
        color: #ffffff !important;
        font-size: 11px;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 20px;
        box-shadow: 0 2px 6px rgba(220, 53, 69, 0.35);
        letter-spacing: 0.2px;
        animation: overdueSoftPulse 2s infinite ease-in-out;
        white-space: nowrap;
    }
    .badge-overdue-alert:hover {
        background: linear-gradient(135deg, #b02a37 0%, #8b1e28 100%);
        box-shadow: 0 4px 10px rgba(220, 53, 69, 0.5);
    }

    /* Pulsing white dot */
    .pulse-ring {
        display: inline-block;
        width: 7px;
        height: 7px;
        background-color: #ffffff;
        border-radius: 50%;
        margin-right: 6px;
        animation: pulseDot 1.5s infinite cubic-bezier(0.4, 0, 0.6, 1);
        flex-shrink: 0;
    }

    @keyframes pulseDot {
        0% {
            transform: scale(0.9);
            box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.85);
        }
        70% {
            transform: scale(1.1);
            box-shadow: 0 0 0 6px rgba(255, 255, 255, 0);
        }
        100% {
            transform: scale(0.9);
            box-shadow: 0 0 0 0 rgba(255, 255, 255, 0);
        }
    }

    @keyframes overdueSoftPulse {
        0%, 100% {
            box-shadow: 0 2px 6px rgba(220, 53, 69, 0.35);
        }
        50% {
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.65);
        }
    }

    /* Top banner alert */
    .overdue-banner {
        background: linear-gradient(135deg, #fff5f5 0%, #fef2f2 100%);
        border: 1px solid #fecaca !important;
        border-left: 5px solid #dc3545 !important;
        border-radius: 8px;
        padding: 12px 18px;
    }
    .overdue-banner-icon {
        width: 42px;
        height: 42px;
        background: rgba(220, 53, 69, 0.12);
        color: #dc3545;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        flex-shrink: 0;
    }

    /* Action three-dots dropdown styling */
    .action-dots-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        background-color: #f8f9fa;
        border: 1px solid #dee2e6;
        color: #6c757d;
        cursor: pointer;
        transition: all 0.2s ease-in-out;
    }
    .action-dots-btn:hover, 
    .action-dots-btn:focus,
    .action-dots-btn[aria-expanded="true"] {
        background-color: #e9ecef;
        border-color: #ced4da;
        color: #212529;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
    }
    .action-dots-btn.no-caret::after {
        display: none !important;
    }
    .card-body .dropdown-menu {
        border-radius: 8px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12) !important;
        border: 1px solid #e2e8f0;
        z-index: 1050;
    }
    .card-body .dropdown-item {
        padding: 8px 16px;
        font-size: 13px;
        font-weight: 500;
        color: #495057;
        cursor: pointer;
        transition: background-color 0.15s ease, color 0.15s ease;
        border: none;
        background: transparent;
        width: 100%;
        text-align: left;
    }
    .card-body .dropdown-item:hover {
        background-color: #f8f9fa;
        color: #1a202c;
    }
    .card-body .dropdown-item.text-danger:hover {
        background-color: #fff5f5;
        color: #dc3545 !important;
    }
    .table-responsive {
        min-height: 250px;
    }

    /* Status Dropdown Styling with Visible Arrow & Status Colors */
    .booking-status-select {
        min-width: 135px;
        height: 32px !important;
        padding: 4px 28px 4px 10px !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        border-radius: 6px !important;
        cursor: pointer;
        -webkit-appearance: none !important;
        -moz-appearance: none !important;
        appearance: none !important;
        background-repeat: no-repeat !important;
        background-position: right 9px center !important;
        background-size: 11px 11px !important;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23ffffff'%3E%3Cpath fill-rule='evenodd' d='M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z'/%3E%3C/svg%3E") !important;
        transition: background-color 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .booking-status-select:focus {
        outline: none;
        box-shadow: 0 0 0 0.18rem rgba(75, 73, 172, 0.25);
    }
    .booking-status-select.status-booked {
        background-color: #ffffff !important;
        color: #1e293b !important;
        border: 1px solid #cbd5e1 !important;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23475569'%3E%3Cpath fill-rule='evenodd' d='M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z'/%3E%3C/svg%3E") !important;
    }
    .booking-status-select.status-online {
        background-color: #ffc107 !important;
        color: #1e293b !important;
        border: 1px solid #e0a800 !important;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%231e293b'%3E%3Cpath fill-rule='evenodd' d='M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z'/%3E%3C/svg%3E") !important;
    }
    .booking-status-select.status-inprogress {
        background-color: #0d6efd !important;
        color: #ffffff !important;
        border: 1px solid #0b5ed7 !important;
    }
    .booking-status-select.status-completed {
        background-color: #198754 !important;
        color: #ffffff !important;
        border: 1px solid #157347 !important;
    }
    .booking-status-select.status-cancelled {
        background-color: #dc3545 !important;
        color: #ffffff !important;
        border: 1px solid #bb2d3b !important;
    }
    .booking-status-select.border-danger {
        border: 2px solid #dc3545 !important;
        box-shadow: 0 0 0 2px rgba(220, 53, 69, 0.25);
    }
    /* Dropdown option colors */
    .booking-status-select option[value="1"] {
        background-color: #ffffff;
        color: #1e293b;
        font-weight: 600;
    }
    .booking-status-select option.opt-online[value="1"] {
        background-color: #ffc107;
        color: #1e293b;
        font-weight: 600;
    }
    .booking-status-select option[value="2"] {
        background-color: #0d6efd;
        color: #ffffff;
        font-weight: 600;
    }
    .booking-status-select option[value="3"] {
        background-color: #198754;
        color: #ffffff;
        font-weight: 600;
    }
    .booking-status-select option[value="4"] {
        background-color: #dc3545;
        color: #ffffff;
        font-weight: 600;
    }
    /* Compact Select2 styling inside Assign To column */
    .assign-user-cell .select2-container {
        min-width: 145px;
    }
    .assign-user-cell .select2-container--default .select2-selection--single {
        height: 32px !important;
        border: 1px solid #ced4da !important;
        border-radius: 6px !important;
        display: flex;
        align-items: center;
    }
    .assign-user-cell .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 30px !important;
        font-size: 12.5px !important;
        padding-left: 8px !important;
        padding-right: 24px !important;
        color: #1e293b !important;
    }
    .assign-user-cell .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 30px !important;
    }
</style>

<div class="main-panel">

    <div class="content-wrapper">

        <div class="page-header">

            <h3 class="page-title">

                Service Bookings

            </h3>

            <div class="d-flex align-items-center">
                <button type="button" class="btn {{ auth()->user()->getSetting('service_bookings_filter_visible', true) ? 'btn-outline-info' : 'btn-outline-info' }} mr-2 btn-toggle-filter" data-target="#filter-card" data-key="service_bookings_filter_visible">
                    <i class="fas fa-filter mr-1"></i> <span>{{ auth()->user()->getSetting('service_bookings_filter_visible', true) ? 'Hide Filter' : 'Show Filter' }}</span>
                </button>
                @can('create bookings')
                    <a href="{{ url('service-bookings/service-bookings-create') }}" class="btn btn-primary">New Booking</a>
                @endcan
            </div>

        </div>


        <div class="card">

            <div class="card-body">

                @php
                    $overdueCount = collect($data_array)->where('is_overdue', true)->count();
                @endphp

                @if($overdueCount > 0)
                    <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center justify-content-between mb-3 overdue-banner" role="alert">
                        <div class="d-flex align-items-center">
                            <div class="overdue-banner-icon mr-3">
                                <i class="fas fa-bell"></i>
                            </div>
                            <div>
                                <h6 class="mb-0 font-weight-bold text-danger">
                                    <i class="fas fa-exclamation-triangle mr-1"></i> Overdue Service Attention Required
                                </h6>
                                <p class="mb-0 text-muted small">
                                    There {{ $overdueCount === 1 ? 'is' : 'are' }} <strong class="text-danger">{{ $overdueCount }}</strong> in-progress {{ $overdueCount === 1 ? 'booking' : 'bookings' }} exceeding allocated service time. Please review stylist progress or mark completed.
                                </p>
                            </div>
                        </div>
                        <span class="badge badge-pill badge-danger px-3 py-2 text-uppercase font-weight-bold small shadow-sm">
                            <i class="fas fa-clock mr-1"></i> {{ $overdueCount }} Overdue
                        </span>
                    </div>
                @endif

                <!-- Filter Form -->
                <div class="card mb-3" id="filter-card" style="{{ auth()->user()->getSetting('service_bookings_filter_visible', true) ? '' : 'display: none;' }}">
                    <div class="card-body">
                        <form method="GET" action="{{ route('service-bookings.index') }}">
                            
                            <div class="row">
                                <!-- Date Range Filter -->
                                <div class="col-md-6">
                                    <label for="start_date" class="form-label">Start Date</label>
                                    <div id="datepicker-popup-new" class="input-group date datepicker">
                                        <input type="text" name="start_date" id="start-date" class="form-control" value="{{ request('start_date') }}">
                                        <span class="input-group-addon input-group-append border-left">
                                        <span class="far fa-calendar input-group-text"></span>
                                        </span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="end_date" class="form-label">End Date</label>
                                    <div id="datepicker-popup-new2" class="input-group date datepicker">
                                        <input type="text" name="end_date" id="end-date" class="form-control" value="{{ request('end_date') }}">
                                        <span class="input-group-addon input-group-append border-left">
                                        <span class="far fa-calendar input-group-text"></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row g-3 mt-2">
                                <!-- Employee Filter -->
                                <div class="col-md-4">
                                    <label for="user_id" class="form-label">Employee</label>
                                    <select name="user_id" id="user_id" class="js-example-basic-single w-100">
                                        <option value="">All Employees</option>
                                        @foreach($users as $user)
                                            <option value="{{ $user->id }}" {{ request('user_id') == $user->id ? 'selected' : '' }}>
                                                {{ $user->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Service Filter -->
                                <div class="col-md-4">
                                    <label for="service_id" class="form-label">Service</label>
                                    <select name="service_id" id="service_id" class="js-example-basic-single w-100">
                                        <option value="">All Services</option>
                                        @foreach($services as $service)
                                            <option value="{{ $service->id }}" {{ request('service_id') == $service->id ? 'selected' : '' }}>
                                                {{ $service->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Status Filter -->
                                <div class="col-md-4">
                                    <label for="status" class="form-label">Status</label>
                                    <select name="status" id="status" class="js-example-basic-single w-100">
                                        <option value="">All Statuses</option>
                                        @foreach(\App\ServiceBooking::filterStatuses() as $key => $label)
                                            <option value="{{ $key }}" {{ (string) request('status') === (string) $key ? 'selected' : '' }}>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="row g-3 mt-2">
                                <!-- Booking Source Filter -->
                                <div class="col-md-4">
                                    <label for="booking_source" class="form-label">Booking Source</label>
                                    <select name="booking_source" id="booking_source" class="js-example-basic-single w-100">
                                        <option value="">All Booking Sources</option>
                                        <option value="online" {{ request('booking_source') === 'online' ? 'selected' : '' }}>Online Booking Only</option>
                                        <option value="manual" {{ request('booking_source') === 'manual' ? 'selected' : '' }}>Company / In-House Only</option>
                                    </select>
                                </div>

                                <!-- Service Location (is_home_service) Filter -->
                                <div class="col-md-4">
                                    <label for="is_home_service" class="form-label">Service Location</label>
                                    <select name="is_home_service" id="is_home_service" class="js-example-basic-single w-100">
                                        <option value="">All Service Locations</option>
                                        <option value="1" {{ (string) request('is_home_service') === '1' ? 'selected' : '' }}>Home Service Only</option>
                                        <option value="0" {{ (string) request('is_home_service') === '0' ? 'selected' : '' }}>At Shop / Office Only</option>
                                    </select>
                                </div>

                                <!-- Delayed In-Progress Filter -->
                                <div class="col-md-4">
                                    <label for="delayed_only" class="form-label">Progress / Delay</label>
                                    <select name="delayed_only" id="delayed_only" class="js-example-basic-single w-100">
                                        <option value="">All Progress States</option>
                                        <option value="1" {{ (string) request('delayed_only') === '1' ? 'selected' : '' }}>Delayed In-Progress Only</option>
                                        <option value="0" {{ (string) request('delayed_only') === '0' ? 'selected' : '' }}>On-Time In-Progress Only</option>
                                    </select>
                                </div>
                            </div>

                            

                            <div class="row g-3 mt-2 align-items-end">
                                <!-- Payment Status Filter -->
                                <div class="col-md-3">
                                    <label for="payment_status" class="form-label">Payment Status</label>
                                    <select name="payment_status" id="payment_status" class="js-example-basic-single w-100">
                                        <option value="">All Payment Statuses</option>
                                        <option value="paid" {{ request('payment_status') === 'paid' ? 'selected' : '' }}>Paid</option>
                                        <option value="unpaid" {{ request('payment_status') === 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                                        <option value="partial" {{ request('payment_status') === 'partial' ? 'selected' : '' }}>Partial</option>
                                    </select>
                                </div>

                                <!-- Customer Name or Phone Filter -->
                                <div class="col-md-3">
                                    <label for="customer_search" class="form-label">Customer Name or Phone</label>
                                    <input type="text" name="customer_search" id="customer_search" class="form-control" value="{{ request('customer_search') ?? request('customer_name') }}" placeholder="Enter customer name or phone">
                                </div>

                                <!-- Invoice Filter -->
                                <div class="col-md-3">
                                    <label for="filter_invoice" class="form-label">Invoice</label>
                                    <input type="text" name="invoice" id="filter_invoice" class="form-control" value="{{ request('invoice') }}" placeholder="Enter invoice number">
                                </div>

                                <!-- Buttons -->
                                <div class="col-md-3 d-flex gap-2">
                                    <button type="submit" class="btn btn-primary w-100">Apply</button>
                                    <a href="{{ route('service-bookings.index') }}" class="btn btn-outline-warning btn-icon-text w-50 ml-1">
                                        <i class="fas fa-redo btn-icon-prepend"></i>
                                        Reset
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>


                <h4 class="card-title"></h4>

                <!-- Pagination & Sorting Dropdown -->
                <div class="row align-items-center justify-content-between mb-2">
                    <div class="col-md-4 mb-2 mb-md-0">
                        <div class="pagination-dropdown mb-0">
                            <form class="form-inline">
                                <div class="form-group">
                                    <label for="rows">Records:&nbsp;</label>
                                    <select class="form-control form-control-sm" id="rows" name="rows">
                                        <option value="5" @if($rows == 5) selected @endif > 5 </option>
                                        <option value="10" @if($rows == 10) selected @endif > 10 </option>
                                        <option value="20" @if($rows == 20) selected @endif > 20 </option>
                                        <option value="50" @if($rows == 50) selected @endif > 50 </option>
                                        <option value="100" @if($rows == 100) selected @endif > 100 </option>
                                        <option value="500" @if($rows == 500) selected @endif > 500 </option>
                                    </select>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="col-md-8 d-flex justify-content-md-end">
                        <form method="GET" action="{{ route('service-bookings.index') }}" class="form-inline flex-wrap" id="bookingSortForm">
                            @foreach(['service_id', 'user_id', 'start_date', 'end_date', 'status', 'booking_source', 'is_home_service', 'delayed_only', 'payment_status', 'customer_search', 'customer_name', 'primary_phone', 'invoice', 'customer_id', 'rows'] as $preserveParam)
                                @if(request()->filled($preserveParam))
                                    <input type="hidden" name="{{ $preserveParam }}" value="{{ request($preserveParam) }}">
                                @endif
                            @endforeach

                            <div class="form-group mr-2 mb-1 mb-sm-0">
                                <label for="sort_by" class="mr-2 mb-0 font-weight-medium">Sorting Field:</label>
                                <select class="form-control form-control-sm" id="sort_by" name="sort_by">
                                    @foreach($sortFields as $fieldKey => $fieldLabel)
                                        <option value="{{ $fieldKey }}" {{ $sortBy === $fieldKey ? 'selected' : '' }}>
                                            {{ $fieldLabel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group mr-2 mb-1 mb-sm-0">
                                <select class="form-control form-control-sm" id="sort_dir" name="sort_dir" aria-label="Sort direction">
                                    <option value="asc" {{ $sortDir === 'asc' ? 'selected' : '' }}>Asc</option>
                                    <option value="desc" {{ $sortDir === 'desc' ? 'selected' : '' }}>Desc</option>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm px-3">Sort</button>
                        </form>
                    </div>
                </div>

                <div class="row">

                    <div class="col-12">

                        <div class="table-responsive">

                            <table class="table table-striped">

                                <thead>

                                    <tr class="bg-primary text-white">

                                        <th>Inv</th>

                                        <th>Assign To</th>

                                        <th>Customer</th>

                                        <th>Phone</th>

                                        <th style="width: 10%;">Services</th>

                                        <th>Price</th>

                                        <th>Book Date</th>

                                        <th>Book Time</th>

                                        <th>Status</th>

                                        <th style="width: 5%;">Progress</th>

                                        <th class="text-center" style="width: 80px;">Actions</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php $num = 1; ?>

                                    @forelse($data_array as $key => $book)
                                    @php
                                        $isAdmin = auth()->user()->hasRole('admin');
                                    @endphp

                                    <tr class="{{ !empty($book['is_overdue']) ? 'booking-row-overdue' : '' }}">

                                        <td>{{$book['invoice']}}</td>

                                        <td class="assign-user-cell" style="min-width: 155px;">
                                            @if($isAdmin)
                                                <select id="assign_user_{{ $book['id'] }}"
                                                        class="form-control form-control-sm js-example-basic-single assign-user-select w-100"
                                                        data-booking_id="{{ $book['id'] }}"
                                                        data-previous_user_id="{{ $book['user_id'] ?? '' }}"
                                                        autocomplete="off"
                                                        onchange="assignBookingUser(this);"
                                                        style="width: 100%;">
                                                    @foreach($users as $staff)
                                                        <option value="{{ $staff->id }}" {{ (int)($book['user_id'] ?? 0) === (int)$staff->id ? 'selected' : '' }}>
                                                            {{ $staff->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            @else
                                                {{$book['user_name']}}
                                            @endif
                                        </td>

                                        <td>{{$book['customer_name']}}</td>

                                        <td>{{$book['primary_phone']}}</td>

                                        <td style="max-width: 200px;">
                                            @forelse($book['services'] as $service)
                                                <span class="badge me-1 mb-1 badge-pill"
                                                    style="background-color: {{ $service['color'] }}; 
                                                            color: {{ \Illuminate\Support\Str::startsWith($service['color'], '#fff') || 
                                                                    \Illuminate\Support\Str::startsWith($service['color'], '#FFF') ? '#000' : '#fff' }};">
                                                    {{ $service['name'] }}
                                                </span>
                                            @empty
                                                <span class="text-muted fst-italic">No services</span>
                                            @endforelse
                                        </td>

                                        <td>
                                            <div class="font-weight-bold text-dark">{{ currency_symbol() }}{{ number_format($book['total_with_vat'] ?? $book['total_price'], 2) }}</div>
                                            @php
                                                $pStatus = $book['payment_status'] ?? 'unpaid';
                                                $pPaid = (float)($book['amount_paid'] ?? 0);
                                                $pPending = (float)($book['amount_pending'] ?? 0);
                                                $pMethod = trim((string)($book['payment_method'] ?? ''));
                                            @endphp
                                            @if($pStatus === 'paid')
                                                <span class="badge badge-success text-white" style="font-size: 10px; padding: 2px 5px;" title="Fully Paid ({{ currency_symbol() }}{{ number_format($pPaid, 2) }})">
                                                    <i class="fas fa-check-circle mr-1"></i>Paid
                                                </span>
                                            @elseif(in_array($pStatus, ['partial', 'partially_paid'], true))
                                                <span class="badge badge-warning text-dark font-weight-bold" style="font-size: 10px; padding: 2px 5px;" title="Paid: {{ currency_symbol() }}{{ number_format($pPaid, 2) }} | Due: {{ currency_symbol() }}{{ number_format($pPending, 2) }}">
                                                    <i class="fas fa-hourglass-half mr-1"></i>Partial ({{ currency_symbol() }}{{ number_format($pPending, 2) }} due)
                                                </span>
                                            @else
                                                <span class="badge badge-danger" style="font-size: 10px; padding: 2px 5px;" title="Unpaid: {{ currency_symbol() }}{{ number_format($pPending, 2) }} due">
                                                    <i class="fas fa-exclamation-circle mr-1"></i>Unpaid
                                                </span>
                                            @endif
                                            @if($pMethod !== '' && ($pPaid > 0 || $pStatus === 'paid' || in_array($pStatus, ['partial', 'partially_paid'], true)))
                                                <span class="badge badge-light border text-dark mt-1" style="font-size: 10px; padding: 2px 5px;" title="Paid via {{ ucfirst($pMethod) }}">
                                                    <i class="fas fa-credit-card mr-1 text-primary"></i>{{ ucfirst($pMethod) }}
                                                </span>
                                            @elseif($pMethod === 'pay_later')
                                                <span class="badge badge-light border text-dark mt-1" style="font-size: 10px; padding: 2px 5px;" title="Customer selected Pay Later (after service done)">
                                                    <i class="fas fa-clock mr-1 text-warning"></i>Pay Later
                                                </span>
                                            @endif
                                        </td>

                                        <td style="width: 10%;">{{$book['due_date']}}</td>

                                        <td style="width: 11%;">
                                            <div class="d-flex flex-column">
                                                <span class="font-weight-bold text-dark">{{ $book['due_time'] }}</span>
                                                <small class="text-muted d-inline-flex align-items-center mt-1">
                                                    <i class="far fa-clock mr-1 text-secondary"></i> {{ $book['service_time'] ?? 30 }}m
                                                </small>
                                            </div>
                                        </td>

                                        <td style="width: 10%;">
                                            @php
                                                $isOnlineBooking = !empty($book['is_online_booking']);
                                                $statuses = \App\ServiceBooking::rowStatuses($isOnlineBooking);

                                                $currentStatus = (int) $book['service_status'];
                                                $isFinal       = in_array($currentStatus, [3, 4]);   // Completed or Cancel

                                                $statusColorClass = match ($currentStatus) {
                                                    2 => 'status-inprogress',
                                                    3 => 'status-completed',
                                                    4 => 'status-cancelled',
                                                    default => $isOnlineBooking ? 'status-online' : 'status-booked',
                                                };
                                                $overdueClass = !empty($book['is_overdue']) ? 'border-danger font-weight-bold' : '';
                                            @endphp

                                            <div class="form-group mb-1">

                                                {{-- 1. ADMIN / EDITABLE → show styled status dropdown  --}}
                                                @if($isAdmin || !$isFinal)
                                                    <select class="form-control form-control-sm booking-status-select {{ $statusColorClass }} {{ $overdueClass }}"
                                                            id="booking-status-{{ $book['id'] }}"
                                                            autocomplete="off"
                                                            data-booking_id="{{ $book['id'] }}"
                                                            data-current_status="{{ $currentStatus }}"
                                                            data-is_online="{{ $isOnlineBooking ? '1' : '0' }}"
                                                            data-total="{{ $book['total_with_vat'] ?? $book['total_price'] }}"
                                                            data-paid="{{ $book['amount_paid'] ?? 0 }}"
                                                            data-pending="{{ $book['amount_pending'] ?? 0 }}"
                                                            data-payment_status="{{ $book['payment_status'] ?? 'unpaid' }}"
                                                            data-invoice="{{ $book['invoice'] }}"
                                                            data-customer="{{ $book['customer_name'] }}"
                                                            onchange="changeLevel(this);">
                                                        @foreach($statuses as $key => $label)
                                                            <option value="{{ $key }}"
                                                                    class="{{ ((int)$key === 1 && $isOnlineBooking) ? 'opt-online' : '' }}"
                                                                    {{ $key == $currentStatus ? 'selected' : '' }}>
                                                                {{ $label }}
                                                            </option>
                                                        @endforeach
                                                    </select>

                                                {{-- 2. NON-ADMIN → final status → show badge only  --}}
                                                @else
                                                    <button type="button" class="btn btn-{{ $currentStatus == 3 ? 'success' : 'danger' }} p-2">
                                                        {{ $statuses[$currentStatus] }}
                                                    </button>
                                                @endif

                                            </div>

                                            <div class="mt-1 service-mode-badge" style="margin-left: 12px;">
                                                @if(!empty($book['is_home_service']))
                                                    <span class="badge text-warning border border-warning"
                                                          style="font-size: 11px; padding: 2px 7px; border-radius: 12px; background: rgba(255, 193, 7, 0.12);"
                                                          title="{{ $book['booking_address'] ?? 'Home / On-Site Service' }}">
                                                        <i class="fas fa-home mr-1"></i> Home Service
                                                    </span>
                                                @else
                                                    <span class="badge"
                                                          style="font-size: 11px; padding: 2px 7px; border-radius: 12px; color: #1e293b; background: #f1f5f9; border: 1px solid #64748b;"
                                                          title="At Facility / Office / Shop">
                                                        <i class="fas fa-store mr-1"></i> At Shop / Office
                                                    </span>
                                                @endif
                                            </div>
                                        </td>

                                        <td class="progress-delay-cell" style="min-width: 100px;">
                                            @if((int)$book['service_status'] === 2 && !empty($book['started_at_display']))
                                                <div class="small font-weight-bold text-dark" title="Started at {{ $book['started_at_full'] ?? $book['started_at_display'] }}">
                                                    <i class="far fa-play-circle text-primary mr-1"></i>Started: {{ $book['started_at_display'] }}
                                                </div>
                                                @if(!empty($book['is_overdue']))
                                                    <div class="badge-overdue-container mt-1">
                                                        <span class="badge-overdue-alert" title="Expected finish: {{ $book['expected_end_display'] ?? '' }} ({{ $book['service_time'] ?? 30 }}m allocated)">
                                                            <span class="pulse-ring"></span>
                                                            <i class="fas fa-exclamation-triangle mr-1"></i>
                                                            <span>Delayed +{{ $book['overdue_text'] }}</span>
                                                        </span>
                                                    </div>
                                                @else
                                                    <div class="small text-success mt-1" title="Expected finish: {{ $book['expected_end_display'] ?? '' }}">
                                                        <i class="far fa-clock mr-1"></i>Due {{ $book['expected_end_display'] ?? '' }}
                                                        @if(!empty($book['remaining_text']))
                                                            <span class="text-muted">({{ $book['remaining_text'] }} left)</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            @elseif((int)$book['service_status'] === 3)
                                                @if(!empty($book['started_at_display']))
                                                    <div class="small text-muted" title="Started at {{ $book['started_at_full'] ?? $book['started_at_display'] }}">
                                                        <i class="far fa-play-circle text-primary mr-1"></i>Started: {{ $book['started_at_display'] }}
                                                    </div>
                                                @endif
                                                @if(!empty($book['finished_at_display']))
                                                    <div class="small font-weight-bold text-dark {{ !empty($book['started_at_display']) ? 'mt-1' : '' }}" title="Finished at {{ $book['finished_at_full'] ?? $book['finished_at_display'] }}">
                                                        <i class="fas fa-flag-checkered text-success mr-1"></i>Finished: {{ $book['finished_at_display'] }}
                                                    </div>
                                                @endif
                                                @if(!empty($book['actual_duration_text']))
                                                    <div class="mt-1">
                                                        <span class="badge"
                                                              style="font-size: 11px; padding: 3px 8px; border-radius: 12px; background: rgba(25, 135, 84, 0.12); color: #157347; border: 1px solid rgba(25, 135, 84, 0.35);"
                                                              title="Total time taken from In-Progress to Completed">
                                                            <i class="fas fa-stopwatch mr-1"></i>Taken: {{ $book['actual_duration_text'] }}
                                                        </span>
                                                    </div>
                                                @endif
                                                @if(empty($book['started_at_display']) && empty($book['finished_at_display']))
                                                    <span class="text-muted small">—</span>
                                                @endif
                                            @elseif((int)$book['service_status'] === 1)
                                                <span class="badge"
                                                      style="font-size: 14px; padding: 3px 14px; border-radius: 12px; background: rgba(255, 193, 7, 0.16); color: #92400e; border: 1px solid #f59e0b;"
                                                      title="Waiting for service to start">
                                                    <i class="fas fa-hourglass-half mr-1"></i>In Waiting
                                                </span>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                        

                                        <td class="text-center align-middle">
                                            <div class="dropdown">
                                                <button class="btn btn-sm action-dots-btn no-caret" 
                                                        type="button" 
                                                        id="actionDropdown_{{ $book['id'] }}" 
                                                        data-toggle="dropdown" 
                                                        aria-haspopup="true" 
                                                        aria-expanded="false" 
                                                        title="Actions">
                                                    <i class="fas fa-ellipsis-v"></i>
                                                </button>
                                                <div class="dropdown-menu dropdown-menu-right py-2" aria-labelledby="actionDropdown_{{ $book['id'] }}" style="min-width: 205px;">
                                                    <button type="button" 
                                                            class="dropdown-item btn-view-payment-history d-flex align-items-center" 
                                                            data-booking_id="{{ $book['id'] }}" 
                                                            data-invoice="{{ $book['invoice'] }}"
                                                            data-customer="{{ $book['customer_name'] }}"
                                                            data-total="{{ $book['total_with_vat'] ?? $book['total_price'] }}"
                                                            data-paid="{{ $book['amount_paid'] ?? 0 }}"
                                                            data-pending="{{ $book['amount_pending'] ?? 0 }}"
                                                            data-payment_status="{{ $book['payment_status'] ?? 'unpaid' }}">
                                                        <i class="fas fa-receipt fa-fw text-success mr-2"></i> Payment History
                                                    </button>

                                                    @can('view invoices')
                                                    <a class="dropdown-item d-flex align-items-center" href="{{ url('view-booking', $book['id']) }}">
                                                        <i class="fa fa-eye fa-fw text-info mr-2"></i> View / Send Invoice
                                                    </a>
                                                    @endcan

                                                    @can('booking inventory')
                                                    <a class="dropdown-item d-flex align-items-center" href="{{ route('service-bookings.edit-inventory', $book['id']) }}">
                                                        <i class="fa fa-box fa-fw text-warning mr-2"></i> update Inventory
                                                    </a>
                                                    @endcan

                                                    @can('edit bookings')
                                                    <a class="dropdown-item d-flex align-items-center" href="{{ url('service-bookings/edit', $book['id']) }}">
                                                        <i class="fas fa-pencil-alt fa-fw text-primary mr-2"></i> Edit Booking
                                                    </a>
                                                    @endcan

                                                    @can('delete bookings')
                                                    <div class="dropdown-divider"></div>
                                                    <a class="dropdown-item d-flex align-items-center text-danger" 
                                                       href="{{ url('service-bookings/destroy', $book['id']) }}"
                                                       onclick="return confirm('Are you sure to delete?')">
                                                        <i class="fas fa-trash fa-fw text-danger mr-2"></i> Delete Booking
                                                    </a>
                                                    @endcan
                                                </div>
                                            </div>
                                        </td>


                                    </tr>

                                    <?php $num++; ?>

                                    @empty

                                    <tr style="text-align: center">
                                        <td colspan='11'> No Data Available</td>
                                    </tr>

                                    @endforelse

                                </tbody>

                            </table>

                        </div>

                    </div>

                </div>

                <!-- Pagination Links -->
                <div class="row">
                    <div class="col-12 mt-4">
                        <p>Showing {{ $bookings->firstItem() }} to {{ $bookings->lastItem() }} of {{ $bookings->total() }} entries</p>
                        {{ $bookings->links() }}
                    </div>
                </div>

            </div>

        </div>

    </div>

{{-- ==================== CANCEL MODAL ==================== --}}
<div class="modal fade" id="cancel-modal" tabindex="-1" aria-labelledby="CancelModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="CancelModalLabel">Cancel Booking</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="cancel-form" method="POST" action="{{ route('service-bookings.cancel') }}">
                @csrf
                <div class="modal-body">
                    <div class="form-group">
                        <label for="cancel-reason">Reason for Cancellation</label>
                        <textarea class="form-control" id="cancel-reason" name="reason" required></textarea>
                    </div>
                    <input type="hidden" id="cancel-booking-id" name="booking_id">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Submit Cancellation</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ==================== PAYMENT MODAL ==================== --}}
<div class="modal fade" id="payment-modal" tabindex="-1" aria-labelledby="ModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold text-dark" id="ModalLabel">
                    <i class="fas fa-money-check-alt text-primary mr-2"></i>Collect Payment & Complete Booking
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="payment-form" action="{{ url('change-booking-status') }}" method="post" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <!-- Financial Summary Card -->
                    <div class="card bg-light border p-3 mb-3" style="border-radius: 6px;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="font-weight-bold text-dark" id="modal-booking-ref">Booking</span>
                            <span class="badge badge-info" id="modal-payment-context-badge">Settlement</span>
                        </div>
                        <div class="row text-center">
                            <div class="col-4 border-right">
                                <small class="text-muted d-block">Total</small>
                                <span class="font-weight-bold text-dark">{{ currency_symbol() }}<span id="modal-total-display">0.00</span></span>
                            </div>
                            <div class="col-4 border-right">
                                <small class="text-muted d-block">Advance Paid</small>
                                <span class="font-weight-bold text-success">{{ currency_symbol() }}<span id="modal-paid-display">0.00</span></span>
                            </div>
                            <div class="col-4">
                                <small class="text-muted d-block">Balance Due</small>
                                <span class="font-weight-bold text-danger">{{ currency_symbol() }}<span id="modal-pending-display">0.00</span></span>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Amount -->
                    <div class="form-group mb-3">
                        <label class="font-weight-bold text-dark mb-1">
                            Amount to Collect <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-primary text-white">{{ currency_symbol() }}</span>
                            <input type="number" step="0.01" min="0.01" 
                                   class="form-control font-weight-bold" 
                                   id="modal_payment_amount" name="payment_amount" 
                                   required>
                        </div>
                        <small class="text-muted">Defaults to remaining balance due.</small>
                    </div>

                    <!-- Payment Method -->
                    <div class="form-group mb-3">
                        <label class="font-weight-bold text-dark mb-1">Select Payment Method <span class="text-danger">*</span></label>
                        <select class="form-control" name="payment_method" id="payment_method" required>
                            <option value="">Choose Payment Method</option>
                            @if(isset($payment_methods) && $payment_methods->count() > 0)
                                @foreach($payment_methods as $pm)
                                    <option value="{{ strtolower($pm->method) }}" 
                                            data-fields="{{ json_encode($pm->fields ?? []) }}"
                                            data-description="{{ $pm->description ?? '' }}">
                                        {{ $pm->method }}
                                    </option>
                                @endforeach
                            @else
                                <option value="cash">Cash</option>
                                <option value="card" data-fields='[{"name":"last_4_digits","label":"Card Last 4 Digits","type":"number","required":false}]'>Card</option>
                                <option value="cheque" data-fields='[{"name":"cheque_number","label":"Cheque Number","type":"text","required":true}]'>Cheque</option>
                                <option value="bank transfer" data-fields='[{"name":"transaction_ref","label":"Transaction Reference #","type":"text","required":true}]'>Bank Transfer</option>
                            @endif
                        </select>
                        <small id="payment-method-desc" class="form-text text-muted mt-1" style="display:none;"></small>
                    </div>

                    <!-- Dynamic Transaction Inputs -->
                    <div id="dynamic-payment-fields-wrapper" class="card bg-light border p-3 mb-3" style="display:none;">
                        <h6 class="font-weight-bold text-dark small mb-2">
                            <i class="fas fa-list-alt text-primary mr-1"></i> Transaction Details
                        </h6>
                        <div id="dynamic-payment-fields-container"></div>
                    </div>

                    <!-- Payment Proof Document (Max 2MB) -->
                    <div class="form-group mb-3">
                        <label class="font-weight-bold text-dark mb-1">Payment Proof / Receipt (Optional)</label>
                        <div class="custom-file">
                            <input type="file" class="custom-file-input" id="completion_payment_file" name="payment_file" accept=".jpg,.jpeg,.png,.gif,.svg,.pdf,.doc,.docx">
                            <label class="custom-file-label text-truncate" for="completion_payment_file" id="completion_payment_file_label">Choose receipt or proof file...</label>
                        </div>
                        <small class="text-muted d-block mt-1">Accepted: PDF, JPG, PNG, DOCX (Max 2MB)</small>
                        <div id="completion-file-size-error" class="text-danger small mt-1 font-weight-bold" style="display:none;">
                            <i class="fas fa-exclamation-circle mr-1"></i>File size exceeds 2MB. Please choose a smaller file.
                        </div>
                    </div>

                    <input type="hidden" id="invoice" name="invoice">
                    <input type="hidden" id="service_status" name="service_status" value="3">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success font-weight-bold" id="btn-submit-payment">
                        <i class="fas fa-check mr-1"></i> Settle & Complete Booking
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ==================== PAYMENT HISTORY & ADD PAYMENT MODAL ==================== --}}
<div class="modal fade" id="payment-history-modal" tabindex="-1" aria-labelledby="PaymentHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold text-dark" id="PaymentHistoryModalLabel">
                    <i class="fas fa-receipt text-success mr-2"></i>Booking Payment Ledger & History
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Booking Header Summary -->
                <div class="card bg-light border p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="font-weight-bold text-primary mb-0" id="hist-invoice-customer">Booking</h6>
                        <div class="d-flex align-items-center">
                            <span id="hist-discount-badge" class="mr-2" style="display:none;"></span>
                            <span id="hist-status-badge"></span>
                        </div>
                    </div>
                    <div class="row text-center mt-2" id="hist-summary-row">
                        <div class="col-4 border-right" id="hist-box-total">
                            <small class="text-muted d-block">Total Price</small>
                            <span class="font-weight-bold text-dark h6 mb-0">{{ currency_symbol() }}<span id="hist-total">0.00</span></span>
                        </div>
                        <div class="col-4 border-right" id="hist-box-paid">
                            <small class="text-muted d-block">Total Paid</small>
                            <span class="font-weight-bold text-success h6 mb-0">{{ currency_symbol() }}<span id="hist-paid">0.00</span></span>
                        </div>
                        <div class="col-4" id="hist-box-pending">
                            <small class="text-muted d-block">Remaining Balance</small>
                            <span class="font-weight-bold text-danger h6 mb-0">{{ currency_symbol() }}<span id="hist-pending">0.00</span></span>
                        </div>
                        <div class="col-3" id="hist-box-discount" style="display:none;">
                            <small class="text-muted d-block">Discount Given</small>
                            <span class="font-weight-bold text-warning h6 mb-0">{{ currency_symbol() }}<span id="hist-discount">0.00</span></span>
                        </div>
                    </div>
                </div>

                <!-- Past Payments Table -->
                <h6 class="font-weight-bold text-dark mb-2">
                    <i class="fas fa-history text-secondary mr-1"></i> Payment Transactions
                </h6>
                <div class="table-responsive mb-4">
                    <table class="table table-sm table-bordered" id="hist-payments-table">
                        <thead class="bg-primary text-white">
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Details / Ref</th>
                                <th>Proof</th>
                                <th>Recorded By</th>
                            </tr>
                        </thead>
                        <tbody id="hist-payments-tbody">
                            <!-- Injected by AJAX -->
                        </tbody>
                    </table>
                </div>

                <!-- Add Payment Section (if balance remains) -->
                <div id="hist-add-payment-section" class="border rounded p-3 bg-white shadow-sm" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                        <h6 class="font-weight-bold text-success mb-0">
                            <i class="fas fa-plus-circle mr-1"></i> Record Payment / Installment
                        </h6>
                        <small class="text-muted">Collect payment without changing booking status</small>
                    </div>

                    <form id="hist-add-payment-form" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" id="hist-add-booking-id" name="booking_id">
                        <div class="row">
                            <div class="col-md-4 mb-2">
                                <label class="small font-weight-bold text-dark">Amount <span class="text-danger">*</span></label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-primary text-white">{{ currency_symbol() }}</span>
                                    <input type="number" step="0.01" min="0.01" class="form-control" name="payment_amount" id="hist_add_amount" required>
                                </div>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="small font-weight-bold text-dark">Payment Method <span class="text-danger">*</span></label>
                                <select class="form-control form-control-sm" name="payment_method" id="hist_add_payment_method" required>
                                    <option value="">Payment Method</option>
                                    @if(isset($payment_methods) && $payment_methods->count() > 0)
                                        @foreach($payment_methods as $pm)
                                            <option value="{{ strtolower($pm->method) }}" 
                                                    data-fields="{{ json_encode($pm->fields ?? []) }}">
                                                {{ $pm->method }}
                                            </option>
                                        @endforeach
                                    @else
                                        <option value="cash">Cash</option>
                                        <option value="card">Card</option>
                                        <option value="bank transfer">Bank Transfer</option>
                                        <option value="cheque">Cheque</option>
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="small font-weight-bold text-dark">Payment Date</label>
                                <input type="date" class="form-control form-control-sm" name="payment_date" value="{{ date('Y-m-d') }}">
                            </div>
                        </div>

                        <!-- Dynamic fields for Add Payment -->
                        <div id="hist-add-dynamic-fields-wrapper" class="card bg-light border p-2 mb-2" style="display:none;">
                            <div id="hist-add-dynamic-fields-container" class="row"></div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <label class="small font-weight-bold text-dark">Proof Document (Optional, &le;2MB)</label>
                                <input type="file" class="form-control form-control-sm" id="hist_add_file" name="payment_file" accept=".jpg,.jpeg,.png,.gif,.svg,.pdf,.doc,.docx">
                                <div id="hist-add-file-error" class="text-danger small font-weight-bold mt-1" style="display:none;">
                                    File exceeds 2MB!
                                </div>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="small font-weight-bold text-dark">Notes (Optional)</label>
                                <input type="text" class="form-control form-control-sm" name="notes" placeholder="e.g. Advance or installment">
                            </div>
                        </div>

                        <div class="text-end mt-2">
                            <button type="submit" class="btn btn-sm btn-success font-weight-bold" id="btn-submit-hist-payment">
                                <i class="fas fa-check mr-1"></i> Save Payment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

   

    @endsection

<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
<!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function () {
    if (typeof $.fn.tooltip === 'function') {
        $('[data-toggle="tooltip"]').tooltip();
    }
    let originalStatus = {};

    function applyStatusSelectColor($select, statusVal) {
        const val = parseInt(statusVal !== undefined ? statusVal : $select.val(), 10);
        const isOnline = String($select.data('is_online')) === '1';
        $select.removeClass('status-booked status-online status-inprogress status-completed status-cancelled');

        if (val === 2) {
            $select.addClass('status-inprogress');
        } else if (val === 3) {
            $select.addClass('status-completed');
        } else if (val === 4) {
            $select.addClass('status-cancelled');
        } else {
            $select.addClass(isOnline ? 'status-online' : 'status-booked');
        }
    }

    function syncStatusDropdownsFromServer() {
        $('.booking-status-select').each(function () {
            const $sel = $(this);
            const serverStatus = $sel.attr('data-current_status');
            if (serverStatus !== undefined && serverStatus !== '') {
                $sel.val(String(serverStatus));
                applyStatusSelectColor($sel, serverStatus);
            }
        });
    }

    syncStatusDropdownsFromServer();
    $(window).on('pageshow', syncStatusDropdownsFromServer);

    // 1. Capture original value on focus / mousedown
    $(document).on('focus mousedown', 'select.booking-status-select', function () {
        const $select = $(this);
        const bookingId = $select.data('booking_id');
        originalStatus[bookingId] = $select.attr('data-current_status') || $select.val();
    });

    // 1b. Admin-only Assign To Select2 AJAX update
    window.assignBookingUser = function (selectEl) {
        const $select = $(selectEl);
        const bookingId = String($select.attr('data-booking_id') || '');
        const newUserId = String($select.val() || '');
        const prevUserId = String($select.attr('data-previous_user_id') || '');

        if (!bookingId || !newUserId || newUserId === prevUserId || $select.data('assigning')) {
            return;
        }

        $select.data('assigning', true);

        $.ajax({
            type: "POST",
            url: `{{ url('service-bookings') }}/${bookingId}/assign-user`,
            data: {
                user_id: newUserId,
                _token: "{{ csrf_token() }}"
            },
            success: function (response) {
                $select.attr('data-previous_user_id', newUserId);
                $select.data('previous_user_id', newUserId);
                iziToast.success({
                    title: 'Assigned',
                    message: response.success || 'Employee assigned successfully.',
                    position: 'topRight'
                });
            },
            error: function (xhr) {
                $select.val(prevUserId);
                if (typeof $.fn.select2 === 'function') {
                    $select.trigger('change.select2');
                }
                iziToast.error({
                    title: 'Failed',
                    message: xhr.responseJSON?.error || xhr.responseJSON?.message || 'Failed to reassign user.',
                    position: 'topRight'
                });
            },
            complete: function () {
                $select.data('assigning', false);
            }
        });
    };

    // 2. Change handler
    window.changeLevel = function (level) {
        const $select = $(level);
        const bookingId = $select.data('booking_id');
        const newStatus = $select.val();
        applyStatusSelectColor($select, newStatus);

        if (newStatus == 3) {
            const pending = parseFloat($select.data('pending')) || 0;
            const paid = parseFloat($select.data('paid')) || 0;
            const total = parseFloat($select.data('total')) || 0;
            const invoice = $select.data('invoice') || bookingId;
            const customer = $select.data('customer') || '';

            // If already fully paid upfront (pending <= 0)
            if (pending <= 0) {
                // Bypass payment modal and complete immediately
                sendStatusAjax(bookingId, 3, $select, function() {
                    iziToast.info({
                        title: 'Completed',
                        message: 'Booking was already fully paid in advance. Marked as Completed.',
                        position: 'topRight'
                    });
                });
                return;
            }

            // Populate payment modal with financial context
            $('#invoice').val(bookingId);
            $('#service_status').val(newStatus);
            $('#modal-booking-ref').text('Booking #' + invoice + (customer ? ' - ' + customer : ''));
            $('#modal-total-display').text(total.toFixed(2));
            $('#modal-paid-display').text(paid.toFixed(2));
            $('#modal-pending-display').text(pending.toFixed(2));
            $('#modal_payment_amount').val(pending.toFixed(2)).attr('max', pending.toFixed(2));
            $('#modal-payment-context-badge').text(paid > 0 ? 'Remaining Balance' : 'Full Settlement');

            $('#payment-modal').modal('show');
            return;
        }

        if (newStatus == 4) {
            $('#cancel-booking-id').val(bookingId);
            $('#cancel-modal').modal('show');
            return;
        }

        // For Booked / In-Progress → direct update
        sendStatusAjax(bookingId, newStatus, $select);
    };

    // 3. AJAX to update status
    function sendStatusAjax(bookingId, status, $select, callback) {
        $.ajax({
            type: "POST",
            url: "{{ url('booking-status') }}",
            data: {
                id: bookingId,
                service_status: status,
                _token: "{{ csrf_token() }}"
            },
            success: function (response) {
                iziToast.success({
                    title: 'Updated',
                    message: response.success || 'Status updated successfully.',
                    position: 'topRight'
                });

                $select.attr('data-current_status', String(status)).val(String(status));
                applyStatusSelectColor($select, status);
                delete originalStatus[bookingId];

                // Update Progress / Delay cell live based on new status
                const $row = $select.closest('tr');
                const $progressCell = $row.find('.progress-delay-cell');
                const statusNum = parseInt(status, 10);

                if (statusNum === 2) {
                    if (response.started_at_display) {
                        $progressCell.html(`
                            <div class="small font-weight-bold text-dark">
                                <i class="far fa-play-circle text-primary mr-1"></i>Started: ${response.started_at_display}
                            </div>
                            <div class="small text-success mt-1">
                                <i class="far fa-clock mr-1"></i>Due ${response.expected_end_display || ''}
                                <span class="text-muted">(${response.service_time || 30}m)</span>
                            </div>
                        `);
                    }
                } else {
                    $row.removeClass('booking-row-overdue');
                    $select.removeClass('border-danger text-danger font-weight-bold');
                    $row.find('.badge-overdue-container').remove();

                    if (statusNum === 3) {
                        const startedLine = response.started_at_display
                            ? `<div class="small text-muted"><i class="far fa-play-circle text-primary mr-1"></i>Started: ${response.started_at_display}</div>`
                            : '';
                        const finishedLine = response.completed_at_display
                            ? `<div class="small font-weight-bold text-dark ${startedLine ? 'mt-1' : ''}"><i class="fas fa-flag-checkered text-success mr-1"></i>Finished: ${response.completed_at_display}</div>`
                            : '';
                        const takenBadge = response.actual_duration_text
                            ? `<div class="mt-1"><span class="badge" style="font-size: 11px; padding: 3px 8px; border-radius: 12px; background: rgba(25, 135, 84, 0.12); color: #157347; border: 1px solid rgba(25, 135, 84, 0.35);"><i class="fas fa-stopwatch mr-1"></i>Taken: ${response.actual_duration_text}</span></div>`
                            : '';
                        $progressCell.html((startedLine || finishedLine) ? `${startedLine}${finishedLine}${takenBadge}` : '<span class="text-muted small">—</span>');
                    } else if (statusNum === 1) {
                        $progressCell.html(`
                            <span class="badge" style="font-size: 11px; padding: 3px 8px; border-radius: 12px; background: rgba(255, 193, 7, 0.16); color: #92400e; border: 1px solid #f59e0b;" title="Waiting for service to start">
                                <i class="fas fa-hourglass-half mr-1"></i>In Waiting
                            </span>
                        `);
                    } else {
                        $progressCell.html('<span class="text-muted small">—</span>');
                    }
                }

                if (typeof callback === 'function') callback();
            },
            error: function (xhr) {
                const orig = originalStatus[bookingId] || 1;
                $select.val(orig);
                applyStatusSelectColor($select, orig);

                iziToast.error({
                    title: 'Failed',
                    message: xhr.responseJSON?.message || 'Failed to update status.',
                    position: 'topRight'
                });
            }
        });
    }

    // 4. CANCEL MODAL SUBMIT
    $('#cancel-form').on('submit', function (e) {
        e.preventDefault();

        const bookingId = $('#cancel-booking-id').val();
        const $select = $(`select.booking-status-select[data-booking_id="${bookingId}"]`);

        $.ajax({
            url: "{{ route('service-bookings.cancel') }}",
            method: "POST",
            data: $(this).serialize(),
            success: function (res) {
                if (res.success) {
                    delete originalStatus[bookingId];
                    $('#cancel-booking-id').val('');
                    $('#cancel-modal').modal('hide');
                    sendStatusAjax(bookingId, 4, $select);
                } else {
                    iziToast.error({
                        title: 'Failed',
                        message: res.message || 'Cancellation failed.',
                        position: 'topRight'
                    });
                }
            },
            error: function () {
                iziToast.error({
                    title: 'Error',
                    message: 'Cancellation failed.',
                    position: 'topRight'
                });
            }
        });
    });

    // 4.5 DYNAMIC PAYMENT METHOD FIELDS
    $('#payment_method').on('change', function () {
        const $selected = $(this).find('option:selected');
        const description = $selected.data('description') || '';
        let fields = $selected.data('fields') || [];

        if (typeof fields === 'string') {
            try { fields = JSON.parse(fields); } catch(e) { fields = []; }
        }

        const $wrapper = $('#dynamic-payment-fields-wrapper');
        const $container = $('#dynamic-payment-fields-container');
        const $desc = $('#payment-method-desc');

        if (description) {
            $desc.text(description).show();
        } else {
            $desc.hide();
        }

        $container.empty();

        if (Array.isArray(fields) && fields.length > 0) {
            fields.forEach(function (f) {
                const reqAttr = f.required ? 'required' : '';
                const reqStar = f.required ? '<span class="text-danger">*</span>' : '';
                const inputHtml = `
                    <div class="form-group mb-2">
                        <label class="small font-weight-bold mb-1">${f.label} ${reqStar}</label>
                        <input type="${f.type || 'text'}" 
                               class="form-control form-control-sm" 
                               name="payment_details[${f.name}]" 
                               placeholder="Enter ${f.label}" 
                               ${reqAttr}>
                    </div>
                `;
                $container.append(inputHtml);
            });
            $wrapper.slideDown(200);
        } else {
            $wrapper.slideUp(200);
        }
    });

    // Reset payment fields when modal hidden
    $('#payment-modal').on('hidden.bs.modal', function () {
        $('#payment_method').val('');
        $('#dynamic-payment-fields-wrapper').hide();
        $('#dynamic-payment-fields-container').empty();
        $('#payment-method-desc').hide();
        $('#completion_payment_file').val('');
        $('#completion_payment_file_label').text('Choose receipt or proof file...');
        $('#completion-file-size-error').hide();
    });

    // File validation for completion payment modal
    $('#completion_payment_file').on('change', function() {
        const file = this.files[0];
        const $label = $('#completion_payment_file_label');
        const $err = $('#completion-file-size-error');

        if (!file) {
            $label.text('Choose receipt or proof file...');
            $err.hide();
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            $err.show();
            $(this).val('');
            $label.text('Choose receipt or proof file...');
        } else {
            $err.hide();
            $label.text(file.name);
        }
    });

    // 5. PAYMENT MODAL SUBMIT
    $('#payment-form').on('submit', function (e) {
        e.preventDefault();

        const bookingId = $('#invoice').val();
        const $select = $(`select.booking-status-select[data-booking_id="${bookingId}"]`);
        const formData = new FormData(this);
        const $btn = $('#btn-submit-payment');

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Processing...');

        $.ajax({
            url: "{{ url('change-booking-status') }}",
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            success: function (res) {
                $btn.prop('disabled', false).html('<i class="fas fa-check mr-1"></i> Settle & Complete Booking');
                if (res.success) {
                    delete originalStatus[bookingId];
                    $('#invoice').val('');
                    $select.attr('data-current_status', '3').val('3');
                    applyStatusSelectColor($select, 3);
                    $('#payment-modal').modal('hide');
                    iziToast.success({
                        title: 'Success',
                        message: res.success || 'Booking completed and payment recorded.',
                        position: 'topRight'
                    });
                    setTimeout(function() {
                        location.reload();
                    }, 800);
                } else {
                    iziToast.error({
                        title: 'Failed',
                        message: res.error || 'Payment processing failed.',
                        position: 'topRight'
                    });
                }
            },
            error: function (xhr) {
                $btn.prop('disabled', false).html('<i class="fas fa-check mr-1"></i> Settle & Complete Booking');
                iziToast.error({
                    title: 'Error',
                    message: xhr.responseJSON?.message || 'Payment processing failed.',
                    position: 'topRight'
                });
            }
        });
    });

    // ==================== PAYMENT HISTORY & DIRECT ADD PAYMENT ====================
    let historyChanged = false;

    function loadPaymentHistory(bookingId) {
        const $tbody = $('#hist-payments-tbody');
        $tbody.html('<tr><td colspan="7" class="text-center py-3"><i class="fas fa-spinner fa-spin text-primary"></i> Loading payments...</td></tr>');

        $.ajax({
            url: `{{ url('service-bookings') }}/${bookingId}/payments`,
            type: "GET",
            dataType: "json",
            success: function (res) {
                const b = res.booking;
                const payments = res.payments || [];

                $('#hist-invoice-customer').text(`Booking #${b.invoice || b.id} - ${b.customer_name || 'Customer'}`);
                $('#hist-total').text(Number(b.total_with_vat).toFixed(2));
                $('#hist-paid').text(Number(b.amount_paid).toFixed(2));
                $('#hist-pending').text(Number(b.amount_pending).toFixed(2));
                $('#hist-add-booking-id').val(b.id);
                $('#hist_add_amount').val(Number(b.amount_pending).toFixed(2)).attr('max', Number(b.amount_pending).toFixed(2));

                let badgeHtml = '';
                if (b.payment_status === 'paid') {
                    badgeHtml = '<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Fully Paid</span>';
                } else if (b.payment_status === 'partial') {
                    badgeHtml = '<span class="badge badge-warning text-dark font-weight-bold"><i class="fas fa-hourglass-half mr-1"></i>Partial</span>';
                } else {
                    badgeHtml = '<span class="badge badge-danger"><i class="fas fa-exclamation-circle mr-1"></i>Unpaid</span>';
                }
                $('#hist-status-badge').html(badgeHtml);

                // Discount Indicator & Box
                const hasDiscount = Boolean(b.is_discount);
                const discountAmt = Number(b.discount_amount || 0);

                if (hasDiscount) {
                    $('#hist-discount-badge').html(`<span class="badge badge-warning text-dark font-weight-bold"><i class="fas fa-tag mr-1"></i>Discount: Yes ({{ currency_symbol() }}${discountAmt.toFixed(2)})</span>`).show();
                    $('#hist-discount').text(discountAmt.toFixed(2));
                    $('#hist-box-discount').show();
                    $('#hist-box-total, #hist-box-paid, #hist-box-pending').removeClass('col-4').addClass('col-3 border-right');
                } else {
                    $('#hist-discount-badge').html(`<span class="badge badge-light border text-muted">Discount: No</span>`).show();
                    $('#hist-box-discount').hide();
                    $('#hist-box-total, #hist-box-paid, #hist-box-pending').removeClass('col-3 border-right').addClass('col-4 border-right');
                    $('#hist-box-pending').removeClass('border-right');
                }

                // Populate Payments Table
                $tbody.empty();
                if (payments.length > 0) {
                    payments.forEach(function (p) {
                        let proofHtml = '<span class="text-muted">-</span>';
                        if (p.payment_file && p.file_url) {
                            proofHtml = `<a href="${p.file_url}" target="_blank" class="btn btn-xs btn-outline-primary" title="View Document Proof">
                                <i class="fas fa-paperclip"></i> View
                            </a>`;
                        }

                        let detailsHtml = '';
                        if (p.payment_details && typeof p.payment_details === 'object') {
                            const detailsArr = [];
                            for (let key in p.payment_details) {
                                detailsArr.push(`<span class="badge badge-light border text-dark">${key.replace(/_/g, ' ')}: ${p.payment_details[key]}</span>`);
                            }
                            detailsHtml = detailsArr.join(' ');
                        } else if (p.payment_details) {
                            detailsHtml = `<span class="badge badge-light border text-dark">${p.payment_details}</span>`;
                        }
                        if (p.notes) {
                            detailsHtml += (detailsHtml ? '<br>' : '') + `<small class="text-muted fst-italic">${p.notes}</small>`;
                        }

                        let typeBadge = (p.payment_type.toLowerCase() === 'advance') 
                            ? '<span class="badge badge-info">Advance</span>' 
                            : (p.payment_type.toLowerCase() === 'installment' ? '<span class="badge badge-warning text-dark">Installment</span>' : '<span class="badge badge-success">Final</span>');

                        const rowHtml = `
                            <tr>
                                <td><span class="font-weight-bold text-dark">${p.payment_date}</span></td>
                                <td>${typeBadge}</td>
                                <td><span class="font-weight-bold text-success">{{ currency_symbol() }}${Number(p.amount).toFixed(2)}</span></td>
                                <td><span class="badge badge-light border text-primary font-weight-bold">${p.payment_method}</span></td>
                                <td>${detailsHtml || '<span class="text-muted">-</span>'}</td>
                                <td class="text-center">${proofHtml}</td>
                                <td><small class="text-muted">${p.created_by}</small></td>
                            </tr>
                        `;
                        $tbody.append(rowHtml);
                    });
                } else {
                    $tbody.html('<tr><td colspan="7" class="text-center text-muted py-3">No payments recorded yet for this booking.</td></tr>');
                }

                // Show/hide Add Payment section based on pending balance
                if (Number(b.amount_pending) > 0) {
                    $('#hist-add-payment-section').show();
                } else {
                    $('#hist-add-payment-section').hide();
                }
            },
            error: function () {
                $tbody.html('<tr><td colspan="7" class="text-center text-danger py-3">Failed to load payment history.</td></tr>');
            }
        });
    }

    $(document).on('click', '.btn-view-payment-history', function () {
        const bookingId = $(this).data('booking_id');
        historyChanged = false;
        loadPaymentHistory(bookingId);
        $('#payment-history-modal').modal('show');
    });

    $('#payment-history-modal').on('hidden.bs.modal', function () {
        if (historyChanged) {
            location.reload();
        }
    });

    // Dynamic fields for History Add Payment
    $('#hist_add_payment_method').on('change', function () {
        const $selected = $(this).find('option:selected');
        let fields = $selected.data('fields') || [];

        if (typeof fields === 'string') {
            try { fields = JSON.parse(fields); } catch(e) { fields = []; }
        }

        const $wrapper = $('#hist-add-dynamic-fields-wrapper');
        const $container = $('#hist-add-dynamic-fields-container');
        $container.empty();

        if (Array.isArray(fields) && fields.length > 0) {
            fields.forEach(function (f) {
                const reqAttr = f.required ? 'required' : '';
                const reqStar = f.required ? '<span class="text-danger">*</span>' : '';
                const inputHtml = `
                    <div class="col-md-6 mb-2">
                        <label class="small font-weight-bold mb-1">${f.label} ${reqStar}</label>
                        <input type="${f.type || 'text'}" 
                               class="form-control form-control-sm" 
                               name="payment_details[${f.name}]" 
                               placeholder="Enter ${f.label}" 
                               ${reqAttr}>
                    </div>
                `;
                $container.append(inputHtml);
            });
            $wrapper.slideDown(200);
        } else {
            $wrapper.slideUp(200);
        }
    });

    // File validation for History Add Payment
    $('#hist_add_file').on('change', function () {
        const file = this.files[0];
        const $err = $('#hist-add-file-error');
        if (file && file.size > 2 * 1024 * 1024) {
            $err.show();
            $(this).val('');
        } else {
            $err.hide();
        }
    });

    // Submit Add Payment Form
    $('#hist-add-payment-form').on('submit', function (e) {
        e.preventDefault();

        const bookingId = $('#hist-add-booking-id').val();
        const formData = new FormData(this);
        const $btn = $('#btn-submit-hist-payment');

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Saving...');

        $.ajax({
            url: `{{ url('service-bookings') }}/${bookingId}/add-payment`,
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            success: function (res) {
                $btn.prop('disabled', false).html('<i class="fas fa-check mr-1"></i> Save Payment');
                if (res.success) {
                    historyChanged = true;
                    iziToast.success({
                        title: 'Success',
                        message: res.success || 'Payment recorded successfully.',
                        position: 'topRight'
                    });
                    // Reset add form
                    $('#hist-add-payment-form')[0].reset();
                    $('#hist-add-dynamic-fields-wrapper').hide();
                    $('#hist-add-dynamic-fields-container').empty();
                    // Reload modal history
                    loadPaymentHistory(bookingId);
                } else {
                    iziToast.error({
                        title: 'Failed',
                        message: res.error || 'Failed to record payment.',
                        position: 'topRight'
                    });
                }
            },
            error: function (xhr) {
                $btn.prop('disabled', false).html('<i class="fas fa-check mr-1"></i> Save Payment');
                iziToast.error({
                    title: 'Error',
                    message: xhr.responseJSON?.message || 'Failed to record payment.',
                    position: 'topRight'
                });
            }
        });
    });

    // 6. REVERT ONLY IF MODAL CLOSED WITHOUT SUBMIT
    function setupRevertOnHide(modalId, idField) {
        $(modalId).on('hidden.bs.modal', function () {
            const bookingId = $(idField).val();
            if (!bookingId) return;

            const $select = $(`select.booking-status-select[data-booking_id="${bookingId}"]`);
            const orig = originalStatus[bookingId];

            if (orig !== undefined) {
                $select.val(orig); // Revert UI
                applyStatusSelectColor($select, orig);
                delete originalStatus[bookingId];
            }

            // Clear fields
            $(idField).val('');
        });
    }

    setupRevertOnHide('#cancel-modal', '#cancel-booking-id');
    setupRevertOnHide('#payment-modal', '#invoice');

    // Prevent table-responsive from clipping action dropdowns
    $(document).on('show.bs.dropdown', '.table-responsive', function () {
        $(this).css('overflow', 'inherit');
    });
    $(document).on('hide.bs.dropdown', '.table-responsive', function () {
        $(this).css('overflow', 'auto');
    });

    // 7. Pagination
    $('#rows').on('change', function () {
        const rows = $(this).val();
        const url = new URL(window.location);
        url.searchParams.set('rows', rows);
        url.searchParams.delete('page');
        window.location = url;
    });

    // REMOVE THIS DUPLICATE HANDLER THAT RELOADS PAGE
    // It was causing revert + reload race condition
    /*
    $('#cancel-modal, #payment-modal').on('hidden.bs.modal', function () {
        location.reload();
    });
    */
});
</script>