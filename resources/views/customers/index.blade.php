@extends('layouts.admin')

@section('title', 'Customers | ' . (auth()->user()->companySetting->site_name ?? ''))

@section('content')

    <div class="main-panel">
        <div class="content-wrapper">
            <div class="page-header">
                <h3 class="page-title">All Customers</h3>

                <div class="d-flex align-items-center">
                    <button type="button"
                        class="btn {{ auth()->user()->getSetting('customers_filter_visible', true) ? 'btn-outline-info' : 'btn-outline-info' }} mr-2 btn-toggle-filter"
                        data-target="#filter-card" data-key="customers_filter_visible">
                        <i class="fas fa-filter mr-1"></i>
                        <span>{{ auth()->user()->getSetting('customers_filter_visible', true) ? 'Hide Filter' : 'Show Filter' }}</span>
                    </button>
                    @can('create customers')
                        <a href="{{ url('customers/create') }}" class="btn btn-primary">New Customer</a>
                    @endcan
                </div>

            </div>


            <div class="card">
                <div class="card-body">

                    <div class="row mb-2">
                        <div class="col-md-3">
                            <h4 class="card-title">Customers Listing</h4>
                        </div>
                        <div class="col-md-6"></div>
                        <div class="col-md-3 mb-3">
                            @can('export customers')
                                <div class="text-center" style="float: center;">
                                    <span data-href="/all-customer-export" id="export" class="btn btn-primary"
                                        onclick="exportTasks(event.target);">Export Customers</span>
                                </div>
                            @endcan
                        </div>
                    </div>

                    <!-- Filter & Search Card -->
                    <div class="card shadow-sm mb-4" id="filter-card"
                        style="{{ auth()->user()->getSetting('customers_filter_visible', true) ? '' : 'display: none;' }}">
                        <div class="card-body pt-4">
                            <form method="GET" action="{{ route('customers.index') }}" class="row g-3">
                                <!-- Search Field -->
                                <div class="col-md-3 mt-1">
                                    <label for="search" class="form-label">Customer</label>
                                    <input type="text" name="search" id="search" class="form-control"
                                        value="{{ request('search') }}"
                                        placeholder="Enter name, phone, email, referred by...">
                                </div>
                                <!-- Source Filter -->
                                <div class="col-md-3 mt-1">
                                    <label for="crm_source" class="form-label">Source</label>
                                    <select name="crm_source" id="crm_source" class="form-control">
                                        <option value="">All Sources</option>
                                        <option value="direct" {{ request('crm_source') === 'direct' ? 'selected' : '' }}>
                                            Direct / Manual</option>
                                        <option value="ghl" {{ request('crm_source') === 'ghl' ? 'selected' : '' }}>
                                            GoHighLevel (GHL)</option>
                                        <option value="zoho" {{ request('crm_source') === 'zoho' ? 'selected' : '' }}>Zoho
                                            CRM</option>
                                    </select>
                                </div>
                                <!-- Start Date -->
                                <div class="col-md-3">
                                    <label for="start_date" class="form-label">Start Date</label>
                                    <div id="datepicker-popup-new" class="input-group date datepicker">
                                        <input type="text" name="start_date" id="start-date" class="form-control"
                                            value="{{ request('start_date') }}">
                                        <span class="input-group-addon input-group-append border-left">
                                            <span class="far fa-calendar input-group-text"></span>
                                        </span>
                                    </div>
                                </div>
                                <!-- End Date -->
                                <div class="col-md-3">
                                    <label for="end_date" class="form-label">End Date</label>
                                    <div id="datepicker-popup-new2" class="input-group date datepicker">
                                        <input type="text" name="end_date" id="end-date" class="form-control"
                                            value="{{ request('end_date') }}">
                                        <span class="input-group-addon input-group-append border-left">
                                            <span class="far fa-calendar input-group-text"></span>
                                        </span>
                                    </div>
                                </div>
                                <!-- Buttons -->
                                <div class="col-md-4 mt-3">
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary w-100">Apply</button>
                                        <a href="{{ route('customers.index') }}"
                                            class="btn btn-outline-warning btn-icon-text w-100 ml-1">
                                            <i class="fas fa-redo btn-icon-prepend"></i>
                                            Reset
                                        </a>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Pagination & Sorting Dropdown -->
                    <div class="row align-items-center justify-content-between mb-2">
                        <div class="col-md-4 mb-2 mb-md-0">
                            <div class="pagination-dropdown">
                                <form class="form-inline">
                                    <div class="form-group">
                                        <label for="rows">Records:&nbsp;</label>
                                        <select class="form-control form-control-sm" id="rows" name="rows">
                                            <option value="5" @if ($rows == 5) selected @endif> 5
                                            </option>
                                            <option value="10" @if ($rows == 10) selected @endif> 10
                                            </option>
                                            <option value="20" @if ($rows == 20) selected @endif> 20
                                            </option>
                                            <option value="50" @if ($rows == 50) selected @endif> 50
                                            </option>
                                            <option value="100" @if ($rows == 100) selected @endif> 100
                                            </option>
                                            <option value="500" @if ($rows == 500) selected @endif> 500
                                            </option>
                                        </select>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div class="col-md-8 d-flex justify-content-md-end">
                            <form method="GET" action="{{ route('customers.index') }}" class="form-inline flex-wrap" id="customerSortForm">
                                @foreach(['search', 'start_date', 'end_date', 'crm_source', 'rows'] as $preserveParam)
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
                        <div class="col-12 mt-2">
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr class="bg-primary text-white">
                                            <th>Name</th>
                                            <th>Primary Phone</th>
                                            <th>Date Of Birth</th>
                                            <th>E-Mail</th>
                                            <th>Address</th>
                                            <th>Referred By</th>
                                            <th>Source</th>
                                            <th>Status</th>
                                            <th class="text-center" style="width: 80px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($customers as $customer)
                                            <tr>
                                                <td><a href="{{ url('bookings-history', $customer->id) }}">
                                                        {{ $customer->first_name }} {{ $customer->last_name }} </a></td>
                                                <td>{{ $customer->country_code }}-{{ $customer->primary_phone }}</td>
                                                <td>{{ $customer->date_of_birth }}</td>
                                                <td>{{ $customer->email }}</td>
                                                <td>{{ $customer->address }}</td>
                                                <td>{{ $customer->referred_by }}</td>
                                                <td>
                                                    @if ($customer->crm_source === 'ghl')
                                                        <span class="badge badge-info px-2 py-1"
                                                            title="Synced from GoHighLevel">GHL</span>
                                                    @elseif($customer->crm_source === 'zoho')
                                                        <span class="badge badge-primary px-2 py-1"
                                                            title="Synced from Zoho CRM">Zoho</span>
                                                    @elseif(!empty($customer->crm_source))
                                                        <span
                                                            class="badge badge-secondary px-2 py-1">{{ strtoupper($customer->crm_source) }}</span>
                                                    @else
                                                        <span class="badge badge-light text-muted px-2 py-1">Direct</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <label class="switch">
                                                        <input type="checkbox" id="customer-{{ $customer->id }}"
                                                            data-name="{{ $customer->first_name }}"
                                                            onclick="changeCustomerStatus(this, {{ $customer->id }})"
                                                            {{ $customer->is_active ? 'checked' : '' }}>
                                                        <span class="slider round"></span>
                                                    </label>
                                                </td>
                                                <td class="text-center align-middle">
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm action-dots-btn no-caret" type="button"
                                                            id="actionDropdown_{{ $customer->id }}"
                                                            data-toggle="dropdown" aria-haspopup="true"
                                                            aria-expanded="false" title="Actions">
                                                            <i class="fas fa-ellipsis-v"></i>
                                                        </button>
                                                        <div class="dropdown-menu dropdown-menu-right py-2"
                                                            aria-labelledby="actionDropdown_{{ $customer->id }}"
                                                            style="min-width: 170px;">
                                                            @can('view customers')
                                                                <a class="dropdown-item d-flex align-items-center"
                                                                    href="{{ url('bookings-history', $customer->id) }}">
                                                                    <i class="fa fa-eye fa-fw text-info mr-2"></i> View History
                                                                </a>
                                                            @endcan

                                                            @can('edit customers')
                                                                <a class="dropdown-item d-flex align-items-center"
                                                                    href="{{ route('customers.edit', $customer->id) }}">
                                                                    <i class="fas fa-pencil-alt fa-fw text-primary mr-2"></i>
                                                                    Edit
                                                                </a>
                                                            @endcan

                                                            @can('delete customers')
                                                                <div class="dropdown-divider"></div>
                                                                <a class="dropdown-item d-flex align-items-center text-danger"
                                                                    href="javascript:void(0)"
                                                                    onclick="if(confirm('Are You Sure Want To Delete?')) document.getElementById('delete-cat-{{ $customer->id }}').submit();">
                                                                    <i class="fas fa-trash-alt fa-fw text-danger mr-2"></i>
                                                                    Delete
                                                                </a>
                                                                <form id="delete-cat-{{ $customer->id }}"
                                                                    action="{{ route('customers.destroy', $customer->id) }}"
                                                                    method="POST" style="display:none;">
                                                                    @csrf @method('DELETE')
                                                                </form>
                                                            @endcan
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        @empty

                                            <tr style="text-align: center">
                                                <td colspan='9'> No Data Available</td>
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
                            <p>Showing {{ $customers->firstItem() }} to {{ $customers->lastItem() }} of
                                {{ $customers->total() }} entries</p>
                            {{ $customers->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const rowsSelect = document.getElementById('rows');

        if (rowsSelect) {
            rowsSelect.addEventListener('change', function() {
                const url = new URL("{{ route('customers.index') }}", window.location.origin);
                const params = new URLSearchParams(window.location.search);
                params.set('rows', this.value);
                params.delete('page');
                url.search = params.toString();
                window.location.href = url.toString();
            });
        }
    });
</script>

<script>
    function changeCustomerStatus(_this, id) {
        var $checkbox = $(_this);
        var status = $checkbox.prop('checked') ? 1 : 0;
        var custName = $checkbox.data('name'); // Get customer name

        $.ajax({
            url: "{{ url('customerstatus') }}",
            type: 'GET',
            data: {
                id: id,
                status: status
            },
            success: function(result) {
                iziToast.success({
                    title: custName + (status ? ' Activated!' : ' Deactivated!'),
                    message: result.success || 'Status updated successfully.',
                    position: 'bottomRight',
                    icon: status ? 'fas fa-check-circle' : 'fas fa-ban',
                    timeout: 5000
                });
            },
            error: function() {
                // Revert checkbox
                $checkbox.prop('checked', !status);

                iziToast.error({
                    title: custName + ' – Update Failed!',
                    message: 'Could not update status. Please try again.',
                    position: 'bottomRight',
                    icon: 'fas fa-exclamation-triangle',
                    timeout: 6000
                });
            }
        });
    }

    function exportTasks(_this) {
        let _url = $(_this).data('href');
        window.location.href = _url;
    }
</script>
