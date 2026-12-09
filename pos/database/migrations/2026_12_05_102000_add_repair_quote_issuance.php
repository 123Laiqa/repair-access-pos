<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_repair_quote_issue_requests')) {
            Schema::create('ra_repair_quote_issue_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->uuid('request_key');
                $table->char('request_sha256', 64);
                $table->unsignedBigInteger('ra_repair_id');
                $table->unsignedBigInteger('ra_customer_id');
                $table->unsignedBigInteger('ra_repair_quote_version_id')->nullable()->unique('ra_quote_issue_version_unique');
                $table->unsignedBigInteger('dispatch_id')->nullable()->unique('ra_quote_issue_dispatch_unique');
                $table->timestamps();
                $table->unique(['ra_shop_id','request_key'], 'ra_quote_issue_shop_request_unique');
            });
        }
        if (!Schema::hasColumn('ra_website_receipt_preferences', 'issue_on_save')) {
            Schema::table('ra_website_receipt_preferences', function (Blueprint $table) {
                $table->boolean('issue_on_save')->default(false);
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Quote issuance history is retained. Disable the shop setting to pause future issues.');
    }
};
