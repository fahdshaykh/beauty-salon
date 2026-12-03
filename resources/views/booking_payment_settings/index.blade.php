@extends('layouts.admin')

@section('title', 'Payment Gateways & Deposit Settings | ' . Session::get('site_name'))

@section('content')
<div class="main-panel">
<div class="content-wrapper">
    <!-- Page Header & Breadcrumbs -->
    <div class="page-header d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="page-title font-weight-bold mb-1">
                <i class="fas fa-credit-card mr-2 text-primary"></i> Payment Gateways & Deposit Settings
            </h3>
            <p class="text-muted small mb-0">Manage Stripe & PayPal gateways and advance deposit requirements for public online bookings.</p>
        </div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb bg-transparent p-0 mb-0">
                <li class="breadcrumb-item"><a href="{{ url('home') }}">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="{{ route('service-bookings.index') }}">Bookings</a></li>
                <li class="breadcrumb-item active" aria-current="page">Payment Gateways</li>
            </ol>
        </nav>
    </div>

    <!-- Master Enable/Disable Hero Card -->
    <div class="card mb-4 border-0 shadow-sm" style="border-radius: 14px; background: linear-gradient(135deg, #ffffff 0%, #f8faff 100%); border-left: 5px solid #4b49ac !important;">
        <div class="card-body p-4">
            <div class="row align-items-center">
                <div class="col-md-8 col-sm-12 mb-3 mb-md-0">
                    <div class="d-flex align-items-center">
                        <div class="mr-3" style="width: 50px; height: 50px; border-radius: 12px; background: rgba(75, 73, 172, 0.12); display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-shield-alt fa-2x text-primary"></i>
                        </div>
                        <div>
                            <div class="d-flex align-items-center mb-1">
                                <h5 class="font-weight-bold mb-0 text-dark">Online Advance Payment for Public Bookings</h5>
                                <span id="master-status-badge" class="badge ml-2 px-2 py-1 {{ ($paymentSettings->is_enabled ?? false) ? 'badge-success' : 'badge-secondary' }}">
                                    {{ ($paymentSettings->is_enabled ?? false) ? 'Active & Required' : 'Disabled' }}
                                </span>
                            </div>
                            <p class="text-muted small mb-0">
                                When enabled, customers making appointments via your public booking page will be prompted to pay an advance deposit through Stripe or PayPal, or choose Pay Later if enabled below.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-sm-12 text-md-right text-left">
                    <div class="d-inline-flex align-items-center p-2 rounded border bg-white shadow-sm">
                        <span class="mr-3 font-weight-bold small text-muted">Master Gateway Switch</span>
                        <label class="switch mb-0">
                            <input type="checkbox" id="masterAdvancePaymentToggle" {{ ($paymentSettings->is_enabled ?? false) ? 'checked' : '' }} onchange="toggleMasterPaymentStatus(this.checked)">
                            <span class="slider round"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <!-- 3. Pay Later (Pay After Service Done) Card -->
    <div class="card mb-4 border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <div class="mr-2" style="width: 36px; height: 36px; border-radius: 8px; background: rgba(16, 185, 129, 0.12); display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-hand-holding-usd fa-lg text-success"></i>
                </div>
                <div>
                    <h6 class="font-weight-bold mb-0 text-dark">Pay Later (Pay After Service Done)</h6>
                    <small class="text-muted">Allow customers to confirm their online booking now and pay at the venue after service completion</small>
                </div>
            </div>
            <label class="switch mb-0">
                <input type="checkbox" name="is_pay_later_enabled" id="is_pay_later_enabled" value="1" {{ ($paymentSettings->is_pay_later_enabled ?? false) ? 'checked' : '' }}>
                <span class="slider round"></span>
            </label>
        </div>
        <div class="card-body p-4">
            <div id="pay-later-enabled-info" class="alert alert-success border-0 mb-0 small" style="border-radius: 10px; {{ ($paymentSettings->is_pay_later_enabled ?? false) ? '' : 'display:none;' }}">
                <i class="fas fa-check-circle mr-1"></i>
                <strong>Enabled:</strong> Customers will see a <strong>Pay Later</strong> option on the public payment checkout page so they can confirm their booking and pay after the service is done.
            </div>
            <div id="pay-later-disabled-placeholder" class="text-muted small" style="{{ ($paymentSettings->is_pay_later_enabled ?? false) ? 'display:none;' : '' }}">
                <i class="fas fa-info-circle mr-1"></i>
                Pay Later is currently disabled. Toggle the switch above and save to allow customers to select Pay Later at checkout.
            </div>
        </div>
    </div>

    <!-- Gateways Configuration Form -->
    <form id="bookingPaymentSettingsForm" action="{{ route('booking_payment_settings.update') }}" method="POST">
        @csrf
        <input type="hidden" name="is_enabled" id="form_is_enabled" value="{{ ($paymentSettings->is_enabled ?? false) ? '1' : '0' }}">

        <!-- 1. Deposit Amount Calculation Rules -->
        <div class="card mb-4 border-0 shadow-sm" style="border-radius: 14px;">
            <div class="card-header bg-white py-3 border-bottom d-flex align-items-center">
                <i class="fas fa-calculator text-primary mr-2"></i>
                <h6 class="font-weight-bold mb-0 text-dark">1. Advance Deposit Calculation Rules</h6>
            </div>
            <div class="card-body p-4">
                <p class="text-muted small mb-3">
                    Specify how much upfront deposit customers must pay during public online checkout.
                </p>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold small">Deposit Calculation Type <span class="text-danger">*</span></label>
                        <select name="advance_payment_type" id="adv_pay_type" class="js-example-basic-single w-100" onchange="handleDepositTypeChange(this.value)">
                            <option value="percentage" {{ ($paymentSettings->advance_payment_type ?? 'percentage') == 'percentage' ? 'selected' : '' }}>Percentage of Total Booking (%)</option>
                            <option value="full" {{ ($paymentSettings->advance_payment_type ?? '') == 'full' ? 'selected' : '' }}>Full Payment Required (100%)</option>
                        </select>
                    </div>

                    <div class="col-md-4 mb-3" id="adv_pay_value_group" style="{{ ($paymentSettings->advance_payment_type ?? 'percentage') == 'full' ? 'display:none;' : '' }}">
                        <label class="font-weight-bold small" id="adv_pay_value_label">
                            {{ ($paymentSettings->advance_payment_type ?? 'percentage') == 'fixed' ? 'Fixed Deposit Amount' : 'Deposit Percentage (%)' }} <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input type="number" step="0.01" min="0" max="100" name="advance_payment_value" class="form-control" value="{{ $paymentSettings->advance_payment_value ?? 20.00 }}">
                            <div class="input-group-append">
                                <span class="input-group-text font-weight-bold" id="adv_pay_unit">
                                    {{ ($paymentSettings->advance_payment_type ?? 'percentage') == 'fixed' ? ($paymentSettings->currency ?? 'USD') : '%' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold small">Currency <span class="text-danger">*</span></label>
                        <select name="currency" id="adv_pay_currency" class="js-example-basic-single w-100" onchange="handleCurrencyChange(this.value)">
                            @php
                                $currencyList = [
                                    'USD' => 'USD ($) - US Dollar',
                                    'EUR' => 'EUR (€) - Euro',
                                    'GBP' => 'GBP (£) - British Pound',
                                    'PKR' => 'PKR (Rs.) - Pakistani Rupee',
                                    'CAD' => 'CAD ($) - Canadian Dollar',
                                    'AUD' => 'AUD ($) - Australian Dollar',
                                    'AED' => 'AED - UAE Dirham',
                                    'SAR' => 'SAR - Saudi Riyal',
                                ];
                            @endphp
                            @foreach($currencyList as $curCode => $curLabel)
                                <option value="{{ $curCode }}" {{ ($paymentSettings->currency ?? 'USD') == $curCode ? 'selected' : '' }}>
                                    {{ $curLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Payment Gateway Credentials (Stripe & PayPal) -->
        <div class="row">
            <!-- Stripe Card -->
            <div class="col-lg-6 col-12 mb-4">
                <div class="card h-100 border-0 shadow-sm" style="border-radius: 14px;">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <div class="mr-2" style="width: 36px; height: 36px; border-radius: 8px; background: rgba(99, 91, 255, 0.12); display: flex; align-items: center; justify-content: center;">
                                <i class="fab fa-stripe fa-lg" style="color: #635bff;"></i>
                            </div>
                            <div>
                                <h6 class="font-weight-bold mb-0 text-dark">Stripe Gateway</h6>
                                <small class="text-muted">Accept Credit/Debit Cards, Apple Pay, Google Pay</small>
                            </div>
                        </div>
                        <label class="switch mb-0">
                            <input type="checkbox" name="is_stripe_enabled" id="is_stripe_enabled" value="1" {{ ($paymentSettings->is_stripe_enabled ?? false) ? 'checked' : '' }} onchange="$('#stripe-config-box').slideToggle(200);">
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div class="card-body p-4">
                        <div id="stripe-config-box" style="{{ ($paymentSettings->is_stripe_enabled ?? false) ? '' : 'display:none;' }}">
                            <div class="form-group mb-3">
                                <label class="small font-weight-bold">Environment Mode</label>
                                <select name="stripe_mode" class="form-control">
                                    <option value="sandbox" {{ ($paymentSettings->stripe_mode ?? 'sandbox') == 'sandbox' ? 'selected' : '' }}>Test / Sandbox</option>
                                    <option value="live" {{ ($paymentSettings->stripe_mode ?? '') == 'live' ? 'selected' : '' }}>Live (Production)</option>
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold">Stripe Publishable Key</label>
                                <input type="text" name="stripe_publishable_key" class="form-control font-monospace" placeholder="pk_test_..." value="{{ $paymentSettings->stripe_publishable_key ?? '' }}">
                                <small class="text-muted">Begins with <code>pk_test_</code> or <code>pk_live_</code></small>
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold">Stripe Secret Key</label>
                                <input type="password" name="stripe_secret_key" class="form-control font-monospace" placeholder="sk_test_..." value="{{ $paymentSettings->stripe_secret_key ?? '' }}">
                                <small class="text-muted">Begins with <code>sk_test_</code> or <code>sk_live_</code></small>
                            </div>

                            <div class="form-group mb-0">
                                <label class="small font-weight-bold">Stripe Webhook Secret (Optional)</label>
                                <input type="password" name="stripe_webhook_secret" class="form-control font-monospace" placeholder="whsec_..." value="{{ $paymentSettings->stripe_webhook_secret ?? '' }}">
                                <small class="text-muted">Used to securely verify asynchronous webhook events.</small>
                            </div>
                        </div>

                        <div id="stripe-disabled-placeholder" class="text-center py-4 text-muted" style="{{ ($paymentSettings->is_stripe_enabled ?? false) ? 'display:none;' : '' }}">
                            <i class="fas fa-toggle-off fa-3x text-muted mb-2"></i>
                            <p class="small mb-0">Stripe gateway is currently disabled. Toggle the switch above to configure credentials.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PayPal Card -->
            <div class="col-lg-6 col-12 mb-4">
                <div class="card h-100 border-0 shadow-sm" style="border-radius: 14px;">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <div class="mr-2" style="width: 36px; height: 36px; border-radius: 8px; background: rgba(0, 48, 135, 0.12); display: flex; align-items: center; justify-content: center;">
                                <i class="fab fa-paypal fa-lg" style="color: #003087;"></i>
                            </div>
                            <div>
                                <h6 class="font-weight-bold mb-0 text-dark">PayPal Gateway</h6>
                                <small class="text-muted">Accept PayPal balance and major payment cards</small>
                            </div>
                        </div>
                        <label class="switch mb-0">
                            <input type="checkbox" name="is_paypal_enabled" id="is_paypal_enabled" value="1" {{ ($paymentSettings->is_paypal_enabled ?? false) ? 'checked' : '' }} onchange="$('#paypal-config-box').slideToggle(200);">
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div class="card-body p-4">
                        <div id="paypal-currency-warning" class="alert alert-warning small py-2 px-3 mb-3 {{ in_array($paymentSettings->currency ?? 'USD', \App\Models\PaymentSetting::PAYPAL_SUPPORTED_CURRENCIES) ? 'd-none' : '' }}">
                            <i class="fas fa-exclamation-triangle mr-1"></i>
                            <strong>Currency Note:</strong> PayPal does not support <span id="paypal-unsupported-cur">{{ $paymentSettings->currency ?? 'USD' }}</span>. To accept PayPal payments, select a PayPal-supported currency (USD, EUR, GBP, CAD, or AUD).
                        </div>
                        <div id="paypal-config-box" style="{{ ($paymentSettings->is_paypal_enabled ?? false) ? '' : 'display:none;' }}">
                            <div class="form-group mb-3">
                                <label class="small font-weight-bold">Environment Mode</label>
                                <select name="paypal_mode" class="form-control">
                                    <option value="sandbox" {{ ($paymentSettings->paypal_mode ?? 'sandbox') == 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                                    <option value="live" {{ ($paymentSettings->paypal_mode ?? '') == 'live' ? 'selected' : '' }}>Live (Production)</option>
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold">PayPal Client ID</label>
                                <input type="text" name="paypal_client_id" class="form-control font-monospace" placeholder="Client ID from developer portal" value="{{ $paymentSettings->paypal_client_id ?? '' }}">
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold">PayPal Client Secret</label>
                                <input type="password" name="paypal_client_secret" class="form-control font-monospace" placeholder="Client Secret" value="{{ $paymentSettings->paypal_client_secret ?? '' }}">
                            </div>

                            <div class="form-group mb-0">
                                <label class="small font-weight-bold">PayPal App ID (Optional)</label>
                                <input type="text" name="paypal_app_id" class="form-control font-monospace" placeholder="App ID" value="{{ $paymentSettings->paypal_app_id ?? '' }}">
                            </div>
                        </div>

                        <div id="paypal-disabled-placeholder" class="text-center py-4 text-muted" style="{{ ($paymentSettings->is_paypal_enabled ?? false) ? 'display:none;' : '' }}">
                            <i class="fas fa-toggle-off fa-3x text-muted mb-2"></i>
                            <p class="small mb-0">PayPal gateway is currently disabled. Toggle the switch above to configure credentials.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        

        <!-- Submit Button Card -->
        <div class="card border-0 shadow-sm" style="border-radius: 14px;">
            <div class="card-body p-3 d-flex justify-content-between align-items-center">
                <div class="small text-muted">
                    <i class="fas fa-info-circle mr-1 text-primary"></i> Changes take effect immediately on public booking checkouts.
                </div>
                <button type="submit" id="savePaymentSettingsBtn" class="btn btn-primary font-weight-bold px-4 py-2">
                    <i class="fas fa-save mr-1"></i> Save Gateway Settings
                </button>
            </div>
        </div>
    </form>
</div>
</div>
@endsection

@push('scripts')
<script>
    function toggleMasterPaymentStatus(isChecked) {
        var status = isChecked ? 1 : 0;
        $('#form_is_enabled').val(status);

        $.ajax({
            url: "{{ route('booking_payment_settings.toggle_status') }}",
            type: "POST",
            data: {
                _token: "{{ csrf_token() }}",
                is_enabled: status
            },
            success: function(res) {
                if (res.is_enabled) {
                    $('#master-status-badge').removeClass('badge-secondary').addClass('badge-success').text('Active & Required');
                } else {
                    $('#master-status-badge').removeClass('badge-success').addClass('badge-secondary').text('Disabled');
                }
                if (typeof showSuccessToast === 'function') {
                    showSuccessToast(res.success);
                } else {
                    alert(res.success);
                }
            },
            error: function() {
                if (typeof showDangerToast === 'function') {
                    showDangerToast('Failed to update advance payment status');
                } else {
                    alert('Failed to update advance payment status');
                }
            }
        });
    }

    function handleDepositTypeChange(val) {
        if (val === 'full') {
            $('#adv_pay_value_group').slideUp(200);
        } else {
            $('#adv_pay_value_group').slideDown(200);
            if (val === 'fixed') {
                $('#adv_pay_value_label').html('Fixed Deposit Amount <span class="text-danger">*</span>');
                $('#adv_pay_unit').text($('#adv_pay_currency').val());
            } else {
                $('#adv_pay_value_label').html('Deposit Percentage (%) <span class="text-danger">*</span>');
                $('#adv_pay_unit').text('%');
            }
        }
    }

    function handleCurrencyChange(val) {
        if ($('#adv_pay_type').val() === 'fixed') {
            $('#adv_pay_unit').text(val);
        }
        var paypalSupported = @json(\App\Models\PaymentSetting::PAYPAL_SUPPORTED_CURRENCIES);
        if (paypalSupported.indexOf(val) === -1) {
            $('#paypal-unsupported-cur').text(val);
            $('#paypal-currency-warning').removeClass('d-none');
        } else {
            $('#paypal-currency-warning').addClass('d-none');
        }
    }

    $('#is_stripe_enabled').on('change', function() {
        if ($(this).is(':checked')) {
            $('#stripe-disabled-placeholder').hide();
        } else {
            $('#stripe-disabled-placeholder').show();
        }
    });

    $('#is_paypal_enabled').on('change', function() {
        if ($(this).is(':checked')) {
            $('#paypal-disabled-placeholder').hide();
        } else {
            $('#paypal-disabled-placeholder').show();
        }
    });

    function updatePayLaterPlaceholder(isChecked) {
        if (isChecked) {
            $('#pay-later-enabled-info').slideDown(150);
            $('#pay-later-disabled-placeholder').hide();
        } else {
            $('#pay-later-enabled-info').slideUp(150);
            $('#pay-later-disabled-placeholder').show();
        }
    }

    $('#is_pay_later_enabled').on('change', function() {
        var $checkbox = $(this);
        var isChecked = $checkbox.is(':checked');
        var status = isChecked ? 1 : 0;

        updatePayLaterPlaceholder(isChecked);

        $.ajax({
            url: "{{ route('booking_payment_settings.toggle_status') }}",
            type: "POST",
            data: {
                _token: "{{ csrf_token() }}",
                is_pay_later_enabled: status
            },
            success: function(res) {
                var savedState = !!res.is_pay_later_enabled;
                $checkbox.prop('checked', savedState);
                updatePayLaterPlaceholder(savedState);
                if (typeof showSuccessToast === 'function') {
                    showSuccessToast(res.success);
                }
            },
            error: function() {
                var reverted = !isChecked;
                $checkbox.prop('checked', reverted);
                updatePayLaterPlaceholder(reverted);
                if (typeof showDangerToast === 'function') {
                    showDangerToast('Failed to update Pay Later status');
                } else {
                    alert('Failed to update Pay Later status');
                }
            }
        });
    });

    $('#bookingPaymentSettingsForm').on('submit', function(e) {
        e.preventDefault();
        var form = $(this);
        var btn = $('#savePaymentSettingsBtn');
        var originalText = btn.html();

        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Saving...');

        $.ajax({
            url: form.attr('action'),
            type: 'POST',
            data: form.serialize(),
            success: function(res) {
                btn.prop('disabled', false).html(originalText);
                if (typeof showSuccessToast === 'function') {
                    showSuccessToast(res.success || 'Settings saved successfully');
                } else {
                    alert(res.success || 'Settings saved successfully');
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).html(originalText);
                var errMsg = 'Error saving settings';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    errMsg = xhr.responseJSON.message;
                }
                if (typeof showDangerToast === 'function') {
                    showDangerToast(errMsg);
                } else {
                    alert(errMsg);
                }
            }
        });
    });
</script>
@endpush
