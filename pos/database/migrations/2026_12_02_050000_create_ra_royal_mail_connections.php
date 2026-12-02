<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_royal_mail_connections', function (Blueprint $table) {
            $table->foreignId('ra_shop_id')->primary()->constrained('ra_shops');
            $table->text('encrypted_key');
            $table->json('services');
            $table->timestamp('last_verified_at');
        });
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'royal-mail']);
    }

    public function down(): void
    {
        DB::table('ra_feature_preferences')->where('feature', 'royal-mail')->delete();
        DB::table('ra_feature_entitlements')->where('feature', 'royal-mail')->delete();
        Schema::dropIfExists('ra_royal_mail_connections');
    }
};
