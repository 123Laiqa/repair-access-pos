<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A task given by hand: who gave it, whether it was opened yet, and no customer needed. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('work_tasks', function (Blueprint $t) {
            $t->unsignedBigInteger('client_id')->nullable()->change();
            $t->foreignId('given_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('seen_at')->nullable();
        });
    }

    /** client_id stays optional: tasks without a customer may exist by then. */
    public function down(): void
    {
        Schema::table('work_tasks', function (Blueprint $t) { $t->dropConstrainedForeignId('given_by_user_id'); $t->dropColumn('seen_at'); });
    }
};
