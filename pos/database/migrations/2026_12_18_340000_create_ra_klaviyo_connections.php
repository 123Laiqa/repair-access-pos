<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Klaviyo list sync for newsletter subscribers (RA_KLAVIYO), each shop's own private API key.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_klaviyo_connections')) Schema::create('ra_klaviyo_connections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->text('api_key_encrypted');
            $t->string('list_id', 20);
            $t->string('list_name', 120)->nullable();
            $t->boolean('active')->default(false);
            $t->timestamp('last_run_at')->nullable();
            $t->timestamp('pulled_until')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        if (Schema::hasTable('ra_newsletter_subscribers') && !Schema::hasColumn('ra_newsletter_subscribers', 'klaviyo_status')) {
            Schema::table('ra_newsletter_subscribers', function (Blueprint $t) {
                $t->string('klaviyo_status', 20)->nullable();
                $t->timestamp('klaviyo_synced_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_newsletter_subscribers', 'klaviyo_status')) {
            Schema::table('ra_newsletter_subscribers', fn (Blueprint $t) => $t->dropColumn(['klaviyo_status', 'klaviyo_synced_at']));
        }
        Schema::dropIfExists('ra_klaviyo_connections');
    }
};
