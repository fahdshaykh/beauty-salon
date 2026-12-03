<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Advance Payment | Booking #{{ $booking->invoice }} - {{ $company->company_name }}</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <style>
        :root {
            --primary: {{ $pageSetting->primary_color ?: '#4b49ac' }};
            --primary-hover: {{ $pageSetting->secondary_color ?: '#3f3e91' }};
            --primary-light: {{ $pageSetting->primary_color ?: '#4b49ac' }}15;
            --dark: #0f172a;
            --gray-bg: #f8fafc;
            --border: #e2e8f0;
            --text-muted: #64748b;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--gray-bg);
            color: var(--dark);
            min-height: 100vh;
            padding: 30px 16px 60px;
        }

        .payment-header {
            max-width: 900px;
            margin: 0 auto 24px;
            text-align: center;
        }

        .provider-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ffffff;
            border: 1px solid var(--border);
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            color: var(--dark);
            box-shadow: 0 2px 6px rgba(0,0,0,0.03);
            margin-bottom: 12px;
        }

        .payment-container {
            max-width: 900px;
            margin: 0 auto;
        }

        .payment-card {
            background: #ffffff;
            border-radius: 18px;
            border: 1px solid var(--border);
            box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.05);
            padding: 24px;
            margin-bottom: 24px;
        }

        .summary-pill {
            display: inline-block;
            background: var(--primary-light);
            color: var(--primary);
            font-weight: 700;
            font-size: 12px;
            padding: 4px 10px;
            border-radius: 6px;
            margin-bottom: 8px;
        }

        .price-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            font-size: 14px;
        }

        .price-row.total {
            border-top: 1px dashed var(--border);
            margin-top: 8px;
            padding-top: 12px;
            font-size: 15px;
            font-weight: 600;
        }

        .price-row.highlight {
            background: #f1f5f9;
            border-radius: 10px;
            padding: 12px 14px;
            margin: 12px 0;
            font-size: 16px;
            font-weight: 800;
            color: var(--primary);
        }

        .gateway-card {
            border: 2px solid var(--border);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 16px;
            transition: all 0.2s ease;
            background: #ffffff;
        }

        .gateway-card:hover {
            border-color: var(--primary);
            box-shadow: 0 6px 15px rgba(0,0,0,0.04);
        }

        .btn-stripe-pay {
            background: linear-gradient(135deg, #635bff 0%, #4f46e5 100%);
            color: #ffffff;
            font-weight: 700;
            font-size: 15px;
            border: none;
            border-radius: 12px;
            padding: 14px 20px;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(99, 91, 255, 0.3);
            transition: all 0.2s ease;
        }

        .btn-stripe-pay:hover {
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(99, 91, 255, 0.4);
        }

        .btn-paypal-pay {
            background: linear-gradient(135deg, #0070ba 0%, #003087 100%);
            color: #ffffff;
            font-weight: 700;
            font-size: 15px;
            border: none;
            border-radius: 12px;
            padding: 14px 20px;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(0, 48, 135, 0.25);
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .btn-paypal-pay:hover {
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(0, 48, 135, 0.35);
        }

        .btn-pay-later {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #ffffff;
            font-weight: 700;
            font-size: 15px;
            border: none;
            border-radius: 12px;
            padding: 14px 20px;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .btn-pay-later:hover {
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(16, 185, 129, 0.35);
        }

        .security-badge {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 12px;
            color: #64748b;
            margin-top: 16px;
        }
    </style>
</head>
<body>

    <div class="payment-header">
        <div class="provider-badge">
            <i class="fas fa-check-circle text-success"></i> {{ $company->company_name }}
        </div>
        <h3 class="font-weight-bold mb-1">
            {{ $paymentSetting->is_pay_later_enabled ? 'Choose Your Payment Option' : 'Confirm With Advance Deposit' }}
        </h3>
        <p class="text-muted small mb-0">
            Booking #{{ $booking->invoice }} is registered.
            @if($paymentSetting->is_pay_later_enabled)
                Select an online payment method or choose Pay Later to pay after your service is done.
            @else
                Please complete the advance deposit below to confirm your slot.
            @endif
        </p>
    </div>

    <div class="payment-container">
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show mb-4 border-0 shadow-sm" role="alert" style="border-radius: 12px;">
                <i class="fas fa-exclamation-triangle mr-2"></i> {{ session('error') }}
                <button type="button" class="close" data-dismiss="alert">&times;</button>
            </div>
        @endif

        @if(request()->has('canceled'))
            <div class="alert alert-warning alert-dismissible fade show mb-4 border-0 shadow-sm" role="alert" style="border-radius: 12px;">
                <i class="fas fa-info-circle mr-2"></i> Payment was canceled. You can try again using Stripe or PayPal below.
                <button type="button" class="close" data-dismiss="alert">&times;</button>
            </div>
        @endif

        <div class="row">
            <!-- Left Column: Booking Summary -->
            <div class="col-lg-5 mb-4">
                <div class="payment-card h-100">
                    <span class="summary-pill"><i class="fas fa-calendar-check mr-1"></i> Appointment Details</span>
                    <h5 class="font-weight-bold mb-3">Booking Summary</h5>

                    <div class="mb-3">
                        <div class="d-flex align-items-center mb-2">
                            <i class="far fa-calendar-alt text-primary mr-2" style="width: 18px;"></i>
                            <span class="font-weight-bold">{{ date('l, F j, Y', strtotime($booking->due_date)) }}</span>
                        </div>
                        <div class="d-flex align-items-center mb-2">
                            <i class="far fa-clock text-primary mr-2" style="width: 18px;"></i>
                            <span>{{ $booking->due_time }} ({{ $booking->service_time ?: 30 }} mins)</span>
                        </div>
                        <div class="d-flex align-items-center mb-2">
                            <i class="fas {{ $booking->is_home_service ? 'fa-home' : 'fa-store' }} text-primary mr-2" style="width: 18px;"></i>
                            <span>{{ $booking->is_home_service ? 'Home / On-Site' : 'At Facility / Shop' }}</span>
                        </div>
                        @if($booking->is_home_service && $booking->booking_address)
                            <div class="small text-muted ml-4 mb-2">
                                <i class="fas fa-map-pin mr-1"></i> {{ $booking->booking_address }}
                            </div>
                        @endif
                        @if($booking->user)
                            <div class="d-flex align-items-center mb-2">
                                <i class="far fa-user text-primary mr-2" style="width: 18px;"></i>
                                <span>Specialist: <strong>{{ $booking->user->name }}</strong></span>
                            </div>
                        @endif
                    </div>

                    <div class="border-top pt-3 mb-3">
                        <h6 class="font-weight-bold mb-2">Services Booked</h6>
                        @forelse($booking->services as $srv)
                            <div class="d-flex justify-content-between align-items-center small py-1">
                                <span class="text-dark">{{ $srv->name }}</span>
                                <span class="font-weight-bold">{{ $paymentSetting->getCurrencySymbol() }}{{ number_format($srv->price, 2) }}</span>
                            </div>
                        @empty
                            <div class="small text-muted">Service Appointment</div>
                        @endforelse
                    </div>

                    <div class="border-top pt-2">
                        <div class="price-row">
                            <span class="text-muted">Total Service Price</span>
                            <span class="font-weight-bold">{{ $paymentSetting->getCurrencySymbol() }}{{ number_format($booking->total_price, 2) }}</span>
                        </div>

                        <div class="price-row highlight">
                            <div>
                                <span>Advance Deposit Due Now</span>
                                <small class="d-block text-muted" style="font-size: 11px; font-weight: normal;">
                                    @if($paymentSetting->advance_payment_type === 'full')
                                        (100% Full Payment)
                                    @elseif($paymentSetting->advance_payment_type === 'fixed')
                                        (Fixed Deposit)
                                    @else
                                        ({{ $paymentSetting->advance_payment_value }}% Deposit Required)
                                    @endif
                                </small>
                            </div>
                            <span class="h5 mb-0 font-weight-bold">{{ $paymentSetting->getCurrencySymbol() }}{{ number_format($advanceAmount, 2) }}</span>
                        </div>

                        <div class="price-row">
                            <span class="text-muted">Remaining Balance</span>
                            <span class="font-weight-bold text-secondary">{{ $paymentSetting->getCurrencySymbol() }}{{ number_format($balanceDue, 2) }}</span>
                        </div>
                        <small class="text-muted d-block mt-1">Remaining balance will be due at the appointment venue.</small>
                    </div>
                </div>
            </div>

            <!-- Right Column: Online Payment Methods -->
            <div class="col-lg-7">
                <div class="payment-card">
                    <span class="summary-pill"><i class="fas fa-shield-alt mr-1"></i> Instant Checkout</span>
                    <h5 class="font-weight-bold mb-1">Select Payment Gateway</h5>
                    <p class="text-muted small mb-4">Choose your preferred secure payment method below to complete the deposit.</p>

                    <!-- Option 1: Stripe Card Payment -->
                    @if($paymentSetting->is_stripe_enabled && !empty($paymentSetting->stripe_secret_key))
                        <div class="gateway-card">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="d-flex align-items-center">
                                    <div class="mr-3" style="width: 44px; height: 44px; border-radius: 10px; background: #635bff15; display: flex; align-items: center; justify-content: center;">
                                        <i class="fab fa-stripe fa-2x" style="color: #635bff;"></i>
                                    </div>
                                    <div>
                                        <h6 class="font-weight-bold mb-0">Credit or Debit Card</h6>
                                        <small class="text-muted">Visa, Mastercard, Amex, Apple Pay, Google Pay</small>
                                    </div>
                                </div>
                                <span class="badge badge-primary px-2 py-1 font-weight-bold">Instant</span>
                            </div>

                            <button type="button" class="btn-stripe-pay" id="btnPayWithStripe" onclick="payWithStripe()">
                                <i class="fas fa-lock"></i> Pay {{ $paymentSetting->getCurrencySymbol() }}{{ number_format($advanceAmount, 2) }} with Card
                            </button>
                        </div>
                    @endif

                    <!-- Option 2: PayPal Checkout -->
                    @if($paymentSetting->is_paypal_enabled && !empty($paymentSetting->paypal_client_id))
                        <div class="gateway-card">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="d-flex align-items-center">
                                    <div class="mr-3" style="width: 44px; height: 44px; border-radius: 10px; background: #00308715; display: flex; align-items: center; justify-content: center;">
                                        <i class="fab fa-paypal fa-2x" style="color: #003087;"></i>
                                    </div>
                                    <div>
                                        <h6 class="font-weight-bold mb-0">PayPal Checkout</h6>
                                        <small class="text-muted">Pay securely with your PayPal account or card</small>
                                    </div>
                                </div>
                                <span class="badge badge-info px-2 py-1 font-weight-bold">Safe & Fast</span>
                            </div>

                            @if(!$paymentSetting->isPaypalCurrencySupported())
                                <div class="alert alert-warning mb-0 small border-0" style="border-radius: 10px; background: #fffbeb; color: #92400e;">
                                    <i class="fas fa-exclamation-circle mr-1"></i>
                                    PayPal Checkout does not support <strong>{{ $paymentSetting->getCurrencyCode() }}</strong> currency natively. Please pay using Credit or Debit Card above, or change the store currency to a PayPal-supported currency (such as USD, EUR, GBP, CAD, or AUD) in Payment Gateways settings.
                                </div>
                            @else
                                <div id="paypal-button-container" class="mt-2"></div>

                                <div id="paypal-fallback-wrap" class="mt-2">
                                    <button type="button" class="btn-paypal-pay" id="btnPayWithPaypal" onclick="payWithPayPalFallback()">
                                        <i class="fab fa-paypal"></i> Pay {{ $paymentSetting->getCurrencySymbol() }}{{ number_format($advanceAmount, 2) }} with PayPal
                                    </button>
                                    <div id="paypal-error-msg" class="alert alert-danger mt-2 mb-0 small d-none"></div>
                                </div>
                            @endif
                        </div>
                    @endif

                    <!-- Option 3: Pay Later (Pay After Service Done) -->
                    @if($paymentSetting->is_pay_later_enabled)
                        <div class="gateway-card">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="d-flex align-items-center">
                                    <div class="mr-3" style="width: 44px; height: 44px; border-radius: 10px; background: #10b98115; display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-hand-holding-usd fa-lg" style="color: #059669;"></i>
                                    </div>
                                    <div>
                                        <h6 class="font-weight-bold mb-0">Pay Later</h6>
                                        <small class="text-muted">Pay after your service is completed</small>
                                    </div>
                                </div>
                                <span class="badge badge-success px-2 py-1 font-weight-bold mt-3">Pay After Service</span>
                            </div>

                            <button type="button" class="btn-pay-later" id="btnPayLater" onclick="confirmPayLater()">
                                <i class="fas fa-check-circle"></i> Confirm Booking & Pay Later ({{ $paymentSetting->getCurrencySymbol() }}{{ number_format($booking->total_price, 2) }})
                            </button>
                            <div id="pay-later-error-msg" class="alert alert-danger mt-2 mb-0 small d-none"></div>
                        </div>
                    @endif

                    <div class="security-badge">
                        <i class="fas fa-lock text-success"></i>
                        <span>256-bit Bank-Grade SSL Encryption. Your payment details are fully protected.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Stripe Checkout Flow -->
    <script>
        function payWithStripe() {
            var btn = $('#btnPayWithStripe');
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-2"></i> Connecting to Secure Checkout...');

            $.ajax({
                url: "{{ route('public_booking.payment.stripe', ['slug' => $pageSetting->slug, 'invoice' => $booking->invoice]) }}",
                type: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    booking_id: {{ $booking->id }}
                },
                success: function(res) {
                    if (res.success && res.checkout_url) {
                        window.location.href = res.checkout_url;
                    } else {
                        btn.prop('disabled', false).html('<i class="fas fa-lock mr-2"></i> Pay with Card');
                        alert(res.message || 'Unable to open Stripe checkout.');
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).html('<i class="fas fa-lock mr-2"></i> Pay with Card');
                    var err = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Checkout failed';
                    alert(err);
                }
            });
        }
    </script>

    @if($paymentSetting->is_pay_later_enabled)
    <script>
        var payLaterLabelHtml = '<i class="fas fa-check-circle"></i> Confirm Booking & Pay Later ({{ $paymentSetting->getCurrencySymbol() }}{{ number_format($booking->total_price, 2) }} due after service)';

        function confirmPayLater() {
            var btn = $('#btnPayLater');
            var errBox = $('#pay-later-error-msg');
            errBox.addClass('d-none').text('');
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-2"></i> Confirming Booking...');

            $.ajax({
                url: "{{ route('public_booking.payment.pay_later', ['slug' => $pageSetting->slug, 'invoice' => $booking->invoice]) }}",
                type: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    booking_id: {{ $booking->id }}
                },
                success: function(res) {
                    if (res.success && res.redirect_url) {
                        window.location.href = res.redirect_url;
                    } else {
                        btn.prop('disabled', false).html(payLaterLabelHtml);
                        errBox.removeClass('d-none').text(res.message || 'Unable to confirm Pay Later booking.');
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).html(payLaterLabelHtml);
                    var err = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Unable to confirm booking.';
                    errBox.removeClass('d-none').text(err);
                }
            });
        }
    </script>
    @endif

    <!-- PayPal SDK Integration -->
    @if($paymentSetting->is_paypal_enabled && !empty($paymentSetting->paypal_client_id) && $paymentSetting->isPaypalCurrencySupported())
    <script src="https://www.paypal.com/sdk/js?client-id={{ trim($paymentSetting->paypal_client_id) }}&currency={{ $paymentSetting->getCurrencyCode() }}"></script>
    <script>
        var paypalLabelHtml = '<i class="fab fa-paypal"></i> Pay {{ $paymentSetting->getCurrencySymbol() }}{{ number_format($advanceAmount, 2) }} with PayPal';

        function payWithPayPalFallback() {
            var btn = $('#btnPayWithPaypal');
            var errBox = $('#paypal-error-msg');
            errBox.addClass('d-none').text('');
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-2"></i> Connecting to PayPal...');

            $.ajax({
                url: "{{ route('public_booking.payment.paypal_create', ['slug' => $pageSetting->slug, 'invoice' => $booking->invoice]) }}",
                type: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    booking_id: {{ $booking->id }}
                },
                success: function(res) {
                    if (res.success && res.approve_url) {
                        window.location.href = res.approve_url;
                    } else {
                        btn.prop('disabled', false).html(paypalLabelHtml);
                        errBox.removeClass('d-none').text(res.message || 'Unable to initiate PayPal checkout.');
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).html(paypalLabelHtml);
                    var err = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Unable to connect to PayPal.';
                    errBox.removeClass('d-none').text(err);
                }
            });
        }

        if (typeof paypal !== 'undefined' && typeof paypal.Buttons === 'function') {
            paypal.Buttons({
                createOrder: function(data, actions) {
                    return fetch("{{ route('public_booking.payment.paypal_create', ['slug' => $pageSetting->slug, 'invoice' => $booking->invoice]) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        body: JSON.stringify({
                            booking_id: {{ $booking->id }}
                        })
                    })
                    .then(function(res) { return res.json(); })
                    .then(function(orderData) {
                        if (orderData.success && orderData.order_id) {
                            return orderData.order_id;
                        }
                        throw new Error(orderData.message || 'PayPal order creation failed.');
                    });
                },
                onApprove: function(data, actions) {
                    return fetch("{{ route('public_booking.payment.paypal_capture', ['slug' => $pageSetting->slug, 'invoice' => $booking->invoice]) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        body: JSON.stringify({
                            order_id: data.orderID,
                            booking_id: {{ $booking->id }}
                        })
                    })
                    .then(function(res) { return res.json(); })
                    .then(function(details) {
                        if (details.success && details.redirect_url) {
                            window.location.href = details.redirect_url;
                        } else {
                            alert(details.message || 'PayPal capture failed.');
                        }
                    });
                },
                onError: function(err) {
                    console.error('PayPal Error:', err);
                    $('#paypal-error-msg').removeClass('d-none').text(err && err.message ? err.message : 'PayPal encountered an error. Please try again or use Card checkout.');
                }
            }).render('#paypal-button-container').then(function() {
                $('#paypal-fallback-wrap').hide();
            }).catch(function(err) {
                console.error('PayPal Render Error:', err);
                $('#paypal-fallback-wrap').show();
            });
        }
    </script>
    @endif

</body>
</html>
