<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Jobs Eva finished for a person, counted by day. Only the number is kept, not what the job was.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('ra_agent_people_use', 'tasks')) Schema::table('ra_agent_people_use', fn (Blueprint $t) => $t->unsignedInteger('tasks')->default(0));
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_agent_people_use', 'tasks')) Schema::table('ra_agent_people_use', fn (Blueprint $t) => $t->dropColumn('tasks'));
    }
};
