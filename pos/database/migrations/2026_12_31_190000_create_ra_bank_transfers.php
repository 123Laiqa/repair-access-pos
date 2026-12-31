<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bank transfer payments from shops to us: our bank details, the top-ups on sale, each payment with its own reference, and Eva's topped-up time. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_bank_transfer_settings')) Schema::create('ra_bank_transfer_settings', function (Blueprint $t) {
            $t->id();
            $t->text('details_encrypted')->nullable(); // typed by the owner in Super Admin; never in the code
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_eva_topup_packs')) Schema::create('ra_eva_topup_packs', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('price_pence');
            $t->unsignedInteger('minutes');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        // Rows are never deleted, so a reference is never used twice. No foreign keys, so a removed shop keeps its payment records.
        if (!Schema::hasTable('ra_bank_transfer_payments')) Schema::create('ra_bank_transfer_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedInteger('number'); // this shop's 1st, 2nd, 3rd payment
            $t->string('reference', 18)->unique('ra_bank_pay_reference');
            $t->string('kind', 10); // topup or plan
            $t->string('name', 120);
            $t->unsignedBigInteger('plan_request_id')->nullable();
            $t->unsignedInteger('period_no')->nullable(); // a plan's 1st, 2nd, 3rd month
            $t->date('covers_from')->nullable();
            $t->date('covers_to')->nullable(); // the day the next month starts
            $t->unsignedInteger('minutes')->nullable();
            $t->unsignedInteger('net_pence');
            $t->unsignedInteger('vat_rate_bps')->nullable();
            $t->unsignedInteger('vat_pence')->default(0);
            $t->unsignedInteger('amount_pence');
            $t->string('method', 10)->default('bank');
            $t->string('status', 14)->default('waiting'); // waiting, received, not_received, cancelled
            $t->unsignedBigInteger('created_by')->nullable(); // blank: made by the monthly timer
            $t->uuid('form_token')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'number'], 'ra_bank_pay_number');
            $t->unique(['ra_shop_id', 'form_token'], 'ra_bank_pay_token');
            $t->unique(['plan_request_id', 'period_no'], 'ra_bank_pay_period');
            $t->index(['status', 'id'], 'ra_bank_pay_status');
        });
        if (!Schema::hasTable('ra_bank_transfer_events')) Schema::create('ra_bank_transfer_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('payment_id')->index('ra_bank_event_payment');
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action', 14);
            $t->timestamp('created_at')->nullable();
        });
        if (!Schema::hasTable('ra_eva_topup_seconds')) Schema::create('ra_eva_topup_seconds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index('ra_eva_topup_shop');
            $t->unsignedBigInteger('payment_id')->nullable()->unique('ra_eva_topup_payment'); // one payment adds its time once
            $t->uuid('call')->nullable()->unique('ra_eva_topup_call');
            $t->integer('seconds'); // added is plus, talked is minus
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ra_eva_topup_seconds', 'ra_bank_transfer_events', 'ra_bank_transfer_payments', 'ra_eva_topup_packs', 'ra_bank_transfer_settings'] as $t) Schema::dropIfExists($t);
    }
};
