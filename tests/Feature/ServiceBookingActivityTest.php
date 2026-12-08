<?php

namespace Tests\Feature;

use App\Category;
use App\Company;
use App\Customer;
use App\Models\BookingPageSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceBookingActivity;
use App\Models\SubscriptionPlan;
use App\ServiceBooking;
use App\Services;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ServiceBookingActivityTest extends TestCase
{
    use DatabaseTransactions;

    protected function createTenant(string $suffix): array
    {
        $plan = SubscriptionPlan::first() ?: SubscriptionPlan::create([
            'name'         => 'Activity Plan',
            'price_yearly' => 0,
            'is_unlimited' => true,
        ]);

        $company = Company::create([
            'company_name'         => 'Activity Salon ' . $suffix,
            'owner_name'           => 'Owner ' . $suffix,
            'company_phone'        => '5550101',
            'subscription_plan_id' => $plan->id,
            'is_active'            => 1,
        ]);

        $admin = User::create([
            'company_id' => $company->id,
            'name'       => 'Admin ' . $suffix,
            'email'      => 'act_admin_' . $suffix . '_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $staff = User::create([
            'company_id' => $company->id,
            'name'       => 'Stylist ' . $suffix,
            'email'      => 'act_staff_' . $suffix . '_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $adminRole = Role::firstOrCreate([
            'name'       => 'admin',
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);
        $staffRole = Role::firstOrCreate([
            'name'       => 'employee',
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);

        foreach (['view bookings', 'create bookings', 'edit bookings', 'delete bookings'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $adminRole->givePermissionTo($perm);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $admin->assignRole($adminRole);
        $staff->assignRole($staffRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $category = Category::create([
            'company_id' => $company->id,
            'name'       => 'Hair ' . $suffix,
            'is_active'  => 1,
        ]);

        $service = Services::create([
            'company_id'   => $company->id,
            'category_id'  => $category->id,
            'name'         => 'Signature Cut ' . $suffix,
            'price'        => 80,
            'service_time' => 30,
            'is_active'    => 1,
        ]);

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Client',
            'last_name'     => $suffix,
            'primary_phone' => '555444' . rand(1000, 9999),
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $pageSetting = BookingPageSetting::create([
            'company_id'   => $company->id,
            'slug'         => 'activity-salon-' . uniqid(),
            'page_title'   => 'Activity Salon ' . $suffix,
            'is_published' => true,
        ]);

        return [$company, $admin, $staff, $service, $customer, $pageSetting];
    }

    public function test_activity_sidebar_placement_access_and_lifecycle_logging()
    {
        [$companyA, $adminA, $staffA, $serviceA, $customerA, $pageSettingA] = $this->createTenant('A');
        [$companyB, $adminB, , $serviceB, $customerB] = $this->createTenant('B');

        // 1. Non-admin staff receives 403 on Activity page
        $this->actingAs($staffA)->get(route('service-bookings.activity'))->assertStatus(403);

        // 2. Internal booking creation logs 'created'
        $dueDate = now()->addDays(2)->format('Y-m-d');
        $this->actingAs($adminA)->post(route('service-bookings.store'), [
            'user_id'      => $staffA->id,
            'customer_id'  => $customerA->id,
            'service_id'   => [$serviceA->id],
            'due_date'     => $dueDate,
            'due_time'     => '10:00',
            'service_time' => 30,
            'total_price'  => 80,
        ])->assertStatus(302);

        $booking = ServiceBooking::where('company_id', $companyA->id)->latest('id')->firstOrFail();

        // 3. Reassign user -> logs 'user_assigned'
        $this->actingAs($adminA)->postJson(route('service-bookings.assign_user', $booking->id), [
            'user_id' => $adminA->id,
        ])->assertStatus(200);

        // 4. Change status to In-Progress -> logs 'status_changed'
        $this->actingAs($adminA)->postJson(route('service-bookings.booking_status'), [
            'id'             => $booking->id,
            'service_status' => ServiceBooking::STATUS_IN_PROGRESS,
        ])->assertStatus(200);

        // 5. Record partial payment -> logs 'payment_added'
        $this->actingAs($adminA)->postJson(route('service-bookings.add_payment', $booking->id), [
            'payment_amount' => 30,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // 6. Cancel booking -> logs 'cancelled'
        $this->actingAs($adminA)->postJson(route('service-bookings.cancel'), [
            'booking_id' => $booking->id,
            'reason'     => 'Customer rescheduled',
        ])->assertStatus(200);

        // 7. Public online booking -> logs 'online_booked'
        $this->postJson(route('public_booking.submit', $pageSettingA->slug), [
            'first_name'     => 'Online',
            'last_name'      => 'Guest',
            'customer_phone' => '03007778899',
            'due_date'       => $dueDate,
            'due_time'       => '14:00',
            'service_ids'    => [$serviceA->id],
        ])->assertStatus(200)->assertJsonPath('success', true);

        // 8. Tenant B creates a booking -> must NOT appear in Tenant A's activity page
        $this->actingAs($adminB)->post(route('service-bookings.store'), [
            'user_id'      => $adminB->id,
            'customer_id'  => $customerB->id,
            'service_id'   => [$serviceB->id],
            'due_date'     => $dueDate,
            'due_time'     => '11:00',
            'service_time' => 30,
            'total_price'  => 80,
        ])->assertStatus(302);

        $activitiesA = ServiceBookingActivity::where('company_id', $companyA->id)->pluck('action')->all();
        $this->assertContains(ServiceBookingActivity::ACTION_CREATED, $activitiesA);
        $this->assertContains(ServiceBookingActivity::ACTION_USER_ASSIGNED, $activitiesA);
        $this->assertContains(ServiceBookingActivity::ACTION_STATUS_CHANGED, $activitiesA);
        $this->assertContains(ServiceBookingActivity::ACTION_PAYMENT_ADDED, $activitiesA);
        $this->assertContains(ServiceBookingActivity::ACTION_CANCELLED, $activitiesA);
        $this->assertContains(ServiceBookingActivity::ACTION_ONLINE_BOOKED, $activitiesA);

        // Verify sidebar ordering (Activity menu sits above Support Tickets) & timeline card classes
        $page = $this->actingAs($adminA)->get(route('service-bookings.activity'));
        $page->assertStatus(200)
            ->assertSee('solid-bullet-list', false)
            ->assertSee('image-layers', false)
            ->assertSee('Activity')
            ->assertSeeInOrder([
                route('service-bookings.activity'),
                route('tickets.index'),
            ], false)
            ->assertSee('Online Guest submitted online booking')
            ->assertDontSee('Admin B created booking');

        // Verify "More" pagination link when limit is smaller than total records
        $limited = $this->actingAs($adminA)->get(route('service-bookings.activity', ['limit' => 5]));
        $limited->assertStatus(200)
            ->assertSee('id="btnMoreActivity"', false)
            ->assertSee('Showing latest 5 of 6');

        // Verify action filter works
        $filtered = $this->actingAs($adminA)->get(route('service-bookings.activity', [
            'action' => ServiceBookingActivity::ACTION_USER_ASSIGNED,
        ]));
        $filtered->assertStatus(200)
            ->assertSee("assigned booking #{$booking->invoice} to {$adminA->name}")
            ->assertDontSee('Online Guest submitted online booking');
    }
}
