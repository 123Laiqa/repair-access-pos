<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_crm_super_admin_handoffs', function (Blueprint $t) {
            $t->id();
            $t->char('nonce', 64)->unique();
            $t->char('token_hash', 64)->unique();
            $t->char('binding', 64);
            $t->unsignedBigInteger('crm_owner_id');
            $t->unsignedBigInteger('pos_owner_id');
            $t->string('destination', 40);
            $t->string('target_path', 100);
            $t->unsignedBigInteger('expires_at')->index();
            $t->unsignedBigInteger('consumed_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_crm_super_admin_handoffs');
    }
};
