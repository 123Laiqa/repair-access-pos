<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['ra_repair_services', 'ra_sell_valuations'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasColumn($table, 'publish_website')) {
                Schema::table($table, function (Blueprint $schema) {
                    $schema->boolean('publish_website')->default(true);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'publish_website')) {
                Schema::table($table, fn(Blueprint $schema) => $schema->dropColumn('publish_website'));
            }
        }
    }
};
