<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('ra_customer_handovers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('armed_by');
            $t->string('state', 24);
            $t->unsignedTinyInteger('skips_used')->default(0);
            $t->unsignedBigInteger('auth_epoch')->default(0);
            $t->string('login_hash', 64)->nullable();
            $t->string('admitted_hash', 64)->nullable();
            // MySQL/MariaDB with explicit_defaults_for_timestamp=0 may silently attach ON UPDATE to the first TIMESTAMP.
            // This deadline must be immutable across login, revocation and skip writes.
            $t->dateTime('expires_at');
            $t->timestamp('claimed_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void {
        // Removing a live owner gate would silently weaken security. Rollback requires no armed rows.
        if (\Illuminate\Support\Facades\DB::table('ra_customer_handovers')->exists()) {
            throw new \RuntimeException('Customer handovers exist; retain the migration and security gate.');
        }
        Schema::dropIfExists('ra_customer_handovers');
    }
};
