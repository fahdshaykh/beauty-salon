<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PaymentSetting;

class BookingPaymentSettingController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Display the payment gateways & advance payment settings page.
     */
    public function index()
    {
        $companyId = auth()->user()->company_id;

        $paymentSettings = PaymentSetting::firstOrCreate(
            ['company_id' => $companyId],
            [
                'is_enabled'            => false,
                'advance_payment_type'  => 'percentage',
                'advance_payment_value' => 20.00,
                'currency'              => 'USD',
                'is_stripe_enabled'     => false,
                'stripe_mode'           => 'sandbox',
                'is_paypal_enabled'     => false,
                'paypal_mode'           => 'sandbox',
                'is_pay_later_enabled'  => false,
            ]
        );

        return view('booking_payment_settings.index', compact('paymentSettings'));
    }

    /**
     * Update the payment gateways and deposit rules.
     */
    public function update(Request $request)
    {
        $companyId = auth()->user()->company_id;

        $validated = $request->validate([
            'advance_payment_type'   => 'required|in:percentage,fixed,full',
            'advance_payment_value'  => 'nullable|numeric|min:0|max:100',
            'currency'               => 'required|string|max:10',
            'stripe_mode'            => 'required|in:sandbox,live',
            'stripe_publishable_key' => 'nullable|string|max:255',
            'stripe_secret_key'      => 'nullable|string|max:255',
            'stripe_webhook_secret'  => 'nullable|string|max:255',
            'paypal_mode'            => 'required|in:sandbox,live',
            'paypal_client_id'       => 'nullable|string|max:255',
            'paypal_client_secret'   => 'nullable|string|max:255',
            'paypal_app_id'          => 'nullable|string|max:255',
        ]);

        $validated['is_enabled']           = $request->boolean('is_enabled') ? 1 : 0;
        $validated['is_stripe_enabled']    = $request->boolean('is_stripe_enabled') ? 1 : 0;
        $validated['is_paypal_enabled']    = $request->boolean('is_paypal_enabled') ? 1 : 0;
        $validated['is_pay_later_enabled'] = $request->boolean('is_pay_later_enabled') ? 1 : 0;

        PaymentSetting::updateOrCreate(
            ['company_id' => $companyId],
            $validated
        );

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => 'Payment gateway settings updated successfully.']);
        }

        return back()->with('success', 'Payment gateway settings updated successfully.');
    }

    /**
     * Fast AJAX toggle for the master enable/disable switch or Pay Later switch.
     */
    public function toggleStatus(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $setting   = PaymentSetting::firstOrCreate(['company_id' => $companyId]);

        if ($request->has('is_pay_later_enabled')) {
            $status = $request->boolean('is_pay_later_enabled') ? 1 : 0;
            $setting->update(['is_pay_later_enabled' => $status]);

            $msg = $status
                ? 'Pay Later is now ENABLED for public online bookings.'
                : 'Pay Later is now DISABLED for public online bookings.';

            return response()->json([
                'success'              => $msg,
                'is_pay_later_enabled' => (bool) $status,
            ]);
        }

        $status = $request->boolean('is_enabled') ? 1 : 0;
        $setting->update(['is_enabled' => $status]);

        $msg = $status
            ? 'Advance payment is now ENABLED for public online bookings.'
            : 'Advance payment is now DISABLED for public online bookings.';

        return response()->json([
            'success'    => $msg,
            'is_enabled' => (bool)$status,
        ]);
    }
}
