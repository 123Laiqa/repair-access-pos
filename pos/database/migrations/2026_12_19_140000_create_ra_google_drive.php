<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Google Drive and Sheets connector (19 Dec). New tables only.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_google_drive_connections')) {
            Schema::create('ra_google_drive_connections', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id')->unique();
                $t->string('account_email', 190)->nullable();
                $t->text('refresh_token_encrypted');
                $t->text('access_token_encrypted')->nullable();
                $t->timestamp('access_expires_at')->nullable();
                $t->string('folder_name', 100);
                $t->string('folder_id', 120)->nullable();
                $t->json('sheets')->nullable();          // area => spreadsheet id
                $t->json('seen')->nullable();            // area => Drive modifiedTime last read
                $t->timestamp('last_sync_at')->nullable();
                $t->string('last_error', 255)->nullable();
                $t->unsignedBigInteger('connected_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_google_drive_changes')) {
            Schema::create('ra_google_drive_changes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->string('area', 12);                 // prices, products, stock
                $t->string('ref', 40);                  // row id in the POS
                $t->string('label', 255);
                $t->string('field', 20);
                $t->string('old_value', 40)->nullable();
                $t->string('new_value', 40)->nullable();
                $t->string('status', 12);               // applied, rejected, held, approved, dismissed, stale
                $t->string('reason', 255)->nullable();
                $t->string('sheet_account', 190)->nullable();
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->timestamps();
                $t->index(['ra_shop_id', 'status']);
                $t->index(['ra_shop_id', 'area', 'ref', 'field']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_google_drive_changes');
        Schema::dropIfExists('ra_google_drive_connections');
    }
};
