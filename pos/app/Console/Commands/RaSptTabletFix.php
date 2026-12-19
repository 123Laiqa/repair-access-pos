<?php

namespace App\Console\Commands;

use App\Services\Spt\RaSptDashboard;
use App\Services\Spt\RaSptImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Owner-approved on the 19 Dec call: SPT models copied into the wrong POS device type (SPT's plural "iPads" / "Honor Pads"
 * lines were read as Phone) move to the type their SPT device line maps to. Only the model's device type, its brand row
 * under that type, and the model's series (moved with it when every model in the series moves) change. Product ids,
 * repair links, prices and stock are untouched. Dry run unless --apply; every change is recorded so --undo puts it back.
 */
class RaSptTabletFix extends Command
{
    protected $signature = 'ra:spt-type-fix {shop : POS shop id} {--apply : Make the change (otherwise preview only)} {--undo : Put back the last applied change}';

    protected $description = 'Move SPT models whose POS device type differs from their SPT device line (preview unless --apply)';

    private static function id($v): ?string
    {
        $v = is_array($v) ? ($v['_id'] ?? null) : $v;
        return is_string($v) && preg_match('/^[a-f0-9]{24}$/', $v) ? $v : null;
    }

    public function handle(RaSptDashboard $spt): int
    {
        $shop = (int) $this->argument('shop');
        if ($this->option('undo')) { foreach (self::undo($shop) as $l) $this->line($l); return self::SUCCESS; }
        if (!RaSptDashboard::configured()) { $this->line('SPT not configured: nothing to do'); return self::SUCCESS; }
        foreach (self::moves($shop, $spt->all('/devices'), $spt->all('/models'), (bool) $this->option('apply')) as $l) $this->line($l);
        return self::SUCCESS;
    }

    /** Works out (and with $apply makes) the moves. Also used by the test. */
    public static function moves(int $shop, array $devices, array $models, bool $apply): array
    {
        $line = []; foreach ($devices as $d) if ($id = self::id($d)) $line[$id] = trim((string) ($d['name'] ?? ''));
        $links = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'model')->pluck('local_id', 'source_id')->all();
        $types = DB::table('ra_device_types')->where('ra_shop_id', $shop)->pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => (int) $id])->all();
        $moves = [];
        foreach ($models as $m) {
            $mid = self::id($m); $did = self::id($m['device'] ?? null);
            if (!$mid || !$did || !isset($links[$mid])) continue;
            $want = RaSptImport::typeFor($line[$did] ?? '');
            $pm = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $links[$mid])->first();
            if (!$pm || $want === '') continue;
            $have = $pm->device_type_id ? (string) DB::table('ra_device_types')->where('id', $pm->device_type_id)->value('name') : (string) $pm->device_type;
            if (mb_strtolower($have) !== mb_strtolower($want)) $moves[] = ['model' => $pm, 'from' => $have, 'to' => $want, 'line' => $line[$did] ?? ''];
        }
        $out = [count($moves).' models to move'.($apply ? '' : ' (preview: nothing changed)').':'];
        $by = []; foreach ($moves as $mv) $by[$mv['line'].': '.$mv['from'].' -> '.$mv['to']][] = $mv['model']->brand.' '.$mv['model']->model;
        foreach ($by as $k => $list) $out[] = '  '.$k.' ('.count($list).'): '.implode('; ', $list);
        if (!$apply || !$moves) return $out;

        $record = DB::transaction(function () use ($shop, $moves, &$types) {
            $now = now(); $rec = ['models' => [], 'brands_made' => [], 'types_made' => [], 'series' => []];
            foreach ($moves as $mv) {
                $pm = DB::table('ra_catalog_devices')->where('id', $mv['model']->id)->lockForUpdate()->first();
                $t = $types[mb_strtolower($mv['to'])] ?? null;
                if (!$t) { $t = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => $mv['to'], 'created_at' => $now, 'updated_at' => $now]); $types[mb_strtolower($mv['to'])] = $t; $rec['types_made'][] = $t; }
                $b = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $t)->whereRaw('LOWER(name) = ?', [mb_strtolower($pm->brand)])->value('id');
                if (!$b) { $b = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $t, 'name' => $pm->brand, 'created_at' => $now, 'updated_at' => $now]); $rec['brands_made'][] = $b; }
                $rec['models'][] = ['id' => $pm->id, 'device_type_id' => $pm->device_type_id, 'device_type' => $pm->device_type, 'device_brand_id' => $pm->device_brand_id];
                DB::table('ra_catalog_devices')->where('id', $pm->id)->update(['device_type_id' => $t, 'device_type' => $mv['to'], 'device_brand_id' => $b, 'updated_at' => $now]);
                // A series whose models all move goes with them to the new brand row.
                if ($pm->series_id && !isset($rec['series'][$pm->series_id])) {
                    $left = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('series_id', $pm->series_id)->where('device_brand_id', '!=', $b)->exists();
                    $old = DB::table('ra_device_series')->where('ra_shop_id', $shop)->where('id', $pm->series_id)->value('device_brand_id');
                    if ($old !== null && !$left) { $rec['series'][$pm->series_id] = (int) $old; DB::table('ra_device_series')->where('id', $pm->series_id)->update(['device_brand_id' => $b]); }
                }
            }
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => null, 'action' => 'spt.type_fix_applied', 'details' => json_encode($rec), 'created_at' => $now, 'updated_at' => $now]);
            return $rec;
        });
        $out[] = 'APPLIED: '.count($record['models']).' models moved; '.count($record['brands_made']).' brand rows and '.count($record['types_made']).' device types added; '.count($record['series']).' series moved with their models. Undo: --undo.';
        return $out;
    }

    public static function undo(int $shop): array
    {
        $row = DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'spt.type_fix_applied')->orderByDesc('id')->first();
        if (!$row) return ['Nothing to undo.'];
        $rec = json_decode((string) $row->details, true);
        DB::transaction(function () use ($shop, $rec, $row) {
            foreach ($rec['models'] as $m) DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $m['id'])
                ->update(['device_type_id' => $m['device_type_id'], 'device_type' => $m['device_type'], 'device_brand_id' => $m['device_brand_id'], 'updated_at' => now()]);
            foreach ($rec['series'] as $sid => $brand) DB::table('ra_device_series')->where('ra_shop_id', $shop)->where('id', $sid)->update(['device_brand_id' => $brand]);
            foreach ($rec['brands_made'] as $b) if (!DB::table('ra_catalog_devices')->where('device_brand_id', $b)->exists() && !DB::table('ra_device_series')->where('device_brand_id', $b)->exists()) DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('id', $b)->delete();
            foreach ($rec['types_made'] as $t) if (!DB::table('ra_device_brands')->where('device_type_id', $t)->exists()) DB::table('ra_device_types')->where('ra_shop_id', $shop)->where('id', $t)->delete();
            DB::table('ra_audit_logs')->where('id', $row->id)->update(['action' => 'spt.type_fix_undone', 'updated_at' => now()]);
        });
        return ['UNDONE: '.count($rec['models']).' models put back.'];
    }
}
