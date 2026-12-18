<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trustpilot (RA_TRUSTPILOT): the shop's own Trustpilot invitation address, copied on email review requests.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_review_settings') && !Schema::hasColumn('ra_review_settings', 'trustpilot_bcc')) {
            Schema::table('ra_review_settings', fn (Blueprint $t) => $t->string('trustpilot_bcc', 191)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_review_settings', 'trustpilot_bcc')) Schema::table('ra_review_settings', fn (Blueprint $t) => $t->dropColumn('trustpilot_bcc'));
    }
};
