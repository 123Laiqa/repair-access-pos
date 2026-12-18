<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Calendars: Microsoft 365 as a second provider (RA_MICROSOFT_CALENDAR) and two-way read-back (RA_CALENDAR_TWO_WAY):
// busy times from the calendar block booking slots, and bookings moved in the calendar are flagged for staff.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_google_calendar_links') && !Schema::hasColumn('ra_google_calendar_links', 'provider')) {
            Schema::table('ra_google_calendar_links', function (Blueprint $t) {
                $t->string('provider', 10)->default('google');
                $t->boolean('read_back')->default(false);
                $t->timestamp('read_at')->nullable();
            });
        }
        if (Schema::hasTable('ra_google_calendar_events') && !Schema::hasColumn('ra_google_calendar_events', 'calendar_start')) {
            Schema::table('ra_google_calendar_events', function (Blueprint $t) {
                $t->timestamp('calendar_start')->nullable();
                $t->timestamp('moved_in_calendar_at')->nullable();
            });
        }
        if (!Schema::hasTable('ra_calendar_busy')) Schema::create('ra_calendar_busy', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_google_calendar_link_id');
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('external_id', 255);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->timestamps();
            $t->unique(['ra_google_calendar_link_id', 'external_id'], 'ra_cal_busy_unique');
            $t->index(['ra_branch_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_calendar_busy');
        if (Schema::hasColumn('ra_google_calendar_events', 'calendar_start')) Schema::table('ra_google_calendar_events', fn (Blueprint $t) => $t->dropColumn(['calendar_start', 'moved_in_calendar_at']));
        if (Schema::hasColumn('ra_google_calendar_links', 'provider')) Schema::table('ra_google_calendar_links', fn (Blueprint $t) => $t->dropColumn(['provider', 'read_back', 'read_at']));
    }
};
