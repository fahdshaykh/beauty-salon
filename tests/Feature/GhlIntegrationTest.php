<?php

namespace Tests\Feature;

use App\Company;
use App\Customer;
use App\Models\CrmContactMapping;
use App\Models\CrmIntegration;
use App\Models\CrmSyncLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class GhlIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function createTenantAdmin(string $suffix): array
    {
        $plan = SubscriptionPlan::first() ?: SubscriptionPlan::create([
            'name'          => 'Test Plan',
            'price_yearly'  => 0,
            'is_unlimited'  => true,
        ]);

        $company = Company::create([
            'company_name'         => 'Salon ' . $suffix,
            'owner_name'           => 'Owner ' . $suffix,
            'company_phone'        => '555000' . rand(1000, 9999),
            'subscription_plan_id' => $plan->id,
            'is_active'            => 1,
        ]);

        $user = User::create([
            'company_id' => $company->id,
            'name'       => 'Owner ' . $suffix,
            'email'      => 'owner_' . $suffix . '_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $perm = Permission::firstOrCreate(['name' => 'crm integrations', 'guard_name' => 'web']);
        $viewCustomers = Permission::firstOrCreate(['name' => 'view customers', 'guard_name' => 'web']);

        $role = Role::firstOrCreate([
            'name'       => 'admin',
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);
        $role->givePermissionTo([$perm, $viewCustomers]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [$company, $user];
    }

    public function test_integrations_page_loads_and_highlights_settings_sidebar()
    {
        [$company, $user] = $this->createTenantAdmin('ui');

        $response = $this->actingAs($user)->get(route('integrations.index'));

        $response->assertStatus(200);
        $response->assertSee('GoHighLevel (Private Integration v2)');
        $response->assertSee('Connection Settings');
        $response->assertSee('Customer Sync Rules');
        $response->assertSee('Synchronization History');
        $response->assertSee('<div class="collapse show" id="crmIntegration"', false);
        $response->assertDontSee('<div class="collapse show" id="icons"', false);
        $response->assertSee(route('integrations.index'), false);

        // Unauthorized staff without 'crm integrations' permission must get 403
        $staff = User::create([
            'company_id' => $company->id,
            'name'       => 'Staff Only',
            'email'      => 'staff_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);
        $this->actingAs($staff)->get(route('integrations.index'))->assertStatus(403);
    }

    public function test_tenant_can_connect_ghl_and_refresh_dynamic_pipelines()
    {
        [$company, $user] = $this->createTenantAdmin('connect');

        Http::fake([
            'https://services.leadconnectorhq.com/locations/loc_abc123' => Http::response([
                'location' => [
                    'id'       => 'loc_abc123',
                    'name'     => 'Glow Studio Miami',
                    'email'    => 'hello@glowstudio.test',
                    'phone'    => '+13055551212',
                    'timezone' => 'America/New_York',
                ],
            ], 200),
            'https://services.leadconnectorhq.com/opportunities/pipelines*' => Http::response([
                'pipelines' => [
                    [
                        'id'     => 'pipe_1',
                        'name'   => 'Bridal Sales Pipeline',
                        'stages' => [
                            ['id' => 'stage_lead', 'name' => 'New Lead', 'position' => 1],
                            ['id' => 'stage_qual', 'name' => 'Qualified', 'position' => 2],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user)->post(route('integrations.ghl.connect'), [
            'location_id'    => 'loc_abc123',
            'private_token'  => 'pit-test-token-123',
            'webhook_secret' => 'wh_secret_123',
        ]);

        $response->assertRedirect();

        $integration = CrmIntegration::where('company_id', $company->id)
            ->where('provider', 'ghl')
            ->first();

        $this->assertNotNull($integration);
        $this->assertTrue($integration->is_connected);
        $this->assertSame('loc_abc123', $integration->external_location_id);
        $this->assertSame('Glow Studio Miami', $integration->external_location_name);
        $this->assertSame('pit-test-token-123', $integration->getPrivateToken());
        $this->assertSame('wh_secret_123', $integration->getWebhookSecret());
        $this->assertCount(1, $integration->getCachedPipelines());
        $this->assertSame('Qualified', $integration->getCachedPipelines()[0]['stages'][1]['name']);

        // Refresh pipelines endpoint
        $refresh = $this->actingAs($user)->postJson(route('integrations.ghl.refresh_pipelines'));
        $refresh->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('pipelines.0.id', 'pipe_1');
    }

    public function test_connect_warns_when_token_lacks_opportunities_scope()
    {
        [$company, $user] = $this->createTenantAdmin('scope_warn');

        Http::fake([
            'https://services.leadconnectorhq.com/locations/loc_scope1' => Http::response([
                'location' => ['id' => 'loc_scope1', 'name' => 'Scope Test Salon'],
            ], 200),
            'https://services.leadconnectorhq.com/opportunities/pipelines*' => Http::response([
                'message' => 'The token is not authorized for this scope.',
            ], 401),
        ]);

        $response = $this->actingAs($user)->post(route('integrations.ghl.connect'), [
            'location_id'   => 'loc_scope1',
            'private_token' => 'pit-location-only-token',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $response->assertSessionHas('warning', function ($warning) {
            return str_contains($warning, 'opportunities.readonly');
        });
    }

    public function test_webhook_syncs_matching_opportunity_and_deduplicates_multiple_opportunities()
    {
        [$company, $user] = $this->createTenantAdmin('sync');

        $integration = CrmIntegration::create([
            'company_id'             => $company->id,
            'provider'               => 'ghl',
            'is_connected'           => true,
            'sync_enabled'           => true,
            'external_location_id'   => 'loc_sync_1',
            'external_location_name' => 'Luxe Spa',
            'credentials'            => [
                'private_token'  => 'pit-sync-token',
                'webhook_secret' => 'secret-xyz',
            ],
            'sync_rules' => [
                'statuses'           => ['won'],
                'pipeline_stage_ids' => ['stage_qualified'],
                'cached_pipelines'   => [
                    [
                        'id'     => 'pipe_1',
                        'name'   => 'Main Pipeline',
                        'stages' => [
                            ['id' => 'stage_qualified', 'name' => 'Qualified', 'position' => 1],
                        ],
                    ],
                ],
            ],
        ]);

        Http::fake([
            'https://services.leadconnectorhq.com/opportunities/opp_101' => Http::response([
                'opportunity' => [
                    'id'              => 'opp_101',
                    'locationId'      => 'loc_sync_1',
                    'status'          => 'open',
                    'pipelineId'      => 'pipe_1',
                    'pipelineStageId' => 'stage_qualified',
                    'contactId'       => 'contact_900',
                ],
            ], 200),
            'https://services.leadconnectorhq.com/opportunities/opp_102' => Http::response([
                'opportunity' => [
                    'id'              => 'opp_102',
                    'locationId'      => 'loc_sync_1',
                    'status'          => 'won',
                    'pipelineId'      => 'pipe_1',
                    'pipelineStageId' => 'stage_other',
                    'contactId'       => 'contact_900',
                ],
            ], 200),
            'https://services.leadconnectorhq.com/contacts/contact_900' => Http::response([
                'contact' => [
                    'id'         => 'contact_900',
                    'firstName'  => 'Sophia',
                    'lastName'   => 'Montgomery-Claridge',
                    'email'      => 'sophia@example.com',
                    'phone'      => '+13055559876',
                    'address1'   => '100 Ocean Dr',
                    'city'       => 'Miami',
                    'postalCode' => '33139',
                ],
            ], 200),
        ]);

        // 1. Invalid secret rejected
        $badWebhook = $this->postJson(
            route('api.webhooks.crm.ghl', $integration->webhook_token),
            ['opportunityId' => 'opp_101', 'locationId' => 'loc_sync_1'],
            ['X-Webhook-Secret' => 'wrong-secret']
        );
        $badWebhook->assertStatus(401);

        // 2. First matching opportunity (by stage) creates 1 customer + mapping + log
        $res1 = $this->postJson(
            route('api.webhooks.crm.ghl', $integration->webhook_token),
            ['opportunityId' => 'opp_101', 'locationId' => 'loc_sync_1'],
            ['X-Webhook-Secret' => 'secret-xyz']
        );

        $res1->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertSame(1, Customer::where('company_id', $company->id)->count());

        $customer = Customer::where('company_id', $company->id)->first();
        $this->assertSame('Sophia', $customer->first_name);
        $this->assertSame('Montgomery-Claridge', $customer->last_name);
        $this->assertSame('+1', $customer->country_code);
        $this->assertSame('3055559876', $customer->primary_phone);
        $this->assertSame('ghl', $customer->crm_source);

        // 3. Second matching opportunity (by status=won) for same contact updates without duplicate
        $res2 = $this->postJson(
            route('api.webhooks.crm.ghl', $integration->webhook_token),
            ['opportunityId' => 'opp_102', 'locationId' => 'loc_sync_1'],
            ['X-Webhook-Secret' => 'secret-xyz']
        );

        $res2->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('customer_id', $customer->id);

        $this->assertSame(1, Customer::where('company_id', $company->id)->count());
        $this->assertSame(1, CrmContactMapping::where('company_id', $company->id)->count());
        $this->assertSame(2, CrmSyncLog::where('company_id', $company->id)->where('status', 'success')->count());

        // 4. Customers listing filter shows GHL badge
        $listResponse = $this->actingAs($user)->get(route('customers.index', ['crm_source' => 'ghl']));
        $listResponse->assertStatus(200);
        $listResponse->assertSee('Sophia Montgomery-Claridge');
        $listResponse->assertSee('GHL');
    }

    public function test_non_matching_opportunity_is_skipped_and_failed_log_can_be_retried_within_tenant_only()
    {
        [$companyA, $userA] = $this->createTenantAdmin('tenantA');
        [$companyB, $userB] = $this->createTenantAdmin('tenantB');

        $integrationA = CrmIntegration::create([
            'company_id'           => $companyA->id,
            'provider'             => 'ghl',
            'is_connected'         => true,
            'sync_enabled'         => true,
            'external_location_id' => 'loc_A',
            'credentials'          => ['private_token' => 'pit-A'],
            'sync_rules'           => ['statuses' => ['won'], 'pipeline_stage_ids' => []],
        ]);

        Http::fake([
            'https://services.leadconnectorhq.com/opportunities/opp_skip' => Http::response([
                'opportunity' => [
                    'id'              => 'opp_skip',
                    'locationId'      => 'loc_A',
                    'status'          => 'lost',
                    'pipelineStageId' => 'stage_cold',
                    'contactId'       => 'c_skip',
                ],
            ], 200),
            'https://services.leadconnectorhq.com/opportunities/opp_retry' => Http::sequence()
                ->push(['message' => 'Temporary GHL outage'], 500)
                ->push([
                    'opportunity' => [
                        'id'              => 'opp_retry',
                        'locationId'      => 'loc_A',
                        'status'          => 'won',
                        'pipelineStageId' => 'stage_won',
                        'contactId'       => 'c_retry',
                    ],
                ], 200),
            'https://services.leadconnectorhq.com/contacts/c_retry' => Http::response([
                'contact' => [
                    'id'        => 'c_retry',
                    'firstName' => 'Elena',
                    'lastName'  => 'Vance',
                    'email'     => 'elena@example.com',
                ],
            ], 200),
        ]);

        // Skipped when status is lost
        $skipRes = $this->postJson(route('api.webhooks.crm.ghl', $integrationA->webhook_token), [
            'opportunityId' => 'opp_skip',
            'locationId'    => 'loc_A',
        ]);
        $skipRes->assertStatus(200)->assertJsonPath('status', 'skipped');
        $this->assertSame(0, Customer::where('company_id', $companyA->id)->count());

        // First attempt fails (HTTP 500 from GHL)
        $failRes = $this->postJson(route('api.webhooks.crm.ghl', $integrationA->webhook_token), [
            'opportunityId' => 'opp_retry',
            'locationId'    => 'loc_A',
        ]);
        $failRes->assertStatus(200)->assertJsonPath('status', 'failed');
        $logId = $failRes->json('sync_log_id');

        // Tenant B cannot retry Tenant A's sync log
        $crossTenant = $this->actingAs($userB)->postJson(route('integrations.ghl.retry_log', $logId));
        $crossTenant->assertStatus(404);

        // Tenant A retries and succeeds
        $retryRes = $this->actingAs($userA)->postJson(route('integrations.ghl.retry_log', $logId));
        $retryRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'success');

        $this->assertSame(1, Customer::where('company_id', $companyA->id)->where('email', 'elena@example.com')->count());
    }

    public function test_ghl_workflow_snake_case_payload_with_root_id_is_recognized()
    {
        [$company, $user] = $this->createTenantAdmin('workflow_payload');

        $integration = CrmIntegration::create([
            'company_id'           => $company->id,
            'provider'             => 'ghl',
            'is_connected'         => true,
            'sync_enabled'         => true,
            'external_location_id' => '8gm7q9rR8M1dcm9kMsiq',
            'credentials'          => ['private_token' => 'pit-workflow-token'],
            'sync_rules'           => ['statuses' => ['won'], 'pipeline_stage_ids' => []],
        ]);

        Http::fake([
            'https://services.leadconnectorhq.com/opportunities/mnJM7yxUfg2PJHqMmMdS' => Http::response([
                'opportunity' => [
                    'id'              => 'mnJM7yxUfg2PJHqMmMdS',
                    'locationId'      => '8gm7q9rR8M1dcm9kMsiq',
                    'status'          => 'won',
                    'pipelineId'      => 'WHhkymK9xTfaAIjhekrh',
                    'pipelineStageId' => 'stage_new',
                    'contactId'       => 'SmNb8rO8vPtgV0GL8Trt',
                ],
            ], 200),
            'https://services.leadconnectorhq.com/contacts/SmNb8rO8vPtgV0GL8Trt' => Http::response([
                'contact' => [
                    'id'        => 'SmNb8rO8vPtgV0GL8Trt',
                    'firstName' => 'hello',
                    'lastName'  => 'k',
                    'email'     => 'hello321@gmail.com',
                    'phone'     => '+923105305848',
                ],
            ], 200),
        ]);

        $res = $this->postJson(route('api.webhooks.crm.ghl', $integration->webhook_token), [
            'id'               => 'mnJM7yxUfg2PJHqMmMdS',
            'contact_id'       => 'SmNb8rO8vPtgV0GL8Trt',
            'full_name'        => 'hello k',
            'pipeline_id'      => 'WHhkymK9xTfaAIjhekrh',
            'pipleline_stage'  => 'New level',
            'opportunity_name' => 'hello k',
            'status'           => 'won',
            'location'         => ['id' => '8gm7q9rR8M1dcm9kMsiq'],
            'customData'       => [],
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $customer = Customer::where('company_id', $company->id)
            ->where('email', 'hello321@gmail.com')
            ->first();

        $this->assertNotNull($customer);
        $this->assertSame('ghl', $customer->crm_source);
        $this->assertSame('+92', $customer->country_code);
        $this->assertSame('3105305848', $customer->primary_phone);
    }

    public function test_toggle_sync_switch_endpoint_updates_sync_enabled_immediately()
    {
        [$company, $user] = $this->createTenantAdmin('toggle_sync');

        // Cannot enable while disconnected
        $disconnected = $this->actingAs($user)->postJson(route('integrations.ghl.toggle_sync'), [
            'sync_enabled' => 1,
        ]);
        $disconnected->assertStatus(422)->assertJsonPath('success', false);

        $integration = CrmIntegration::where('company_id', $company->id)->where('provider', 'ghl')->first();
        $integration->update(['is_connected' => true]);

        $enable = $this->actingAs($user)->postJson(route('integrations.ghl.toggle_sync'), [
            'sync_enabled' => 1,
        ]);
        $enable->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('sync_enabled', true);

        $this->assertTrue($integration->fresh()->sync_enabled);

        $disable = $this->actingAs($user)->postJson(route('integrations.ghl.toggle_sync'), [
            'sync_enabled' => 0,
        ]);
        $disable->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('sync_enabled', false);

        $this->assertFalse($integration->fresh()->sync_enabled);
    }

    public function test_ghl_webhook_creates_navbar_notification_only_when_new_customer_is_created()
    {
        [$company, $user] = $this->createTenantAdmin('ghl_notif');

        $integration = CrmIntegration::forCompanyProvider($company->id, 'ghl');
        $integration->update([
            'is_connected'         => true,
            'sync_enabled'         => true,
            'external_location_id' => 'loc_notif_1',
            'credentials'          => ['private_token' => 'pit-notif-token'],
            'sync_rules'           => ['statuses' => ['won']],
        ]);

        Http::fake([
            'https://services.leadconnectorhq.com/opportunities/opp_notif_1' => Http::response([
                'opportunity' => [
                    'id'         => 'opp_notif_1',
                    'locationId' => 'loc_notif_1',
                    'status'     => 'won',
                    'contactId'  => 'con_notif_1',
                ],
            ], 200),
            'https://services.leadconnectorhq.com/contacts/con_notif_1' => Http::response([
                'contact' => [
                    'id'        => 'con_notif_1',
                    'firstName' => 'Elena',
                    'lastName'  => 'Vance',
                    'email'     => 'elena@example.com',
                    'phone'     => '+13055559988',
                ],
            ], 200),
        ]);

        // First webhook creates customer -> creates 1 database notification
        $this->postJson(route('api.webhooks.crm.ghl', $integration->webhook_token), [
            'opportunityId' => 'opp_notif_1',
            'contactId'     => 'con_notif_1',
            'locationId'    => 'loc_notif_1',
        ])->assertStatus(200)->assertJsonPath('status', 'success');

        $customer = Customer::where('company_id', $company->id)
            ->where('primary_phone', '3055559988')
            ->firstOrFail();

        $user->refresh();
        $this->assertCount(1, $user->unreadNotifications);
        $notif = $user->unreadNotifications->first();
        $this->assertSame('New GHL customer synced: Elena Vance', $notif->data['message']);
        $this->assertSame($customer->id, $notif->data['customer_id']);

        // Second webhook for same contact updates existing customer -> does NOT create another notification
        $this->postJson(route('api.webhooks.crm.ghl', $integration->webhook_token), [
            'opportunityId' => 'opp_notif_1',
            'contactId'     => 'con_notif_1',
            'locationId'    => 'loc_notif_1',
        ])->assertStatus(200)->assertJsonPath('status', 'success');

        $this->assertCount(1, $user->fresh()->unreadNotifications);

        // Navbar bell in admin layout displays the notification message & customer edit link
        $page = $this->actingAs($user)->get(route('integrations.index'));
        $page->assertStatus(200);
        $page->assertSee('New GHL customer synced: Elena Vance');
        $page->assertSee(route('customers.edit', $customer->id, false), false);
    }
}
