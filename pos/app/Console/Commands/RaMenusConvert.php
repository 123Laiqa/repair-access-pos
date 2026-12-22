<?php

namespace App\Console\Commands;

use App\Services\RaStarterMenus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Moves existing shops onto the starter sidebar and back (18 Dec brief). Changes ra_shops.menu_style only:
 * no shop data, roles, branches, feature switches, billing or integrations are touched. Every change is
 * recorded in ra_menu_style_changes, so a batch can be undone exactly. Repeatable: shops already on a starter
 * menu are skipped, and a shop whose owner chose the full sidebar is left alone unless named with --include-full.
 */
class RaMenusConvert extends Command
{
    protected $signature = 'ra:menus
        {--list : Read-only inventory of shops and their sidebar}
        {--shops= : Comma-separated shop ids to move onto the starter sidebar}
        {--include-full : Also move named shops whose owner chose the full sidebar}
        {--revert= : Undo a batch id, or "last"}
        {--dry-run : Show what would change and change nothing}';

    protected $description = 'Inventory, convert or revert shops on the starter sidebar (layout only, audited, reversible)';

    public function handle(): int
    {
        if (!Schema::hasColumn('ra_shops', 'menu_style') || !Schema::hasTable('ra_menu_style_changes')) {
            $this->error('The menu tables are not installed. Run the migrations first.');
            return self::FAILURE;
        }
        if ($this->option('list')) return $this->inventory();
        if ($this->option('revert')) return $this->revert((string) $this->option('revert'));
        if ($this->option('shops')) return $this->convert();
        $this->error('Choose --list, --shops=ID,ID or --revert=BATCH|last.');
        return self::FAILURE;
    }

    private function target(object $shop): string
    {
        return ['trade' => 'starter_trade', 'both' => 'starter_both'][$shop->business_mode ?? 'retail'] ?? 'starter_retail';
    }

    private function inventory(): int
    {
        $mode = Schema::hasColumn('ra_shops', 'business_mode');
        $rows = DB::table('ra_shops')->orderBy('id')->get(array_merge(['id', 'name', 'slug', 'status', 'menu_style', 'created_at'], $mode ? ['business_mode'] : []));
        $this->line('starter switch (RA_STARTER_MENUS): '.(config('ra_starter_menus.enabled') ? 'on' : 'off'));
        foreach ($rows as $s) {
            $users = DB::table('users')->where('ra_shop_id', $s->id)->count();
            $this->line(sprintf('  #%d %s (%s) status=%s mode=%s sidebar=%s users=%d created=%s damaged-stock=%s', $s->id, $s->name, $s->slug, $s->status,
                $s->business_mode ?? 'retail', $s->menu_style ?? 'default-full', $users, substr((string) $s->created_at, 0, 10),
                \App\Support\RaShopFeatures::allows((int) $s->id, 'damaged-stock') ? 'on' : 'off'));
        }
        return self::SUCCESS;
    }

    private function convert(): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->option('shops'))))));
        $dry = (bool) $this->option('dry-run');
        $batch = (string) Str::uuid();
        $changed = 0;
        DB::transaction(function () use ($ids, $dry, $batch, &$changed) {
            foreach ($ids as $id) {
                $shop = DB::table('ra_shops')->where('id', $id)->lockForUpdate()->first();
                if (!$shop) { $this->warn("  #$id not found, skipped"); continue; }
                $from = $shop->menu_style;
                if (in_array($from, RaStarterMenus::STYLES, true)) { $this->line("  #$id {$shop->name}: already on $from, skipped"); continue; }
                if ($from === 'full' && !$this->option('include-full')) { $this->line("  #$id {$shop->name}: owner chose the full sidebar, skipped"); continue; }
                $to = $this->target($shop);
                $this->line("  #$id {$shop->name}: ".($from ?? 'default-full')." -> $to".($dry ? ' (dry run)' : ''));
                if ($dry) continue;
                DB::table('ra_shops')->where('id', $id)->update(['menu_style' => $to]);
                DB::table('ra_menu_style_changes')->insert(['batch' => $batch, 'ra_shop_id' => $id, 'from_style' => $from, 'to_style' => $to,
                    'action' => 'convert', 'actor' => 'console', 'changed_at' => now()]);
                $changed++;
            }
        });
        $this->line($dry ? 'DRY RUN: nothing changed' : "CONVERTED=$changed batch=$batch");
        if (!$dry && $changed && !config('ra_starter_menus.enabled')) $this->warn('RA_STARTER_MENUS is off: these shops keep the full sidebar until it is switched on.');
        return self::SUCCESS;
    }

    private function revert(string $batch): int
    {
        if ($batch === 'last') {
            $batch = (string) DB::table('ra_menu_style_changes')->where('action', 'convert')->orderByDesc('id')->value('batch');
            if ($batch === '') { $this->line('Nothing to revert.'); return self::SUCCESS; }
        }
        $rows = DB::table('ra_menu_style_changes')->where('batch', $batch)->where('action', 'convert')->get();
        if ($rows->isEmpty()) { $this->error("No conversion batch $batch."); return self::FAILURE; }
        $dry = (bool) $this->option('dry-run');
        $undo = (string) Str::uuid();
        $restored = 0;
        DB::transaction(function () use ($rows, $dry, $undo, $batch, &$restored) {
            foreach ($rows as $r) {
                $now = DB::table('ra_shops')->where('id', $r->ra_shop_id)->lockForUpdate()->value('menu_style');
                // Only undo what this batch set; an owner who switched since keeps their own choice.
                if ($now !== $r->to_style) { $this->line("  #{$r->ra_shop_id}: changed since ($now), left alone"); continue; }
                $this->line("  #{$r->ra_shop_id}: {$r->to_style} -> ".($r->from_style ?? 'default-full').($dry ? ' (dry run)' : ''));
                if ($dry) continue;
                DB::table('ra_shops')->where('id', $r->ra_shop_id)->update(['menu_style' => $r->from_style]);
                DB::table('ra_menu_style_changes')->insert(['batch' => $undo, 'ra_shop_id' => $r->ra_shop_id, 'from_style' => $r->to_style,
                    'to_style' => $r->from_style, 'action' => 'revert', 'actor' => 'console:'.substr($batch, 0, 8), 'changed_at' => now()]);
                $restored++;
            }
        });
        $this->line($dry ? 'DRY RUN: nothing changed' : "REVERTED=$restored of batch $batch");
        return self::SUCCESS;
    }
}
