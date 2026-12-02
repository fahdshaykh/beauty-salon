<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'crm_source')) {
                $table->string('crm_source', 30)->nullable()->after('referred_by');
            }
        });

        // Widen first_name and last_name so CRM-synced contacts do not truncate at 20 chars
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE customers MODIFY first_name VARCHAR(100) NULL');
            DB::statement('ALTER TABLE customers MODIFY last_name VARCHAR(100) NULL');
        }

        Schema::table('customers', function (Blueprint $table) {
            $sm = Schema::getConnection()->getSchemaBuilder();
            $indexes = collect($sm->getIndexes('customers'))->pluck('name')->all();

            if (!in_array('customers_company_crm_source_idx', $indexes, true)) {
                $table->index(['company_id', 'crm_source', 'is_deleted'], 'customers_company_crm_source_idx');
            }
            if (!in_array('customers_company_email_idx', $indexes, true)) {
                $table->index(['company_id', 'email'], 'customers_company_email_idx');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $sm = Schema::getConnection()->getSchemaBuilder();
            $indexes = collect($sm->getIndexes('customers'))->pluck('name')->all();

            if (in_array('customers_company_crm_source_idx', $indexes, true)) {
                $table->dropIndex('customers_company_crm_source_idx');
            }
            if (in_array('customers_company_email_idx', $indexes, true)) {
                $table->dropIndex('customers_company_email_idx');
            }
            if (Schema::hasColumn('customers', 'crm_source')) {
                $table->dropColumn('crm_source');
            }
        });
    }
};
