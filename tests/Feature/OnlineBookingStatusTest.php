<?php

namespace Tests\Feature;

use App\BookingDetail;
use App\Category;
use App\Company;
use App\Customer;
use App\Models\BookingPageSetting;
use App\Models\BookingPayment;
use App\Models\PaymentMethod;
use App\Models\PaymentSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\ServiceBooking;
use App\Services;
use App\Services\Bookings\BookingActionService;
use App\Services\Reports\BookingReportService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class OnlineBookingStatusTest extends TestCase
{
    use DatabaseTransactions;

    protected function createTenantWithService(): array
    {
        $plan = SubscriptionPlan::first() ?: SubscriptionPlan::create([
            'name'         => 'Online Test Plan',
            'price_yearly' => 0,
            'is_unlimited' => true,
        ]);

        $company = Company::create([
            'company_name'         => 'Online Salon ' . uniqid(),
            'owner_name'           => 'Salon Owner',
            'company_phone'        => '5550101',
            'subscription_plan_id' => $plan->id,
            'is_active'            => 1,
        ]);

        $user = User::create([
            'company_id' => $company->id,
            'name'       => 'Salon Owner',
            'email'      => 'online_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $role = Role::firstOrCreate([
            'name'       => 'admin',
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);

        $perms = ['view bookings', 'edit bookings', 'view reports', 'view bookings report'];
        foreach ($perms as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $category = Category::create([
            'company_id' => $company->id,
            'name'       => 'Hair',
            'is_active'  => 1,
        ]);

        $service = Services::create([
            'company_id'   => $company->id,
            'category_id'  => $category->id,
            'name'         => 'Signature Blowout',
            'price'        => 65,
            'service_time' => 45,
            'is_active'    => 1,
        ]);

        $pageSetting = BookingPageSetting::create([
            'company_id'    => $company->id,
            'slug'          => 'online-salon-' . uniqid(),
            'page_title'    => 'Online Salon',
            'is_published'  => true,
        ]);

        return [$company, $user, $service, $pageSetting];
    }

    public function test_public_booking_sets_is_online_booking_flag_while_company_booking_sets_false()
    {
        [$company, $user, $service, $pageSetting] = $this->createTenantWithService();

        $response = $this->postJson(route('public_booking.submit', $pageSetting->slug), [
            'first_name'     => 'Maya',
            'last_name'      => 'Lin',
            'customer_phone' => '5552223344',
            'customer_email' => 'maya@example.com',
            'due_date'       => now()->addDays(2)->format('Y-m-d'),
            'due_time'       => '11:00',
            'service_ids'    => [$service->id],
            'user_id'        => $user->id,
        ]);

        $response->assertStatus(200)->assertJsonPath('success', true);

        $onlineBooking = ServiceBooking::where('company_id', $company->id)
            ->where('invoice', $response->json('invoice'))
            ->first();

        $this->assertNotNull($onlineBooking);
        $this->assertSame(ServiceBooking::STATUS_BOOKED, (int) $onlineBooking->service_status);
        $this->assertTrue((bool) $onlineBooking->is_online_booking);

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Desk',
            'last_name'     => 'Customer',
            'primary_phone' => '5559998888',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $actionResult = app(BookingActionService::class)->createBooking($company->id, [
            'user_id'      => $user->id,
            'customer_id'  => $customer->id,
            'due_date'     => now()->addDays(3)->format('Y-m-d'),
            'due_time'     => '13:00',
            'service_time' => 30,
            'service_id'   => [$service->id],
            'total_price'  => 65,
            'survey'       => 'no',
        ], $user);

        $this->assertTrue($actionResult['success']);
        $manualBooking = $actionResult['booking'];
        $this->assertSame(ServiceBooking::STATUS_BOOKED, (int) $manualBooking->service_status);
        $this->assertFalse((bool) $manualBooking->is_online_booking);
    }

    public function test_service_bookings_index_separates_online_booking_and_booked_dropdown_and_filters()
    {
        [$company, $user] = $this->createTenantWithService();

        $customerOnline = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Online',
            'last_name'     => 'Client',
            'primary_phone' => '5551110001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $customerManual = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Manual',
            'last_name'     => 'Client',
            'primary_phone' => '5551110002',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        ServiceBooking::create([
            'company_id'        => $company->id,
            'customer_id'       => $customerOnline->id,
            'user_id'           => $user->id,
            'invoice'           => 1001,
            'due_date'          => now()->format('Y-m-d'),
            'due_time'          => '10:00:00',
            'service_time'      => 30,
            'total_price'       => 65,
            'service_status'    => ServiceBooking::STATUS_BOOKED,
            'is_online_booking' => true,
            'is_home_service'   => 1,
            'booking_address'   => '742 Evergreen Terrace',
        ]);

        ServiceBooking::create([
            'company_id'        => $company->id,
            'customer_id'       => $customerManual->id,
            'user_id'           => $user->id,
            'invoice'           => 1002,
            'due_date'          => now()->format('Y-m-d'),
            'due_time'          => '12:00:00',
            'service_time'      => 30,
            'total_price'       => 65,
            'service_status'    => ServiceBooking::STATUS_BOOKED,
            'is_online_booking' => false,
            'is_home_service'   => 0,
        ]);

        // Filter status=online shows only Online Client, no duplicate online-booking-badge, and row select shows Online Booking (not Booked)
        $resOnline = $this->actingAs($user)->get(route('service-bookings.index', ['status' => 'online']));
        $resOnline->assertStatus(200);
        $resOnline->assertSee('Online Client');
        $resOnline->assertSee('Home Service');
        $resOnline->assertDontSee('Manual Client');
        $resOnline->assertDontSee('online-booking-badge', false);

        // Verify row statuses helper exclusivity
        $this->assertSame('Online Booking', ServiceBooking::rowStatuses(true)[1]);
        $this->assertSame('Booked', ServiceBooking::rowStatuses(false)[1]);

        // Filter status=1 shows only company Booked (not Online Client)
        $resManual = $this->actingAs($user)->get(route('service-bookings.index', ['status' => '1']));
        $resManual->assertStatus(200);
        $resManual->assertSee('Manual Client');
        $resManual->assertSee('At Shop / Office');
        $resManual->assertDontSee('Online Client');

        // Filter form renders Booking Source & Service Location dropdowns and filters cleanly
        $resManual->assertSee('All Booking Sources');
        $resManual->assertSee('All Service Locations');

        $resHomeOnly = $this->actingAs($user)->get(route('service-bookings.index', ['is_home_service' => '1']));
        $resHomeOnly->assertStatus(200);
        $resHomeOnly->assertSee('Online Client');
        $resHomeOnly->assertDontSee('Manual Client');

        $resShopOnly = $this->actingAs($user)->get(route('service-bookings.index', ['is_home_service' => '0']));
        $resShopOnly->assertStatus(200);
        $resShopOnly->assertSee('Manual Client');
        $resShopOnly->assertDontSee('Online Client');

        $resSourceOnline = $this->actingAs($user)->get(route('service-bookings.index', ['booking_source' => 'online']));
        $resSourceOnline->assertStatus(200);
        $resSourceOnline->assertSee('Online Client');
        $resSourceOnline->assertDontSee('Manual Client');
    }

    public function test_reports_filter_by_online_booking_and_booking_source_separately()
    {
        [$company, $user, $service] = $this->createTenantWithService();

        $customerOnline = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Web',
            'last_name'     => 'Booker',
            'primary_phone' => '5553330001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $customerBooked = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Desk',
            'last_name'     => 'Booker',
            'primary_phone' => '5553330002',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $onlineBooked = ServiceBooking::create([
            'company_id'        => $company->id,
            'customer_id'       => $customerOnline->id,
            'user_id'           => $user->id,
            'invoice'           => 2000,
            'due_date'          => now()->format('Y-m-d'),
            'due_time'          => '13:00:00',
            'service_time'      => 45,
            'total_price'       => 65,
            'service_status'    => ServiceBooking::STATUS_BOOKED,
            'is_online_booking' => true,
        ]);
        BookingDetail::create(['booking_id' => $onlineBooked->id, 'service_id' => $service->id]);

        $customerOnlineProg = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Progress',
            'last_name'     => 'WebBooker',
            'primary_phone' => '5553330009',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $onlineInProgress = ServiceBooking::create([
            'company_id'        => $company->id,
            'customer_id'       => $customerOnlineProg->id,
            'user_id'           => $user->id,
            'invoice'           => 2003,
            'due_date'          => now()->format('Y-m-d'),
            'due_time'          => '13:30:00',
            'service_time'      => 45,
            'total_price'       => 65,
            'service_status'    => ServiceBooking::STATUS_IN_PROGRESS,
            'is_online_booking' => true,
        ]);
        BookingDetail::create(['booking_id' => $onlineInProgress->id, 'service_id' => $service->id]);

        $onlineCompleted = ServiceBooking::create([
            'company_id'        => $company->id,
            'customer_id'       => $customerOnline->id,
            'user_id'           => $user->id,
            'invoice'           => 2001,
            'due_date'          => now()->format('Y-m-d'),
            'due_time'          => '14:00:00',
            'service_time'      => 45,
            'total_price'       => 65,
            'service_status'    => ServiceBooking::STATUS_COMPLETED,
            'is_online_booking' => true,
        ]);
        BookingDetail::create(['booking_id' => $onlineCompleted->id, 'service_id' => $service->id]);

        $manualBooked = ServiceBooking::create([
            'company_id'        => $company->id,
            'customer_id'       => $customerBooked->id,
            'user_id'           => $user->id,
            'invoice'           => 2002,
            'due_date'          => now()->format('Y-m-d'),
            'due_time'          => '15:00:00',
            'service_time'      => 45,
            'total_price'       => 65,
            'service_status'    => ServiceBooking::STATUS_BOOKED,
            'is_online_booking' => false,
        ]);
        BookingDetail::create(['booking_id' => $manualBooked->id, 'service_id' => $service->id]);

        $reportForm = $this->actingAs($user)->get(route('reports.index'));
        $reportForm->assertStatus(200);
        $reportForm->assertSee('Online Booking');

        // Filter report by status_id = online -> ONLY service_status=1 online bookings (excludes In-Progress / Completed!)
        $reportOnline = $this->actingAs($user)->get(route('reports.record_find', [
            'start_date' => now()->format('Y-m-d'),
            'end_date'   => now()->format('Y-m-d'),
            'status_id'  => 'online',
        ]));
        $reportOnline->assertStatus(200);
        $reportOnline->assertSee('Web Booker');
        $reportOnline->assertDontSee('Progress WebBooker');
        $reportOnline->assertDontSee('Desk Booker');

        // Filter by booking_source = online with status_id = no -> returns ALL online bookings regardless of status
        $reportService = new BookingReportService();
        $allOnlineBySource = $reportService->getReportData($company->id, [
            'booking_source' => 'online',
        ]);
        $this->assertArrayHasKey(2000, $allOnlineBySource);
        $this->assertArrayHasKey(2001, $allOnlineBySource);
        $this->assertArrayHasKey(2003, $allOnlineBySource);
        $this->assertArrayNotHasKey(2002, $allOnlineBySource);

        // Combine status_id=3 (Completed) + booking_source=online
        $completedOnline = $reportService->getReportData($company->id, [
            'status_id'      => '3',
            'booking_source' => 'online',
        ]);
        $this->assertCount(1, $completedOnline);
        $this->assertArrayHasKey(2001, $completedOnline);
        $this->assertTrue($completedOnline[2001]['is_online_booking']);

        // CSV export includes Booking Source column
        $csvResponse = $this->actingAs($user)->get(route('reports.export', [
            'start_date'     => now()->format('Y-m-d'),
            'end_date'       => now()->format('Y-m-d'),
            'category_id'    => 'no',
            'service_id'     => 'no',
            'status_id'      => 'online',
            'payment_type'   => 'no',
            'booking_source' => 'online',
        ]));
        $csvResponse->assertStatus(200);
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Booking Source', $csvContent);
        $this->assertStringContainsString('Web Booker', $csvContent);
        $this->assertStringContainsString('Online Booking', $csvContent);
        $this->assertStringNotContainsString('Desk Booker', $csvContent);
    }

    public function test_reports_index_renders_dynamic_payment_methods_and_filters_by_payment_instrument()
    {
        [$company, $user, $service] = $this->createTenantWithService();

        $pm = PaymentMethod::create([
            'company_id' => $company->id,
            'method'     => 'Zelle Transfer',
            'is_active'  => true,
        ]);

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Zelle',
            'last_name'     => 'Payer',
            'primary_phone' => '5554440001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $booking = ServiceBooking::create([
            'company_id'         => $company->id,
            'customer_id'        => $customer->id,
            'user_id'            => $user->id,
            'invoice'            => 3001,
            'due_date'           => now()->format('Y-m-d'),
            'due_time'           => '16:00:00',
            'service_time'       => 30,
            'total_price'        => 65,
            'service_status'     => ServiceBooking::STATUS_COMPLETED,
            'payment_instrument' => 'zelle transfer',
        ]);
        BookingDetail::create(['booking_id' => $booking->id, 'service_id' => $service->id]);

        $reportForm = $this->actingAs($user)->get(route('reports.index'));
        $reportForm->assertStatus(200);
        $reportForm->assertSee('Zelle Transfer');
        $reportForm->assertSee('value="zelle transfer"', false);

        $filtered = $this->actingAs($user)->get(route('reports.record_find', [
            'start_date'         => now()->format('Y-m-d'),
            'end_date'           => now()->format('Y-m-d'),
            'payment_instrument' => 'zelle transfer',
        ]));
        $filtered->assertStatus(200);
        $filtered->assertSee('Zelle Payer');

        // Also works if numeric PaymentMethod ID is passed to BookingReportService
        $byId = (new BookingReportService())->getReportData($company->id, [
            'payment_instrument' => (string) $pm->id,
        ]);
        $this->assertArrayHasKey(3001, $byId);
    }

    public function test_next_invoice_number_ignores_non_numeric_invoices_and_public_payment_updates_exact_booking()
    {
        [$company, $user, $service, $page] = $this->createTenantWithService();

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Deposit',
            'last_name'     => 'Client',
            'primary_phone' => '5559990001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        // Existing booking #1 + trailing non-numeric invoice must NOT cause next invoice to become 1
        $olderSameInv = ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $user->id,
            'invoice'        => '1',
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '10:00:00',
            'service_time'   => 30,
            'total_price'    => 20,
            'service_status' => ServiceBooking::STATUS_BOOKED,
            'payment_status' => 'paid',
            'amount_paid'    => 20,
        ]);

        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $user->id,
            'invoice'        => 'INV-XYZ-9988',
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '11:00:00',
            'service_time'   => 30,
            'total_price'    => 30,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        $this->assertSame(2, ServiceBooking::nextInvoiceNumber($company->id));

        // Even if two rows share invoice '1', passing booking_id + PayPal capture updates the exact booking
        $targetBooking = ServiceBooking::create([
            'company_id'        => $company->id,
            'customer_id'       => $customer->id,
            'user_id'           => $user->id,
            'invoice'           => '1',
            'due_date'          => now()->format('Y-m-d'),
            'due_time'          => '12:00:00',
            'service_time'      => 45,
            'total_price'       => 65,
            'advance_amount'    => 25,
            'amount_paid'       => 0,
            'amount_pending'    => 65,
            'payment_status'    => 'unpaid',
            'service_status'    => ServiceBooking::STATUS_BOOKED,
            'is_online_booking' => true,
        ]);
        BookingDetail::create(['booking_id' => $targetBooking->id, 'service_id' => $service->id]);

        PaymentSetting::create([
            'company_id'           => $company->id,
            'is_enabled'           => true,
            'advance_payment_type' => 'fixed',
            'advance_payment_value'=> 25,
            'is_paypal_enabled'    => true,
            'paypal_mode'          => 'sandbox',
            'paypal_client_id'     => 'test-client-id',
            'paypal_client_secret' => 'test-client-secret',
            'currency'             => 'USD',
        ]);

        // Visiting payment page with booking_id should NOT wrongly redirect due to $olderSameInv being paid
        $paymentPage = $this->get(route('public_booking.payment', [
            'slug'       => $page->slug,
            'invoice'    => '1',
            'booking_id' => $targetBooking->id,
        ]));
        $paymentPage->assertStatus(200);
        $paymentPage->assertSee('booking_id: ' . $targetBooking->id, false);

        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
                'access_token' => 'fake-paypal-token',
                'expires_in'   => 3600,
            ], 200),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders/ORDER-123/capture' => Http::response([
                'id'             => 'ORDER-123',
                'status'         => 'COMPLETED',
                'purchase_units' => [[
                    'reference_id' => 'booking_' . $targetBooking->id,
                    'custom_id'    => (string) $targetBooking->id,
                    'payments'     => [
                        'captures' => [[
                            'id'     => 'CAP-999',
                            'amount' => ['value' => '25.00', 'currency_code' => 'USD'],
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $captureRes = $this->postJson(route('public_booking.payment.paypal_capture', [
            'slug'    => $page->slug,
            'invoice' => '1',
        ]), [
            'order_id'   => 'ORDER-123',
            'booking_id' => $targetBooking->id,
        ]);

        $captureRes->assertStatus(200)->assertJson(['success' => true]);

        $targetBooking->refresh();
        $olderSameInv->refresh();

        $this->assertSame('paypal', $targetBooking->payment_instrument);
        $this->assertSame('CAP-999', $targetBooking->payment_instrument_number);
        $this->assertSame('partial', $targetBooking->payment_status);
        $this->assertEquals(25.0, (float) $targetBooking->amount_paid);
        $this->assertEquals(40.0, (float) $targetBooking->amount_pending);
        $this->assertNotNull($targetBooking->payment_details);
        $this->assertNull($olderSameInv->payment_instrument);

        $this->assertTrue(BookingPayment::where('booking_id', $targetBooking->id)->exists());

        // Service bookings table shows both Partial badge and payment instrument badge ("Paypal")
        $indexRes = $this->actingAs($user)->get(route('service-bookings.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSee('Partial');
        $indexRes->assertSee('Paypal');

        // Paying remaining balance via add_payment updates payment_instrument on service_bookings
        $addPaymentRes = $this->actingAs($user)->postJson(route('service-bookings.add_payment', $targetBooking->id), [
            'payment_amount' => 40,
            'payment_method' => 'Stripe',
        ]);
        $addPaymentRes->assertStatus(200);

        $targetBooking->refresh();
        $this->assertSame('paid', $targetBooking->payment_status);
        $this->assertSame('stripe', $targetBooking->payment_instrument);
    }

    public function test_pay_later_setting_and_public_checkout_selection()
    {
        [$company, $user, $service, $page] = $this->createTenantWithService();

        // 1. Settings page shows Pay Later switch and update persists is_pay_later_enabled
        $settingsPage = $this->actingAs($user)->get(route('booking_payment_settings.index'));
        $settingsPage->assertStatus(200);
        $settingsPage->assertSee('Pay Later (Pay After Service Done)');

        $updateRes = $this->actingAs($user)->postJson(route('booking_payment_settings.update'), [
            'is_enabled'            => '1',
            'advance_payment_type'  => 'percentage',
            'advance_payment_value' => 20,
            'currency'              => 'USD',
            'stripe_mode'           => 'sandbox',
            'paypal_mode'           => 'sandbox',
            'is_pay_later_enabled'  => '1',
        ]);
        $updateRes->assertStatus(200);

        $setting = PaymentSetting::where('company_id', $company->id)->firstOrFail();
        $this->assertTrue($setting->is_pay_later_enabled);
        $this->assertTrue($setting->isAnyGatewayEnabled());

        // 2. Public booking redirects to payment page where Pay Later option is visible
        $submitRes = $this->postJson(route('public_booking.submit', $page->slug), [
            'first_name'     => 'Later',
            'last_name'      => 'Guest',
            'customer_phone' => '5558889999',
            'customer_email' => 'later@example.com',
            'due_date'       => now()->addDays(2)->format('Y-m-d'),
            'due_time'       => '14:00',
            'service_ids'    => [$service->id],
            'user_id'        => $user->id,
        ]);
        $submitRes->assertStatus(200)->assertJson(['success' => true, 'requires_payment' => true]);

        $bookingId = $submitRes->json('booking.id');
        $invoice   = $submitRes->json('invoice');

        $paymentPage = $this->get(route('public_booking.payment', [
            'slug'       => $page->slug,
            'invoice'    => $invoice,
            'booking_id' => $bookingId,
        ]));
        $paymentPage->assertStatus(200);
        $paymentPage->assertSee('Pay Later');
        $paymentPage->assertSee('Confirm Booking & Pay Later', false);

        // 3. Selecting Pay Later confirms booking and stores pay_later instrument on service_bookings
        $payLaterRes = $this->postJson(route('public_booking.payment.pay_later', [
            'slug'    => $page->slug,
            'invoice' => $invoice,
        ]), [
            'booking_id' => $bookingId,
        ]);
        $payLaterRes->assertStatus(200)->assertJson(['success' => true]);

        $booking = ServiceBooking::findOrFail($bookingId);
        $this->assertSame('pay_later', $booking->payment_instrument);
        $this->assertSame('unpaid', $booking->payment_status);
        $this->assertEquals(0.0, (float) $booking->amount_paid);
        $this->assertEquals(65.0, (float) $booking->amount_pending);

        // 4. Confirmation page & Service Bookings table display Pay Later
        $confirmPage = $this->get($payLaterRes->json('redirect_url'));
        $confirmPage->assertStatus(200);
        $confirmPage->assertSee('Pay Later');

        $bookingsIndex = $this->actingAs($user)->get(route('service-bookings.index'));
        $bookingsIndex->assertStatus(200);
        $bookingsIndex->assertSee('Pay Later');

        // 5. Instant toggle endpoint enables & disables is_pay_later_enabled in DB
        $toggleOff = $this->actingAs($user)->postJson(route('booking_payment_settings.toggle_status'), [
            'is_pay_later_enabled' => 0,
        ]);
        $toggleOff->assertStatus(200)->assertJson(['is_pay_later_enabled' => false]);
        $this->assertFalse($setting->fresh()->is_pay_later_enabled);

        $toggleOn = $this->actingAs($user)->postJson(route('booking_payment_settings.toggle_status'), [
            'is_pay_later_enabled' => 1,
        ]);
        $toggleOn->assertStatus(200)->assertJson(['is_pay_later_enabled' => true]);
        $this->assertTrue($setting->fresh()->is_pay_later_enabled);

        // 6. Submitting form with is_enabled=0 respects '0' instead of treating presence as true
        $disableMaster = $this->actingAs($user)->postJson(route('booking_payment_settings.update'), [
            'is_enabled'            => '0',
            'advance_payment_type'  => 'percentage',
            'advance_payment_value' => 20,
            'currency'              => 'USD',
            'stripe_mode'           => 'sandbox',
            'paypal_mode'           => 'sandbox',
        ]);
        $disableMaster->assertStatus(200);
        $this->assertFalse($setting->fresh()->is_enabled);
        $this->assertFalse($setting->fresh()->is_pay_later_enabled);
    }

    public function test_in_progress_status_tracks_started_at_and_delay_in_separate_column()
    {
        [$company, $user, $service] = $this->createTenantWithService();

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Progress',
            'last_name'     => 'Tracker',
            'primary_phone' => '5553331111',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        // 1. Booking starts Booked (1)
        $booking = ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $user->id,
            'invoice'        => 4001,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '09:00:00', // Scheduled earlier, should NOT determine In-Progress start!
            'service_time'   => 30,
            'total_price'    => 65,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        // 1b. Booked (1) row renders "In Waiting" badge in Progress / Delay column
        $indexBooked = $this->actingAs($user)->get(route('service-bookings.index'));
        $indexBooked->assertStatus(200);
        $indexBooked->assertSee('In Waiting');
        $indexBooked->assertSee('Progress / Delay');
        $indexBooked->assertDontSee('Finish Time');

        // Transition to In-Progress (2) records in_progress_at
        $toInProgress = $this->actingAs($user)->postJson(route('service-bookings.booking_status'), [
            'id'             => $booking->id,
            'service_status' => ServiceBooking::STATUS_IN_PROGRESS,
        ]);
        $toInProgress->assertStatus(200);
        $this->assertNotEmpty($toInProgress->json('started_at_display'));

        $booking->refresh();
        $this->assertNotNull($booking->in_progress_at);

        // Even though scheduled due_time was 09:00 AM, booking just entered In-Progress now -> NOT overdue!
        $indexFresh = $this->actingAs($user)->get(route('service-bookings.index'));
        $indexFresh->assertStatus(200);
        $indexFresh->assertSee('Progress / Delay');
        $indexFresh->assertSee('Started: ' . $booking->in_progress_at->format('h:i A'));
        $indexFresh->assertDontSee('Delayed +');
        $indexFresh->assertDontSee('in-service-badge');

        // 2. Simulate started 50 mins ago on a 30-min service -> Delayed +20m even if updated_at is now()
        $booking->update([
            'in_progress_at' => now()->subMinutes(50),
            'updated_at'     => now(),
        ]);

        // Also create an On-Time In-Progress booking and a Booked booking for delayed_only filter testing
        $onTimeCustomer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'OnTime',
            'last_name'     => 'Runner',
            'primary_phone' => '5553332222',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);
        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $onTimeCustomer->id,
            'user_id'        => $user->id,
            'invoice'        => 4002,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '09:00:00',
            'service_time'   => 30,
            'total_price'    => 65,
            'service_status' => ServiceBooking::STATUS_IN_PROGRESS,
            'in_progress_at' => now()->subMinutes(5),
        ]);

        $indexDelayed = $this->actingAs($user)->get(route('service-bookings.index'));
        $indexDelayed->assertStatus(200);
        $indexDelayed->assertSee('Delayed +20m');
        $indexDelayed->assertSee('Delayed In-Progress Only');
        $indexDelayed->assertDontSee('in-service-badge');

        // Filter delayed_only=1 returns ONLY the delayed booking (Progress Tracker), excluding OnTime Runner
        $delayedFilterRes = $this->actingAs($user)->get(route('service-bookings.index', ['delayed_only' => '1']));
        $delayedFilterRes->assertStatus(200);
        $delayedFilterRes->assertSee('Progress Tracker');
        $delayedFilterRes->assertDontSee('OnTime Runner');

        // Filter delayed_only=0 returns ONLY the on-time in-progress booking (OnTime Runner)
        $onTimeFilterRes = $this->actingAs($user)->get(route('service-bookings.index', ['delayed_only' => '0']));
        $onTimeFilterRes->assertStatus(200);
        $onTimeFilterRes->assertSee('OnTime Runner');
        $onTimeFilterRes->assertDontSee('Progress Tracker');

        // 3. Moving back to Booked (1) clears in_progress_at
        $this->actingAs($user)->postJson(route('service-bookings.booking_status'), [
            'id'             => $booking->id,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ])->assertStatus(200);

        $this->assertNull($booking->fresh()->in_progress_at);

        // 4. In-Progress started 75 mins ago -> mark Completed (3) -> records completed_at & actual_duration_minutes (1h 15m)
        $booking->update([
            'service_status' => ServiceBooking::STATUS_IN_PROGRESS,
            'in_progress_at' => now()->subMinutes(75),
        ]);

        $completeRes = $this->actingAs($user)->postJson(route('service-bookings.booking_status'), [
            'id'             => $booking->id,
            'service_status' => ServiceBooking::STATUS_COMPLETED,
        ]);
        $completeRes->assertStatus(200)
            ->assertJson(['actual_duration_text' => '1h 15m']);

        $booking->refresh();
        $this->assertNotNull($booking->completed_at);
        $this->assertEquals(75, (int) $booking->actual_duration_minutes);

        $completedIndex = $this->actingAs($user)->get(route('service-bookings.index'));
        $completedIndex->assertStatus(200);
        $completedIndex->assertSee('Progress / Delay');
        $completedIndex->assertSee('Finished: ' . $booking->completed_at->format('h:i A'));
        $completedIndex->assertSee('Taken: 1h 15m');
    }

    public function test_reports_filter_by_is_home_service_boolean_column()
    {
        [$company, $user, $service] = $this->createTenantWithService();

        $homeCustomer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Home',
            'last_name'     => 'Client',
            'primary_phone' => '5557770001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $shopCustomer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Shop',
            'last_name'     => 'Client',
            'primary_phone' => '5557770002',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $homeBooking = ServiceBooking::create([
            'company_id'      => $company->id,
            'customer_id'     => $homeCustomer->id,
            'user_id'         => $user->id,
            'invoice'         => 5001,
            'due_date'        => now()->format('Y-m-d'),
            'due_time'        => '11:00:00',
            'service_time'    => 45,
            'total_price'     => 85,
            'service_status'  => ServiceBooking::STATUS_BOOKED,
            'is_home_service' => true,
        ]);
        BookingDetail::create(['booking_id' => $homeBooking->id, 'service_id' => $service->id]);

        $shopBooking = ServiceBooking::create([
            'company_id'      => $company->id,
            'customer_id'     => $shopCustomer->id,
            'user_id'         => $user->id,
            'invoice'         => 5002,
            'due_date'        => now()->format('Y-m-d'),
            'due_time'        => '12:00:00',
            'service_time'    => 45,
            'total_price'     => 65,
            'service_status'  => ServiceBooking::STATUS_BOOKED,
            'is_home_service' => false,
        ]);
        BookingDetail::create(['booking_id' => $shopBooking->id, 'service_id' => $service->id]);

        // Reports form shows All Service Locations / Home Service Only / At Shop / Office Only
        $formRes = $this->actingAs($user)->get(route('reports.index'));
        $formRes->assertStatus(200);
        $formRes->assertSee('All Service Locations');
        $formRes->assertSee('Home Service Only');
        $formRes->assertSee('At Shop / Office Only');

        // Filter by is_home_service = '1' -> only Home Client
        $homeOnly = $this->actingAs($user)->get(route('reports.record_find', [
            'start_date'      => now()->format('Y-m-d'),
            'end_date'        => now()->format('Y-m-d'),
            'is_home_service' => '1',
        ]));
        $homeOnly->assertStatus(200);
        $homeOnly->assertSee('Home Client');
        $homeOnly->assertDontSee('Shop Client');

        // Filter by is_home_service = '0' -> only Shop Client (ensures '0' is NOT ignored by empty())
        $shopOnly = $this->actingAs($user)->get(route('reports.record_find', [
            'start_date'      => now()->format('Y-m-d'),
            'end_date'        => now()->format('Y-m-d'),
            'is_home_service' => '0',
        ]));
        $shopOnly->assertStatus(200);
        $shopOnly->assertSee('Shop Client');
        $shopOnly->assertDontSee('Home Client');

        // CSV export honors is_home_service='1'
        $csvRes = $this->actingAs($user)->get(route('reports.export', [
            'start_date'      => now()->format('Y-m-d'),
            'end_date'        => now()->format('Y-m-d'),
            'category_id'     => 'no',
            'service_id'      => 'no',
            'status_id'       => 'no',
            'payment_type'    => 'no',
            'is_home_service' => '1',
        ]));
        $csvRes->assertStatus(200);
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('Home Client', $csvContent);
        $this->assertStringContainsString('Home Service', $csvContent);
        $this->assertStringNotContainsString('Shop Client', $csvContent);
    }

    public function test_admin_only_select2_assign_user_dropdown_and_endpoint()
    {
        [$company, $admin, $service] = $this->createTenantWithService();

        $staff = User::create([
            'company_id' => $company->id,
            'name'       => 'Second Stylist',
            'email'      => 'stylist_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $staffRole = Role::firstOrCreate([
            'name'       => 'employee',
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);
        $viewPerm = Permission::firstOrCreate(['name' => 'view bookings', 'guard_name' => 'web']);
        $staffRole->givePermissionTo($viewPerm);
        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $staff->assignRole($staffRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Assign',
            'last_name'     => 'Target',
            'primary_phone' => '5558881111',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $booking = ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $staff->id,
            'invoice'        => 6001,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '14:00:00',
            'service_time'   => 30,
            'total_price'    => 65,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        // 1. Admin sees Select2 assign-user-select dropdown in Assign To column
        $adminIndex = $this->actingAs($admin)->get(route('service-bookings.index'));
        $adminIndex->assertStatus(200);
        $adminIndex->assertSee('assign-user-select');
        $adminIndex->assertSee('Second Stylist');

        // 2. Admin can reassign booking to $admin
        $reassignRes = $this->actingAs($admin)->postJson(route('service-bookings.assign_user', $booking->id), [
            'user_id' => $admin->id,
        ]);
        $reassignRes->assertStatus(200)->assertJson(['user_id' => $admin->id]);
        $this->assertSame($admin->id, (int) $booking->fresh()->user_id);

        // Reassign back to $staff so $staff can view their scoped booking
        $this->actingAs($admin)->postJson(route('service-bookings.assign_user', $booking->id), [
            'user_id' => $staff->id,
        ])->assertStatus(200);

        // 3. Non-admin staff does NOT see assign-user-select and gets 403 on assign_user endpoint
        $staffIndex = $this->actingAs($staff)->get(route('service-bookings.index'));
        $staffIndex->assertStatus(200);
        $staffIndex->assertDontSee('assign-user-select');
        $staffIndex->assertSee('Second Stylist');

        $forbiddenRes = $this->actingAs($staff)->postJson(route('service-bookings.assign_user', $booking->id), [
            'user_id' => $admin->id,
        ]);
        $forbiddenRes->assertStatus(403);
    }

    public function test_reassigning_one_booking_user_does_not_modify_other_bookings_and_renders_unique_select_ids()
    {
        [$company, $admin] = $this->createTenantWithService();

        $staff = User::create([
            'company_id' => $company->id,
            'name'       => 'Isolated Stylist',
            'email'      => 'iso_stylist_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Multi',
            'last_name'     => 'Row',
            'primary_phone' => '5559992222',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $bookingA = ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $admin->id,
            'invoice'        => 7001,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '10:00:00',
            'service_time'   => 30,
            'total_price'    => 50,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        $bookingB = ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $admin->id,
            'invoice'        => 7002,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '11:00:00',
            'service_time'   => 30,
            'total_price'    => 50,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        // Reassign only bookingA to $staff
        $this->actingAs($admin)->postJson(route('service-bookings.assign_user', $bookingA->id), [
            'user_id' => $staff->id,
        ])->assertStatus(200)->assertJson(['user_id' => $staff->id]);

        $this->assertSame($staff->id, (int) $bookingA->fresh()->user_id);
        $this->assertSame($admin->id, (int) $bookingB->fresh()->user_id);

        // Index renders unique assign_user_<id> selects with independent previous/selected user state
        $response = $this->actingAs($admin)->get(route('service-bookings.index'));
        $response->assertStatus(200);
        $response->assertSee('id="assign_user_' . $bookingA->id . '"', false);
        $response->assertSee('id="assign_user_' . $bookingB->id . '"', false);
        $response->assertSee('data-booking_id="' . $bookingA->id . '"', false);
        $response->assertSee('data-previous_user_id="' . $staff->id . '"', false);
        $response->assertSee('data-booking_id="' . $bookingB->id . '"', false);
        $response->assertSee('data-previous_user_id="' . $admin->id . '"', false);
    }

    public function test_public_booking_creates_navbar_notification_and_deduplicates_customer_by_phone()
    {
        [$company, $admin, $service, $pageSetting] = $this->createTenantWithService();

        $dueDate = now()->addDays(2)->format('Y-m-d');

        // 1. First public booking with a brand-new phone -> creates customer + booking notification
        $res1 = $this->postJson(route('public_booking.submit', $pageSetting->slug), [
            'first_name'     => 'Amina',
            'last_name'      => 'Khan',
            'customer_phone' => '03001112233',
            'customer_email' => 'amina@example.com',
            'due_date'       => $dueDate,
            'due_time'       => '10:00',
            'service_ids'    => [$service->id],
        ]);
        $res1->assertStatus(200)->assertJsonPath('success', true);

        $this->assertSame(1, Customer::where('company_id', $company->id)->where('is_deleted', 0)->count());
        $existingCustomer = Customer::where('company_id', $company->id)->firstOrFail();

        $admin->refresh();
        $this->assertCount(1, $admin->unreadNotifications);
        $notif1 = $admin->unreadNotifications->first();
        $this->assertSame('public_booking_created', $notif1->data['type']);
        $this->assertStringContainsString('Amina Khan', $notif1->data['message']);

        // 2. Second public booking with formatted / country-code variant of SAME phone and DIFFERENT name/email ->
        //    must NOT create a new customer or alter existing customer's fields, and MUST create a 2nd booking notification
        $res2 = $this->postJson(route('public_booking.submit', $pageSetting->slug), [
            'first_name'     => 'Other Name',
            'last_name'      => 'Attempt',
            'customer_phone' => '+92 300-1112233',
            'customer_email' => 'different_email@example.com',
            'due_date'       => $dueDate,
            'due_time'       => '12:00',
            'service_ids'    => [$service->id],
        ]);
        $res2->assertStatus(200)->assertJsonPath('success', true);

        $this->assertSame(1, Customer::where('company_id', $company->id)->where('is_deleted', 0)->count());
        $freshCustomer = $existingCustomer->fresh();
        $this->assertSame('Amina', $freshCustomer->first_name);
        $this->assertSame('amina@example.com', $freshCustomer->email);

        $booking2 = ServiceBooking::findOrFail($res2->json('booking.id'));
        $this->assertSame($existingCustomer->id, (int) $booking2->customer_id);
        $this->assertCount(2, $admin->fresh()->unreadNotifications);

        // 3. Third booking with a DIFFERENT phone (even with same email) -> DOES create a new customer
        $res3 = $this->postJson(route('public_booking.submit', $pageSetting->slug), [
            'first_name'     => 'Zara',
            'last_name'      => 'Ali',
            'customer_phone' => '03009998877',
            'customer_email' => 'amina@example.com',
            'due_date'       => $dueDate,
            'due_time'       => '14:00',
            'service_ids'    => [$service->id],
        ]);
        $res3->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSame(2, Customer::where('company_id', $company->id)->where('is_deleted', 0)->count());

        // 4. Navbar bell dropdown renders the booking notifications with direct view-booking links
        $page = $this->actingAs($admin->fresh())->get(route('service-bookings.index'));
        $page->assertStatus(200);
        $page->assertSee('You have 3 new notifications');
        $page->assertSee(route('service-bookings.show', $booking2->id, false), false);
    }

    public function test_service_bookings_index_dynamic_sorting_persists_in_database()
    {
        [$company, $admin] = $this->createTenantWithService();

        $custZ = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Zainab',
            'last_name'     => 'Client',
            'primary_phone' => '5551110001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $custA = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Amir',
            'last_name'     => 'Client',
            'primary_phone' => '5551110002',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $custZ->id,
            'user_id'        => $admin->id,
            'invoice'        => 8001,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '10:00:00',
            'service_time'   => 30,
            'total_price'    => 250,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $custA->id,
            'user_id'        => $admin->id,
            'invoice'        => 8002,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '11:00:00',
            'service_time'   => 30,
            'total_price'    => 45,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        // 1. Sort by Customer Name Ascending -> Amir appears before Zainab and saves to DB
        $nameAsc = $this->actingAs($admin)->get(route('service-bookings.index', [
            'sort_by'  => 'customer_name',
            'sort_dir' => 'asc',
        ]));
        $nameAsc->assertStatus(200);
        $nameAsc->assertSeeInOrder(['Amir Client', 'Zainab Client']);
        $this->assertSame('customer_name', $admin->fresh()->getSetting('service_bookings_sort_by'));
        $this->assertSame('asc', $admin->fresh()->getSetting('service_bookings_sort_dir'));

        // 2. Sort by Price Descending -> Zainab ($250) appears before Amir ($45)
        $priceDesc = $this->actingAs($admin->fresh())->get(route('service-bookings.index', [
            'sort_by'  => 'total_price',
            'sort_dir' => 'desc',
        ]));
        $priceDesc->assertStatus(200);
        $priceDesc->assertSeeInOrder(['Zainab Client', 'Amir Client']);

        // 3. Revisit without query params -> saved total_price desc preference applies from database
        $revisit = $this->actingAs($admin->fresh())->get(route('service-bookings.index'));
        $revisit->assertStatus(200);
        $revisit->assertSeeInOrder(['Zainab Client', 'Amir Client']);
        $revisit->assertSee('<option value="total_price" selected>', false);
        $revisit->assertSee('<option value="desc" selected>', false);

        // 4. Invalid sort input ignored safely without overwriting saved preference
        $invalid = $this->actingAs($admin->fresh())->get(route('service-bookings.index', [
            'sort_by'  => 'invalid_col',
            'sort_dir' => 'invalid_dir',
        ]));
        $invalid->assertStatus(200);
        $this->assertSame('total_price', $admin->fresh()->getSetting('service_bookings_sort_by'));
        $this->assertSame('desc', $admin->fresh()->getSetting('service_bookings_sort_dir'));
    }

    public function test_service_bookings_index_filters_by_payment_status()
    {
        [$company, $admin] = $this->createTenantWithService();

        $paidCustomer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Paid',
            'last_name'     => 'Patron',
            'primary_phone' => '5552220001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $unpaidCustomer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Unpaid',
            'last_name'     => 'Patron',
            'primary_phone' => '5552220002',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $partialCustomer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Partial',
            'last_name'     => 'Patron',
            'primary_phone' => '5552220003',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $paidCustomer->id,
            'user_id'        => $admin->id,
            'invoice'        => 9001,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '10:00:00',
            'service_time'   => 30,
            'total_price'    => 100,
            'payment_status' => 'paid',
            'service_status' => ServiceBooking::STATUS_COMPLETED,
        ]);

        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $unpaidCustomer->id,
            'user_id'        => $admin->id,
            'invoice'        => 9002,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '11:00:00',
            'service_time'   => 30,
            'total_price'    => 100,
            'payment_status' => 'unpaid',
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $partialCustomer->id,
            'user_id'        => $admin->id,
            'invoice'        => 9003,
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '12:00:00',
            'service_time'   => 30,
            'total_price'    => 100,
            'payment_status' => 'partial',
            'service_status' => ServiceBooking::STATUS_IN_PROGRESS,
        ]);

        $paidRes = $this->actingAs($admin)->get(route('service-bookings.index', ['payment_status' => 'paid']));
        $paidRes->assertStatus(200)
            ->assertSee('Paid Patron')
            ->assertDontSee('Unpaid Patron')
            ->assertDontSee('Partial Patron');

        $unpaidRes = $this->actingAs($admin)->get(route('service-bookings.index', ['payment_status' => 'unpaid']));
        $unpaidRes->assertStatus(200)
            ->assertSee('Unpaid Patron')
            ->assertDontSee('Paid Patron')
            ->assertDontSee('Partial Patron');

        $partialRes = $this->actingAs($admin)->get(route('service-bookings.index', ['payment_status' => 'partial']));
        $partialRes->assertStatus(200)
            ->assertSee('Partial Patron')
            ->assertDontSee('Paid Patron')
            ->assertDontSee('Unpaid Patron');
    }

    public function test_service_booking_show_invoice_displays_payment_status_and_amounts()
    {
        [$company, $admin] = $this->createTenantWithService();

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Invoice',
            'last_name'     => 'Viewer',
            'primary_phone' => '5553330001',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $partialBooking = ServiceBooking::create([
            'company_id'         => $company->id,
            'customer_id'        => $customer->id,
            'user_id'            => $admin->id,
            'invoice'            => 9101,
            'due_date'           => now()->format('Y-m-d'),
            'due_time'           => '13:00:00',
            'service_time'       => 30,
            'total_price'        => 120,
            'amount_paid'        => 40,
            'amount_pending'     => 80,
            'payment_status'     => 'partial',
            'payment_instrument' => 'cash',
            'service_status'     => ServiceBooking::STATUS_IN_PROGRESS,
        ]);

        $paidBooking = ServiceBooking::create([
            'company_id'         => $company->id,
            'customer_id'        => $customer->id,
            'user_id'            => $admin->id,
            'invoice'            => 9102,
            'due_date'           => now()->format('Y-m-d'),
            'due_time'           => '14:00:00',
            'service_time'       => 30,
            'total_price'        => 100,
            'amount_paid'        => 100,
            'amount_pending'     => 0,
            'payment_status'     => 'paid',
            'payment_instrument' => 'stripe',
            'service_status'     => ServiceBooking::STATUS_COMPLETED,
        ]);

        $partialRes = $this->actingAs($admin)->get(route('service-bookings.show', $partialBooking->id));
        $partialRes->assertStatus(200)
            ->assertSee('Payment Status')
            ->assertSee('Partial')
            ->assertSee('40.00')
            ->assertSee('80.00');

        $paidRes = $this->actingAs($admin)->get(route('service-bookings.show', $paidBooking->id));
        $paidRes->assertStatus(200)
            ->assertSee('Payment Status')
            ->assertSee('Paid')
            ->assertSee('100.00')
            ->assertSee('0.00');
    }
}
