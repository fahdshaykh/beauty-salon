<?php

namespace Tests\Feature;

use App\Category;
use App\Company;
use App\Customer;
use App\Models\BookingPageSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\ServiceBooking;
use App\Services;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PublicBookingAvailabilityTest extends TestCase
{
    use DatabaseTransactions;

    protected function createTenant(int $serviceTime = 45): array
    {
        $plan = SubscriptionPlan::first() ?: SubscriptionPlan::create([
            'name'         => 'Avail Test Plan',
            'price_yearly' => 0,
            'is_unlimited' => true,
        ]);

        $company = Company::create([
            'company_name'         => 'Avail Salon ' . uniqid(),
            'owner_name'           => 'Owner',
            'company_phone'        => '5550100',
            'subscription_plan_id' => $plan->id,
            'is_active'            => 1,
        ]);

        $tech1 = User::create([
            'company_id' => $company->id,
            'name'       => 'Alex Stylist',
            'email'      => 'alex_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $category = Category::create([
            'company_id' => $company->id,
            'name'       => 'Styling',
            'is_active'  => 1,
        ]);

        $service = Services::create([
            'company_id'   => $company->id,
            'category_id'  => $category->id,
            'name'         => 'Deluxe Cut & Style',
            'price'        => 80,
            'service_time' => $serviceTime,
            'is_active'    => 1,
        ]);

        $page = BookingPageSetting::create([
            'company_id'               => $company->id,
            'slug'                     => 'avail-salon-' . uniqid(),
            'page_title'               => 'Avail Salon',
            'is_published'             => true,
            'enable_technician_picker' => true,
        ]);

        return [$company, $tech1, $service, $page];
    }

    public function test_public_page_renders_custom_time_picker_with_real_service_time_and_allows_custom_time()
    {
        [$company, $tech1, $service, $page] = $this->createTenant(45);

        $pageRes = $this->get(route('public_booking.show', $page->slug));
        $pageRes->assertStatus(200);
        $pageRes->assertSee('id="due_time_picker"', false);
        $pageRes->assertSee('type="time"', false);
        $pageRes->assertSee('data-duration="45"', false);

        $targetDate = now()->addDays(2)->format('Y-m-d');

        // Custom non-30-min start time 10:15 should be available for 45 mins -> 11:00 AM
        $availRes = $this->getJson(route('public_booking.check_availability', [
            'slug'     => $page->slug,
            'date'     => $targetDate,
            'time'     => '10:15',
            'user_id'  => $tech1->id,
            'duration' => 45,
        ]));

        $availRes->assertStatus(200)
            ->assertJson([
                'success'     => true,
                'available'   => true,
                'time_24'     => '10:15',
                'time_12'     => '10:15 AM',
                'end_time_12' => '11:00 AM',
            ]);

        // Submit custom time 10:15 and verify service_time uses 45 (from services.service_time)
        $submitRes = $this->postJson(route('public_booking.submit', $page->slug), [
            'first_name'     => 'Taylor',
            'last_name'      => 'Reed',
            'customer_phone' => '5551112233',
            'due_date'       => $targetDate,
            'due_time'       => '10:15',
            'service_ids'    => [$service->id],
            'user_id'        => $tech1->id,
        ]);

        $submitRes->assertStatus(200)->assertJson(['success' => true]);
        $booking = ServiceBooking::findOrFail($submitRes->json('booking.id'));
        $this->assertSame(45, (int) $booking->service_time);
        $this->assertSame('10:15 AM', $booking->due_time);
    }

    public function test_overlapping_custom_time_returns_friendly_conflict_and_gap_exact_suggestions()
    {
        [$company, $tech1, $service, $page] = $this->createTenant(45);

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Booked',
            'last_name'     => 'Client',
            'primary_phone' => '5550009999',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $targetDate = now()->addDays(3)->format('Y-m-d');

        // Existing booking: 10:00 - 10:45
        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $tech1->id,
            'invoice'        => 1,
            'due_date'       => $targetDate,
            'due_time'       => '10:00:00',
            'service_time'   => 45,
            'total_price'    => 80,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        // Request overlapping custom time 10:20
        $conflictRes = $this->getJson(route('public_booking.check_availability', [
            'slug'     => $page->slug,
            'date'     => $targetDate,
            'time'     => '10:20',
            'user_id'  => $tech1->id,
            'duration' => 45,
        ]));

        $conflictRes->assertStatus(200)
            ->assertJson([
                'success'   => true,
                'available' => false,
                'reason'    => 'conflict',
            ]);

        $payload = $conflictRes->json();
        $this->assertStringContainsString('10:00 AM', $payload['message']);
        $this->assertStringContainsString('10:45 AM', $payload['message']);

        // Exact post-conflict free time 10:45 should be suggested!
        $suggestedTimes = array_column($payload['suggestions'], 'time_24');
        $this->assertContains('10:45', $suggestedTimes);
        $this->assertNotContains('10:30', $suggestedTimes);

        // Outside business hours (e.g. 21:15) also returns friendly message + open suggestions
        $afterHoursRes = $this->getJson(route('public_booking.check_availability', [
            'slug'     => $page->slug,
            'date'     => $targetDate,
            'time'     => '21:15',
            'user_id'  => $tech1->id,
            'duration' => 45,
        ]));
        $afterHoursRes->assertStatus(200)
            ->assertJson([
                'success'   => true,
                'available' => false,
                'reason'    => 'outside_hours',
            ]);
        $this->assertNotEmpty($afterHoursRes->json('suggestions'));
    }

    public function test_any_available_mode_succeeds_while_another_technician_is_free()
    {
        [$company, $tech1, $service, $page] = $this->createTenant(45);

        $tech2 = User::create([
            'company_id' => $company->id,
            'name'       => 'Sam Stylist',
            'email'      => 'sam_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Multi',
            'last_name'     => 'Tech',
            'primary_phone' => '5554443322',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $targetDate = now()->addDays(4)->format('Y-m-d');

        // Book tech1 from 11:00 to 11:45
        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $tech1->id,
            'invoice'        => 1,
            'due_date'       => $targetDate,
            'due_time'       => '11:00:00',
            'service_time'   => 45,
            'total_price'    => 80,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        // "Any Available" (empty user_id) at 11:15 should STILL be available because tech2 is free
        $anyRes = $this->getJson(route('public_booking.check_availability', [
            'slug'     => $page->slug,
            'date'     => $targetDate,
            'time'     => '11:15',
            'duration' => 45,
        ]));
        $anyRes->assertStatus(200)->assertJson(['available' => true]);

        // Now also book tech2 from 11:00 to 11:45 -> 11:15 should become unavailable
        ServiceBooking::create([
            'company_id'     => $company->id,
            'customer_id'    => $customer->id,
            'user_id'        => $tech2->id,
            'invoice'        => 2,
            'due_date'       => $targetDate,
            'due_time'       => '11:00:00',
            'service_time'   => 45,
            'total_price'    => 80,
            'service_status' => ServiceBooking::STATUS_BOOKED,
        ]);

        $bothBusyRes = $this->getJson(route('public_booking.check_availability', [
            'slug'     => $page->slug,
            'date'     => $targetDate,
            'time'     => '11:15',
            'duration' => 45,
        ]));
        $bothBusyRes->assertStatus(200)->assertJson(['available' => false, 'reason' => 'conflict']);
        $this->assertContains('11:45', array_column($bothBusyRes->json('suggestions'), 'time_24'));
    }

    public function test_public_and_internal_booking_forms_render_address_autocomplete_and_current_location_button()
    {
        [$company, $tech1, $service, $page] = $this->createTenant(30);

        // 1. With Google Maps key configured, public booking renders Places API (New) & Current Location UI
        config(['services.google.maps_api_key' => 'test-google-key']);

        $publicWithGoogle = $this->get(route('public_booking.show', $page->slug));
        $publicWithGoogle->assertStatus(200);
        $publicWithGoogle->assertSee('id="booking_address"', false);
        $publicWithGoogle->assertSee('id="btnUseCurrentLocation"', false);
        $publicWithGoogle->assertSee('id="address_location_status"', false);
        $publicWithGoogle->assertSee('maps.googleapis.com/maps/api/js?key=test-google-key', false);
        $publicWithGoogle->assertSee('AutocompleteSuggestion');
        $publicWithGoogle->assertSee('bindCurrentLocationButton');

        // 2. Without Google Maps key, Photon fallback still renders alongside Current Location button
        config(['services.google.maps_api_key' => null]);

        $publicPhoton = $this->get(route('public_booking.show', $page->slug));
        $publicPhoton->assertStatus(200);
        $publicPhoton->assertSee('id="btnUseCurrentLocation"', false);
        $publicPhoton->assertSee('photon.komoot.io/api/');
        $publicPhoton->assertSee('photon.komoot.io/reverse');

        // 3. Internal booking_form still renders shared address autocomplete cleanly
        $role = Role::firstOrCreate([
            'name'       => 'admin',
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);
        foreach (['view bookings', 'create bookings', 'add bookings'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }
        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $tech1->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('company_settings')->insert([
            'company_id' => $company->id,
            'tax_status' => 0,
            'vat'        => 0,
            'amount'     => 0,
        ]);

        config(['services.google.maps_api_key' => 'test-google-key']);
        $internalForm = $this->actingAs($tech1)->get(route('service-bookings.create'));
        $internalForm->assertStatus(200);
        $internalForm->assertSee('id="booking_address"', false);
        $internalForm->assertSee('maps.googleapis.com/maps/api/js?key=test-google-key', false);

        // 4. Job detail view shows readable home service address in title & bounded Customer History wrapper
        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Map',
            'last_name'     => 'Viewer',
            'primary_phone' => '5556667777',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $homeBooking = ServiceBooking::create([
            'company_id'      => $company->id,
            'customer_id'     => $customer->id,
            'user_id'         => $tech1->id,
            'invoice'         => 10,
            'due_date'        => now()->format('Y-m-d'),
            'due_time'        => '13:00:00',
            'service_time'    => 30,
            'total_price'     => 80,
            'service_status'  => ServiceBooking::STATUS_BOOKED,
            'is_home_service' => true,
            'booking_address' => '742 Evergreen Terrace, Springfield',
        ]);

        $jobDetailRes = $this->actingAs($tech1)->get(route('service-bookings.job_detail', $homeBooking->id));
        $jobDetailRes->assertStatus(200);
        $jobDetailRes->assertSee('Home Service Location');
        $jobDetailRes->assertSee('742 Evergreen Terrace, Springfield');
        $jobDetailRes->assertSee('max-height: 260px; overflow-y: auto;', false);
    }
}
