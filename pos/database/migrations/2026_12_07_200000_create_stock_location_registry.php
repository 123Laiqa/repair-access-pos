<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const BRANCHES = 'ra_branches';
    private const LOCATIONS = 'ra_stock_locations';
    private const MOVEMENTS = 'ra_stock_movements';
    private const TRIGGERS = [
        'ra_location_branch_deleted' => 'DELETE',
        'ra_location_branch_updated' => 'UPDATE',
        'ra_location_branch_inserted' => 'INSERT',
    ];
    private const DOWN_GUARD = 'ra_location_rollback_guard';

    public function up(): void
    {
        $this->run(function (bool $sqlite) {
            $this->createRegistry($sqlite);
            foreach (self::TRIGGERS as $name => $event) {
                $this->ensureTrigger($name, 'AFTER', $event, $this->branchTriggerBody($event, $sqlite), $sqlite);
            }

            DB::transaction(function () {
                // A concurrent rename, deletion, or insertion is either included here or synced by its trigger.
                $branches = DB::table(self::BRANCHES)->select('id', 'ra_shop_id', 'name')->orderBy('id')->lockForUpdate()->get();
                foreach ($branches as $branch) {
                    $identity = DB::table(self::LOCATIONS)->where('id', $branch->id);
                    $row = (clone $identity)->lockForUpdate()->first();
                    if (!$row) {
                        $identity->insert((array) $branch);
                    } elseif ($row->retired_at !== null || (int) $row->ra_shop_id !== (int) $branch->ra_shop_id) {
                        throw new RuntimeException('A live branch conflicts with an existing stock location identity.');
                    } elseif ($row->name !== $branch->name) {
                        $identity->update(['name' => $branch->name]);
                    }
                }
            });

            $this->bindMovements(self::LOCATIONS, $sqlite);
            if (!$sqlite) {
                // A process may have been interrupted partway through down().
                DB::unprepared('DROP TRIGGER IF EXISTS '.self::DOWN_GUARD);
            }
        });
    }

    public function down(): void
    {
        $this->run(function (bool $sqlite) {
            if (!Schema::hasTable(self::LOCATIONS)) {
                $this->assertBinding(self::BRANCHES);
                return;
            }

            $this->assertNoRetirements();
            if (!$sqlite) {
                // DDL commits implicitly. Block new retirements until the original movement FK is restored.
                $this->ensureTrigger(self::DOWN_GUARD, 'BEFORE', 'DELETE',
                    "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stock location rollback is in progress'", false);
            }
            try {
                $this->assertNoRetirements();
                $this->bindMovements(self::BRANCHES, $sqlite);
                foreach (array_keys(self::TRIGGERS) as $name) {
                    DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
                }
                Schema::drop(self::LOCATIONS);
            } finally {
                if (!$sqlite) {
                    DB::unprepared('DROP TRIGGER IF EXISTS '.self::DOWN_GUARD);
                }
            }
        });
    }

    private function run(Closure $operation): void
    {
        $driver = DB::connection()->getDriverName();
        if (DB::connection()->getTablePrefix() !== '' || !in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            throw new RuntimeException('Stock location migration requires the unprefixed SQLite or MySQL/MariaDB schema.');
        }
        if ($driver === 'sqlite') {
            if (!(int) DB::scalar('PRAGMA foreign_keys')) {
                throw new RuntimeException('Enable SQLite foreign key enforcement before migrating stock locations.');
            }
            DB::transaction(fn () => $operation(true));
            return;
        }
        if (!(int) DB::scalar('SELECT @@SESSION.foreign_key_checks')) {
            throw new RuntimeException('Enable foreign key checks before migrating stock locations.');
        }
        $operation(false);
    }

    private function createRegistry(bool $sqlite): void
    {
        $columns = $sqlite
            ? 'id INTEGER NOT NULL PRIMARY KEY, ra_shop_id INTEGER NOT NULL, name VARCHAR(255) NOT NULL, retired_at DATETIME NULL'
            : 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY, ra_shop_id BIGINT UNSIGNED NOT NULL, name VARCHAR(255) NOT NULL, retired_at TIMESTAMP NULL DEFAULT NULL, INDEX ra_stock_location_shop_idx (ra_shop_id)';
        $suffix = $sqlite ? '' : ' ENGINE=InnoDB';
        DB::unprepared("CREATE TABLE IF NOT EXISTS ra_stock_locations ({$columns},
            CONSTRAINT ra_stock_location_shop_fk FOREIGN KEY (ra_shop_id) REFERENCES ra_shops(id) ON DELETE CASCADE){$suffix}");
        if ($sqlite) {
            DB::unprepared('CREATE INDEX IF NOT EXISTS ra_stock_location_shop_idx ON ra_stock_locations (ra_shop_id)');
        }
        $primary = collect(Schema::getIndexes(self::LOCATIONS))->firstWhere('primary', true);
        $shop = collect(Schema::getForeignKeys(self::LOCATIONS))->firstWhere('columns', ['ra_shop_id']);
        if (!Schema::hasColumns(self::LOCATIONS, ['id', 'ra_shop_id', 'name', 'retired_at'])
            || ($primary['columns'] ?? null) !== ['id'] || ($shop['foreign_table'] ?? null) !== 'ra_shops'
            || $shop['foreign_columns'] !== ['id'] || $shop['on_delete'] !== 'cascade') {
            throw new RuntimeException('Existing stock location registry has an unexpected schema.');
        }
    }

    private function branchTriggerBody(string $event, bool $sqlite): string
    {
        if ($event === 'INSERT') {
            // A duplicate key intentionally refuses explicit reuse of a retired location number.
            $insert = 'INSERT INTO ra_stock_locations (id, ra_shop_id, name) VALUES (NEW.id, NEW.ra_shop_id, NEW.name)';
            return $sqlite ? "BEGIN {$insert}; END" : $insert;
        }

        $id = $event === 'DELETE' ? 'OLD' : 'NEW';
        $conflict = "EXISTS (SELECT 1 FROM ra_stock_locations WHERE id = {$id}.id AND (ra_shop_id <> {$id}.ra_shop_id OR retired_at IS NOT NULL))";
        if ($event === 'UPDATE') {
            $conflict = "OLD.id <> NEW.id OR OLD.ra_shop_id <> NEW.ra_shop_id OR {$conflict}";
        }
        $guard = $sqlite
            ? "SELECT RAISE(ABORT, 'Stock location identity conflict') WHERE {$conflict}"
            : "IF {$conflict} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stock location identity conflict'; END IF";

        $time = $event === 'DELETE' ? 'CURRENT_TIMESTAMP' : 'NULL';
        // The shop-existence condition also handles SQLite cascading a whole-shop deletion.
        $select = "SELECT {$id}.id, {$id}.ra_shop_id, {$id}.name, {$time} FROM ra_shops WHERE id = {$id}.ra_shop_id";
        $upsert = $sqlite
            ? 'ON CONFLICT(id) DO UPDATE SET name = excluded.name, retired_at = excluded.retired_at'
            : 'ON DUPLICATE KEY UPDATE name = VALUES(name), retired_at = VALUES(retired_at)';
        return "BEGIN {$guard}; INSERT INTO ra_stock_locations (id, ra_shop_id, name, retired_at) {$select} {$upsert}; END";
    }

    private function ensureTrigger(string $name, string $timing, string $event, string $body, bool $sqlite): void
    {
        $sql = "CREATE TRIGGER {$name} {$timing} {$event} ON ra_branches FOR EACH ROW {$body}";
        if ($sqlite) {
            $existing = DB::scalar("SELECT sql FROM sqlite_master WHERE type = 'trigger' AND name = ?", [$name]);
            $expected = $sql;
        } else {
            $trigger = DB::selectOne('SELECT event_object_table AS tbl, action_timing AS timing,
                event_manipulation AS evt, action_statement AS body FROM information_schema.triggers
                WHERE trigger_schema = DATABASE() AND trigger_name = ?', [$name]);
            if ($trigger && ($trigger->tbl !== self::BRANCHES || $trigger->timing !== $timing || $trigger->evt !== $event)) {
                throw new RuntimeException("Unexpected existing trigger {$name}.");
            }
            $existing = $trigger->body ?? null;
            $expected = $body;
        }
        if ($existing === null) {
            DB::unprepared($sql);
            return;
        }
        $normalize = static fn (string $value) => preg_replace('/\s+/', ' ', trim($value));
        if ($normalize($existing) !== $normalize($expected)) {
            throw new RuntimeException("Existing trigger {$name} differs from the stock location migration.");
        }
    }

    private function assertNoRetirements(): void
    {
        $historic = DB::table(self::LOCATIONS.' as l')->leftJoin(self::BRANCHES.' as b', 'b.id', '=', 'l.id')
            ->where(fn ($q) => $q->whereNotNull('l.retired_at')->orWhereNull('b.id')->orWhereColumn('b.ra_shop_id', '<>', 'l.ra_shop_id'));
        if ($historic->exists()) {
            throw new RuntimeException('Cannot roll back stock locations after a branch identity has retired.');
        }
    }

    private function bindings(): array
    {
        $bindings = [];
        foreach (Schema::getForeignKeys(self::MOVEMENTS) as $fk) {
            if (!in_array('ra_branch_id', $fk['columns'], true)) {
                continue;
            }
            $parent = $fk['foreign_table'];
            if ($fk['columns'] !== ['ra_branch_id'] || $fk['foreign_columns'] !== ['id']
                || !in_array($parent, [self::BRANCHES, self::LOCATIONS], true) || isset($bindings[$parent])
                || !in_array($fk['on_delete'], ['restrict', 'no action'], true)
                || !in_array($fk['on_update'], ['restrict', 'no action'], true)
                || (DB::connection()->getDriverName() !== 'sqlite' && $fk['foreign_schema'] !== DB::connection()->getDatabaseName())) {
                throw new RuntimeException('Unexpected foreign key on the stock movement branch column.');
            }
            $bindings[$parent] = $fk;
        }
        return $bindings;
    }

    private function bindMovements(string $parent, bool $sqlite): void
    {
        $invalid = DB::table(self::MOVEMENTS.' as m')->leftJoin($parent.' as p', 'm.ra_branch_id', '=', 'p.id')
            ->where(fn ($q) => $q->whereNull('p.id')->orWhereColumn('m.ra_shop_id', '<>', 'p.ra_shop_id'));
        if ($invalid->exists()) {
            throw new RuntimeException('A stock movement is missing its original same-shop location.');
        }
        $bindings = $this->bindings();
        $old = $parent === self::LOCATIONS ? self::BRANCHES : self::LOCATIONS;
        if ($sqlite) {
            if (!isset($bindings[$parent])) {
                if (!isset($bindings[$old]) || count($bindings) !== 1) {
                    throw new RuntimeException('Unexpected SQLite movement foreign key before rebuild.');
                }
                $this->rebuildSqliteBinding($old, $parent);
            }
        } else {
            if (!isset($bindings[$parent])) {
                $name = $parent === self::LOCATIONS ? 'ra_movement_location_fk' : 'ra_stock_movements_ra_branch_id_foreign';
                DB::unprepared("ALTER TABLE ra_stock_movements ADD CONSTRAINT {$name} FOREIGN KEY (ra_branch_id)
                    REFERENCES {$parent}(id) ON DELETE RESTRICT ON UPDATE RESTRICT");
            }
            // Two independently resumable DDL steps ensure there is always an enforced parent.
            $bindings = $this->bindings();
            if (!isset($bindings[$parent])) {
                throw new RuntimeException('Replacement stock movement constraint was not installed.');
            }
            if (isset($bindings[$old])) {
                $name = str_replace(chr(96), chr(96).chr(96), $bindings[$old]['name']);
                DB::unprepared('ALTER TABLE ra_stock_movements DROP FOREIGN KEY '.chr(96).$name.chr(96));
            }
        }
        $this->assertBinding($parent);
    }

    private function assertBinding(string $parent): void
    {
        if (array_keys($this->bindings()) !== [$parent]) {
            throw new RuntimeException('Stock movement foreign key verification failed.');
        }
    }

    private function rebuildSqliteBinding(string $from, string $to): void
    {
        // Preserve the original CHECK/default clauses, custom indexes, triggers, and AUTOINCREMENT high-water mark.
        $table = self::MOVEMENTS;
        $temp = 'ra_movement_location_rebuild';
        $sql = DB::scalar("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
        $sql = preg_replace('/^CREATE\s+TABLE\s+"?ra_stock_movements"?(?=\s*\()/i', "CREATE TABLE {$temp}", $sql, 1, $tables);
        $sql = preg_replace('/(\bforeign\s+key\s*\(\s*"?ra_branch_id"?\s*\)\s*references\s+)"?'.$from.'"?\s*(?=\()/i',
            '$1"'.$to.'"', $sql, 1, $keys);
        if ($tables !== 1 || $keys !== 1 || Schema::hasTable($temp)) {
            throw new RuntimeException('Unexpected movement table SQL or an existing SQLite rebuild table.');
        }
        if (DB::selectOne("SELECT 1 FROM sqlite_master AS s JOIN pragma_foreign_key_list(s.name) AS fk
            WHERE s.type = 'table' AND fk.[table] = ? LIMIT 1", [$table])) {
            throw new RuntimeException('SQLite movement table has incoming foreign keys requiring a coordinated rebuild.');
        }
        $objects = DB::select("SELECT sql FROM sqlite_master WHERE tbl_name = ? AND type IN ('index','trigger')
            AND sql IS NOT NULL ORDER BY type, name", [$table]);
        $sequence = DB::scalar('SELECT seq FROM sqlite_sequence WHERE name = ?', [$table]);
        $columns = collect(DB::select('PRAGMA table_info(ra_stock_movements)'))->pluck('name')
            ->map(fn ($column) => '"'.str_replace('"', '""', $column).'"')->implode(', ');
        DB::unprepared($sql);
        DB::unprepared("INSERT INTO {$temp} ({$columns}) SELECT {$columns} FROM {$table}");
        DB::unprepared("DROP TABLE {$table}");
        DB::unprepared("ALTER TABLE {$temp} RENAME TO {$table}");
        foreach ($objects as $object) {
            DB::unprepared($object->sql);
        }
        if ($sequence !== null) {
            DB::update('UPDATE sqlite_sequence SET seq = max(seq, ?) WHERE name = ?', [(int) $sequence, $table]);
        }
        if (DB::selectOne("SELECT 1 FROM pragma_foreign_key_check(?) LIMIT 1", [$table])) {
            throw new RuntimeException('SQLite reported an invalid stock movement foreign key after rebuild.');
        }
    }
};
