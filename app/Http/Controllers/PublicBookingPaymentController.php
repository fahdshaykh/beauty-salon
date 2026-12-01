<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\BookingPageSetting;
use App\Models\PaymentSetting;
use App\Models\BookingPayment;
use App\ServiceBooking;
use App\Company;
use App\Services\BookingAutomationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PublicBookingPaymentController extends Controller
{
    protected $automationService;

    public function __construct(BookingAutomationService $automationService)
    {
        $this->automationService = $automationService;
    }

    /**
     * Show the public advance payment checkout page.
     */
    public function show(string $slug, string $invoice)
    {
        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);

        $booking = ServiceBooking::where('company_id', $company->id)
            ->where('invoice', $invoice)
            ->with(['customer', 'user', 'services', 'payments'])
            ->firstOrFail();

        // If booking is already paid or deposit fulfilled, redirect to confirmed page
        if ($booking->payment_status === 'paid' || 
           ($booking->advance_amount > 0 && $booking->amount_paid >= $booking->advance_amount)) {
            return redirect()->route('public_booking.confirmed', ['slug' => $slug, 'invoice' => $invoice]);
        }

        $paymentSetting = PaymentSetting::where('company_id', $company->id)->first();

        // If no payment settings or no gateways enabled, redirect to confirmed page
        if (!$paymentSetting || !$paymentSetting->isAnyGatewayEnabled()) {
            return redirect()->route('public_booking.confirmed', ['slug' => $slug, 'invoice' => $invoice]);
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
        $booking     = ServiceBooking::where('company_id', $company->id)
            ->where('invoice', $invoice)
            ->with('customer')
            ->firstOrFail();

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
                'success_url' => url('/book/' . $slug . '/payment/' . $booking->invoice . '/stripe-success?session_id={CHECKOUT_SESSION_ID}'),
                'cancel_url'  => url('/book/' . $slug . '/payment/' . $booking->invoice . '?canceled=1'),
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
            return redirect()->route('public_booking.payment', ['slug' => $slug, 'invoice' => $invoice])
                ->with('error', 'Missing Stripe checkout session.');
        }

        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);
        $booking     = ServiceBooking::where('company_id', $company->id)
            ->where('invoice', $invoice)
            ->firstOrFail();

        $paymentSetting = PaymentSetting::where('company_id', $company->id)->firstOrFail();

        try {
            \Stripe\Stripe::setApiKey(trim($paymentSetting->stripe_secret_key));
            $session = \Stripe\Checkout\Session::retrieve($sessionId);

            if ($session->payment_status === 'paid') {
                $paidAmount = (float)($session->amount_total / 100);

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
                        'payment_details' => json_encode([
                            'gateway'        => 'stripe',
                            'session_id'     => $session->id,
                            'payment_intent' => $session->payment_intent,
                            'status'         => $session->payment_status,
                            'currency'       => $session->currency,
                        ]),
                        'payment_file'    => null,
                        'payment_date'    => now()->format('Y-m-d'),
                        'payment_type'    => 'advance',
                        'notes'           => 'Online advance payment via Stripe Checkout',
                        'created_by'      => $booking->user_id,
                    ]);

                    $totalPaid = (float)$booking->amount_paid + $paidAmount;
                    $remaining = max(0, (float)$booking->total_price - $totalPaid);

                    $booking->update([
                        'amount_paid'        => $totalPaid,
                        'amount_pending'     => $remaining,
                        'payment_status'     => ($remaining <= 0) ? 'paid' : 'partially_paid',
                        'advance_amount'     => $paidAmount,
                        'payment_instrument' => 'stripe',
                    ]);

                    // Trigger confirmed automation
                    $this->automationService->trigger('booking_confirmed', $booking);
                }

                return redirect()->route('public_booking.confirmed', ['slug' => $slug, 'invoice' => $invoice])
                    ->with('payment_success', 'Your advance deposit has been successfully paid via Stripe!');
            }
        } catch (\Exception $e) {
            Log::error('Stripe verification failed: ' . $e->getMessage());
        }

        return redirect()->route('public_booking.payment', ['slug' => $slug, 'invoice' => $invoice])
            ->with('error', 'We could not verify your card payment. Please try again.');
    }

    /**
     * Create PayPal Order.
     */
    public function paypalCreateOrder(Request $request, string $slug, string $invoice)
    {
        $pageSetting = BookingPageSetting::where('slug', $slug)->firstOrFail();
        $company     = Company::findOrFail($pageSetting->company_id);
        $booking     = ServiceBooking::where('company_id', $company->id)
            ->where('invoice', $invoice)
            ->firstOrFail();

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
                    'return_url'   => route('public_booking.payment.paypal_success', ['slug' => $slug, 'invoice' => $booking->invoice]),
                    'cancel_url'   => url('/book/' . $slug . '/payment/' . $booking->invoice . '?canceled=1'),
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
        $booking     = ServiceBooking::where('company_id', $company->id)
            ->where('invoice', $invoice)
            ->firstOrFail();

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
                    $this->recordPaypalCapture($company, $booking, $captureData, $orderId);

                    return response()->json([
                        'success'      => true,
                        'redirect_url' => route('public_booking.confirmed', ['slug' => $slug, 'invoice' => $invoice]) . '?paid=1&gateway=paypal',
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
        $booking        = ServiceBooking::where('company_id', $company->id)->where('invoice', $invoice)->firstOrFail();
        $paymentSetting = PaymentSetting::where('company_id', $company->id)->firstOrFail();
        $accessToken    = $paymentSetting->getPaypalAccessToken();

        if (!$accessToken) {
            return redirect()->route('public_booking.payment', ['slug' => $slug, 'invoice' => $invoice])
                ->with('error', 'PayPal authentication failed.');
        }

        try {
            $baseUrl  = $paymentSetting->getPaypalBaseUrl();
            $response = Http::withToken($accessToken)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($baseUrl . '/v2/checkout/orders/' . $orderId . '/capture');

            if ($response->successful()) {
                $captureData = $response->json();
                if (($captureData['status'] ?? '') === 'COMPLETED') {
                    $this->recordPaypalCapture($company, $booking, $captureData, $orderId);

                    return redirect()->route('public_booking.confirmed', ['slug' => $slug, 'invoice' => $invoice])
                        ->with('payment_success', 'Your advance deposit has been successfully paid via PayPal!');
                }
            }

            Log::error('PayPal redirect capture error: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('PayPal Redirect Capture Exception: ' . $e->getMessage());
        }

        return redirect()->route('public_booking.payment', ['slug' => $slug, 'invoice' => $invoice])
            ->with('error', 'PayPal payment could not be completed. Please try again.');
    }

    /**
     * Persist captured PayPal deposit once and trigger confirmation automation.
     */
    protected function recordPaypalCapture(Company $company, ServiceBooking $booking, array $captureData, string $orderId): void
    {
        $captureItem    = $captureData['purchase_units'][0]['payments']['captures'][0] ?? [];
        $captureId      = $captureItem['id'] ?? $orderId;
        $capturedAmount = (float)($captureItem['amount']['value'] ?? $booking->advance_amount);

        $exists = BookingPayment::where('booking_id', $booking->id)
            ->where('payment_method', 'PayPal (' . $captureId . ')')
            ->exists();

        if ($exists) {
            return;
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

        $totalPaid = (float)$booking->amount_paid + $capturedAmount;
        $remaining = max(0, (float)$booking->total_price - $totalPaid);

        $booking->update([
            'amount_paid'        => $totalPaid,
            'amount_pending'     => $remaining,
            'payment_status'     => ($remaining <= 0) ? 'paid' : 'partially_paid',
            'advance_amount'     => $capturedAmount,
            'payment_instrument' => 'paypal',
        ]);

        $this->automationService->trigger('booking_confirmed', $booking);
    }
}
