<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_repair_packaging', function (Blueprint $t) {
            $t->foreignId('ra_repair_id')->primary()->constrained('ra_repairs');
            $t->string('package_type', 24);
            $t->text('postal_address');
            $t->string('status', 16)->index();
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('packed_by')->nullable()->constrained('users');
            $t->foreignId('dispatched_by')->nullable()->constrained('users');
            $t->timestamp('packed_at')->nullable();
            $t->timestamp('dispatched_at')->nullable();
            $t->string('posting_reference', 100)->nullable();
            $t->timestamps();
        });
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id'=>1, 'feature'=>'repair-packaging']);
    }

    public function down(): void
    {
        DB::table('ra_feature_preferences')->where('feature', 'repair-packaging')->delete();
        DB::table('ra_feature_entitlements')->where('feature', 'repair-packaging')->delete();
        Schema::dropIfExists('ra_repair_packaging');
    }
};
