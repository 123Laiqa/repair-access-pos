<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_website_widgets')) Schema::create('ra_website_widgets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('public_key', 32)->unique();
            $t->string('name', 80);
            $t->json('allowed_origins');
            $t->foreignId('ra_branch_id')->nullable()->constrained('ra_branches')->nullOnDelete();
            $t->boolean('booking_enabled')->default(true);
            $t->boolean('tracker_enabled')->default(true);
            $t->string('accent', 7)->default('#1849a9');
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['ra_shop_id', 'active']);
        });
        if (!Schema::hasColumn('ra_public_repair_requests', 'ra_website_widget_id')) Schema::table('ra_public_repair_requests', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_website_widget_id')->nullable()->index();
        });
        if (!Schema::hasTable('ra_appointment_settings')) Schema::create('ra_appointment_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->boolean('reminders_enabled')->default(false);
            $t->unsignedSmallInteger('reminder_hours')->default(24);
            $t->timestamp('reminders_enabled_at')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_branch_booking_limits')) Schema::create('ra_branch_booking_limits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->unique()->constrained('ra_branches');
            $t->unsignedSmallInteger('daily_cap')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_branch_blocked_dates')) Schema::create('ra_branch_blocked_dates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->date('blocked_on');
            $t->string('reason', 120)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['ra_branch_id', 'blocked_on']);
        });
        if (!Schema::hasTable('ra_appointment_reminders')) Schema::create('ra_appointment_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_public_repair_request_id');
            $t->timestamp('appointment_at');
            $t->string('channel', 10)->default('email');
            $t->string('status', 12)->default('sending');
            $t->string('error', 200)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_public_repair_request_id', 'appointment_at', 'channel'], 'ra_appt_reminder_unique');
        });
    }

    public function down(): void
    {
        foreach (['ra_appointment_reminders', 'ra_branch_blocked_dates', 'ra_branch_booking_limits', 'ra_appointment_settings', 'ra_website_widgets'] as $t) Schema::dropIfExists($t);
        if (Schema::hasColumn('ra_public_repair_requests', 'ra_website_widget_id')) Schema::table('ra_public_repair_requests', function (Blueprint $t) {
            $t->dropIndex(['ra_website_widget_id']);
            $t->dropColumn('ra_website_widget_id');
        });
    }
};
