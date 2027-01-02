<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The day a shop's own two weeks with Eva started (RA_EVA_SHOP_TRIAL). Empty until the named login first signs in. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_agent_shops') && !Schema::hasColumn('ra_agent_shops', 'own_from')) Schema::table('ra_agent_shops', fn (Blueprint $t) => $t->date('own_from')->nullable());
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_agent_shops') && Schema::hasColumn('ra_agent_shops', 'own_from')) Schema::table('ra_agent_shops', fn (Blueprint $t) => $t->dropColumn('own_from'));
    }
};
