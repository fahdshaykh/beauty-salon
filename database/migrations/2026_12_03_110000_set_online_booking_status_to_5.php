<?php

use App\ServiceBooking;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('service_bookings')
            ->whereIn('service_status', [0, 6])
            ->update(['service_status' => ServiceBooking::STATUS_ONLINE_BOOKING]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('service_bookings')
            ->where('service_status', ServiceBooking::STATUS_ONLINE_BOOKING)
            ->update(['service_status' => 6]);
    }
};
