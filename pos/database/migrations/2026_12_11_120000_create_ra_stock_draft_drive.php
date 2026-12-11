<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 0733 / 0753: read-only Drive inbox for stock drafts. One encrypted key, one log row per file revision. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_stock_draft_drive')) {
            Schema::create('ra_stock_draft_drive', function (Blueprint $t) {
                $t->id();
                $t->text('credentials_encrypted')->nullable();
                $t->string('client_email', 200)->nullable();
                $t->timestamp('last_checked_at')->nullable();
                $t->string('last_result', 300)->nullable();
                $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_stock_draft_intake')) {
            Schema::create('ra_stock_draft_intake', function (Blueprint $t) {
                $t->id();
                $t->string('folder_id', 200);
                $t->string('file_id', 200);
                $t->string('revision', 100);
                $t->string('file_name', 255);
                $t->string('status', 20);
                $t->foreignId('draft_id')->nullable()->constrained('ra_stock_drafts')->nullOnDelete();
                $t->string('message', 500)->nullable();
                $t->json('issues')->nullable();
                $t->timestamp('file_modified_at')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['file_id', 'revision'], 'ra_sdi_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stock_draft_intake');
        Schema::dropIfExists('ra_stock_draft_drive');
    }
};
