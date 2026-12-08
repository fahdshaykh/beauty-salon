<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_booking_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('service_booking_id')->nullable()->index();
            $table->string('invoice', 100)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('actor_name', 150)->nullable();
            $table->string('action', 60)->index();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at'], 'sba_company_created_idx');
            $table->index(['company_id', 'action'], 'sba_company_action_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_booking_activities');
    }
};
