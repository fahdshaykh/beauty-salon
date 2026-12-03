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
        Schema::table('service_bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('service_bookings', 'is_online_booking')) {
                $table->boolean('is_online_booking')->default(false)->after('service_status');
            }
        });

        // Normalize legacy online booking statuses (0, 5, 6) into service_status = 1 + is_online_booking = 1
        DB::table('service_bookings')
            ->whereIn('service_status', [0, 5, 6])
            ->update([
                'is_online_booking' => 1,
                'service_status'    => 1,
            ]);

        Schema::table('service_bookings', function (Blueprint $table) {
            $indexes = collect(Schema::getConnection()->getSchemaBuilder()->getIndexes('service_bookings'))
                ->pluck('name')
                ->all();

            if (!in_array('service_bookings_company_online_status_idx', $indexes, true)) {
                $table->index(['company_id', 'is_online_booking', 'service_status'], 'service_bookings_company_online_status_idx');
            }
            if (!in_array('service_bookings_company_online_due_idx', $indexes, true)) {
                $table->index(['company_id', 'is_online_booking', 'due_date'], 'service_bookings_company_online_due_idx');
            }
            if (!in_array('service_bookings_company_created_idx', $indexes, true)) {
                $table->index(['company_id', 'created_at'], 'service_bookings_company_created_idx');
            }
        });

        if (Schema::hasTable('booking_details')) {
            Schema::table('booking_details', function (Blueprint $table) {
                $indexes = collect(Schema::getConnection()->getSchemaBuilder()->getIndexes('booking_details'))
                    ->pluck('name')
                    ->all();

                if (!in_array('booking_details_booking_service_idx', $indexes, true)) {
                    $table->index(['booking_id', 'service_id'], 'booking_details_booking_service_idx');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('booking_details')) {
            Schema::table('booking_details', function (Blueprint $table) {
                $indexes = collect(Schema::getConnection()->getSchemaBuilder()->getIndexes('booking_details'))
                    ->pluck('name')
                    ->all();

                if (in_array('booking_details_booking_service_idx', $indexes, true)) {
                    $table->dropIndex('booking_details_booking_service_idx');
                }
            });
        }

        Schema::table('service_bookings', function (Blueprint $table) {
            $indexes = collect(Schema::getConnection()->getSchemaBuilder()->getIndexes('service_bookings'))
                ->pluck('name')
                ->all();

            if (in_array('service_bookings_company_online_status_idx', $indexes, true)) {
                $table->dropIndex('service_bookings_company_online_status_idx');
            }
            if (in_array('service_bookings_company_online_due_idx', $indexes, true)) {
                $table->dropIndex('service_bookings_company_online_due_idx');
            }
            if (in_array('service_bookings_company_created_idx', $indexes, true)) {
                $table->dropIndex('service_bookings_company_created_idx');
            }

            if (Schema::hasColumn('service_bookings', 'is_online_booking')) {
                $table->dropColumn('is_online_booking');
            }
        });
    }
};
