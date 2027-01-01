<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_marketing_connections', function (Blueprint $t) {
            // Null preserves legacy connection header behaviour.
            $t->string('ads_auth_context', 20)->nullable();
        });
        Schema::create('ra_ads_agency_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('customer_id', 10);
            $t->unsignedBigInteger('requested_by');
            $t->string('status', 20)->default('pending');
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('ra_ads_agency_requests');
        Schema::table('ra_marketing_connections', fn (Blueprint $t) => $t->dropColumn('ads_auth_context'));
    }
};
