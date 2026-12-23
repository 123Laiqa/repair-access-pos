<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Drafts of designed emails keep their formatting (encrypted, like the plain body).
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_business_email_drafts') && !Schema::hasColumn('ra_business_email_drafts', 'body_html')) {
            Schema::table('ra_business_email_drafts', fn (Blueprint $t) => $t->longText('body_html')->nullable()->after('body'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_business_email_drafts', 'body_html')) {
            Schema::table('ra_business_email_drafts', fn (Blueprint $t) => $t->dropColumn('body_html'));
        }
    }
};
