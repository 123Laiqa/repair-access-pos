<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SEO A3c: customer photos and videos with recorded consent and owner moderation, the Google review link,
// and monthly profile snapshots. Files stay on the private disk; nothing is sent to Google.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_seo_media')) Schema::create('ra_seo_media', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('kind', 6);                         // photo, video
            $t->string('path', 255)->nullable();           // null once withdrawn or rejected
            $t->string('mime', 40);
            $t->unsignedInteger('bytes');
            $t->string('caption', 200)->nullable();
            $t->string('customer_name', 120)->nullable();
            $t->string('consent_version', 10);
            $t->text('consent_text');
            $t->unsignedBigInteger('consent_recorded_by');
            $t->timestamp('consent_at');
            $t->string('status', 12)->default('pending');  // pending, approved, rejected, withdrawn
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->string('google_state', 16)->default('not_connected');
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        if (!Schema::hasTable('ra_gbp_monthly')) Schema::create('ra_gbp_monthly', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('month', 7);                        // YYYY-MM
            $t->unsignedTinyInteger('score');
            $t->json('metrics');                           // POS activity now; Google performance from part B
            $t->timestamps();
            $t->unique(['ra_branch_id', 'month']);
        });
        if (Schema::hasTable('ra_gbp_profiles') && !Schema::hasColumn('ra_gbp_profiles', 'place_id')) {
            Schema::table('ra_gbp_profiles', fn (Blueprint $t) => $t->string('place_id', 200)->nullable()->after('google_location'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_gbp_profiles', 'place_id')) Schema::table('ra_gbp_profiles', fn (Blueprint $t) => $t->dropColumn('place_id'));
        Schema::dropIfExists('ra_gbp_monthly');
        Schema::dropIfExists('ra_seo_media');
    }
};
