<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A shop's own "Go live": which files were saved before its main domain was connected, so the old website can be put back. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_website_lives')) Schema::create('ra_website_lives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('domain', 190);
            $t->string('host', 190);
            $t->string('cpanel_user', 40);
            $t->string('folder', 255);
            $t->string('backup_path', 255);
            $t->unsignedBigInteger('frontend_site_id');
            $t->string('status', 20); // started, saved, live, rolled_back, restored, needs_help
            $t->text('saved');
            $t->text('added');
            $t->string('message', 300)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('live_at')->nullable();
            $t->timestamps();
        });
        if (Schema::hasTable('ra_theme_sites') && !Schema::hasColumn('ra_theme_sites', 'live_branding')) {
            Schema::table('ra_theme_sites', fn (Blueprint $t) => $t->text('live_branding')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_theme_sites', 'live_branding')) Schema::table('ra_theme_sites', fn (Blueprint $t) => $t->dropColumn('live_branding'));
        Schema::dropIfExists('ra_website_lives');
    }
};
