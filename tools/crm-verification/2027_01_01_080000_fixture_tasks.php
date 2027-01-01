<?php
// Only for the public stand-in. No assumption about deployed CRM task fields.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new LogicException('In-memory fixture only');
        }
        Schema::create('work_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('clients');
            $t->foreignId('owner_user_id')->constrained('users');
            $t->string('kind');
            $t->string('title');
            $t->text('instructions');
            $t->dateTime('due_at');
            $t->string('status');
            $t->timestamps();
        });
    }
};
