<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Trader alerts about new products and price changes (brief 14 Dec, 03:39).
 *
 * - Off by default. A trader chooses off, manual (review the changes, then press send) or automatic (sent by the scan).
 * - Recipients are only shops linked to the trader, optionally only those in chosen tiers (Standard, Gold, VIP), and
 *   within each shop the owner plus, if chosen, managers and cashiers. Unrelated shops never receive anything.
 * - Each shop is told only about products in categories it can actually order from that trader.
 * - Channels: browser/desktop (shown in POS) and mobile (recorded as sandbox; nothing is pushed from this build).
 * - Changes are found by comparing products with the prices last announced, so the same change is never sent twice.
 */
final class RaTradeNotify
{
    public const MODES = ['off' => 'Off', 'manual' => 'Manual: I review and send', 'automatic' => 'Automatic'];
    public const TIERS = ['standard' => 'Standard', 'gold' => 'Gold', 'vip' => 'VIP'];
    public const CHANNELS = ['browser' => 'Browser / desktop POS', 'mobile' => 'Mobile app'];
    public const ROLES = ['owner' => 'Owner (always)', 'manager' => 'Managers', 'cashier' => 'Cashiers'];

    public static function enabled(): bool
    {
        return RaTradeInvites::enabled() && (bool) config('ra_trade_invites.notify') && Schema::hasTable('ra_trade_notifications');
    }

    public static function settings(int $trader): object
    {
        $row = Schema::hasTable('ra_trade_notify_settings') ? DB::table('ra_trade_notify_settings')->where('trader_shop_id', $trader)->first() : null;
        $j = fn ($v, $d) => $v ? (array) json_decode($v, true) : $d;
        return (object) ['mode' => $row->mode ?? 'off', 'audience' => $row->audience ?? 'all', 'tiers' => $j($row->tiers ?? null, []),
            'channels' => $j($row->channels ?? null, ['browser']), 'roles' => $j($row->roles ?? null, ['owner'])];
    }

    public function save(int $trader, int $actor, array $in): object
    {
        $d = Validator::make($in, [
            'mode' => 'required|in:'.implode(',', array_keys(self::MODES)), 'audience' => 'required|in:all,tiers',
            'tiers' => 'nullable|array', 'tiers.*' => 'in:'.implode(',', array_keys(self::TIERS)),
            'channels' => 'nullable|array', 'channels.*' => 'in:'.implode(',', array_keys(self::CHANNELS)),
            'roles' => 'nullable|array', 'roles.*' => 'in:'.implode(',', array_keys(self::ROLES)),
        ])->validate();
        $tiers = array_values(array_unique($d['tiers'] ?? []));
        $channels = array_values(array_unique($d['channels'] ?? []));
        $roles = array_values(array_unique(array_merge(['owner'], $d['roles'] ?? [])));
        if ($d['audience'] === 'tiers' && !$tiers) throw ValidationException::withMessages(['tiers' => 'Choose at least one tier, or send to all your shops.']);
        if ($d['mode'] !== 'off' && !$channels) throw ValidationException::withMessages(['channels' => 'Choose at least one channel.']);
        $before = self::settings($trader);
        DB::table('ra_trade_notify_settings')->upsert([['trader_shop_id' => $trader, 'mode' => $d['mode'], 'audience' => $d['audience'], 'tiers' => json_encode($tiers),
            'channels' => json_encode($channels), 'roles' => json_encode($roles), 'updated_by' => $actor, 'created_at' => now(), 'updated_at' => now()]],
            ['trader_shop_id'], ['mode', 'audience', 'tiers', 'channels', 'roles', 'updated_by', 'updated_at']);
        // Turning alerts on starts from the current prices: earlier changes are not announced in bulk.
        if ($before->mode === 'off' && $d['mode'] !== 'off') $this->baseline($trader);
        self::audit($actor, $trader, 'trade_notify.settings_changed', ['before' => (array) $before, 'after' => self::settings($trader)]);
        return self::settings($trader);
    }

    public function setTier(int $trader, int $actor, int $shop, ?string $tier): void
    {
        if ($tier !== null && !array_key_exists($tier, self::TIERS)) throw ValidationException::withMessages(['tier' => 'Choose Standard, Gold or VIP.']);
        $n = DB::table('ra_trade_shop_links')->where('trader_shop_id', $trader)->where('ra_shop_id', $shop)->update(['tier' => $tier, 'updated_at' => now()]);
        abort_unless($n, 404);
        self::audit($actor, $trader, 'trade_notify.tier_changed', ['shop_id' => $shop, 'tier' => $tier]);
    }

    /** Records the current prices as already announced. */
    private function baseline(int $trader): void
    {
        foreach ($this->products($trader) as $p) {
            DB::table('ra_trade_notify_prices')->upsert([['trader_shop_id' => $trader, 'ra_product_id' => $p->id, 'price_pence' => (int) $p->price_pence,
                'trade_price_pence' => $p->trade_price_pence, 'created_at' => now(), 'updated_at' => now()]], ['trader_shop_id', 'ra_product_id'], ['price_pence', 'trade_price_pence', 'updated_at']);
        }
    }

    private function products(int $trader)
    {
        return DB::table('ra_products')->where('ra_shop_id', $trader)->where('is_active', true)->orderBy('id')->limit(5000)->get();
    }

    /** New products and price changes since the last announcement: product id => change. */
    public function changes(int $trader): array
    {
        $known = DB::table('ra_trade_notify_prices')->where('trader_shop_id', $trader)->get()->keyBy('ra_product_id');
        $out = [];
        foreach ($this->products($trader) as $p) {
            $k = $known[$p->id] ?? null;
            if (!$k) { $out[$p->id] = ['product' => $p, 'change' => 'new']; continue; }
            if ((int) $k->price_pence !== (int) $p->price_pence || (int) ($k->trade_price_pence ?? -1) !== (int) ($p->trade_price_pence ?? -1)) {
                $out[$p->id] = ['product' => $p, 'change' => 'price', 'old' => $k];
            }
        }
        return $out;
    }

    /** Linked shops that would receive alerts, with the users and the items each may see. */
    public function preview(int $trader): array
    {
        $s = self::settings($trader);
        $changes = $this->changes($trader);
        if (!$changes) return [];
        $products = collect($changes)->pluck('product');
        $lines = RaTradeLines::linesFor($trader, $products);
        $links = DB::table('ra_trade_shop_links as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->where('l.trader_shop_id', $trader)->where('s.status', 'approved')
            ->when($s->audience === 'tiers', fn ($q) => $q->whereIn('l.tier', $s->tiers ?: ['-']))->get(['l.*', 's.name as shop_name']);
        $out = [];
        foreach ($links as $link) {
            $open = RaTradeBuying::available($link);
            $items = [];
            foreach ($changes as $id => $c) {
                if (!in_array($lines[$id] ?? null, $open, true)) continue;   // only what this shop can order from this trader
                $p = $c['product'];
                $items[] = ['product_id' => (int) $id, 'sku' => $p->sku, 'name' => $p->name, 'change' => $c['change'],
                    'new_pence' => (int) RaTradeBuying::prices($link, collect([$p]))[$id],
                    'old_pence' => $c['change'] === 'price' ? (int) ($c['old']->trade_price_pence ?? $c['old']->price_pence) : null];
            }
            if (!$items) continue;
            $users = DB::table('users')->where('ra_shop_id', $link->ra_shop_id)->where('ra_status', 'active')->whereNull('deleted_at')
                ->whereIn('ra_role', $s->roles)->orderBy('id')->pluck('id')->all();
            if ($users) $out[] = ['shop' => (int) $link->ra_shop_id, 'shop_name' => $link->shop_name, 'items' => $items, 'users' => $users];
        }
        return $out;
    }

    /** Sends the current changes once. $trigger: manual (trader pressed send) or automatic (scan). @return int shops alerted */
    public function send(int $trader, string $trigger, ?int $actor = null): int
    {
        abort_unless(self::enabled(), 404);
        $s = self::settings($trader);
        if ($s->mode === 'off' || ($trigger === 'automatic' && $s->mode !== 'automatic')) return 0;
        return DB::transaction(function () use ($trader, $trigger, $actor, $s) {
            DB::table('ra_shops')->where('id', $trader)->lockForUpdate()->first();   // one send per trader at a time
            $changes = $this->changes($trader);
            if (!$changes) return 0;
            $batch = hash('sha256', $trader.'|'.json_encode(collect($changes)->map(fn ($c) => [$c['change'], (int) $c['product']->price_pence, $c['product']->trade_price_pence])->all()));
            $plan = $this->preview($trader);
            $name = (string) DB::table('ra_shops')->where('id', $trader)->value('name');
            $sent = 0;
            foreach ($plan as $p) {
                $new = count(array_filter($p['items'], fn ($i) => $i['change'] === 'new'));
                $title = $name.': '.trim(($new ? $new.' new product'.($new > 1 ? 's' : '') : '').($new && count($p['items']) > $new ? ', ' : '')
                    .(count($p['items']) > $new ? (count($p['items']) - $new).' price change'.(count($p['items']) - $new > 1 ? 's' : '') : ''));
                $ins = DB::table('ra_trade_notifications')->insertOrIgnore(['trader_shop_id' => $trader, 'ra_shop_id' => $p['shop'], 'trigger' => $trigger,
                    'title' => mb_substr($title, 0, 160), 'items' => json_encode($p['items']), 'batch_key' => $batch, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                if (!$ins) continue;
                $id = DB::table('ra_trade_notifications')->where('batch_key', $batch)->where('ra_shop_id', $p['shop'])->value('id');
                foreach ($p['users'] as $u) foreach ($s->channels as $ch) {
                    DB::table('ra_trade_notification_deliveries')->insertOrIgnore(['notification_id' => $id, 'user_id' => $u, 'channel' => $ch,
                        'status' => $ch === 'mobile' ? 'sandbox' : 'recorded', 'created_at' => now(), 'updated_at' => now()]);
                }
                $sent++;
            }
            $this->baseline($trader);
            self::audit($actor, $trader, 'trade_notify.sent', ['trigger' => $trigger, 'shops' => $sent, 'changes' => count($changes)]);
            return $sent;
        });
    }

    /** Automatic mode: run for every trader that chose it. */
    public function scan(): array
    {
        if (!self::enabled()) return [];
        $out = [];
        foreach (DB::table('ra_trade_notify_settings')->where('mode', 'automatic')->pluck('trader_shop_id') as $t) {
            if (RaTradeInvites::isTrader((int) $t)) $out[(int) $t] = $this->send((int) $t, 'automatic');
        }
        return $out;
    }

    /** POS alerts for a user (browser channel). */
    public static function inbox(int $user, int $limit = 50)
    {
        return DB::table('ra_trade_notification_deliveries as d')->join('ra_trade_notifications as n', 'n.id', '=', 'd.notification_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')->where('d.user_id', $user)->where('d.channel', 'browser')->whereColumn('n.ra_shop_id', 'u.ra_shop_id')
            ->orderByDesc('n.id')->limit($limit)->get(['n.*', 'd.id as delivery_id', 'd.read_at']);
    }

    public static function unread(int $user): int
    {
        if (!self::enabled()) return 0;
        return DB::table('ra_trade_notification_deliveries')->where('user_id', $user)->where('channel', 'browser')->whereNull('read_at')->count();
    }

    private static function audit(?int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
