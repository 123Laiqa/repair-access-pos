<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the office CRM was last told about each shop's logins: a fingerprint, never the list itself. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_crm_login_sends', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary(); // no foreign key: a deleted shop's logins must still be taken out of the CRM
            $t->string('fingerprint', 64)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->string('last_error', 60)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('ra_crm_login_sends'); }
};
