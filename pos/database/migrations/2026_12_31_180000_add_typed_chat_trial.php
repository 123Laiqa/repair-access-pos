<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The limited trial of the typed Repair Agent chat: the day a shop started, and how many messages it has used today. */
return new class extends Migration
{
    private const NEW = ['typed_from', 'typed_day', 'typed_used'];

    public function up(): void
    {
        if (!Schema::hasTable('ra_agent_shops')) return;
        foreach (self::NEW as $c) if (!Schema::hasColumn('ra_agent_shops', $c)) Schema::table('ra_agent_shops', fn (Blueprint $t) => $c === 'typed_used' ? $t->unsignedInteger($c)->default(0) : $t->date($c)->nullable());
    }

    public function down(): void
    {
        foreach (self::NEW as $c) if (Schema::hasTable('ra_agent_shops') && Schema::hasColumn('ra_agent_shops', $c)) Schema::table('ra_agent_shops', fn (Blueprint $t) => $t->dropColumn($c));
    }
};
