<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('payment_settings')) {
            Schema::create('payment_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->unique()->index();

                // Advance Payment Configuration
                $table->string('advance_payment_type', 20)->default('percentage'); // 'percentage', 'fixed', 'full'
                $table->decimal('advance_payment_value', 10, 2)->default(20.00); // 20% or $20.00
                $table->string('currency', 10)->default('USD');

                // Stripe Settings
                $table->boolean('is_stripe_enabled')->default(false);
                $table->string('stripe_mode', 20)->default('sandbox'); // 'sandbox', 'live'
                $table->text('stripe_publishable_key')->nullable();
                $table->text('stripe_secret_key')->nullable();
                $table->text('stripe_webhook_secret')->nullable();

                // PayPal Settings
                $table->boolean('is_paypal_enabled')->default(false);
                $table->string('paypal_mode', 20)->default('sandbox'); // 'sandbox', 'live'
                $table->text('paypal_client_id')->nullable();
                $table->text('paypal_client_secret')->nullable();
                $table->string('paypal_app_id')->nullable();

                $table->timestamps();

                $table->foreign('company_id')
                      ->references('id')
                      ->on('companies')
                      ->onDelete('cascade');
            });

            // Seed default payment_settings record for existing companies
            $companies = DB::table('companies')->select('id')->get();
            foreach ($companies as $comp) {
                DB::table('payment_settings')->insertOrIgnore([
                    'company_id'            => $comp->id,
                    'advance_payment_type'  => 'percentage',
                    'advance_payment_value' => 20.00,
                    'currency'              => 'USD',
                    'is_stripe_enabled'     => false,
                    'stripe_mode'           => 'sandbox',
                    'is_paypal_enabled'     => false,
                    'paypal_mode'           => 'sandbox',
                    'created_at'            => now(),
                    'updated_at'            => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_settings');
    }
};
