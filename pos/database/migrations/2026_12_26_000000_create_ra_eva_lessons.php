<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_eva_lessons', function (Blueprint $t) {
            $t->id();
            $t->text('text');
            $t->string('source', 10); // said or pasted
            $t->string('status', 10)->default('trying'); // trying (training calls only), live (every shop), off
            $t->string('by_name', 120);
            $t->string('changed_by', 120)->nullable();
            $t->timestamps();
            $t->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_eva_lessons');
    }
};
