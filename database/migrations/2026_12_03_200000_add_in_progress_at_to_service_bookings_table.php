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
            if (!Schema::hasColumn('service_bookings', 'in_progress_at')) {
                $table->timestamp('in_progress_at')->nullable()->after('service_status');
            }
        });

        // Backfill currently In-Progress bookings so delay tracking has a baseline start time
        DB::table('service_bookings')
            ->where('service_status', 2)
            ->whereNull('in_progress_at')
            ->update([
                'in_progress_at' => DB::raw('COALESCE(updated_at, NOW())'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            if (Schema::hasColumn('service_bookings', 'in_progress_at')) {
                $table->dropColumn('in_progress_at');
            }
        });
    }
};
