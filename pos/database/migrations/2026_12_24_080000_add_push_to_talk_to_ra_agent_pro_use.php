<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Push to talk has its own limit, so its seconds are counted apart from live calls. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_agent_pro_use', 'ptt_seconds')) Schema::table('ra_agent_pro_use', fn (Blueprint $t) => $t->unsignedInteger('ptt_seconds')->default(0)->after('voice_seconds'));
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_agent_pro_use', 'ptt_seconds')) Schema::table('ra_agent_pro_use', fn (Blueprint $t) => $t->dropColumn('ptt_seconds'));
    }
};
