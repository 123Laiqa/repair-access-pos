<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password'); $t->string('status')->default('active'); $t->rememberToken(); $t->timestamps(); });
        Schema::create('role_assignments', function (Blueprint $t) { $t->id(); $t->foreignId('user_id'); $t->string('role'); $t->foreignId('granted_by')->nullable(); $t->timestamps(); });
        Schema::create('clients', function (Blueprint $t) { $t->id(); $t->string('legal_name'); $t->string('trading_name')->nullable(); $t->string('status')->default('active'); $t->foreignId('account_owner_id')->nullable(); $t->string('timezone')->default('Europe/London'); $t->text('notes')->nullable(); $t->timestamps(); });
        Schema::create('client_user', function (Blueprint $t) { $t->id(); $t->foreignId('client_id'); $t->foreignId('user_id'); $t->string('responsibility')->nullable(); });
        Schema::create('client_branches', function (Blueprint $t) { $t->id(); $t->foreignId('client_id')->constrained()->cascadeOnDelete(); $t->string('name'); $t->string('address')->nullable(); $t->string('postcode')->nullable(); $t->timestamps(); });
        Schema::create('contacts', function (Blueprint $t) { $t->id(); $t->foreignId('client_id')->constrained()->cascadeOnDelete(); $t->foreignId('client_branch_id')->nullable(); $t->string('name'); $t->string('job_title')->nullable(); $t->string('email')->nullable(); $t->string('phone')->nullable(); $t->string('preferred_channel')->nullable(); $t->boolean('marketing_consent')->default(false); $t->boolean('suppressed')->default(false); $t->timestamps(); });
        Schema::create('client_services', function (Blueprint $t) { $t->id(); $t->foreignId('client_id'); $t->foreignId('client_branch_id')->nullable(); $t->string('name'); $t->timestamps(); });
        Schema::create('activities', function (Blueprint $t) { $t->id(); $t->foreignId('client_id'); $t->string('type'); $t->string('visibility')->default('internal'); $t->text('summary'); $t->foreignId('actor_user_id')->nullable(); $t->string('actor_label')->nullable(); $t->string('subject_type')->nullable(); $t->unsignedBigInteger('subject_id')->nullable(); $t->timestamps(); });
        Schema::create('audit_logs', function (Blueprint $t) { $t->id(); $t->string('action'); $t->string('subject_type')->nullable(); $t->unsignedBigInteger('subject_id')->nullable(); $t->json('data')->nullable(); $t->foreignId('actor_user_id')->nullable(); $t->string('actor_label')->nullable(); $t->timestamps(); });
        Schema::create('pos_installations', function (Blueprint $t) { $t->id(); $t->string('key')->unique(); $t->string('name')->nullable(); $t->text('shared_secret'); $t->string('base_url')->nullable(); $t->boolean('active')->default(true); $t->timestamps(); });
        Schema::create('pos_mappings', function (Blueprint $t) { $t->id(); $t->foreignId('client_id')->constrained()->cascadeOnDelete(); $t->foreignId('pos_installation_id'); $t->unsignedBigInteger('pos_shop_id'); $t->boolean('portal_enabled')->default(false); $t->timestamps(); $t->unique(['pos_installation_id', 'pos_shop_id']); });
        Schema::create('pos_branch_mappings', function (Blueprint $t) { $t->id(); $t->foreignId('pos_mapping_id'); $t->foreignId('client_branch_id')->nullable(); $t->timestamps(); });
        Schema::create('tickets', function (Blueprint $t) { $t->id(); $t->foreignId('client_id'); $t->foreignId('client_branch_id')->nullable(); $t->foreignId('assigned_user_id')->nullable(); $t->string('subject'); $t->string('status')->default('open'); $t->timestamps(); });
    }
};
