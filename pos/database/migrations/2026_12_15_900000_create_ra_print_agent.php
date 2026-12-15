<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_print_agents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('name', 80);
            $t->char('token_hash', 64)->unique();
            $t->string('token_last4', 4);
            $t->timestamp('last_seen_at')->nullable();
            $t->string('last_seen_version', 20)->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_branch_id']);
        });
        Schema::create('ra_print_jobs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('kind', 20); // receipt, repair_ticket, test
            $t->string('source_ref', 40)->nullable();
            $t->text('body');
            $t->string('status', 12)->default('queued'); // queued, claimed, printed, failed
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->unsignedBigInteger('ra_print_agent_id')->nullable();
            $t->timestamp('claimed_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->string('error', 255)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['ra_branch_id', 'status', 'id']);
            $t->index(['ra_shop_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_print_jobs');
        Schema::dropIfExists('ra_print_agents');
    }
};
