<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\BookingPageSetting;
use App\Models\PaymentSetting;
use App\Models\BookingPayment;
use App\Services\PublicBookingService;
use App\Services;
use App\User;
use App\Customer;
use App\ServiceBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Auth;

echo "=== STARTING PAYMENT SETTINGS & CHECKOUT INTEGRATION VERIFICATION ===\n\n";

// 1. Check or create test PaymentSetting
$pageSetting = BookingPageSetting::with('company')->first();
if (!$pageSetting) {
    echo "[FAIL] No BookingPageSetting found.\n";
    exit(1);
}
$companyId = $pageSetting->company_id;
echo "[PASS] Testing Company ID {$companyId} ({$pageSetting->company->company_name})\n";

$paySetting = PaymentSetting::firstOrCreate(
    ['company_id' => $companyId],
    [
        'advance_payment_type'   => 'percentage',
        'advance_payment_value'  => 20.00,
        'currency'               => 'USD',
        'is_stripe_enabled'      => true,
        'stripe_mode'            => 'sandbox',
        'stripe_publishable_key' => 'pk_test_sample123',
        'stripe_secret_key'      => 'sk_test_sample123',
        'is_paypal_enabled'      => true,
        'paypal_mode'            => 'sandbox',
        'paypal_client_id'       => 'sample_client_id_123',
        'paypal_client_secret'   => 'sample_secret_123',
    ]
);

// Ensure enabled for test
$paySetting->update([
    'advance_payment_type'   => 'percentage',
    'advance_payment_value'  => 25.00, // 25%
    'currency'               => 'USD',
    'is_stripe_enabled'      => true,
    'stripe_publishable_key' => 'pk_test_sample123',
    'stripe_secret_key'      => 'sk_test_sample123',
    'is_paypal_enabled'      => true,
    'paypal_client_id'       => 'sample_client_id_123',
    'paypal_client_secret'   => 'sample_secret_123',
]);
echo "[PASS] PaymentSetting updated with Stripe and PayPal enabled.\n";
echo "       - isAnyGatewayEnabled(): " . ($paySetting->isAnyGatewayEnabled() ? 'YES' : 'NO') . "\n";

// 2. Test Deposit Calculation logic
$calc100 = $paySetting->calculateAdvanceAmount(100.00); // 25% of 100 = 25.00
if ($calc100 == 25.00) {
    echo "[PASS] 25% deposit on $100 correctly equals $calc100\n";
} else {
    echo "[FAIL] Expected 25.00, got $calc100\n";
    exit(1);
}

$paySetting->advance_payment_type = 'fixed';
$paySetting->advance_payment_value = 30.00;
$calcFixed = $paySetting->calculateAdvanceAmount(80.00);
if ($calcFixed == 30.00) {
    echo "[PASS] Fixed deposit of $30 on $80 correctly equals $calcFixed\n";
} else {
    echo "[FAIL] Expected 30.00, got $calcFixed\n";
    exit(1);
}

// Reset to percentage 20%
$paySetting->update([
    'advance_payment_type'  => 'percentage',
    'advance_payment_value' => 20.00,
]);

// 3. Test storePublicBooking with Advance Payment ENABLED
DB::table('company_settings')->where('company_id', $companyId)->update([
    'advance_payment_permission' => 1
]);

$bookingService = app(PublicBookingService::class);
$sampleService = Services::where('company_id', $companyId)->first() ?: Services::first();
$testPhone = "07" . rand(10000000, 99999999);
$testDate = date('Y-m-d', strtotime('+1 day'));

$payload = [
    'company_slug'     => $pageSetting->slug,
    'first_name'       => 'Payment',
    'last_name'        => 'Tester',
    'customer_email'   => 'payment_test_' . time() . '@example.com',
    'customer_phone'   => $testPhone,
    'is_home_service'  => 0,
    'due_date'         => $testDate,
    'due_time'         => '11:00:00',
    'technician_id'    => null,
    'service_ids'      => [$sampleService->id],
    'notes'            => 'Advance payment test booking',
];

$res = $bookingService->storePublicBooking($companyId, $payload);
if (!$res['success']) {
    echo "[FAIL] storePublicBooking failed: " . ($res['message'] ?? '') . "\n";
    exit(1);
}

$booking = $res['booking'];
echo "[PASS] Booking created with Invoice #{$booking->invoice}\n";
echo "       - Total Price: {$booking->total_price}\n";
echo "       - Advance Amount: {$booking->advance_amount}\n";
echo "       - Requires Payment: " . ($res['requires_payment'] ? 'YES' : 'NO') . "\n";
echo "       - Redirect URL: {$res['redirect_url']}\n";

$expectedPaymentUrl = url('/book/' . $pageSetting->slug . '/payment/' . $booking->invoice);
if ($res['redirect_url'] === $expectedPaymentUrl) {
    echo "[PASS] Redirect URL correctly routed to Advance Payment checkout page!\n";
} else {
    echo "[FAIL] Redirect URL mismatch. Expected: {$expectedPaymentUrl}, Got: {$res['redirect_url']}\n";
    exit(1);
}

// 4. Test Rendering the Public Advance Payment View
try {
    View::share('errors', new \Illuminate\Support\ViewErrorBag());
    Auth::login(User::first());

    $paymentView = view('public_booking.payment', [
        'pageSetting'    => $pageSetting,
        'company'        => $pageSetting->company,
        'booking'        => $booking,
        'paymentSetting' => $paySetting,
        'advanceAmount'  => $booking->advance_amount,
        'balanceDue'     => max(0, (float)$booking->total_price - (float)$booking->advance_amount),
    ])->render();
    echo "[PASS] public_booking.payment blade view rendered successfully (" . strlen($paymentView) . " bytes)\n";
} catch (\Exception $e) {
    echo "[FAIL] Failed rendering public_booking.payment view: " . $e->getMessage() . "\n";
    exit(1);
}

// 5. Test Payment Recording Simulation
$paymentRecord = BookingPayment::create([
    'company_id'      => $companyId,
    'booking_id'      => $booking->id,
    'amount'          => $booking->advance_amount,
    'payment_method'  => 'Stripe Card',
    'payment_details' => json_encode(['gateway' => 'stripe', 'session_id' => 'cs_test_simulated']),
    'payment_file'    => null,
    'payment_date'    => now()->format('Y-m-d'),
    'payment_type'    => 'advance',
    'notes'           => 'Simulated verification payment',
    'created_by'      => $booking->user_id,
]);
echo "[PASS] BookingPayment record #{$paymentRecord->id} created successfully.\n";

$newPaid = (float)$booking->advance_amount;
$newPending = max(0, (float)$booking->total_price - $newPaid);
$booking->update([
    'amount_paid'        => $newPaid,
    'amount_pending'     => $newPending,
    'payment_status'     => ($newPending <= 0) ? 'paid' : 'partially_paid',
    'payment_instrument' => 'stripe',
]);
echo "[PASS] service_bookings updated:\n";
echo "       - amount_paid: {$booking->amount_paid}\n";
echo "       - amount_pending: {$booking->amount_pending}\n";
echo "       - payment_status: {$booking->payment_status}\n";

// 6. Test Confirmation Page with Payment Badge
try {
    $confirmView = view('public_booking.confirmation', [
        'setting' => $pageSetting,
        'company' => $pageSetting->company,
        'booking' => $booking->fresh(['customer', 'user', 'services']),
    ])->render();
    echo "[PASS] public_booking.confirmation with advance payment badge rendered successfully (" . strlen($confirmView) . " bytes)\n";
} catch (\Exception $e) {
    echo "[FAIL] Failed rendering confirmation view: " . $e->getMessage() . "\n";
    exit(1);
}

// 7. Test storePublicBooking with Advance Payment DISABLED
DB::table('company_settings')->where('company_id', $companyId)->update([
    'advance_payment_permission' => 0
]);
$payloadDisabled = $payload;
$payloadDisabled['customer_phone'] = "07" . rand(10000000, 99999999);
$resDisabled = $bookingService->storePublicBooking($companyId, $payloadDisabled);

$expectedConfirmedUrl = url('/book/' . $pageSetting->slug . '/confirmed/' . $resDisabled['booking']->invoice);
if ($resDisabled['redirect_url'] === $expectedConfirmedUrl && !$resDisabled['requires_payment']) {
    echo "[PASS] When Advance Payment is disabled, booking routes directly to Confirmed page!\n";
} else {
    echo "[FAIL] Expected route to confirmed, got: " . $resDisabled['redirect_url'] . "\n";
    exit(1);
}

// Clean up
$paymentRecord->delete();
$booking->booking_details()->delete();
$booking->delete();
$resDisabled['booking']->booking_details()->delete();
$resDisabled['booking']->delete();
Customer::where('primary_phone', $testPhone)->delete();
Customer::where('primary_phone', $payloadDisabled['customer_phone'])->delete();

echo "\n=== ALL PAYMENT INTEGRATION TESTS PASSED SUCCESSFULLY! ===\n";
