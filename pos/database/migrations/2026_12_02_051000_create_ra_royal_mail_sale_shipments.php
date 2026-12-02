<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_royal_mail_sale_shipments', function (Blueprint $t) {
            $t->foreignId('ra_sale_id')->primary()->constrained('ra_sales');
            $t->string('reference', 40)->unique();
            $t->string('status', 20);
            $t->string('account', 50);
            $t->string('service_code', 10);
            $t->foreignId('submitted_by')->constrained('users');
            $t->unsignedBigInteger('provider_order_id')->nullable();
            $t->string('tracking_number', 100)->nullable();
            $t->timestamp('provider_shipped_at')->nullable();
            $t->string('last_issue', 255)->nullable();
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('ra_royal_mail_sale_shipments'); }
};
