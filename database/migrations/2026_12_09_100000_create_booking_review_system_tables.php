<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('company_settings') && !Schema::hasColumn('company_settings', 'review_email_permission')) {
            Schema::table('company_settings', function (Blueprint $table) {
                $table->boolean('review_email_permission')->default(false)->after('complete_booking_email_permission');
            });
        }

        if (Schema::hasTable('service_bookings')) {
            Schema::table('service_bookings', function (Blueprint $table) {
                if (!Schema::hasColumn('service_bookings', 'review_token')) {
                    $table->string('review_token', 64)->nullable()->unique()->after('service_status');
                }
                if (!Schema::hasColumn('service_bookings', 'review_email_sent_at')) {
                    $table->timestamp('review_email_sent_at')->nullable()->after('review_token');
                }
            });
        }

        if (!Schema::hasTable('review_form_settings')) {
            Schema::create('review_form_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->unique();
                $table->boolean('is_active')->default(true);
                $table->string('page_title', 255)->nullable();
                $table->string('subtitle', 500)->nullable();
                $table->string('thank_you_title', 255)->nullable();
                $table->text('thank_you_message')->nullable();
                $table->string('primary_color', 20)->default('#4b49ac');
                $table->string('secondary_color', 20)->default('#7978e9');
                $table->boolean('show_company_logo')->default(true);
                $table->boolean('show_booking_summary')->default(true);
                $table->json('form_blocks')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('service_reviews')) {
            Schema::create('service_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('booking_id')->unique();
                $table->unsignedBigInteger('customer_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedTinyInteger('overall_rating');
                $table->unsignedTinyInteger('staff_rating')->nullable();
                $table->boolean('would_recommend')->nullable();
                $table->text('comment')->nullable();
                $table->json('custom_responses')->nullable();
                $table->boolean('is_published')->default(true);
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'submitted_at'], 'sr_company_submitted_idx');
                $table->index(['company_id', 'user_id'], 'sr_company_user_idx');
                $table->foreign('booking_id')->references('id')->on('service_bookings')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('service_review_items')) {
            Schema::create('service_review_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('service_review_id')->index();
                $table->unsignedBigInteger('service_id')->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedTinyInteger('rating');
                $table->timestamps();

                $table->foreign('service_review_id')->references('id')->on('service_reviews')->onDelete('cascade');
                $table->index(['company_id', 'service_id'], 'sri_company_service_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_review_items');
        Schema::dropIfExists('service_reviews');
        Schema::dropIfExists('review_form_settings');

        if (Schema::hasTable('service_bookings')) {
            Schema::table('service_bookings', function (Blueprint $table) {
                if (Schema::hasColumn('service_bookings', 'review_email_sent_at')) {
                    $table->dropColumn('review_email_sent_at');
                }
                if (Schema::hasColumn('service_bookings', 'review_token')) {
                    $table->dropUnique(['review_token']);
                    $table->dropColumn('review_token');
                }
            });
        }

        if (Schema::hasTable('company_settings') && Schema::hasColumn('company_settings', 'review_email_permission')) {
            Schema::table('company_settings', function (Blueprint $table) {
                $table->dropColumn('review_email_permission');
            });
        }
    }
};
