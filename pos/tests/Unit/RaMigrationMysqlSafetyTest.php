<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Fast, database-free guard for the two MySQL refusals SQLite tests cannot see (handover gotcha 2, 16 Dec 2026).
 * The full check runs every migration on MySQL and MariaDB in .github/workflows/mysql-migrations.yml.
 */
class RaMigrationMysqlSafetyTest extends TestCase
{
    private const LIMIT = 64;

    private function files(): array
    {
        return glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [];
    }

    /** Laravel's generated name: table_col1_col2_type, lower-cased, with - and . turned into _. */
    private static function generated(string $table, array $columns, string $type): string
    {
        return str_replace(['-', '.'], '_', strtolower($table.'_'.implode('_', $columns).'_'.$type));
    }

    public function test_no_generated_index_name_is_over_64_characters(): void
    {
        $bad = [];
        foreach ($this->files() as $file) {
            $src = file_get_contents($file);
            // Each Schema::create / Schema::table block with a literal table name.
            if (!preg_match_all('~Schema::(?:create|table)\(\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*,\s*function\b(.*?)\n\s*\}\);~s', $src, $blocks, PREG_SET_ORDER)) continue;
            foreach ($blocks as [, $table, $body]) {
                // Only calls on the blueprint itself ($t->unique([...])); a chained ->unique('name') on a column is a name.
                preg_match_all('~\$\w+->(index|unique|primary|fullText|spatialIndex|foreign)\(\s*(\[[^\]]*\]|[\'"][^\'"]+[\'"])\s*(\)|,)~', $body, $m, PREG_SET_ORDER);
                foreach ($m as [, $type, $cols, $end]) {
                    if ($end === ',') continue; // an explicit name follows
                    preg_match_all('~[\'"]([^\'"]+)[\'"]~', $cols, $c);
                    $name = self::generated($table, $c[1], strtolower($type) === 'fulltext' ? 'fulltext' : strtolower($type === 'spatialIndex' ? 'spatialindex' : $type));
                    if (strlen($name) > self::LIMIT) $bad[] = basename($file).': '.$name.' ('.strlen($name).')';
                }
                // foreignId('x')->constrained() makes table_x_foreign.
                preg_match_all('~foreign(?:Id|IdFor|Uuid|Ulid)?\(\s*[\'"]([A-Za-z0-9_]+)[\'"][^;]*?->constrained\(([^)]*)\)~', $body, $f, PREG_SET_ORDER);
                foreach ($f as [, $col, $args]) {
                    if (substr_count($args, ',') >= 2) continue; // constrained(table, column, name)
                    $name = self::generated($table, [$col], 'foreign');
                    if (strlen($name) > self::LIMIT) $bad[] = basename($file).': '.$name.' ('.strlen($name).')';
                }
            }
        }
        $this->assertSame([], $bad, "Give these indexes an explicit short name (MySQL limit 64):\n".implode("\n", $bad));
    }

    public function test_no_new_table_has_two_timestamp_not_null_columns_without_a_default(): void
    {
        $bad = [];
        foreach ($this->files() as $file) {
            $src = file_get_contents($file);
            if (!preg_match_all('~Schema::create\(\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*,\s*function\b(.*?)\n\s*\}\);~s', $src, $blocks, PREG_SET_ORDER)) continue;
            foreach ($blocks as [, $table, $body]) {
                $strict = 0;
                foreach (explode(';', $body) as $statement) {
                    if (!preg_match('~->timestamps?Tz?\(\s*[\'"]~', $statement)) continue;
                    if (preg_match('~->(nullable|useCurrent|default)\(~', $statement)) continue;
                    $strict++;
                }
                if ($strict > 1) $bad[] = basename($file).': '.$table.' has '.$strict.' TIMESTAMP NOT NULL columns without a default';
            }
        }
        $this->assertSame([], $bad, "Use dateTime() for the second and later columns, or nullable()/useCurrent():\n".implode("\n", $bad));
    }
}
