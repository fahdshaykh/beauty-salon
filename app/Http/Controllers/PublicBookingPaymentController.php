<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\BookingPageSetting;
use App\Models\PaymentSetting;
use App\Models\BookingPayment;
use App\ServiceBooking;
use App\Company;
use App\Models\ServiceBookingActivity;
use App\Services\BookingAutomationService;
use App\Services\Bookings\ServiceBookingActivityService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PublicBookingPaymentController extends Controller
{
    protected $automationService;
    protected $activityService;

    public function __construct(
        BookingAutomationService $automationService,
        ServiceBookingActivityService $activityService
    ) {
        $this->automationService = $automationService;
        $this->activityService   = $activityService;
    }

    /**
     * Show the public advance payment checkout page.
     */
    public function show(Request $request, string $slug, string $invoice)
    {
        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);

        $booking = $this->resolveBooking(
            $company->id,
            $invoice,
            $this->extractBookingId($request),
            ['customer', 'user', 'services', 'payments']
        );

        // If booking is already paid, confirmed with Pay Later, or deposit fulfilled, redirect to confirmed page
        if ($booking->payment_status === 'paid' ||
            $booking->payment_instrument === 'pay_later' ||
            ($booking->advance_amount > 0 && $booking->amount_paid >= $booking->advance_amount)) {
            return redirect()->route('public_booking.confirmed', [
                'slug'       => $slug,
                'invoice'    => $invoice,
                'booking_id' => $booking->id,
            ]);
        }

        $paymentSetting = PaymentSetting::where('company_id', $company->id)->first();

        // If no payment settings, disabled, or no gateways enabled, redirect to confirmed page
        if (!$paymentSetting || !$paymentSetting->is_enabled || !$paymentSetting->isAnyGatewayEnabled()) {
            return redirect()->route('public_booking.confirmed', [
                'slug'       => $slug,
                'invoice'    => $invoice,
                'booking_id' => $booking->id,
            ]);
        }

        // Ensure advance amount is calculated
        if (empty($booking->advance_amount) || $booking->advance_amount <= 0) {
            $advanceAmount = $paymentSetting->calculateAdvanceAmount((float)$booking->total_price);
            $booking->update([
                'advance_amount' => $advanceAmount,
                'amount_pending' => (float)$booking->total_price,
            ]);
        } else {
            $advanceAmount = (float)$booking->advance_amount;
        }

        $balanceDue = max(0, (float)$booking->total_price - $advanceAmount);

        return view('public_booking.payment', compact(
            'pageSetting',
            'company',
            'booking',
            'paymentSetting',
            'advanceAmount',
            'balanceDue'
        ));
    }

    /**
     * Create Stripe Checkout Session.
     */
    public function stripeCheckout(Request $request, string $slug, string $invoice)
    {
        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);
        $booking     = $this->resolveBooking(
            $company->id,
            $invoice,
            $this->extractBookingId($request),
            ['customer']
        );

        $paymentSetting = PaymentSetting::where('company_id', $company->id)->first();

        if (!$paymentSetting || !$paymentSetting->is_stripe_enabled || empty($paymentSetting->stripe_secret_key)) {
            return response()->json([
                'success' => false,
                'message' => 'Stripe is not currently configured for this provider.'
            ], 422);
        }

        $advanceAmount = (float)($booking->advance_amount ?: $paymentSetting->calculateAdvanceAmount((float)$booking->total_price));

        if ($advanceAmount <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'No advance payment amount is due.'
            ], 422);
        }

        try {
            \Stripe\Stripe::setApiKey(trim($paymentSetting->stripe_secret_key));

            $currency = strtolower($paymentSetting->currency ?: 'usd');
            $unitAmount = (int) round($advanceAmount * 100);

            $session = \Stripe\Checkout\Session::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => $currency,
                        'product_data' => [
                            'name' => 'Advance Deposit for Booking #' . $booking->invoice,
                            'description' => ($company->company_name ?: 'Service') . ' - Scheduled on ' . $booking->due_date . ' at ' . $booking->due_time,
                        ],
                        'unit_amount' => $unitAmount,
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'customer_email' => $booking->customer->email ?? null,
                'client_reference_id' => (string)$booking->id,
                'metadata' => [
                    'booking_id' => $booking->id,
                    'invoice'    => $booking->invoice,
                    'company_id' => $company->id,
                    'slug'       => $slug,
                ],
                'success_url' => url('/book/' . $slug . '/payment/' . $booking->invoice . '/stripe-success?booking_id=' . $booking->id . '&session_id={CHECKOUT_SESSION_ID}'),
                'cancel_url'  => url('/book/' . $slug . '/payment/' . $booking->invoice . '?booking_id=' . $booking->id . '&canceled=1'),
            ]);

            return response()->json([
                'success'      => true,
                'checkout_url' => $session->url,
            ]);

        } catch (\Exception $e) {
            Log::error('Stripe Checkout Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Unable to initiate card checkout: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle Stripe Checkout Success redirect.
     */
    public function stripeSuccess(Request $request, string $slug, string $invoice)
    {
        $sessionId = $request->get('session_id');
        if (empty($sessionId)) {
            return redirect()->route('public_booking.payment', array_filter([
                'slug'       => $slug,
                'invoice'    => $invoice,
                'booking_id' => $this->extractBookingId($request),
            ]))->with('error', 'Missing Stripe checkout session.');
        }

        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);
        $paymentSetting = PaymentSetting::where('company_id', $company->id)->firstOrFail();

        $bookingId = $this->extractBookingId($request);

        try {
            \Stripe\Stripe::setApiKey(trim($paymentSetting->stripe_secret_key));
            $session = \Stripe\Checkout\Session::retrieve($sessionId);

            $sessionBookingId = $session->metadata->booking_id
                ?? $session->metadata['booking_id']
                ?? $session->client_reference_id
                ?? $bookingId;
            $booking = $this->resolveBooking(
                $company->id,
                $invoice,
                is_numeric($sessionBookingId) ? (int) $sessionBookingId : null
            );

            if ($session->payment_status === 'paid') {
                $paidAmount = (float)($session->amount_total / 100);
                $paymentDetails = [
                    'gateway'        => 'stripe',
                    'session_id'     => $session->id,
                    'payment_intent' => $session->payment_intent,
                    'status'         => $session->payment_status,
                    'currency'       => $session->currency,
                ];

                // Check if payment was already recorded to avoid duplicates
                $exists = BookingPayment::where('booking_id', $booking->id)
                    ->where('payment_details', 'LIKE', '%' . $session->id . '%')
                    ->exists();

                if (!$exists) {
                    BookingPayment::create([
                        'company_id'      => $company->id,
                        'booking_id'      => $booking->id,
                        'amount'          => $paidAmount,
                        'payment_method'  => 'Stripe Card',
                        'payment_details' => json_encode($paymentDetails),
                        'payment_file'    => null,
                        'payment_date'    => now()->format('Y-m-d'),
                        'payment_type'    => 'advance',
                        'notes'           => 'Online advance payment via Stripe Checkout',
                        'created_by'      => $booking->user_id,
                    ]);

                    $this->markAdvancePaymentRecorded(
                        $booking,
                        $paidAmount,
                        'stripe',
                        $session->payment_intent ?: $session->id,
                        $paymentDetails
                    );

                    // Trigger confirmed automation
                    $this->automationService->trigger('booking_confirmed', $booking);

        $inv = $booking->invoice ?: $booking->id;
        $customerName = trim((optional($booking->customer)->first_name ?? '') . ' ' . (optional($booking->customer)->last_name ?? '')) ?: 'Online Customer';
        $this->activityService->record(
            (int) $booking->company_id,
            ServiceBookingActivity::ACTION_PAYMENT_ADDED,
            "{$customerName} selected Pay Later for booking #{$inv}",
            'Payment Mode: Pay After Service Done • Payment Status: ' . ucfirst($booking->payment_status),
            (int) $booking->id,
            (string) $inv,
            $booking->user_id,
            $customerName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$booking->user_id]))),
                'payment_method'       => 'pay_later',
            ]
        );
                } elseif (empty($booking->payment_instrument)) {
                    $this->markAdvancePaymentRecorded(
                        $booking,
                        0.0,
                        'stripe',
                        $session->payment_intent ?: $session->id,
                        $paymentDetails
                    );
                }

                return redirect()->route('public_booking.confirmed', [
                    'slug'       => $slug,
                    'invoice'    => $invoice,
                    'booking_id' => $booking->id,
                ])->with('payment_success', 'Your advance deposit has been successfully paid via Stripe!');
            }
        } catch (\Exception $e) {
            Log::error('Stripe verification failed: ' . $e->getMessage());
        }

        return redirect()->route('public_booking.payment', array_filter([
            'slug'       => $slug,
            'invoice'    => $invoice,
            'booking_id' => $bookingId,
        ]))->with('error', 'We could not verify your card payment. Please try again.');
    }

    /**
     * Create PayPal Order.
     */
    public function paypalCreateOrder(Request $request, string $slug, string $invoice)
    {
        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);
        $booking     = $this->resolveBooking(
            $company->id,
            $invoice,
            $this->extractBookingId($request)
        );

        $paymentSetting = PaymentSetting::where('company_id', $company->id)->first();

        if (!$paymentSetting || !$paymentSetting->is_paypal_enabled || empty($paymentSetting->paypal_client_id)) {
            return response()->json([
                'success' => false,
                'message' => 'PayPal is not currently configured for this provider.'
            ], 422);
        }

        if (!$paymentSetting->isPaypalCurrencySupported()) {
            return response()->json([
                'success' => false,
                'message' => 'PayPal does not support ' . $paymentSetting->getCurrencyCode() . ' currency. Please choose a supported currency (USD, EUR, GBP, CAD, AUD) in Payment Gateways settings or pay via Card.'
            ], 422);
        }

        $accessToken = $paymentSetting->getPaypalAccessToken();
        if (!$accessToken) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to authenticate with PayPal. Please verify your PayPal Client ID and Secret in Payment Gateways settings.'
            ], 422);
        }

        $advanceAmount = (float)($booking->advance_amount ?: $paymentSetting->calculateAdvanceAmount((float)$booking->total_price));

        try {
            $currency = $paymentSetting->getCurrencyCode();
            $baseUrl  = $paymentSetting->getPaypalBaseUrl();

            $orderPayload = [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => 'booking_' . $booking->id,
                    'custom_id'    => (string) $booking->id,
                    'description'  => 'Advance Deposit for Booking #' . $booking->invoice,
                    'amount'       => [
                        'currency_code' => $currency,
                        'value'         => number_format($advanceAmount, 2, '.', ''),
                    ],
                ]],
                'application_context' => [
                    'brand_name'   => $company->company_name ?: 'Service Provider',
                    'landing_page' => 'BILLING',
                    'user_action'  => 'PAY_NOW',
                    'return_url'   => route('public_booking.payment.paypal_success', ['slug' => $slug, 'invoice' => $booking->invoice, 'booking_id' => $booking->id]),
                    'cancel_url'   => url('/book/' . $slug . '/payment/' . $booking->invoice . '?booking_id=' . $booking->id . '&canceled=1'),
                ],
            ];

            $response = Http::withToken($accessToken)
                ->post($baseUrl . '/v2/checkout/orders', $orderPayload);

            if ($response->successful()) {
                $orderData   = $response->json();
                $approveLink = collect($orderData['links'] ?? [])->firstWhere('rel', 'approve');

                return response()->json([
                    'success'     => true,
                    'order_id'    => $orderData['id'],
                    'approve_url' => $approveLink['href'] ?? null,
                ]);
            } else {
                Log::error('PayPal create order failed: ' . $response->body());
                return response()->json([
                    'success' => false,
                    'message' => 'PayPal rejected order creation: ' . ($response->json()['message'] ?? 'Invalid parameters')
                ], 422);
            }
        } catch (\Exception $e) {
            Log::error('PayPal Order Exception: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Unable to connect to PayPal: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Capture PayPal Order upon customer approval (AJAX Smart Buttons).
     */
    public function paypalCaptureOrder(Request $request, string $slug, string $invoice)
    {
        $orderId = $request->input('order_id');
        if (empty($orderId)) {
            return response()->json(['success' => false, 'message' => 'Order ID is required.'], 422);
        }

        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);
        $booking     = $this->resolveBooking(
            $company->id,
            $invoice,
            $this->extractBookingId($request)
        );

        $paymentSetting = PaymentSetting::where('company_id', $company->id)->firstOrFail();
        $accessToken    = $paymentSetting->getPaypalAccessToken();

        if (!$accessToken) {
            return response()->json(['success' => false, 'message' => 'PayPal authentication failed.'], 500);
        }

        try {
            $baseUrl  = $paymentSetting->getPaypalBaseUrl();
            $response = Http::withToken($accessToken)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($baseUrl . '/v2/checkout/orders/' . $orderId . '/capture');

            if ($response->successful()) {
                $captureData = $response->json();
                if (($captureData['status'] ?? '') === 'COMPLETED') {
                    $resolvedBooking = $this->recordPaypalCapture($company, $booking, $captureData, $orderId);

                    return response()->json([
                        'success'      => true,
                        'redirect_url' => route('public_booking.confirmed', [
                            'slug'       => $slug,
                            'invoice'    => $invoice,
                            'booking_id' => $resolvedBooking->id,
                            'paid'       => 1,
                            'gateway'    => 'paypal',
                        ]),
                    ]);
                }
            }

            Log::error('PayPal capture error: ' . $response->body());
            return response()->json([
                'success' => false,
                'message' => 'PayPal payment could not be captured. Please check your account.'
            ], 422);

        } catch (\Exception $e) {
            Log::error('PayPal Capture Exception: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to capture payment: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle PayPal Checkout redirect return (fallback button flow).
     */
    public function paypalSuccess(Request $request, string $slug, string $invoice)
    {
        $orderId = $request->query('token');
        if (empty($orderId)) {
            return redirect()->route('public_booking.payment', ['slug' => $slug, 'invoice' => $invoice])
                ->with('error', 'Missing PayPal order token.');
        }

        $pageSetting    = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company        = Company::findOrFail($pageSetting->company_id);
        $booking        = $this->resolveBooking($company->id, $invoice, $this->extractBookingId($request));
        $paymentSetting = PaymentSetting::where('company_id', $company->id)->firstOrFail();
        $accessToken    = $paymentSetting->getPaypalAccessToken();

        if (!$accessToken) {
            return redirect()->route('public_booking.payment', [
                'slug'       => $slug,
                'invoice'    => $invoice,
                'booking_id' => $booking->id,
            ])->with('error', 'PayPal authentication failed.');
        }

        try {
            $baseUrl  = $paymentSetting->getPaypalBaseUrl();
            $response = Http::withToken($accessToken)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($baseUrl . '/v2/checkout/orders/' . $orderId . '/capture');

            if ($response->successful()) {
                $captureData = $response->json();
                if (($captureData['status'] ?? '') === 'COMPLETED') {
                    $resolvedBooking = $this->recordPaypalCapture($company, $booking, $captureData, $orderId);

                    return redirect()->route('public_booking.confirmed', [
                        'slug'       => $slug,
                        'invoice'    => $invoice,
                        'booking_id' => $resolvedBooking->id,
                    ])->with('payment_success', 'Your advance deposit has been successfully paid via PayPal!');
                }
            }

            Log::error('PayPal redirect capture error: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('PayPal Redirect Capture Exception: ' . $e->getMessage());
        }

        return redirect()->route('public_booking.payment', [
            'slug'       => $slug,
            'invoice'    => $invoice,
            'booking_id' => $booking->id,
        ])->with('error', 'PayPal payment could not be completed. Please try again.');
    }

    /**
     * Persist captured PayPal deposit once and trigger confirmation automation.
     */
    protected function recordPaypalCapture(Company $company, ServiceBooking $booking, array $captureData, string $orderId): ServiceBooking
    {
        $purchaseUnit   = $captureData['purchase_units'][0] ?? [];
        $captureItem    = $purchaseUnit['payments']['captures'][0] ?? [];
        $captureId      = $captureItem['id'] ?? $orderId;
        $capturedAmount = (float)($captureItem['amount']['value'] ?? $booking->advance_amount);

        $paypalBookingId = $purchaseUnit['custom_id'] ?? null;
        if (empty($paypalBookingId) && !empty($purchaseUnit['reference_id']) && str_starts_with((string) $purchaseUnit['reference_id'], 'booking_')) {
            $paypalBookingId = substr((string) $purchaseUnit['reference_id'], 8);
        }
        if (!empty($paypalBookingId) && ctype_digit((string) $paypalBookingId) && (int) $paypalBookingId !== (int) $booking->id) {
            $matched = ServiceBooking::where('company_id', $company->id)
                ->where('id', (int) $paypalBookingId)
                ->first();
            if ($matched) {
                $booking = $matched;
            }
        }

        $exists = BookingPayment::where('booking_id', $booking->id)
            ->where('payment_method', 'PayPal (' . $captureId . ')')
            ->exists();

        $paymentDetails = [
            'gateway'    => 'paypal',
            'order_id'   => $orderId,
            'capture_id' => $captureId,
            'status'     => $captureData['status'] ?? 'COMPLETED',
            'raw'        => $captureData,
        ];

        if ($exists) {
            if (empty($booking->payment_instrument)) {
                $this->markAdvancePaymentRecorded($booking, 0.0, 'paypal', $captureId, $paymentDetails);
            }
            return $booking;
        }

        BookingPayment::create([
            'company_id'      => $company->id,
            'booking_id'      => $booking->id,
            'amount'          => $capturedAmount,
            'payment_method'  => 'PayPal (' . $captureId . ')',
            'payment_details' => json_encode($captureData),
            'payment_file'    => null,
            'payment_date'    => now()->format('Y-m-d'),
            'payment_type'    => 'advance',
            'notes'           => 'Online advance payment via PayPal Checkout',
            'created_by'      => $booking->user_id,
        ]);

        $this->markAdvancePaymentRecorded($booking, $capturedAmount, 'paypal', $captureId, $paymentDetails);

        $this->automationService->trigger('booking_confirmed', $booking);

        $inv = $booking->invoice ?: $booking->id;
        $customerName = trim((optional($booking->customer)->first_name ?? '') . ' ' . (optional($booking->customer)->last_name ?? '')) ?: 'Online Customer';
        $this->activityService->record(
            (int) $booking->company_id,
            ServiceBookingActivity::ACTION_PAYMENT_ADDED,
            "{$customerName} selected Pay Later for booking #{$inv}",
            'Payment Mode: Pay After Service Done • Payment Status: ' . ucfirst($booking->payment_status),
            (int) $booking->id,
            (string) $inv,
            $booking->user_id,
            $customerName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$booking->user_id]))),
                'payment_method'       => 'pay_later',
            ]
        );

        return $booking;
    }

    /**
     * Confirm public booking with "Pay Later" (customer pays after service completion).
     */
    public function payLater(Request $request, string $slug, string $invoice)
    {
        $pageSetting    = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company        = Company::findOrFail($pageSetting->company_id);
        $booking        = $this->resolveBooking($company->id, $invoice, $this->extractBookingId($request));
        $paymentSetting = PaymentSetting::where('company_id', $company->id)->first();

        if (!$paymentSetting || !$paymentSetting->is_enabled || !$paymentSetting->is_pay_later_enabled) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pay Later is not currently enabled for this provider.',
                ], 422);
            }

            return redirect()->route('public_booking.payment', [
                'slug'       => $slug,
                'invoice'    => $invoice,
                'booking_id' => $booking->id,
            ])->with('error', 'Pay Later is not currently enabled for this provider.');
        }

        $redirectUrl = route('public_booking.confirmed', [
            'slug'       => $slug,
            'invoice'    => $invoice,
            'booking_id' => $booking->id,
            'pay_later'  => 1,
        ]);

        // Avoid double-triggering confirmation automation if already confirmed via Pay Later or already paid
        if ($booking->payment_status === 'paid' ||
            $booking->payment_instrument === 'pay_later' ||
            ($booking->advance_amount > 0 && $booking->amount_paid >= $booking->advance_amount)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'redirect_url' => $redirectUrl]);
            }
            return redirect($redirectUrl);
        }

        $totalWithVat = (float) $booking->total_price + (float) ($booking->vat ?? 0);
        $remaining    = max(0.0, $totalWithVat - (float) $booking->amount_paid);

        $booking->update([
            'advance_amount'     => 0.00,
            'amount_pending'     => $remaining,
            'payment_status'     => ((float) $booking->amount_paid > 0 && $remaining > 0) ? 'partial' : ($remaining <= 0 ? 'paid' : 'unpaid'),
            'payment_instrument' => 'pay_later',
            'payment_details'    => json_encode([
                'gateway'     => 'pay_later',
                'label'       => 'Pay After Service Done',
                'selected_at' => now()->toIso8601String(),
            ]),
        ]);

        $this->automationService->trigger('booking_confirmed', $booking);

        $inv = $booking->invoice ?: $booking->id;
        $customerName = trim((optional($booking->customer)->first_name ?? '') . ' ' . (optional($booking->customer)->last_name ?? '')) ?: 'Online Customer';
        $this->activityService->record(
            (int) $booking->company_id,
            ServiceBookingActivity::ACTION_PAYMENT_ADDED,
            "{$customerName} selected Pay Later for booking #{$inv}",
            'Payment Mode: Pay After Service Done • Payment Status: ' . ucfirst($booking->payment_status),
            (int) $booking->id,
            (string) $inv,
            $booking->user_id,
            $customerName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$booking->user_id]))),
                'payment_method'       => 'pay_later',
            ]
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success'      => true,
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect($redirectUrl)
            ->with('payment_success', 'Booking confirmed! You can pay after your service is completed.');
    }

    /**
     * Resolve booking by explicit booking_id first, falling back to latest booking for the invoice.
     */
    protected function resolveBooking(int $companyId, string $invoice, ?int $bookingId = null, array $with = []): ServiceBooking
    {
        $query = ServiceBooking::where('company_id', $companyId);
        if (!empty($with)) {
            $query->with($with);
        }

        if (!empty($bookingId) && $bookingId > 0) {
            $byId = (clone $query)->where('id', $bookingId)->where('invoice', $invoice)->first()
                ?? (clone $query)->where('id', $bookingId)->first();
            if ($byId) {
                return $byId;
            }
        }

        return $query->where('invoice', $invoice)
            ->orderByDesc('id')
            ->firstOrFail();
    }

    protected function extractBookingId(Request $request): ?int
    {
        $raw = $request->input('booking_id') ?? $request->query('booking_id');
        return (!empty($raw) && ctype_digit((string) $raw)) ? (int) $raw : null;
    }

    /**
     * Update service_bookings balances, status, and payment instrument after an online deposit.
     */
    protected function markAdvancePaymentRecorded(
        ServiceBooking $booking,
        float $paidAmount,
        string $instrument,
        ?string $instrumentNumber,
        array $paymentDetails
    ): void {
        $totalWithVat = (float) $booking->total_price + (float) ($booking->vat ?? 0);
        $totalPaid    = (float) $booking->amount_paid + $paidAmount;
        $remaining    = max(0.0, $totalWithVat - $totalPaid);

        $booking->update([
            'amount_paid'               => $totalPaid,
            'amount_pending'            => $remaining,
            'payment_status'            => ($remaining <= 0.0) ? 'paid' : 'partial',
            'advance_amount'            => ($paidAmount > 0) ? $paidAmount : $booking->advance_amount,
            'payment_instrument'        => $instrument,
            'payment_instrument_number' => $instrumentNumber,
            'payment_details'           => json_encode($paymentDetails),
        ]);

        if ($paidAmount > 0) {
            $customerName = trim((optional($booking->customer)->first_name ?? '') . ' ' . (optional($booking->customer)->last_name ?? '')) ?: 'Online Customer';
            $this->activityService->logPaymentAdded(
                (int) $booking->company_id,
                (int) $booking->id,
                $booking->invoice ? (string) $booking->invoice : (string) $booking->id,
                $paidAmount,
                $instrument,
                $booking->payment_status,
                $booking->user_id,
                $booking->user_id,
                $customerName
            );
        }
    }
}
