<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('crm_integrations')) {
            Schema::create('crm_integrations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->string('provider', 30); // e.g., 'ghl', 'zoho'
                $table->boolean('is_connected')->default(false);
                $table->boolean('sync_enabled')->default(false);
                $table->string('external_location_id', 100)->nullable()->index();
                $table->string('external_location_name', 255)->nullable();
                $table->json('external_location_meta')->nullable();
                $table->text('credentials')->nullable(); // encrypted:array JSON
                $table->string('webhook_token', 80)->unique();
                $table->json('sync_rules')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'provider'], 'crm_int_company_provider_unique');
                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('crm_contact_mappings')) {
            Schema::create('crm_contact_mappings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->string('provider', 30);
                $table->string('external_location_id', 100)->nullable();
                $table->string('external_contact_id', 100);
                $table->unsignedInteger('customer_id');
                $table->string('last_opportunity_id', 100)->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'provider', 'external_contact_id'], 'crm_map_company_provider_contact_unique');
                $table->index(['customer_id', 'provider'], 'crm_map_customer_provider_idx');

                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
                $table->foreign('customer_id')
                    ->references('id')
                    ->on('customers')
                    ->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('crm_sync_logs')) {
            Schema::create('crm_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('crm_integration_id')->nullable();
                $table->string('provider', 30);
                $table->string('external_location_id', 100)->nullable();
                $table->string('external_contact_id', 100)->nullable();
                $table->string('external_contact_name', 255)->nullable();
                $table->string('external_opportunity_id', 100)->nullable();
                $table->unsignedInteger('customer_id')->nullable();
                $table->string('matched_condition', 255)->nullable();
                $table->string('status', 20)->default('pending'); // success, failed, skipped
                $table->text('error_message')->nullable();
                $table->json('payload')->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'provider', 'created_at'], 'crm_logs_company_provider_created_idx');
                $table->index(['company_id', 'external_opportunity_id'], 'crm_logs_company_opp_idx');

                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
                $table->foreign('crm_integration_id')
                    ->references('id')
                    ->on('crm_integrations')
                    ->onDelete('set null');
                $table->foreign('customer_id')
                    ->references('id')
                    ->on('customers')
                    ->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crm_sync_logs');
        Schema::dropIfExists('crm_contact_mappings');
        Schema::dropIfExists('crm_integrations');
    }
};
