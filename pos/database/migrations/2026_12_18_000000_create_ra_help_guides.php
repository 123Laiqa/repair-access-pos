<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_help_articles')) {
            Schema::create('ra_help_articles', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 80)->unique();
                $t->string('feature_key', 60)->nullable()->index();
                $t->string('title', 160);
                $t->string('status', 12)->default('draft'); // draft | approved
                $t->boolean('delivery_verified')->default(true);
                $t->unsignedInteger('current_version')->default(1);
                $t->unsignedInteger('approved_version')->nullable();
                $t->string('release_tag', 40)->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_help_article_versions')) {
            Schema::create('ra_help_article_versions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_help_article_id')->constrained('ra_help_articles')->cascadeOnDelete();
                $t->unsignedInteger('version');
                $t->string('title', 160);
                $t->text('customer_body');
                $t->text('frontend_notes')->nullable();
                $t->text('backend_notes')->nullable();
                $t->string('change_note', 255)->nullable();
                $t->unsignedBigInteger('edited_by')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['ra_help_article_id', 'version']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_help_article_versions');
        Schema::dropIfExists('ra_help_articles');
    }
};
