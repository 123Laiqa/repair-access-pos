<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Page help: what our staff asked to do on a shop's page, the owner's answer, and any standing "Always allow". */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_page_help_requests')) {
            Schema::create('ra_page_help_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->string('place', 20); // facebook | instagram | tiktok | gbp
                $t->string('account_ref', 160); // the account this was asked for; a different one needs a new Yes
                $t->string('job', 20);
                $t->text('words'); // the exact post, or what will be done
                $t->unsignedBigInteger('ra_design_job_id')->nullable();
                $t->unsignedBigInteger('ra_branch_id')->nullable();
                $t->string('status', 20)->default('pending'); // pending | approved | declined | withdrawn | stopped | done
                $t->string('request_key', 64)->unique();
                $t->unsignedBigInteger('asked_by');
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->string('decided_via', 10)->nullable(); // pos | app | always
                $t->timestamp('decided_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->unsignedBigInteger('ra_social_post_id')->nullable();
                $t->unsignedBigInteger('done_by')->nullable();
                $t->timestamp('done_at')->nullable();
                $t->text('done_note')->nullable();
                $t->timestamps();
                $t->index(['ra_shop_id', 'status']);
            });
        }
        if (!Schema::hasTable('ra_page_help_always')) {
            Schema::create('ra_page_help_always', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->string('place', 20);
                $t->string('account_ref', 160);
                $t->unsignedBigInteger('granted_by');
                $t->timestamp('granted_at');
                $t->timestamp('revoked_at')->nullable();
                $t->timestamps();
                $t->unique(['ra_shop_id', 'place']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_page_help_always');
        Schema::dropIfExists('ra_page_help_requests');
    }
};
