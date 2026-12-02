<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasColumn('ra_repairs', 'slug')) {
            Schema::table('ra_repairs', function (Blueprint $table) { $table->string('slug', 130)->nullable()->unique(); });
        }
        DB::table('ra_repairs')->select('id','device_model','slug')->whereNull('slug')
            ->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $r) {
                    $base = substr(Str::slug($r->device_model ?: 'device') ?: 'device', 0, 65);
                    for ($attempt=0; $attempt<12; $attempt++) {
                        $slug = $base.'-repair-'.substr(bin2hex(random_bytes(5)), 0, 8);
                        try {
                            DB::table('ra_repairs')->where('id',$r->id)->whereNull('slug')->update(['slug'=>$slug]);
                            break;
                        } catch (\Illuminate\Database\QueryException $e) {
                            if ((string)$e->getCode() !== '23000') { throw $e; }
                            if ($attempt===11) { throw $e; }
                        }
                    }
                }
            });
    }
    public function down(): void { /* Retain stable public identifiers on rollback; do not erase URLs. */ }
};
