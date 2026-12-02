<?php
/** W106.1 resumable, non-destructive recovery from MariaDB identifier-length failure. */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    // IMPORTANT: Laravel artisan migrate --pretend makes Laravel DB::select and Schema::hasColumn
    // report empty results. Metadata checks MUST bypass the connection's pretend query recorder.
    // This raw PDO path executes READ-ONLY information_schema SELECTs, never SQL writes.
    private function metadataCount(string $sql, array $params): int {
        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw new RuntimeException('W106.2: Cannot inspect MySQL metadata; no schema changes attempted.');
        }
        return (int) $stmt->fetchColumn();
    }
    private function tableExists(string $table): bool {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return Schema::hasTable($table);
        }
        return $this->metadataCount(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        ) > 0;
    }
    private function columnExists(string $table, string $column): bool {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return Schema::hasColumn($table, $column);
        }
        return $this->metadataCount(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        ) > 0;
    }
    private function hasFk(string $table, string $column): bool {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $quoted = '"' . str_replace('"', '""', $table) . '"';
            foreach ($pdo->query("PRAGMA foreign_key_list($quoted)") as $fk) {
                if ($fk['from'] === $column) return true;
            }
            return false;
        }
        return $this->metadataCount(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        ) > 0;
    }
    private function hasIndex(string $table, string $index): bool {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $quoted = '"' . str_replace('"', '""', $table) . '"';
            foreach ($pdo->query("PRAGMA index_list($quoted)") as $idx) {
                if ($idx['name'] === $index) return true;
            }
            return false;
        }
        return $this->metadataCount(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        ) > 0;
    }
    private function requireColumns(string $table, array $names): void {
        if (!$this->tableExists($table)) {
            throw new RuntimeException("W106.2 recovery REFUSED: missing table $table. No tables dropped.");
        }
        foreach ($names as $name) {
            if (!$this->columnExists($table, $name)) {
                throw new RuntimeException("W106.2 recovery REFUSED: missing $table.$name. No tables dropped.");
            }
        }
    }
    private function fk(string $table, string $column, string $target, string $shortName): void {
        if ($this->hasFk($table,$column)) return;
        Schema::table($table,function(Blueprint $t) use($column,$target,$shortName){
            $t->foreign($column,$shortName)->references('id')->on($target)->restrictOnDelete();
        });
    }
    private function idx(string $table, array $cols, string $name, bool $unique=false): void {
        if ($this->hasIndex($table,$name)) return;
        Schema::table($table,function(Blueprint $t) use($cols,$name,$unique){
            if ($unique) $t->unique($cols,$name); else $t->index($cols,$name);
        });
    }
    public function up():void {
        if (!$this->tableExists('ra_repair_storage_locations')) {
            Schema::create('ra_repair_storage_locations',function(Blueprint $t){
                $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('created_by');
                $t->string('location_code',60);$t->string('description',240);$t->boolean('is_active')->default(true);$t->timestamps();
            });
        }
        $this->requireColumns('ra_repair_storage_locations',['id','ra_shop_id','ra_branch_id','created_by','location_code','description','is_active']);
        $this->fk('ra_repair_storage_locations','ra_shop_id','ra_shops','ra_w106_loc_shop_fk');
        $this->fk('ra_repair_storage_locations','ra_branch_id','ra_branches','ra_w106_loc_branch_fk');
        $this->fk('ra_repair_storage_locations','created_by','users','ra_w106_loc_creator_fk');
        $this->idx('ra_repair_storage_locations',['ra_shop_id','ra_branch_id','location_code'],'ra_w106_unique_branch_bin',true);
        $this->idx('ra_repair_storage_locations',['ra_shop_id','ra_branch_id','is_active'],'ra_w106_location_scope');

        if (!$this->tableExists('ra_repair_storage_positions')) {
            Schema::create('ra_repair_storage_positions',function(Blueprint $t){
                $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');
                $t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('ra_repair_storage_location_id');
                $t->unsignedBigInteger('updated_by');$t->timestamps();
            });
        }
        $this->requireColumns('ra_repair_storage_positions',['id','ra_shop_id','ra_branch_id','ra_repair_id','ra_repair_storage_location_id','updated_by']);
        $this->fk('ra_repair_storage_positions','ra_shop_id','ra_shops','ra_w106_pos_shop_fk');
        $this->fk('ra_repair_storage_positions','ra_branch_id','ra_branches','ra_w106_pos_branch_fk');
        $this->fk('ra_repair_storage_positions','ra_repair_id','ra_repairs','ra_w106_pos_repair_fk');
        // SHORT named FK fixes 64-byte MySQL/MariaDB identifier limit.
        $this->fk('ra_repair_storage_positions','ra_repair_storage_location_id','ra_repair_storage_locations','ra_w106_pos_location_fk');
        $this->fk('ra_repair_storage_positions','updated_by','users','ra_w106_pos_actor_fk');
        $this->idx('ra_repair_storage_positions',['ra_repair_id'],'ra_w106_one_position_per_repair',true);
        $this->idx('ra_repair_storage_positions',['ra_shop_id','ra_branch_id','ra_repair_storage_location_id'],'ra_w106_bin_occupancy');

        if (!$this->tableExists('ra_repair_storage_movements')) {
            Schema::create('ra_repair_storage_movements',function(Blueprint $t){
                $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');
                $t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('from_location_id')->nullable();
                $t->unsignedBigInteger('to_location_id');$t->unsignedBigInteger('performed_by');
                $t->string('reference',160);$t->text('reason');$t->timestamp('created_at')->useCurrent();
            });
        }
        if ($this->tableExists('ra_repair_storage_movements')) {
        $this->requireColumns('ra_repair_storage_movements',['id','ra_shop_id','ra_branch_id','ra_repair_id','from_location_id','to_location_id','performed_by','reference','reason','created_at']);
        $this->fk('ra_repair_storage_movements','ra_shop_id','ra_shops','ra_w106_move_shop_fk');
        $this->fk('ra_repair_storage_movements','ra_branch_id','ra_branches','ra_w106_move_branch_fk');
        $this->fk('ra_repair_storage_movements','ra_repair_id','ra_repairs','ra_w106_move_repair_fk');
        $this->fk('ra_repair_storage_movements','from_location_id','ra_repair_storage_locations','ra_w106_move_from_fk');
        $this->fk('ra_repair_storage_movements','to_location_id','ra_repair_storage_locations','ra_w106_move_to_fk');
        $this->fk('ra_repair_storage_movements','performed_by','users','ra_w106_move_actor_fk');
        $this->idx('ra_repair_storage_movements',['ra_shop_id','ra_branch_id','ra_repair_id','id'],'ra_w106_movement_history');
        }
    }
    public function down():void {
        // Deliberately refuses automatic drops: this recovery must preserve production records.
        throw new RuntimeException('W106.1 production down() intentionally disabled; use reviewed recovery plan.');
    }
};
