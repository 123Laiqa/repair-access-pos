<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Browser assist: a separate permission for sharing the whole screen (view only). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_browser_assist_sessions') && !Schema::hasColumn('ra_browser_assist_sessions', 'screen_allowed_at')) {
            Schema::table('ra_browser_assist_sessions', fn (Blueprint $t) => $t->dateTime('screen_allowed_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_browser_assist_sessions', 'screen_allowed_at')) Schema::table('ra_browser_assist_sessions', fn (Blueprint $t) => $t->dropColumn('screen_allowed_at'));
    }
};
