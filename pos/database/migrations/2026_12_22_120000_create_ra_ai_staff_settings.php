<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Switch and token fingerprint for the read-only job status lookup used by the staff helper. Additive only; off until a Super Admin turns it on.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_ai_staff_settings')) return;
        Schema::create('ra_ai_staff_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('job_status_on')->default(false);
            $t->char('token_sha256', 64)->nullable();        // never the token itself
            $t->dateTime('last_used_at')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_ai_staff_settings');
    }
};
