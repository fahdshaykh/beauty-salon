@section('pagescript')

    <script src="{{asset('js/select2.js')}}"></script>

    <script src="{{asset('js/formpickers.js')}}"></script>

@stop

@extends('layouts.admin')



@section('title', 'Booking Reports by Date | '. (auth()->user()->companySetting->site_name ?? ''))



@section('content')

<style>
.report-filter-row .input-group.date {
    padding: 0 !important;
}

.report-filter-row .form-control,
.report-filter-row .input-group-text,
.report-filter-row .select2-container--default .select2-selection--single {
    height: 46px !important;
    padding-top: 0.875rem !important;
    padding-bottom: 0.875rem !important;
}

.report-filter-row .select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 18px !important;
}

.report-filter-row .select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 44px !important;
}

.report-filter-row .btn {
    height: 46px !important;
}
</style>

<!-- partial -->

<div class="main-panel">

    <div class="content-wrapper">

        <div class="page-header">

            <h3 class="page-title">

                Create Reports

            </h3>

            <nav aria-label="breadcrumb">

                <ol class="breadcrumb">

                    <li class="breadcrumb-item"><a href="{{url('/home')}}">Reports</a></li>

                    <li class="breadcrumb-item active" aria-current="page">Create Reports</li>

                </ol>

            </nav>

        </div>

          <div class="col-12 grid-margin stretch-card">

            <div class="card">

              <div class="card-body">

                <h4 class="card-title">Booking Reports</h4>

                <p class="card-description">

                  In order to get report please select between dates <code>From Date</code> & <code>To Date.</code> You can also specifies with your category and service!

                </p>

                <form action="{{url('record/find')}}" method="get">
                  <div class="form-row align-items-start report-filter-row">
                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <div id="datepicker-popup-new" class="input-group date datepicker">
                        <input type="text" name="start_date" id="start_date" class="form-control" value="{{ old('start_date', request('start_date')) }}" placeholder="From Date" autocomplete="off" required>
                        <span class="input-group-addon input-group-append border-left">
                          <span class="far fa-calendar input-group-text"></span>
                        </span>
                      </div>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <div id="datepicker-popup-new2" class="input-group date datepicker">
                        <input type="text" name="end_date" id="end_date" class="form-control" value="{{ old('end_date', request('end_date')) }}" placeholder="To Date" autocomplete="off" required>
                        <span class="input-group-addon input-group-append border-left">
                          <span class="far fa-calendar input-group-text"></span>
                        </span>
                      </div>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <select class="form-control js-example-basic-single w-100" name="category_id" id="category_id" style="width: 100%;">
                        <option value="no" {{ old('category_id', request('category_id')) == 'no' ? 'selected' : '' }}>All Categories</option>
                        @foreach($categories as $category)
                          <option value="{{$category->id}}" {{ old('category_id', request('category_id')) == $category->id ? 'selected' : '' }}>{{$category->name}}</option>
                        @endforeach
                      </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <select class="form-control js-example-basic-single w-100" name="service_id" id="service_id" style="width: 100%;">
                        <option value="no" {{ old('service_id', request('service_id')) == 'no' ? 'selected' : '' }}>All Services</option>
                        @foreach($services as $service)
                          <option value="{{$service->id}}" {{ old('service_id', request('service_id')) == $service->id ? 'selected' : '' }}>{{$service->name}}</option>
                        @endforeach
                      </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <select class="form-control js-example-basic-single w-100" name="status_id" id="status_id" style="width: 100%;">
                        <option value="no" {{ old('status_id', request('status_id')) == 'no' ? 'selected' : '' }}>All Statuses</option>
                        <option value="1" {{ old('status_id', request('status_id')) == '1' ? 'selected' : '' }}>Booked</option>
                        <option value="online" {{ old('status_id', request('status_id')) == 'online' ? 'selected' : '' }}>Online Booking</option>
                        <option value="2" {{ old('status_id', request('status_id')) == '2' ? 'selected' : '' }}>In-Progress</option>
                        <option value="3" {{ old('status_id', request('status_id')) == '3' ? 'selected' : '' }}>Completed</option>
                        <option value="4" {{ old('status_id', request('status_id')) == '4' ? 'selected' : '' }}>Cancelled</option>
                      </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <select class="form-control js-example-basic-single w-100" name="booking_source" id="booking_source" style="width: 100%;">
                        <option value="no" {{ old('booking_source', request('booking_source')) == 'no' ? 'selected' : '' }}>All Booking Sources</option>
                        <option value="online" {{ old('booking_source', request('booking_source')) == 'online' ? 'selected' : '' }}>Online Booking Only</option>
                        <option value="manual" {{ old('booking_source', request('booking_source')) == 'manual' ? 'selected' : '' }}>Company / In-House Only</option>
                      </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <select class="form-control js-example-basic-single w-100" name="is_home_service" id="is_home_service" style="width: 100%;">
                        <option value="no" {{ old('is_home_service', request('is_home_service')) == 'no' ? 'selected' : '' }}>All Service Locations</option>
                        <option value="1" {{ (string) old('is_home_service', request('is_home_service')) === '1' ? 'selected' : '' }}>Home Service Only</option>
                        <option value="0" {{ (string) old('is_home_service', request('is_home_service')) === '0' ? 'selected' : '' }}>At Shop / Office Only</option>
                      </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <select class="form-control js-example-basic-single w-100" name="payment_instrument" id="payment_instrument" style="width: 100%;">
                        <option value="no" {{ old('payment_instrument', request('payment_instrument')) == 'no' ? 'selected' : '' }}>All Payment Methods</option>
                        @php
                          $listedMethods = [];
                        @endphp
                        @if(isset($payment_methods) && $payment_methods->count() > 0)
                          @foreach($payment_methods as $pm)
                            @php
                              $pmVal = strtolower(trim($pm->method));
                              $listedMethods[] = $pmVal;
                            @endphp
                            <option value="{{ $pmVal }}"
                                    data-fields="{{ json_encode($pm->fields ?? []) }}"
                                    data-description="{{ $pm->description ?? '' }}"
                                    {{ strtolower((string) old('payment_instrument', request('payment_instrument'))) === $pmVal ? 'selected' : '' }}>
                              {{ $pm->method }}
                            </option>
                          @endforeach
                        @else
                          @php $listedMethods = ['cash', 'card', 'cheque', 'bank transfer']; @endphp
                          <option value="cash" {{ old('payment_instrument', request('payment_instrument')) == 'cash' ? 'selected' : '' }}>Cash</option>
                          <option value="card" {{ old('payment_instrument', request('payment_instrument')) == 'card' ? 'selected' : '' }}>Card</option>
                          <option value="cheque" {{ old('payment_instrument', request('payment_instrument')) == 'cheque' ? 'selected' : '' }}>Cheque</option>
                          <option value="bank transfer" {{ old('payment_instrument', request('payment_instrument')) == 'bank transfer' ? 'selected' : '' }}>Bank Transfer</option>
                        @endif
                        @if(!in_array('stripe', $listedMethods, true))
                          <option value="stripe" {{ strtolower((string) old('payment_instrument', request('payment_instrument'))) === 'stripe' ? 'selected' : '' }}>Stripe</option>
                        @endif
                        @if(!in_array('paypal', $listedMethods, true))
                          <option value="paypal" {{ strtolower((string) old('payment_instrument', request('payment_instrument'))) === 'paypal' ? 'selected' : '' }}>PayPal</option>
                        @endif
                      </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-3 mb-3">
                      <select class="form-control js-example-basic-single w-100" name="user_id" id="user_id" style="width: 100%;">
                        <option value="no" {{ old('user_id', request('user_id')) == 'no' ? 'selected' : '' }}>All Users</option>
                        @foreach($users ?? [] as $user)
                          <option value="{{$user->id}}" {{ old('user_id', request('user_id')) == $user->id ? 'selected' : '' }}>{{$user->name}}</option>
                        @endforeach
                      </select>
                    </div>

                    <div class="col-12 col-sm-6 col-md-auto mb-3">
                      <button type="submit" class="btn btn-primary px-4" style="height: 46px; min-width: 120px;">Submit</button>
                    </div>
                  </div>
                </form>

              </div>

            </div>

          </div>

          

    </div>

</div>



<script>
  $(document).ready(function(){
    $('#category_id').on('change', function() {
      var category_id = $(this).val();

      $.ajax({
        type: "GET",
        url: "{{ url('get-services-by-category') }}",
        data: { category_id: category_id },
        success: function(response) {
          var $serviceSelect = $("#service_id");
          $serviceSelect.empty();
          $serviceSelect.append('<option value="no">All Services</option>');

          if (response && response.length > 0) {
            $.each(response, function(index, value) {
              $serviceSelect.append('<option value="' + value.id + '">' + value.name + '</option>');
            });
          }

          $serviceSelect.val('no').trigger('change');
        },
        error: function(xhr) {
          console.error("Error loading services:", xhr);
        }
      });
    });
  });
</script>

@endsection