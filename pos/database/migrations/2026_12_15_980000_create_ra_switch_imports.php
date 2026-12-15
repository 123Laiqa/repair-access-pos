<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Moving a shop's customers and repair tickets over from another repair POS (RepairDesk, RepairShopr, Orderry or a spreadsheet). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_switch_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('ra_branch_id')->nullable()->constrained('ra_branches')->nullOnDelete();
            $t->string('kind', 20);            // customers | tickets
            $t->string('source_system', 20);   // repairdesk | repairshopr | orderry | other
            $t->string('file_name', 190);
            $t->json('headings');
            $t->longText('rows');              // cleared once imported or discarded
            $t->json('dropped_columns')->nullable();
            $t->json('mapping')->nullable();
            $t->json('status_map')->nullable();
            $t->string('status', 20)->default('uploaded'); // uploaded | imported
            $t->json('result')->nullable();
            $t->timestamp('imported_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        Schema::create('ra_switch_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('source_system', 20);
            $t->string('kind', 20);            // customer | ticket
            $t->string('source_id', 120);
            $t->unsignedBigInteger('local_id');
            $t->foreignId('ra_switch_import_id')->nullable()->constrained('ra_switch_imports')->nullOnDelete();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'source_system', 'kind', 'source_id'], 'ra_switch_links_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_switch_links');
        Schema::dropIfExists('ra_switch_imports');
    }
};
