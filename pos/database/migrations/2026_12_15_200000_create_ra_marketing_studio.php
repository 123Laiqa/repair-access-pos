<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Marketing Studio. Additive only; down() drops exactly what up() adds.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_marketing_connections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('platform', 20); // google_ads | facebook | instagram | tiktok
            $t->string('provider', 20);
            $t->string('account_id', 120)->nullable();
            $t->string('account_name', 190)->nullable();
            $t->text('token_encrypted')->nullable();
            $t->text('refresh_encrypted')->nullable();
            $t->timestamp('token_expires_at')->nullable();
            $t->string('status', 20)->default('active'); // active | disconnected | error
            $t->string('last_error', 255)->nullable();
            $t->unsignedBigInteger('connected_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'platform']);
        });

        Schema::create('ra_google_ads_daily', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('customer_id', 20);
            $t->date('day');
            $t->unsignedBigInteger('impressions')->default(0);
            $t->unsignedBigInteger('clicks')->default(0);
            $t->unsignedBigInteger('cost_micros')->default(0);
            $t->decimal('conversions', 12, 2)->default(0);
            $t->string('currency', 3)->default('GBP');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'customer_id', 'day']);
        });

        Schema::create('ra_design_products', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->string('name', 120);
            $t->string('kind', 10); // banner | video
            $t->string('provider', 20); // fake | openai | anthropic | higgsfield
            $t->string('size', 20)->default('1080x1080');
            $t->unsignedInteger('cost_pence')->default(0); // what Repair Access pays the provider
            $t->unsignedInteger('price_pence')->default(0); // what the shop pays
            $t->boolean('active')->default(false);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('ra_marketing_wallet', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->integer('change_pence');
            $t->integer('balance_after_pence');
            $t->string('reason', 30); // grant | design | refund | adjust
            $t->unsignedBigInteger('ra_design_job_id')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'id']);
        });

        Schema::create('ra_design_jobs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('product_key', 60);
            $t->string('kind', 10);
            $t->string('provider', 20);
            $t->text('prompt');
            $t->string('headline', 120)->nullable();
            $t->string('size', 20);
            $t->string('status', 20)->default('queued'); // queued | running | done | failed
            $t->string('provider_job_id', 190)->nullable();
            $t->unsignedInteger('cost_pence')->default(0);
            $t->unsignedInteger('price_pence')->default(0);
            $t->string('result_path', 255)->nullable();
            $t->string('result_mime', 60)->nullable();
            $t->string('error', 255)->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['status', 'id']);
        });

        Schema::create('ra_social_posts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->unsignedBigInteger('ra_design_job_id')->nullable();
            $t->text('caption');
            $t->json('targets');
            $t->string('status', 20)->default('pending'); // pending | approved | rejected | publishing | done | partly | failed
            $t->timestamp('publish_after')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'publish_after']);
        });

        Schema::create('ra_social_post_targets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_social_post_id');
            $t->string('platform', 20);
            $t->string('status', 20)->default('waiting'); // waiting | published | failed | handed_to_gbp
            $t->string('external_id', 190)->nullable();
            $t->string('error', 255)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_social_post_id', 'platform']);
        });
    }

    public function down(): void
    {
        foreach (['ra_social_post_targets', 'ra_social_posts', 'ra_design_jobs', 'ra_marketing_wallet', 'ra_design_products',
            'ra_google_ads_daily', 'ra_marketing_connections'] as $table) Schema::dropIfExists($table);
    }
};
