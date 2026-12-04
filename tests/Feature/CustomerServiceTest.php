<?php

namespace Tests\Feature;

use App\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Customers\CustomerService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CustomerServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected CustomerService $customerService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customerService = app(CustomerService::class);
    }

    public function test_get_paginated_customers_scopes_by_company_and_filters_deleted()
    {
        $user = User::first();
        if (!$user) {
            $this->markTestSkipped('No user found');
        }

        $customer = Customer::create([
            'first_name'    => 'TestUniqueFirst',
            'last_name'     => 'TestUniqueLast',
            'primary_phone' => '99912345678',
            'address'       => 'Test Address',
            'company_id'    => $user->company_id,
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        $request = new Request(['search' => 'TestUniqueFirst']);
        $results = $this->customerService->getPaginatedCustomers($user->company_id, $request, 15);

        $this->assertNotEmpty($results->items());
        $this->assertEquals('TestUniqueFirst', $results->items()[0]->first_name);

        // Verify other company cannot see this customer
        $otherCompanyResults = $this->customerService->getPaginatedCustomers($user->company_id + 99999, $request, 15);
        $this->assertEmpty($otherCompanyResults->items());
    }

    public function test_create_and_update_customer()
    {
        $user = User::first();
        if (!$user) {
            $this->markTestSkipped('No user found');
        }

        $data = [
            'first_name'    => 'John',
            'last_name'     => 'DoeArch',
            'primary_phone' => '1234509876',
            'address'       => '123 Main St',
            'email'         => 'john.doe.arch@example.com',
        ];

        $customer = $this->customerService->createCustomer($user->company_id, $data);

        $this->assertNotNull($customer->id);
        $this->assertEquals('John', $customer->first_name);
        $this->assertEquals($user->company_id, $customer->company_id);

        // Update customer
        $updateData = [
            'first_name'    => 'Johnny',
            'last_name'     => 'DoeUpdated',
            'primary_phone' => '1234509876',
            'address'       => '456 Secondary St',
            'email'         => 'johnny.updated@example.com',
        ];

        $this->customerService->updateCustomer($customer, $updateData);
        $customer->refresh();

        $this->assertEquals('Johnny', $customer->first_name);
        $this->assertEquals('DoeUpdated', $customer->last_name);
    }

    public function test_customers_index_dynamic_sorting_persists_in_database_and_applies_across_visits()
    {
        $company = \App\Company::create([
            'company_name'  => 'Sort Salon ' . uniqid(),
            'owner_name'    => 'Sort Owner',
            'company_phone' => '5550100',
            'is_active'     => 1,
        ]);

        $user = User::create([
            'company_id' => $company->id,
            'name'       => 'Sort Admin',
            'email'      => 'sort_admin_' . uniqid() . '@example.com',
            'password'   => bcrypt('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web', 'company_id' => $company->id]);
        $perm = Permission::firstOrCreate(['name' => 'view customers', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Zara',
            'last_name'     => 'Alpha',
            'primary_phone' => '5550003333',
            'email'         => 'zara@example.com',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);
        Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Adam',
            'last_name'     => 'Beta',
            'primary_phone' => '5550001111',
            'email'         => 'adam@example.com',
            'is_active'     => 1,
            'is_deleted'    => 0,
        ]);

        // 1. Sort by Name Ascending -> saves to user_settings and renders Adam before Zara
        $sorted = $this->actingAs($user)->get(route('customers.index', [
            'sort_by'  => 'name',
            'sort_dir' => 'asc',
        ]));
        $sorted->assertStatus(200);
        $sorted->assertSeeInOrder(['Adam Beta', 'Zara Alpha']);

        $this->assertSame('name', $user->fresh()->getSetting('customers_sort_by'));
        $this->assertSame('asc', $user->fresh()->getSetting('customers_sort_dir'));

        // 2. Subsequent visit WITHOUT query params loads saved sort preference from database
        $revisit = $this->actingAs($user->fresh())->get(route('customers.index'));
        $revisit->assertStatus(200);
        $revisit->assertSeeInOrder(['Adam Beta', 'Zara Alpha']);
        $revisit->assertSee('<option value="name" selected>', false);
        $revisit->assertSee('<option value="asc" selected>', false);

        // 3. Invalid sort_by / sort_dir ignored safely without overwriting saved preference
        $invalid = $this->actingAs($user->fresh())->get(route('customers.index', [
            'sort_by'  => 'nonexistent_column; DROP TABLE customers;',
            'sort_dir' => 'sideways',
        ]));
        $invalid->assertStatus(200);
        $invalid->assertSeeInOrder(['Adam Beta', 'Zara Alpha']);
        $this->assertSame('name', $user->fresh()->getSetting('customers_sort_by'));
        $this->assertSame('asc', $user->fresh()->getSetting('customers_sort_dir'));
    }
}
