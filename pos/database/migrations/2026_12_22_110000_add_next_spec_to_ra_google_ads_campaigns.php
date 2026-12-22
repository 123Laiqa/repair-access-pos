<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// New wording waiting for the owner's approval, kept apart from what is already at Google. Additive only.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_google_ads_campaigns', 'next_spec')) Schema::table('ra_google_ads_campaigns', fn (Blueprint $t) => $t->longText('next_spec')->nullable()->after('spec'));
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_google_ads_campaigns', 'next_spec')) Schema::table('ra_google_ads_campaigns', fn (Blueprint $t) => $t->dropColumn('next_spec'));
    }
};
