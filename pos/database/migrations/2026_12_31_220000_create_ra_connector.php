<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Claude connector (owner, 31 Dec 2026). New tables only. Tokens are kept as hashes, and what a save holds is kept encrypted. */
return new class extends Migration
{
    public function up(): void
    {
        // The owner's own switch for the shop, one per assistant.
        Schema::create('ra_connector_shops', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('assistant', 20);
            $t->boolean('enabled')->default(false);
            $t->boolean('see_data')->default(false); // customer details and sales
            $t->unsignedBigInteger('changed_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'assistant']);
        });
        // Programs that may ask a person to sign in. Registering gives no access to anything.
        Schema::create('ra_connector_clients', function (Blueprint $t) {
            $t->id();
            $t->string('client_id', 60)->unique();
            $t->string('assistant', 20);
            $t->string('name', 80);
            $t->text('redirects');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        // One person's connection.
        Schema::create('ra_connector_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('client_id');
            $t->string('assistant', 20);
            $t->unsignedBigInteger('active_branch_id')->nullable();
            $t->char('credential_stamp', 64);
            $t->char('access_hash', 64)->nullable()->unique();
            $t->timestamp('access_until')->nullable();
            $t->char('refresh_hash', 64)->nullable()->unique();
            $t->char('last_refresh_hash', 64)->nullable()->index(); // the one before, to notice a copied one being used
            $t->timestamp('refreshed_at')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->dateTime('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoke_reason', 30)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'revoked_at']);
            $t->index(['user_id', 'revoked_at']);
        });
        Schema::create('ra_connector_codes', function (Blueprint $t) {
            $t->id();
            $t->char('code_hash', 64)->unique();
            $t->unsignedBigInteger('client_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('redirect', 500);
            $t->string('challenge', 128);
            $t->string('resource', 300);
            $t->char('credential_stamp', 64);
            $t->unsignedBigInteger('link_id')->nullable(); // what it was swapped for, so a second try ends that connection
            $t->dateTime('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        // Every save an assistant asked for: waiting for a yes or a tap, then done once.
        Schema::create('ra_connector_requests', function (Blueprint $t) {
            $t->id();
            $t->string('ref', 12)->unique();
            $t->unsignedBigInteger('link_id')->index();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->string('assistant', 20);
            $t->string('needs', 10); // none, chat or tap
            $t->string('status', 12); // waiting, running, done, refused, declined, expired
            $t->string('route', 120)->nullable();
            $t->char('fingerprint', 64);
            $t->longText('details'); // encrypted
            $t->longText('result')->nullable(); // encrypted
            $t->string('answered_in', 10)->nullable(); // chat, pos or app
            $t->timestamp('answered_at')->nullable();
            $t->dateTime('expires_at');
            $t->timestamps();
            $t->index(['user_id', 'status', 'expires_at']);
            $t->index(['link_id', 'fingerprint']);
        });
        // What was done for whom. Never a customer's details: a tool, a page and how it went.
        Schema::create('ra_connector_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('link_id')->nullable();
            $t->string('assistant', 20);
            $t->string('did', 40);
            $t->string('where_to', 120)->nullable();
            $t->string('ref', 12)->nullable();
            $t->string('outcome', 12);
            $t->timestamp('created_at')->nullable();
            $t->index(['ra_shop_id', 'id']);
        });
    }

    /** Ends every connection and forgets the log. Nothing a shop saved through it is touched: that is in the shop's own records. */
    public function down(): void
    {
        foreach (['ra_connector_log', 'ra_connector_requests', 'ra_connector_codes', 'ra_connector_links', 'ra_connector_clients', 'ra_connector_shops'] as $t) Schema::dropIfExists($t);
    }
};
