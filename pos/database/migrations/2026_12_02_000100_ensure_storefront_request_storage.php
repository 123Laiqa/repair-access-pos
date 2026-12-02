<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $name = 'ra_storefront_requests';
        if (Schema::hasTable($name)) {
            $required = ['id','ra_shop_id','ra_branch_id','request_key','fingerprint','reference','kind','status',
                'customer_name','customer_email','customer_phone','total_pence','details','email_state','email_sent_at',
                'reviewed_by','created_at','updated_at'];
            $missing = array_diff($required, Schema::getColumnListing($name));
            if ($missing || !Schema::hasIndex($name, ['ra_shop_id','request_key'], 'unique')
                || !(Schema::hasIndex($name, ['reference'], 'unique') || Schema::hasIndex($name, ['ra_shop_id','reference'], 'unique'))) {
                throw new RuntimeException('Existing storefront request table needs schema review before this update. Missing fields: '
                    .implode(', ', $missing).'. Verify unique shop/request key and reference indexes.');
            }
            return;
        }
        Schema::create($name, function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->uuid('request_key');
            $t->char('fingerprint', 64);
            $t->string('reference', 32)->unique();
            $t->string('kind', 12);
            $t->string('status', 32)->default('pending');
            $t->string('customer_name', 160);
            $t->string('customer_email', 200);
            $t->string('customer_phone', 32);
            $t->unsignedBigInteger('total_pence')->default(0);
            $t->json('details');
            $t->string('email_state', 24)->default('pending');
            $t->timestamp('email_sent_at')->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id','request_key'], 'ra_storefront_shop_request_unique');
            $t->index(['ra_shop_id','ra_branch_id','created_at'], 'ra_storefront_branch_created');
            $t->index(['ra_shop_id','customer_email'], 'ra_storefront_customer_email');
        });
    }

    public function down(): void
    {
        // The table can predate this migration and holds historic retail records.
    }
};
