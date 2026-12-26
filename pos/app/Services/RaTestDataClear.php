<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin's "Clear test data": one shop at a time, before its POS is handed over. Every row is copied to an encrypted
 * file first and the clear is one transaction, so it can be put back for RA_CLEAR_TEST_DATA_UNDO_DAYS days.
 */
class RaTestDataClear
{
    public const CHOICES = ['orders' => 'Just the orders', 'all' => 'Orders, all the stock and prices'];

    public static function enabled(): bool
    {
        return (bool) config('ra_clear_test_data.enabled') && Schema::hasTable('ra_test_data_clears');
    }

    /** @return list<string> the lists in config that this choice clears */
    public static function lists(string $choice, bool $chats): array
    {
        return array_values(array_filter(['orders', $choice === 'all' ? 'stock' : null, $chats ? 'chats' : null]));
    }

    /** Tables to clear, the ones that point at others first. */
    public static function tables(array $lists): array
    {
        $map = [];
        foreach ($lists as $l) $map += (array) config("ra_clear_test_data.$l");
        $map = array_filter($map, fn ($p, $t) => Schema::hasTable($t), ARRAY_FILTER_USE_BOTH);
        $points = []; // table => tables it points at
        foreach (array_keys($map) as $t) {
            $points[$t] = [];
            foreach (Schema::getForeignKeys($t) as $f) if (array_key_exists($f['foreign_table'], $map) && $f['foreign_table'] !== $t && $f['on_delete'] !== 'set null') $points[$t][$f['foreign_table']] = true;
            if (is_array($map[$t])) $points[$t][$map[$t][1]] = true;
        }
        $out = [];
        while ($points) {
            $held = array_replace([], ...array_values($points));
            $free = array_diff_key($points, $held);
            if (!$free) throw new \LogicException('Tables point at each other: '.implode(', ', array_keys($points)));
            foreach (array_keys($free) as $t) { $out[$t] = $map[$t]; unset($points[$t]); }
        }

        return $out;
    }

    private static function rows(string $table, ?array $of, int $shop, array $map)
    {
        $q = DB::table($table);

        return $of ? $q->whereIn($of[0], self::rows($of[1], $map[$of[1]] ?? null, $shop, $map)->select('id')) : $q->where('ra_shop_id', $shop);
    }

    private static function remove(string $t, ?array $of, int $shop, array $map): int
    {
        $rows = self::rows($t, $of, $shop, $map);
        if (!collect(Schema::getForeignKeys($t))->contains('foreign_table', $t)) return $rows->delete();
        $n = 0; // rows that point at an earlier row of the same table: newest first
        foreach ($rows->orderByDesc('id')->pluck('id') as $id) $n += DB::table($t)->where('id', $id)->delete();

        return $n;
    }

    /** What is there now, for the page. */
    public function look(int $shop): array
    {
        $n = fn (string $t) => Schema::hasTable($t) ? DB::table($t)->where('ra_shop_id', $shop)->count() : 0;
        $last = collect(['ra_sales', 'ra_repairs', 'ra_storefront_requests', 'ra_public_repair_requests'])->map(fn ($t) => Schema::hasTable($t) ? DB::table($t)->where('ra_shop_id', $shop)->max('created_at') : null)->filter()->max();

        return ['sales' => $n('ra_sales'), 'repairs' => $n('ra_repairs'), 'bookings' => $n('ra_public_repair_requests'), 'web' => $n('ra_storefront_requests') + $n('ra_trade_web_orders'), 'bought' => $n('ra_catalog_buy_intakes'),
            'chats' => $n('ra_live_chat_threads') + $n('ra_support_chat_threads') + $n('ra_buyer_threads') + $n('ra_agent_pro_chats') + $n('ra_marketing_studio_chats'), 'products' => $n('ra_products'), 'phones' => $n('ra_serial_units'),
            'repair_prices' => $n('ra_repair_services'), 'device_prices' => $n('ra_device_sell_prices') + $n('ra_sell_valuations'), 'customers' => $n('ra_customers'), 'last' => $last];
    }

    /** Why this shop can't be cleared, or null. A shop in real use is refused, whatever is typed. */
    public function refused(int $shop): ?string
    {
        if (Schema::hasColumn('ra_shop_plans', 'delivered_on') && DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->whereNotNull('delivered_on')->exists()) return 'This POS has already been delivered to its customer, so its records are real.';
        if (DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shop)->whereIn('status', ['initiating', 'checkout_pending', 'reconciliation_required'])->exists()) return 'A card payment is still in progress. Try again when it has finished.';
        if (DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shop)->where('mode', 'live')->whereNotNull('paid_at')->exists()
            || (Schema::hasTable('ra_terminal_payments') && DB::table('ra_terminal_payments')->where('ra_shop_id', $shop)->whereNotIn('status', ['pending', 'failed', 'cancelled'])->exists())) return 'This shop has taken a real card payment. Payment records must be kept.';

        return null;
    }

    public function clear(int $shop, int $staff, string $choice, bool $chats): object
    {
        abort_unless(self::enabled() && isset(self::CHOICES[$choice]), 404);
        $lists = self::lists($choice, $chats);
        $map = self::tables($lists);
        $file = 'cleared-test-data/'.$shop.'-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(6)).'.dat';
        try {
            return DB::transaction(function () use ($shop, $staff, $lists, $map, $file) {
                DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first() ?? abort(404);
                if ($why = $this->refused($shop)) throw ValidationException::withMessages(['shop' => $why]);
                $counts = [];
                $path = Storage::disk('local')->path($file);
                if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
                $out = fopen($path, 'xb') ?: throw new \RuntimeException('The copy could not be written.');
                $put = function (array $x) use ($out) { $line = Crypt::encryptString(json_encode($x, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION))."\n"; if (fwrite($out, $line) !== strlen($line)) throw new \RuntimeException('The copy could not be written.'); };
                foreach ($map as $t => $of) {
                    $n = 0; $some = [];
                    $worked = collect(Schema::getColumns($t))->filter(fn ($c) => !empty($c['generation']))->pluck('name', 'name')->all(); // the database fills these itself
                    foreach (self::rows($t, $of, $shop, $map)->cursor() as $row) { $some[] = array_map(fn ($v) => is_string($v) && !mb_check_encoding($v, 'UTF-8') ? ['b64' => base64_encode($v)] : $v, array_diff_key((array) $row, $worked)); $n++; if (count($some) === 200) { $put(['t' => $t, 'rows' => $some]); $some = []; } }
                    if ($some) $put(['t' => $t, 'rows' => $some]);
                    if ($n) $counts[$t] = $n;
                }
                // Links that the database empties by itself in rows that stay, or in rows cleared later than the one they point at.
                foreach ($this->emptied($map) as [$t, $col, $to]) {
                    $key = Schema::hasColumn($t, 'id') ? 'id' : 'ra_shop_id'; // one row for each shop
                    $keep = DB::table($t)->whereIn($col, self::rows($to, $map[$to], $shop, $map)->select('id'))->pluck($col, $key)->all();
                    if ($keep) $put(['t' => $t, 'col' => $col, 'key' => $key, 'links' => $keep]);
                }
                if (!fflush($out) || !fclose($out)) throw new \RuntimeException('The copy could not be written.');
                @chmod($path, 0600);
                foreach ($map as $t => $of) if (($counts[$t] ?? 0) !== ($gone = self::remove($t, $of, $shop, $map))) throw new \RuntimeException("$t: copied ".($counts[$t] ?? 0).", cleared $gone.");
                $id = DB::table('ra_test_data_clears')->insertGetId(['ra_shop_id' => $shop, 'user_id' => $staff, 'what' => implode(',', $lists), 'counts' => json_encode($counts), 'file' => $file,
                    'undo_until' => now()->addDays((int) config('ra_clear_test_data.undo_days')), 'created_at' => now(), 'updated_at' => now()]);
                $this->audit($shop, $staff, 'test_data.cleared', ['clear_id' => $id, 'what' => $lists, 'rows' => array_sum($counts)]);

                return DB::table('ra_test_data_clears')->find($id);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($file);
            throw $e;
        }
    }

    /** Puts the last clear back exactly as it was, all of it or nothing. */
    public function undo(int $id, int $staff): object
    {
        return DB::transaction(function () use ($id, $staff) {
            $c = DB::table('ra_test_data_clears')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $fail = fn (string $m) => throw ValidationException::withMessages(['shop' => $m]);
            if ($c->undone_at) $fail('This was already put back.');
            if (!$c->file || $c->undo_until < now()->toDateTimeString() || !Storage::disk('local')->exists($c->file)) $fail('The time to put this back has passed.');
            if (DB::table('ra_test_data_clears')->where('ra_shop_id', $c->ra_shop_id)->where('id', '>', $id)->whereNull('undone_at')->exists()) $fail('Put the newer one back first.');
            $blocks = []; $links = [];
            foreach (file(Storage::disk('local')->path($c->file), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $x = json_decode(Crypt::decryptString($line), true, 512, JSON_THROW_ON_ERROR);
                isset($x['links']) ? $links[] = $x : $blocks[] = $x;
            }
            $back = []; $late = collect($links)->groupBy('t');
            try {
                // Tables in the opposite order; inside a table the first rows first.
                foreach (array_merge(...array_values(array_reverse(collect($blocks)->groupBy('t')->map->all()->all()))) as $b) {
                    // A link to a row that comes back later is filled in at the end.
                    $empty = collect($late->get($b['t'], []))->pluck('col')->unique()->mapWithKeys(fn ($col) => [$col => null])->all();
                    foreach (array_chunk($b['rows'], 50) as $some) DB::table($b['t'])->insert(array_map(fn ($r) => array_replace(array_map(fn ($v) => is_array($v) ? base64_decode($v['b64']) : $v, $r), $empty), $some));
                    $back[$b['t']] = ($back[$b['t']] ?? 0) + count($b['rows']);
                }
                foreach ($links as $l) foreach ($l['links'] as $row => $to) DB::table($l['t'])->where($l['key'], $row)->whereNull($l['col'])->update([$l['col'] => $to]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $fail('Something new in this shop has the same number or code as a cleared record, so nothing was put back.');
            }
            $was = json_decode($c->counts, true); ksort($was); ksort($back);
            if ($was !== $back) throw new \RuntimeException('The copy does not match what was cleared.');
            DB::table('ra_test_data_clears')->where('id', $id)->update(['undone_at' => now(), 'undone_by' => $staff, 'updated_at' => now()]);
            $this->audit((int) $c->ra_shop_id, $staff, 'test_data.put_back', ['clear_id' => $id, 'rows' => array_sum($back)]);

            return DB::table('ra_test_data_clears')->find($id);
        });
    }

    /** The copies are removed when their time is over. Runs once a day. */
    public static function tidy(): int
    {
        if (!Schema::hasTable('ra_test_data_clears')) return 0;
        $n = 0;
        foreach (DB::table('ra_test_data_clears')->whereNotNull('file')->where('undo_until', '<', now())->get(['id', 'file']) as $c) {
            Storage::disk('local')->delete($c->file);
            $n += DB::table('ra_test_data_clears')->where('id', $c->id)->update(['file' => null, 'updated_at' => now()]);
        }

        return $n;
    }

    /** @return list<array{0:string,1:string,2:string}> [table, column, cleared table] where the database sets the link to nothing */
    private function emptied(array $map): array
    {
        $out = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $t) foreach (Schema::getForeignKeys($t) as $f) {
            if ($f['on_delete'] === 'set null' && array_key_exists($f['foreign_table'], $map)) $out[] = [$t, $f['columns'][0], $f['foreign_table']];
        }

        return $out;
    }

    private function audit(int $shop, int $staff, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $staff, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
