<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 0427 / 0438: central stock drafts (no shop), applied to chosen branches after an exact-preview confirmation. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_stock_drafts')) {
            Schema::create('ra_stock_drafts', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->string('source', 20);
                $t->string('source_name', 200)->nullable();
                $t->string('source_ref', 200)->nullable();
                $t->char('content_hash', 64)->unique();
                $t->longText('rows');
                $t->unsignedInteger('row_count');
                $t->boolean('has_branch_column')->default(false);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_stock_draft_applications')) {
            Schema::create('ra_stock_draft_applications', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->foreignId('draft_id')->constrained('ra_stock_drafts')->cascadeOnDelete();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
                $t->json('branch_ids');
                $t->char('preview_fingerprint', 64);
                $t->longText('receipt')->nullable();
                $t->unsignedInteger('changed_count')->default(0);
                $t->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->unique(['draft_id', 'ra_shop_id', 'preview_fingerprint'], 'ra_sda_once');
            });
        }
        if (!Schema::hasTable('ra_stock_draft_scopes')) {
            // The same rows applied once per branch: a renamed or re-uploaded copy is refused.
            Schema::create('ra_stock_draft_scopes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
                $t->foreignId('ra_branch_id')->constrained('ra_branches')->cascadeOnDelete();
                $t->char('rows_hash', 64);
                $t->uuid('application_id');
                $t->timestamp('created_at')->nullable();
                $t->unique(['ra_shop_id', 'ra_branch_id', 'rows_hash'], 'ra_sds_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stock_draft_scopes');
        Schema::dropIfExists('ra_stock_draft_applications');
        Schema::dropIfExists('ra_stock_drafts');
    }
};
