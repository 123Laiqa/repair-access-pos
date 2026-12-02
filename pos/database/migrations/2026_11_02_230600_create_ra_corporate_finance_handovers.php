<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ra_corporate_finance_handovers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('shop_id')->index();
            $t->unsignedBigInteger('preparation_id')->unique();
            $t->unsignedBigInteger('batch_id')->index();
            $t->string('handover_reference',120); $t->string('handed_to',180);
            $t->text('note'); $t->unsignedBigInteger('actor_id');
            $t->timestamp('handed_at'); $t->timestamps();
            $t->unique(['shop_id','handover_reference'],'ra_corp_handover_shop_ref_unique');
        });
    }
    public function down(): void { throw new \RuntimeException('Finance handover audit retention requires a controlled manual rollback.'); }
};
