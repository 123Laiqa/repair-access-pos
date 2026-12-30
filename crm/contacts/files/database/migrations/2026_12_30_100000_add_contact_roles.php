<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $t) {
            $t->uuid('person_key')->nullable()->index(); // the same person at another shop has the same key
            $t->string('role', 20)->nullable();
            $t->unsignedTinyInteger('payment_order')->nullable(); // 1, 2, 3: who to call or email first about a payment
            $t->boolean('gets_small_details')->default(false);
        });
        Schema::table('clients', function (Blueprint $t) {
            $t->string('phone', 40)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('website', 190)->nullable();
        });
        foreach (DB::table('contacts')->pluck('id') as $id) DB::table('contacts')->where('id', $id)->update(['person_key' => (string) Str::uuid()]);
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $t) => $t->dropIndex(['person_key']));
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn(['person_key', 'role', 'payment_order', 'gets_small_details']));
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn(['phone', 'email', 'website']));
    }
};
