<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_ai_agent_profiles', function (Blueprint $table) {
            $table->string('purpose', 32)->primary();
            $table->string('name', 100);
            $table->json('research_domains');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_ai_agent_profiles');
    }
};
