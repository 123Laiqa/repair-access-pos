<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_repair_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('device_brand', 100);
            $t->string('device_model', 130);
            $t->string('repair_name', 180);
            $t->string('model_key', 160);
            $t->string('repair_key', 190);
            $t->unsignedBigInteger('price_pence');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'model_key', 'repair_key'], 'ra_repair_service_unique');
            $t->index(['ra_shop_id', 'model_key']);
        });
        Schema::create('ra_repair_mode_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->string('mode', 32);
            $t->boolean('enabled')->default(false);
            $t->unsignedBigInteger('charge_pence')->default(0);
            $t->timestamps();
            $t->unique(['ra_branch_id', 'mode']);
        });
        Schema::table('ra_repairs', function (Blueprint $t) {
            $t->foreignId('ra_repair_service_id')->nullable()->after('ra_customer_id')->constrained('ra_repair_services')->nullOnDelete();
            $t->string('fulfilment_mode',32)->nullable()->after('fault');
            $t->unsignedBigInteger('fulfilment_charge_pence')->default(0)->after('fulfilment_mode');
        });
        // Existing shop branches start with counter drop-off only; owners can enable other modes.
        foreach (DB::table('ra_branches')->select('id','ra_shop_id')->get() as $branch) {
            DB::table('ra_repair_mode_settings')->insert([
                'ra_shop_id'=>$branch->ra_shop_id, 'ra_branch_id'=>$branch->id,
                'mode'=>'shop_drop_off','enabled'=>true,'charge_pence'=>0,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('ra_repairs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('ra_repair_service_id');
            $t->dropColumn(['fulfilment_mode', 'fulfilment_charge_pence']);
        });
        Schema::dropIfExists('ra_repair_mode_settings');
        Schema::dropIfExists('ra_repair_services');
    }
};
