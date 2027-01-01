<?php
// Only for the public stand-in. No assumption about deployed CRM task fields.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $driver = config('database.default');
        $db = config("database.connections.$driver");
        $memory = $driver === 'sqlite' && $db['database'] === ':memory:';
        $local = in_array($driver, ['mysql', 'mariadb'], true)
            && $db['host'] === '127.0.0.1' && empty($db['unix_socket']) && empty($db['url'])
            && $db['database'] === 'ra_crm_uuid_ci' && $db['strict'] === true;
        if (!app()->environment('testing') || !($memory || $local)) {
            throw new LogicException('Disposable CRM stand-in only');
        }
        Schema::table('clients', function (Blueprint $t) {
            $t->uuid('uuid')->unique();
        });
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
