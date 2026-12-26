<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaTestDataClear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RaTestDataClearTest extends TestCase
{
    use RefreshDatabase;

    private array $shops = [];
    private User $admin;
    private array $made = [];
    private int $shop = 0;
    private int $next = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['ra_clear_test_data.enabled' => true]);
        $this->admin = User::forceCreate(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => bcrypt('x'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        foreach (['Sample One', 'Sample Two'] as $n) $this->shops[] = DB::table('ra_shops')->insertGetId(['name' => $n, 'slug' => strtolower(str_replace(' ', '-', $n)), 'contact_email' => 'a@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A row with every needed column filled in, whatever the table. */
    private function row(string $table, array $with): int
    {
        $r = [];
        $with = array_intersect_key($with, array_flip(Schema::getColumnListing($table)));
        // A needed link to another table: make (or reuse) that row, in the same shop.
        $null = collect(Schema::getColumns($table))->pluck('nullable', 'name');
        foreach (Schema::getForeignKeys($table) as $f) {
            $c = $f['columns'][0]; $to = $f['foreign_table'];
            if ($null[$c] || isset($with[$c]) || $to === $table) continue;
            $with[$c] = $to === 'users' ? $this->admin->id : ($this->made[$this->shop][$to] ?? $this->row($to, ['ra_shop_id' => $this->shop]));
        }
        foreach (Schema::getColumns($table) as $c) {
            if ($c['auto_increment'] || $c['nullable'] || $c['default'] !== null || array_key_exists($c['name'], $with)) continue;
            $t = strtolower($c['type_name']);
            $r[$c['name']] = match (true) {
                str_contains($t, 'int') => in_array($c['name'], ['created_by', 'user_id', 'actor_id']) ? $this->admin->id : (str_ends_with($c['name'], '_id') ? ++$this->next : 1),
                str_contains($t, 'date'), str_contains($t, 'time') => '2026-12-01 10:00:00',
                str_starts_with($c['type'], 'enum') => trim(explode(',', substr($c['type'], 5, -1))[0], "'"),
                $t === 'json', str_contains($t, 'text') => '{"a":1}',
                $t === 'decimal' => 1,
                default => substr(bin2hex(random_bytes(16)), 0, min(30, (int) (preg_match('/\((\d+)\)/', $c['type'], $m) ? $m[1] : 30))),
            };
        }

        if (!Schema::hasColumn($table, 'id')) { DB::table($table)->insert(array_replace($r, $with)); $id = 0; } else $id = (int) DB::table($table)->insertGetId(array_replace($r, $with));

        return $this->made[$this->shop][$table] = $this->made[$this->shop][$table] ?? $id;
    }

    private function fill(int $shop): void
    {
        $this->shop = $shop;
        $this->row('ra_branches', ['ra_shop_id' => $shop, 'name' => 'Main']);
        $this->row('ra_customers', ['ra_shop_id' => $shop, 'name' => 'Alex Sample']);
        // One row in every table that can be cleared, joined to the same sale, repair and product.
        $lists = array_merge(config('ra_clear_test_data.orders'), config('ra_clear_test_data.stock'), config('ra_clear_test_data.chats'));
        foreach (array_keys(array_reverse(RaTestDataClear::tables(['orders', 'stock', 'chats']))) as $t) {
            if (isset($this->made[$shop][$t])) continue;
            $w = ['ra_shop_id' => $shop];
            if ($lists[$t]) $w[$lists[$t][0]] = $this->made[$shop][$lists[$t][1]];
            foreach (['ra_sale_id' => 'ra_sales', 'ra_repair_id' => 'ra_repairs', 'ra_product_id' => 'ra_products', 'product_id' => 'ra_products', 'ra_branch_id' => 'ra_branches', 'ra_customer_id' => 'ra_customers'] as $c => $to) if (isset($this->made[$shop][$to])) $w[$c] = $this->made[$shop][$to];
            if ($t === 'ra_stripe_payment_attempts') $w += ['status' => 'expired_verified', 'mode' => 'test'];
            if ($t === 'ra_terminal_payments') $w['status'] = 'failed';
            $this->row($t, $w);
        }
        $this->row('ra_margin_evidence', ['ra_shop_id' => $shop, 'resale_source_evidence_id' => $this->made[$shop]['ra_margin_evidence']]);
        $this->row('ra_website_fulfilment', ['ra_shop_id' => $shop, 'postage_product_id' => $this->made[$shop]['ra_products']]);
    }

    /** Every table's rows, to compare before and after. */
    private function picture(): array
    {
        $out = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $t) if (!in_array($t, ['ra_test_data_clears', 'ra_audit_logs', 'migrations', 'sessions', 'cache', 'users'])) {
            $rows = DB::table($t)->get()->map(fn ($r) => json_encode($r))->sort()->values()->all();
            if ($rows) $out[$t] = $rows;
        }

        return $out;
    }

    private function send(int $shop, array $with)
    {
        $r = $this->actingAs($this->admin)->post(route('ra.admin.clear-test-data.clear', $shop), $with + ['name' => DB::table('ra_shops')->where('id', $shop)->value('name')]);
        if ($r->status() === 500) throw $r->exception;

        return $r;
    }

    public function test_just_the_orders_keeps_stock_prices_customers_and_the_other_shop(): void
    {
        [$a, $b] = $this->shops;
        $this->fill($a); $this->fill($b);
        $before = $this->picture();
        $this->actingAs($this->admin)->get(route('ra.admin.clear-test-data.show', $a))->assertOk()->assertSee('1 sales, 1 repairs');
        $this->assertSame($before, $this->picture(), 'Looking clears nothing.');
        $this->send($a, ['what' => 'orders'])->assertSessionHasNoErrors()->assertRedirect(route('ra.admin.clear-test-data.show', $a));
        foreach (['ra_sales', 'ra_repairs', 'ra_repair_photos', 'ra_public_repair_requests', 'ra_checkout_requests'] as $t) $this->assertSame([$b], DB::table($t)->pluck('ra_shop_id')->all(), $t);
        foreach (config('ra_clear_test_data.orders') as $t => $of) $this->assertSame($t === 'ra_margin_evidence' ? 2 : 1, DB::table($t)->count(), $t);
        foreach (array_keys(config('ra_clear_test_data.stock') + config('ra_clear_test_data.chats')) as $t) $this->assertSame(2, DB::table($t)->count(), $t);
        foreach (['ra_payments', 'ra_sale_lines', 'ra_repair_events', 'ra_sale_line_costs'] as $t) $this->assertSame(1, DB::table($t)->count(), $t);
        foreach (['ra_products', 'ra_stocks', 'ra_stock_movements', 'ra_serial_units', 'ra_repair_services', 'ra_sell_valuations', 'ra_customers', 'ra_branches', 'ra_live_chat_threads', 'ra_agent_pro_messages'] as $t) $this->assertSame(2, DB::table($t)->count(), $t);
        $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $a, 'action' => 'test_data.cleared']);

        // The copy can't be read as it lies there.
        $c = DB::table('ra_test_data_clears')->first();
        $this->assertStringNotContainsString('Alex', Storage::disk('local')->get($c->file));

        $this->withoutExceptionHandling()->post(route('ra.admin.clear-test-data.undo', $c->id))->assertSessionHasNoErrors();
        $this->withExceptionHandling();
        $this->assertEquals($before, $this->picture(), 'Everything is back exactly as it was.');
        $this->post(route('ra.admin.clear-test-data.undo', $c->id))->assertSessionHasErrors('shop');
    }

    public function test_all_stock_prices_and_chats_and_back_again(): void
    {
        [$a, $b] = $this->shops;
        $this->fill($a); $this->fill($b);
        $before = $this->picture();
        $this->send($a, ['what' => 'all', 'chats' => '1'])->assertSessionHasNoErrors();
        foreach (array_merge(...array_map('array_keys', [config('ra_clear_test_data.orders'), config('ra_clear_test_data.stock'), config('ra_clear_test_data.chats')])) as $t)
            $this->assertSame($t === 'ra_margin_evidence' ? 2 : 1, DB::table($t)->count(), $t);
        $this->assertSame(1, DB::table('ra_customers')->where('ra_shop_id', $a)->count());
        $this->assertSame(1, DB::table('ra_products')->where('ra_shop_id', $b)->count());
        $this->withoutExceptionHandling()->post(route('ra.admin.clear-test-data.undo', DB::table('ra_test_data_clears')->value('id')))->assertSessionHasNoErrors();
        $this->withExceptionHandling();
        $this->assertEquals($before, $this->picture());
    }

    public function test_it_needs_the_shops_name_and_refuses_a_shop_in_real_use(): void
    {
        [$a] = $this->shops;
        $this->fill($a);
        $before = $this->picture();
        $this->send($a, ['what' => 'all', 'name' => 'Sample Two'])->assertSessionHasErrors('name');
        $this->send($a, [])->assertSessionHasErrors('what');
        $pay = DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $a)->value('id'); $was = (array) DB::table('ra_stripe_payment_attempts')->find($pay);
        DB::table('ra_stripe_payment_attempts')->where('id', $pay)->update(['mode' => 'live', 'status' => 'completed', 'paid_at' => now()]);
        $this->send($a, ['what' => 'orders'])->assertSessionHasErrors('shop');
        $this->get(route('ra.admin.clear-test-data.show', $a))->assertSee('taken a real card payment')->assertDontSee('id="clear-now"', false);
        DB::table('ra_stripe_payment_attempts')->where('id', $pay)->update($was);
        $plan = $this->row('ra_shop_plans', ['ra_shop_id' => $a, 'delivered_on' => '2026-12-20']);
        $this->send($a, ['what' => 'orders'])->assertSessionHasErrors('shop');
        DB::table('ra_shop_plans')->where('id', $plan)->delete();
        $this->assertSame($before, $this->picture());
        $this->assertSame([], Storage::disk('local')->allFiles('cleared-test-data'));
    }

    public function test_only_super_admin_and_only_while_switched_on(): void
    {
        [$a] = $this->shops;
        $owner = User::forceCreate(['name' => 'Owner', 'email' => 'o@example.test', 'password' => bcrypt('x'), 'ra_role' => 'shop_owner', 'ra_status' => 'active', 'ra_shop_id' => $a]);
        $this->fill($a);
        $r = $this->actingAs($owner)->post(route('ra.admin.clear-test-data.clear', $a), ['what' => 'all', 'name' => 'Sample One']);
        $this->assertContains($r->status(), [302, 403, 404]);
        $this->assertSame(1, DB::table('ra_sales')->count());
        config(['ra_clear_test_data.enabled' => false]);
        $this->actingAs($this->admin)->get(route('ra.admin.clear-test-data'))->assertNotFound();
        $this->send($a, ['what' => 'all'])->assertNotFound();
        $this->assertSame(1, DB::table('ra_sales')->count());
    }

    public function test_the_copy_goes_when_its_time_is_over(): void
    {
        [$a] = $this->shops;
        $this->fill($a);
        $this->send($a, ['what' => 'orders'])->assertSessionHasNoErrors();
        $c = DB::table('ra_test_data_clears')->first();
        $this->artisan('ra:cleared-test-data-tidy')->assertSuccessful();
        Storage::disk('local')->assertExists($c->file);
        $this->travel(31)->days();
        $this->artisan('ra:cleared-test-data-tidy')->assertSuccessful();
        Storage::disk('local')->assertMissing($c->file);
        $this->actingAs($this->admin)->post(route('ra.admin.clear-test-data.undo', $c->id))->assertSessionHasErrors('shop');
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    /** A new table that points at an order, a product or a chat must be put in a list in config/ra_clear_test_data.php. */
    public function test_every_table_that_hangs_off_a_cleared_one_is_decided(): void
    {
        $lists = array_merge(config('ra_clear_test_data.orders'), config('ra_clear_test_data.stock'), config('ra_clear_test_data.chats'));
        $kept = config('ra_clear_test_data.kept');
        $by = [];
        foreach (array_keys($lists) as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
            $one = preg_replace(['/ies$/', '/batches$/', '/s$/'], ['y', 'batch', ''], substr($t, 3), 1);
            $by[$one.'_id'] = $by['ra_'.$one.'_id'] = $t;
        }
        // Clearing only the orders must never be stopped by a stock or chat row that stays.
        foreach (array_keys(config('ra_clear_test_data.stock') + config('ra_clear_test_data.chats')) as $t) foreach (Schema::getForeignKeys($t) as $f)
            if (array_key_exists($f['foreign_table'], config('ra_clear_test_data.orders'))) $this->assertSame('set null', $f['on_delete'], "$t.{$f['columns'][0]}");
        $missing = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $t) {
            if (array_key_exists($t, $lists) || isset($kept[$t])) continue;
            foreach (Schema::getForeignKeys($t) as $f) if (array_key_exists($f['foreign_table'], $lists)) $missing[] = "$t.{$f['columns'][0]} -> {$f['foreign_table']}";
            foreach (Schema::getColumnListing($t) as $c) if (isset($by[$c])) $missing[] = "$t.$c -> {$by[$c]}";
        }
        $this->assertSame([], $missing);
        $this->assertNotEmpty(RaTestDataClear::tables(['orders']));
    }
}
