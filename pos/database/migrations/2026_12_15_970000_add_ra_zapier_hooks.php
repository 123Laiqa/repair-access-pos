<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Batch 13: webhooks that Zapier adds and removes itself, tied to the API key that added them. Additive. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_webhook_endpoints', function (Blueprint $t) {
            $t->string('managed_by', 20)->nullable();
            $t->unsignedBigInteger('api_client_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        DB::table('ra_webhook_endpoints')->where('managed_by', 'zapier')->pluck('id')->each(function ($id) {
            DB::table('ra_webhook_deliveries')->where('endpoint_id', $id)->delete();
            DB::table('ra_webhook_endpoints')->where('id', $id)->delete();
        });
        Schema::table('ra_webhook_endpoints', function (Blueprint $t) {
            $t->dropIndex(['api_client_id']);
            $t->dropColumn(['managed_by', 'api_client_id']);
        });
    }
};
