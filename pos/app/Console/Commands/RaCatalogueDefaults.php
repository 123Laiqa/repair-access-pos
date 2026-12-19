<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 19 Dec call: Series off for every shop (each owner can turn it back on from the Series card at the top of
 * Stock > Device types, Brands & Models), and Brand before Device type for the shops named in --brand-first.
 * Preview unless --apply; the before-values are recorded so --undo puts them back.
 */
class RaCatalogueDefaults extends Command
{
    protected $signature = 'ra:catalogue-defaults {--brand-first=* : Shop ids that put Brand first} {--apply} {--undo}';

    protected $description = 'Series off for all shops and Brand first for named shops (preview unless --apply)';

    public function handle(): int
    {
        foreach (self::change(array_map('intval', (array) $this->option('brand-first')), (bool) $this->option('apply'), (bool) $this->option('undo')) as $l) $this->line($l);
        return self::SUCCESS;
    }

    public static function change(array $brandFirst, bool $apply, bool $undo = false): array
    {
        if (!Schema::hasColumn('ra_shops', 'catalogue_series_enabled') || !Schema::hasColumn('ra_shops', 'catalogue_level_order')) return ['Catalogue settings are not installed yet.'];
        if ($undo) {
            $row = DB::table('ra_audit_logs')->whereNull('ra_shop_id')->where('action', 'catalogue.defaults_applied')->orderByDesc('id')->first();
            if (!$row) return ['Nothing to undo.'];
            $before = json_decode((string) $row->details, true);
            DB::transaction(function () use ($before, $row) {
                foreach ($before as $id => $b) DB::table('ra_shops')->where('id', (int) $id)->update(['catalogue_series_enabled' => (bool) $b[0], 'catalogue_level_order' => $b[1]]);
                DB::table('ra_audit_logs')->where('id', $row->id)->update(['action' => 'catalogue.defaults_undone', 'updated_at' => now()]);
            });
            return ['UNDONE: '.count($before).' shops put back.'];
        }
        $shops = DB::table('ra_shops')->orderBy('id')->get(['id', 'name', 'catalogue_series_enabled', 'catalogue_level_order']);
        $out = []; $before = [];
        foreach ($shops as $s) {
            $wantOrder = in_array((int) $s->id, $brandFirst, true) ? 'brand' : $s->catalogue_level_order;
            $changes = [];
            if ($s->catalogue_series_enabled) $changes[] = 'Series on -> off';
            if ($wantOrder !== $s->catalogue_level_order) $changes[] = 'order -> Brand first';
            if ($changes) { $out[] = "  #$s->id $s->name: ".implode(', ', $changes); $before[$s->id] = [(bool) $s->catalogue_series_enabled, $s->catalogue_level_order]; }
        }
        array_unshift($out, count($before).' of '.$shops->count().' shops change'.($apply ? '' : ' (preview: nothing changed)').':');
        if (!$apply || !$before) return $out;
        DB::transaction(function () use ($before, $brandFirst) {
            foreach (array_keys($before) as $id) DB::table('ra_shops')->where('id', $id)->update(['catalogue_series_enabled' => false]
                + (in_array((int) $id, $brandFirst, true) ? ['catalogue_level_order' => 'brand'] : []));
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => null, 'actor_id' => null, 'action' => 'catalogue.defaults_applied', 'details' => json_encode($before), 'created_at' => now(), 'updated_at' => now()]);
        });
        $out[] = 'APPLIED. Undo: --undo.';
        return $out;
    }
}
