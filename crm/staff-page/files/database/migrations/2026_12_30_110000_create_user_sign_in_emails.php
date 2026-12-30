<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_sign_in_emails', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('email', 190)->unique();
            $t->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('user_sign_in_emails'); }
};
