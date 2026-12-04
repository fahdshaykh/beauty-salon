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
            if (!Schema::hasColumn('service_bookings', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('in_progress_at');
            }
            if (!Schema::hasColumn('service_bookings', 'actual_duration_minutes')) {
                $table->unsignedInteger('actual_duration_minutes')->nullable()->after('completed_at');
            }
        });

        // Backfill existing Completed bookings with updated_at as finish time
        DB::table('service_bookings')
            ->where('service_status', 3)
            ->whereNull('completed_at')
            ->update([
                'completed_at' => DB::raw('COALESCE(updated_at, NOW())'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('service_bookings', 'actual_duration_minutes')) {
                $cols[] = 'actual_duration_minutes';
            }
            if (Schema::hasColumn('service_bookings', 'completed_at')) {
                $cols[] = 'completed_at';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
