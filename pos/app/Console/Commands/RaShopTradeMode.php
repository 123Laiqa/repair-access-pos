<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 19 Dec call: SPT Manchester sells parts to other shops, so it must see "Invite a shop". It was created as a
 * retail-only shop, which hides every trade page. This sets the shop to retail + trade ("both") and moves a retail
 * starter menu to the both menu, nothing else (no plan, price or user change). Before-values are recorded so --undo
 * puts them back. Preview unless --apply.
 */
class RaShopTradeMode extends Command
{
    protected $signature = 'ra:shop-trade-mode {shop : POS shop id} {--apply : Make the change} {--undo : Put back the last change}';

    protected $description = 'Set a shop to retail + trade so it sees the trade pages (preview unless --apply)';

    public function handle(): int
    {
        foreach (self::change((int) $this->argument('shop'), (bool) $this->option('apply'), (bool) $this->option('undo')) as $l) $this->line($l);
        return self::SUCCESS;
    }

    public static function change(int $shop, bool $apply, bool $undo = false): array
    {
        $s = DB::table('ra_shops')->where('id', $shop)->first(['id', 'name', 'business_mode', 'menu_style', 'status']);
        if (!$s) return ['No such shop.'];
        if ($undo) {
            $row = DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'shop.trade_mode_on')->orderByDesc('id')->first();
            if (!$row) return ['Nothing to undo.'];
            $b = json_decode((string) $row->details, true);
            DB::transaction(function () use ($shop, $b, $row) {
                DB::table('ra_shops')->where('id', $shop)->update(['business_mode' => $b['business_mode'], 'menu_style' => $b['menu_style']]);
                DB::table('ra_audit_logs')->where('id', $row->id)->update(['action' => 'shop.trade_mode_undone', 'updated_at' => now()]);
            });
            return ["UNDONE: $s->name back to mode=".$b['business_mode'].' menu='.($b['menu_style'] ?? 'none').'.'];
        }
        $mode = $s->business_mode ?: 'retail';
        $menu = $s->menu_style === 'starter_retail' || $s->menu_style === 'starter_trade' ? 'starter_both' : $s->menu_style;
        $out = ["$s->name (#$s->id) status=$s->status: mode $mode -> both; menu ".($s->menu_style ?? 'none').' -> '.($menu ?? 'none')];
        if ($mode === 'both') return array_merge($out, ['Already retail + trade: nothing to do.']);
        if (!$apply) return array_merge($out, ['Preview only: nothing changed.']);
        DB::transaction(function () use ($s, $menu) {
            DB::table('ra_shops')->where('id', $s->id)->update(['business_mode' => 'both', 'menu_style' => $menu]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $s->id, 'actor_id' => null, 'action' => 'shop.trade_mode_on',
                'details' => json_encode(['business_mode' => $s->business_mode, 'menu_style' => $s->menu_style]), 'created_at' => now(), 'updated_at' => now()]);
        });
        return array_merge($out, ['APPLIED. Undo: --undo.']);
    }
}
