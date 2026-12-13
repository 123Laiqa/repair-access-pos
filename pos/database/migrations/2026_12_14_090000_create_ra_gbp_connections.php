<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SEO part B: one Google connection per shop (tokens encrypted with the app key) and send results on changes and posts.
// Additive only. Rollback drops the new table and columns; part A data is untouched.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_gbp_connections')) Schema::create('ra_gbp_connections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->text('refresh_token');                   // encrypted
            $t->text('access_token')->nullable();        // encrypted
            $t->timestamp('access_expires_at')->nullable();
            $t->string('status', 12)->default('active'); // active, revoked (Google refused the refresh token)
            $t->unsignedBigInteger('connected_by')->nullable();
            $t->timestamps();
        });
        if (Schema::hasTable('ra_gbp_profiles') && !Schema::hasColumn('ra_gbp_profiles', 'google_account')) {
            Schema::table('ra_gbp_profiles', fn (Blueprint $t) => $t->string('google_account', 60)->nullable());
        }
        foreach (['ra_gbp_changes', 'ra_gbp_posts'] as $table) {
            if (!Schema::hasTable($table) || Schema::hasColumn($table, 'google_sent_at')) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->timestamp('google_sent_at')->nullable();
                $t->string('google_error', 255)->nullable();
                if ($table === 'ra_gbp_posts') $t->string('google_name', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['ra_gbp_changes', 'ra_gbp_posts'] as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'google_sent_at')) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropColumn($table === 'ra_gbp_posts' ? ['google_sent_at', 'google_error', 'google_name'] : ['google_sent_at', 'google_error']);
            });
        }
        if (Schema::hasTable('ra_gbp_profiles') && Schema::hasColumn('ra_gbp_profiles', 'google_account')) {
            Schema::table('ra_gbp_profiles', fn (Blueprint $t) => $t->dropColumn('google_account'));
        }
        Schema::dropIfExists('ra_gbp_connections');
    }
};
