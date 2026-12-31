<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Three new tables. Nothing that is already there changes. */
return new class extends Migration
{
    public function up(): void
    {
        // Further addresses only. The main one is contacts.email or clients.email, so everything that reads those keeps working.
        Schema::create('other_emails', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 10); // person (contacts.person_key), client (clients.id) or login (pos_logins.id)
            $t->string('owner_key', 40);
            $t->string('email', 190)->index();
            $t->timestamps();
            $t->unique(['owner_type', 'owner_key', 'email'], 'other_emails_once');
        });
        Schema::create('pos_login_shops', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pos_installation_id');
            $t->unsignedBigInteger('pos_shop_id');
            $t->string('name', 190);
            $t->string('status', 30)->nullable();
            $t->unsignedBigInteger('sent_at')->default(0); // the POS's clock: an older list never replaces a newer one
            $t->timestamps();
            $t->unique(['pos_installation_id', 'pos_shop_id'], 'pos_login_shops_once');
        });
        Schema::create('pos_logins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_login_shop_id')->constrained('pos_login_shops')->cascadeOnDelete();
            $t->unsignedBigInteger('pos_user_id');
            $t->string('name', 190);
            $t->string('email', 190)->index();
            $t->string('level', 10); // owner, manager or staff
            $t->boolean('active')->default(true);
            $t->boolean('all_branches')->default(false);
            $t->json('branches')->nullable(); // names only
            $t->unsignedBigInteger('contact_id')->nullable()->index();
            $t->boolean('settled')->default(false); // matched or added once; a contact someone removes here is not added again
            $t->boolean('made')->default(false); // the contact was added from this login
            $t->json('filled')->nullable(); // contact fields that came from the POS: the only ones the POS may change
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->unique(['pos_login_shop_id', 'pos_user_id'], 'pos_logins_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_logins');
        Schema::dropIfExists('pos_login_shops');
        Schema::dropIfExists('other_emails');
    }
};
