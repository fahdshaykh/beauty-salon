<?php

namespace Tests\Feature;

use App\BookingDetail;
use App\Category;
use App\Company;
use App\Customer;
use App\Jobs\SendReviewRequestEmailJob;
use App\Mail\ReviewRequestMailable;
use App\Models\BookingPageSetting;
use App\Models\Permission;
use App\Models\ReviewFormSetting;
use App\Models\Role;
use App\Models\ServiceReview;
use App\Models\ServiceReviewItem;
use App\Models\SubscriptionPlan;
use App\ServiceBooking;
use App\Services;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ServiceReviewWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected function createTenant(string $suffix, int $reviewEmailEnabled = 1): array
    {
        $plan = SubscriptionPlan::first() ?: SubscriptionPlan::create([
            'name'         => 'Review Plan',
            'price_yearly' => 0,
            'is_unlimited' => true,
        ]);

        $company = Company::create([
            'company_name'         => 'Review Salon ' . $suffix,
            'owner_name'           => 'Owner ' . $suffix,
            'company_phone'        => '5550199',
            'subscription_plan_id' => $plan->id,
            'is_active'            => 1,
        ]);

        DB::table('company_settings')->insert([
            'company_id'                        => $company->id,
            'site_name'                         => 'Review Salon ' . $suffix,
            'smart_name'                        => 'Salon' . substr($suffix, 0, 5),
            'site_logo'                         => '',
            'smart_logo'                        => '',
            'email_permissions'                 => 0,
            'complete_booking_email_permission' => 0,
            'review_email_permission'           => $reviewEmailEnabled,
            'review_permissions'                => 0,
            'review_url'                        => '',
            'email'                             => 'owner_' . $suffix . '@example.com',
            'tax_status'                        => 0,
            'vat'                               => 0,
            'sms_count'                         => 0,
            'booking_sms'                       => '',
            're_sheduled_sms'                   => '',
            'clicksend_returnaddress'           => 0,
            'timezone'                          => 'UTC',
            'currency_code'                     => 'USD',
            'currency_symbol'                   => '$',
            'created_at'                        => now(),
            'updated_at'                        => now(),
        ]);

        DB::table('email_settings')->insert([
            'company_id' => $company->id,
            'email'      => 'owner_' . $suffix . '@example.com',
            'title'      => 'Review Salon ' . $suffix,
            'subject'    => 'Invoice',
            'header'     => 'Header',
            'footer'     => 'Footer',
            'permission' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::create([
            'company_id' => $company->id,
            'name'       => 'Admin ' . $suffix,
            'email'      => 'rev_admin_' . $suffix . '_' . uniqid() . '@example.com',
            'password'   => Hash::make('password'),
            'is_active'  => 1,
            'is_deleted' => 0,
        ]);

        $staff = User::create([
            'company_id' => $company->id,
            'name'       => 'Performer ' . $suffix,
            'email'      => 'rev_staff_' . $suffix . '_' . uniqid() . '@example.com',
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

        foreach (['booking settings', 'booking customizer', 'payment gateways', 'view bookings', 'edit bookings'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $adminRole->givePermissionTo($perm);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $admin->assignRole($adminRole);
        $staff->assignRole($staffRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $category = Category::create([
            'company_id' => $company->id,
            'name'       => 'Spa ' . $suffix,
            'is_active'  => 1,
        ]);

        $serviceA = Services::create([
            'company_id'   => $company->id,
            'category_id'  => $category->id,
            'name'         => 'Silk Blowout ' . $suffix,
            'price'        => 60,
            'service_time' => 30,
            'is_active'    => 1,
        ]);

        $serviceB = Services::create([
            'company_id'   => $company->id,
            'category_id'  => $category->id,
            'name'         => 'Glow Facial ' . $suffix,
            'price'        => 90,
            'service_time' => 45,
            'is_active'    => 1,
        ]);

        $customer = Customer::create([
            'company_id'    => $company->id,
            'first_name'    => 'Jane',
            'last_name'     => 'Doe ' . $suffix,
            'email'         => 'jane_' . $suffix . '_' . uniqid() . '@example.com',
            'primary_phone' => '555888' . rand(1000, 9999),
            'is_active'     => 1,
        ]);

        $pageSetting = BookingPageSetting::create([
            'company_id' => $company->id,
            'slug'       => 'salon-' . strtolower($suffix) . '-' . uniqid(),
            'page_title' => 'Review Salon ' . $suffix,
        ]);

        return compact('company', 'admin', 'staff', 'serviceA', 'serviceB', 'customer', 'pageSetting');
    }

    protected function createCompletedCandidateBooking(array $tenant, int $status = ServiceBooking::STATUS_BOOKED): ServiceBooking
    {
        $booking = ServiceBooking::create([
            'company_id'     => $tenant['company']->id,
            'invoice'        => 'INV-' . rand(10000, 99999),
            'user_id'        => $tenant['staff']->id,
            'service_id'     => $tenant['serviceA']->id,
            'customer_id'    => $tenant['customer']->id,
            'inventory_id'   => 0,
            'quantity'       => 1,
            'total_price'    => 150,
            'vat'            => 0,
            'amount_paid'    => 150,
            'amount_pending' => 0,
            'payment_status' => 'paid',
            'due_date'       => now()->format('Y-m-d'),
            'due_time'       => '14:00:00',
            'service_status' => $status,
        ]);

        BookingDetail::create([
            'booking_id' => $booking->id,
            'service_id' => $tenant['serviceA']->id,
        ]);
        BookingDetail::create([
            'booking_id' => $booking->id,
            'service_id' => $tenant['serviceB']->id,
        ]);

        return $booking;
    }

    public function test_theme_settings_toggle_updates_only_current_tenant(): void
    {
        $tenantA = $this->createTenant('TogA', 0);
        $tenantB = $this->createTenant('TogB', 0);

        $this->actingAs($tenantA['admin'])
            ->get(route('theme.settings'))
            ->assertStatus(200)
            ->assertSee('Email Review Link')
            ->assertSee('changeReviewEmailStatus');

        $this->actingAs($tenantA['admin'])
            ->get(route('settings.review_email_status', [
                'id'                      => $tenantB['company']->id, // spoofed cross-tenant ID should be ignored
                'review_email_permission' => 1,
            ]))
            ->assertStatus(200)
            ->assertJsonStructure(['success']);

        $this->assertEquals(1, DB::table('company_settings')->where('company_id', $tenantA['company']->id)->value('review_email_permission'));
        $this->assertEquals(0, DB::table('company_settings')->where('company_id', $tenantB['company']->id)->value('review_email_permission'));
    }

    public function test_completing_booking_queues_review_job_only_when_enabled(): void
    {
        Queue::fake();

        $enabledTenant  = $this->createTenant('QOn', 1);
        $disabledTenant = $this->createTenant('QOff', 0);

        $bookingOn  = $this->createCompletedCandidateBooking($enabledTenant, ServiceBooking::STATUS_BOOKED);
        $bookingOn2 = $this->createCompletedCandidateBooking($enabledTenant, ServiceBooking::STATUS_BOOKED);
        $bookingOff = $this->createCompletedCandidateBooking($disabledTenant, ServiceBooking::STATUS_BOOKED);

        // 1. Complete via POST /booking-status (direct completion)
        $this->actingAs($enabledTenant['admin'])
            ->postJson(route('service-bookings.booking_status'), [
                'id'             => $bookingOn->id,
                'service_status' => ServiceBooking::STATUS_COMPLETED,
            ])
            ->assertStatus(200);

        // 2. Complete via POST /change-booking-status (payment modal completion)
        $this->actingAs($enabledTenant['admin'])
            ->postJson(route('service-bookings.change_status'), [
                'invoice'        => $bookingOn2->id,
                'service_status' => ServiceBooking::STATUS_COMPLETED,
            ])
            ->assertStatus(200);

        // 3. Disabled tenant should NOT dispatch review job
        $this->actingAs($disabledTenant['admin'])
            ->postJson(route('service-bookings.booking_status'), [
                'id'             => $bookingOff->id,
                'service_status' => ServiceBooking::STATUS_COMPLETED,
            ])
            ->assertStatus(200);

        Queue::assertPushed(SendReviewRequestEmailJob::class, 2);
        Queue::assertPushed(SendReviewRequestEmailJob::class, function ($job) use ($bookingOn) {
            return $job->bookingId === $bookingOn->id;
        });
        Queue::assertPushed(SendReviewRequestEmailJob::class, function ($job) use ($bookingOn2) {
            return $job->bookingId === $bookingOn2->id;
        });
        Queue::assertNotPushed(SendReviewRequestEmailJob::class, function ($job) use ($bookingOff) {
            return $job->bookingId === $bookingOff->id;
        });
    }

    public function test_queued_job_sends_multi_tenant_review_link_email_once(): void
    {
        Mail::fake();

        $tenant  = $this->createTenant('JobMail', 1);
        $booking = $this->createCompletedCandidateBooking($tenant, ServiceBooking::STATUS_COMPLETED);

        $job = new SendReviewRequestEmailJob($booking->id, $tenant['company']->id);
        $job->handle();

        $booking->refresh();
        $this->assertNotEmpty($booking->review_token);
        $this->assertNotNull($booking->review_email_sent_at);

        $expectedUrl = route('public_review.show', [
            'slug'  => $tenant['pageSetting']->slug,
            'token' => $booking->review_token,
        ]);

        Mail::assertSent(ReviewRequestMailable::class, function ($mailable) use ($tenant, $expectedUrl) {
            return $mailable->hasTo($tenant['customer']->email)
                && ($mailable->reviewData['review_url'] ?? '') === $expectedUrl
                && ($mailable->reviewData['performer_name'] ?? '') === $tenant['staff']->name;
        });

        // Running job a second time without forceResend must not send duplicate email
        Mail::fake();
        (new SendReviewRequestEmailJob($booking->id, $tenant['company']->id))->handle();
        Mail::assertNothingSent();
    }

    public function test_public_review_enforces_tenant_isolation_and_saves_service_and_staff_ratings(): void
    {
        $tenantA = $this->createTenant('PubA', 1);
        $tenantB = $this->createTenant('PubB', 1);

        $bookingA = $this->createCompletedCandidateBooking($tenantA, ServiceBooking::STATUS_COMPLETED);
        $bookingA->update(['review_token' => 'token_a_' . uniqid()]);

        // Cross-tenant slug + token mismatch returns 404
        $this->get(route('public_review.show', [
            'slug'  => $tenantB['pageSetting']->slug,
            'token' => $bookingA->review_token,
        ]))->assertStatus(404);

        // Valid tenant GET renders form
        $this->get(route('public_review.show', [
            'slug'  => $tenantA['pageSetting']->slug,
            'token' => $bookingA->review_token,
        ]))
            ->assertStatus(200)
            ->assertSee($tenantA['staff']->name)
            ->assertSee($tenantA['serviceA']->name);

        // Configure custom field in builder first
        $blocks = ReviewFormSetting::defaultBlocks();
        $blocks[] = [
            'id'          => 'custom_ambiance',
            'type'        => 'custom_text',
            'label'       => 'Favorite moment?',
            'placeholder' => 'Tell us',
            'visible'     => true,
            'required'    => false,
            'is_custom'   => true,
            'options'     => [],
        ];
        ReviewFormSetting::getOrCreateForCompany($tenantA['company']->id)->update(['form_blocks' => $blocks]);

        // Submit review
        $this->post(route('public_review.submit', [
            'slug'  => $tenantA['pageSetting']->slug,
            'token' => $bookingA->review_token,
        ]), [
            'overall_rating'  => 5,
            'staff_rating'    => 4,
            'would_recommend' => '1',
            'comment'         => 'Amazing service from the team!',
            'service_ratings' => [
                $tenantA['serviceA']->id => 5,
                $tenantA['serviceB']->id => 4,
            ],
            'custom_fields' => [
                'custom_ambiance' => 'Super relaxing music',
            ],
        ])->assertRedirect(route('public_review.show', [
            'slug'  => $tenantA['pageSetting']->slug,
            'token' => $bookingA->review_token,
        ]));

        $this->assertDatabaseHas('service_reviews', [
            'company_id'      => $tenantA['company']->id,
            'booking_id'      => $bookingA->id,
            'user_id'         => $tenantA['staff']->id,
            'overall_rating'  => 5,
            'staff_rating'    => 4,
            'would_recommend' => 1,
        ]);

        $review = ServiceReview::where('booking_id', $bookingA->id)->firstOrFail();
        $this->assertSame('Super relaxing music', $review->custom_responses[0]['value'] ?? null);

        $this->assertDatabaseHas('service_review_items', [
            'service_review_id' => $review->id,
            'service_id'        => $tenantA['serviceA']->id,
            'user_id'           => $tenantA['staff']->id,
            'rating'            => 5,
        ]);
        $this->assertDatabaseHas('service_review_items', [
            'service_review_id' => $review->id,
            'service_id'        => $tenantA['serviceB']->id,
            'user_id'           => $tenantA['staff']->id,
            'rating'            => 4,
        ]);

        // Duplicate submission cannot overwrite or add a second review
        $this->post(route('public_review.submit', [
            'slug'  => $tenantA['pageSetting']->slug,
            'token' => $bookingA->review_token,
        ]), [
            'overall_rating' => 1,
        ])->assertRedirect();

        $this->assertSame(1, ServiceReview::where('booking_id', $bookingA->id)->count());
    }

    public function test_admin_can_reorder_builder_blocks_and_filter_reviews_by_service_and_staff(): void
    {
        $tenantA = $this->createTenant('AdmA', 1);
        $tenantB = $this->createTenant('AdmB', 1);

        // Save reordered blocks via Drag & Drop Builder
        $reordered = [
            ['id' => 'comment_box', 'type' => 'system_comment', 'label' => 'Your Story', 'placeholder' => 'Share', 'visible' => true, 'required' => false, 'is_custom' => false, 'options' => []],
            ['id' => 'overall_rating', 'type' => 'system_overall_rating', 'label' => 'Overall Score', 'placeholder' => '', 'visible' => true, 'required' => true, 'is_custom' => false, 'options' => []],
            ['id' => 'custom_q1', 'type' => 'custom_select', 'label' => 'Visit Source', 'placeholder' => 'Choose', 'visible' => true, 'required' => false, 'is_custom' => true, 'options' => ['Google', 'Instagram']],
        ];

        $this->actingAs($tenantA['admin'])
            ->postJson(route('review_builder.save'), [
                'section'     => 'builder',
                'blocks_json' => json_encode($reordered),
            ])
            ->assertStatus(200)
            ->assertJsonPath('blocks.0.id', 'comment_box')
            ->assertJsonPath('blocks.2.id', 'custom_q1');

        // Builder index, live preview & sidebar menu checks
        $this->actingAs($tenantA['admin'])->get(route('review_builder.index'))
            ->assertStatus(200)
            ->assertSee('Review Form Builder')
            ->assertSee('Customer Reviews');

        $this->actingAs($tenantA['admin'])->get(route('review_builder.preview'))
            ->assertStatus(200)
            ->assertSee('Your Story')
            ->assertSee('Visit Source');

        // Seed review in A and review in B to verify multi-tenant filtering
        $bookingA = $this->createCompletedCandidateBooking($tenantA, ServiceBooking::STATUS_COMPLETED);
        $bookingB = $this->createCompletedCandidateBooking($tenantB, ServiceBooking::STATUS_COMPLETED);

        $revA = ServiceReview::create([
            'company_id'     => $tenantA['company']->id,
            'booking_id'     => $bookingA->id,
            'customer_id'    => $tenantA['customer']->id,
            'user_id'        => $tenantA['staff']->id,
            'overall_rating' => 5,
            'staff_rating'   => 5,
            'comment'        => 'Tenant A unique feedback',
            'submitted_at'   => now(),
        ]);
        ServiceReviewItem::create([
            'company_id'        => $tenantA['company']->id,
            'service_review_id' => $revA->id,
            'service_id'        => $tenantA['serviceA']->id,
            'user_id'           => $tenantA['staff']->id,
            'rating'            => 5,
        ]);

        ServiceReview::create([
            'company_id'     => $tenantB['company']->id,
            'booking_id'     => $bookingB->id,
            'customer_id'    => $tenantB['customer']->id,
            'user_id'        => $tenantB['staff']->id,
            'overall_rating' => 2,
            'staff_rating'   => 2,
            'comment'        => 'Tenant B secret feedback',
            'submitted_at'   => now(),
        ]);

        // Filter by service_id and user_id as Tenant A Admin
        $this->actingAs($tenantA['admin'])
            ->get(route('service_reviews.index', [
                'service_id' => $tenantA['serviceA']->id,
                'user_id'    => $tenantA['staff']->id,
            ]))
            ->assertStatus(200)
            ->assertSee('Tenant A unique feedback')
            ->assertSee($tenantA['staff']->name)
            ->assertSee($tenantA['serviceA']->name)
            ->assertDontSee('Tenant B secret feedback');

        // Cross-tenant non-admin employee blocked
        $this->actingAs($tenantA['staff'])
            ->get(route('service_reviews.index'))
            ->assertStatus(403);
    }
}
