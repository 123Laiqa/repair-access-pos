<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A customer's public pages: their Google profile and social pages, one of each kind.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('client_links')) Schema::create('client_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20);
            $t->string('url', 255);
            $t->timestamps();
            $t->unique(['client_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_links');
    }
};
