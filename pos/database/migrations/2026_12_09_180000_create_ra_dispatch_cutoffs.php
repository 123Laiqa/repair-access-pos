<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Online order dispatch cut-off per branch and delivery service, with a working calendar and closures.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_dispatch_cutoffs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('service', 30);                 // royal_mail, instant_courier
            $t->string('cutoff_time', 5);              // HH:MM branch-local
            $t->string('dispatch_weekdays', 20);       // ISO weekdays, e.g. 1,2,3,4,5
            $t->string('timezone', 40)->default('Europe/London');
            $t->boolean('enabled')->default(true);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_branch_id', 'service']);
        });
        Schema::create('ra_branch_closures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->date('closed_on');
            $t->string('reason', 120)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_branch_id', 'closed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_branch_closures');
        Schema::dropIfExists('ra_dispatch_cutoffs');
    }
};
