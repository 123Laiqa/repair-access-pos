<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_app_bindings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('shop');
            $t->unsignedBigInteger('branch');
            $t->string('host', 253)->unique();
            $t->unsignedBigInteger('requested_by');
            $t->timestamp('created_at');
        });
        Schema::create('ra_app_revisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop');
            $t->unsignedBigInteger('branch');
            $t->string('kind', 12);
            $t->uuid('binding');
            $t->longText('snapshot');
            $t->string('status')->default('draft');
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['shop', 'branch', 'kind', 'id']);
        });
        Schema::create('ra_app_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('revision')->constrained('ra_app_revisions');
            $t->unsignedBigInteger('actor');
            $t->string('status');
            $t->text('note')->nullable();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_app_events');
        Schema::dropIfExists('ra_app_revisions');
        Schema::dropIfExists('ra_app_bindings');
    }
};
