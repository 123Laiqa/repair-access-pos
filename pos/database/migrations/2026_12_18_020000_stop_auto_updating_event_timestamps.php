<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MariaDB/MySQL with explicit_defaults_for_timestamp=OFF gives the first NOT NULL TIMESTAMP column of a table
 * "DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP". For columns such as expires_at, issued_at or
 * appointment_at that silently rewrites the value to "now" whenever the row is updated (for example a failed
 * pickup-code attempt expired the code at once). This drops ON UPDATE from every such column except updated_at,
 * keeping each column's type, nullability, stored values and its CURRENT_TIMESTAMP default.
 * No-op on SQLite and on servers where no column is affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        $columns = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c, IS_NULLABLE AS n FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE = 'timestamp' AND LOWER(EXTRA) LIKE '%on update%'
              AND COLUMN_NAME <> 'updated_at'");
        foreach ($columns as $col) {
            $null = $col->n === 'YES' ? 'NULL' : 'NOT NULL';
            DB::statement("ALTER TABLE `{$col->t}` MODIFY `{$col->c}` TIMESTAMP {$null} DEFAULT CURRENT_TIMESTAMP");
        }
    }

    public function down(): void
    {
        // Intentionally empty: putting ON UPDATE back would reintroduce the bug.
    }
};
