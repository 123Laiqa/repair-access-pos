<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row for each time Super Admin clears a shop's test data, with where its copy is kept. Additive. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_test_data_clears', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('what', 40);            // orders, or orders,stock; ",chats" when chats too
            $t->json('counts');                // table => rows
            $t->string('file', 160)->nullable(); // the encrypted copy; null once its time is over
            $t->timestamp('undo_until')->nullable();
            $t->timestamp('undone_at')->nullable();
            $t->unsignedBigInteger('undone_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_test_data_clears');
    }
};
