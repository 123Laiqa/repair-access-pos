<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\RaScanStock as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Stock In and Stock Out by IMEI scan (owner, 1 Jan 2027). Made-up shops, phones and IMEIs only. */
class RaScanStockTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $high; private int $market; private User $owner; private User $manager; private User $cashier; private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake();
        [$this->shop, $this->high, $this->market] = $this->make('one');
        [$this->owner, $this->manager, $this->cashier, $this->tech] = array_map(fn ($r) => $this->person($r, $this->shop, [$this->high]), ['owner', 'manager', 'cashier', 'technician']);
        config(['ra_scan_stock.shops' => (string) $this->shop, 'ra_pos_tools.stock_wizard' => true, 'ra_camera_scan.enabled' => true, 'ra_buyback.hold_until_verified' => false]);
    }

    private function make(string $n): array
    {
        $s = RaShop::create(['name' => "Shop $n", 'slug' => "scan-$n", 'contact_email' => "$n@example.test", 'status' => 'approved']);
        $b = fn (string $name) => (int) RaBranch::create(['ra_shop_id' => $s->id, 'name' => $name, 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])->id;
        $out = [(int) $s->id, $b('High Street'), $b('Market')];
        DB::table('ra_shops')->where('id', $s->id)->update(['main_branch_id' => $out[1]]);
        return $out;
    }

    private function person(string $role, int $shop, array $branches): User
    {
        $u = User::forceCreate(['name' => ucfirst($role)." $shop", 'email' => "$role-$shop@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        foreach ($branches as $b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    /** A valid made-up IMEI. */
    private function imei(int $n, string $start = '35000000'): string
    {
        $b = $start.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
        $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function form(array $imeis, array $more = []): array
    {
        return $more + ['items' => array_map(fn ($x) => is_array($x) ? ['imei' => $x[0], 'second' => $x[1]] : ['imei' => $x, 'second' => ''], $imeis), 'branch_id' => $this->high, 'from' => 'purchase', 'product_id' => '',
            'make' => 'Apple', 'model' => 'iPhone 13', 'storage' => '128GB', 'colour' => 'Blue', 'condition' => 'Good', 'price' => '250', 'paid' => '', 'supplier_id' => ''];
    }

    private function add(array $imeis, array $more = [], ?User $u = null)
    {
        return $this->actingAs($u ?? $this->owner)->post('/pos/stock/in', $this->form($imeis, $more));
    }

    private function in(string $imei, ?User $u = null, string $more = '') { return $this->actingAs($u ?? $this->owner)->get("/pos/stock/in?imei=$imei$more"); }
    private function out(string $imei, ?User $u = null) { return $this->actingAs($u ?? $this->owner)->get("/pos/checkout/scan?imei=$imei"); }
    private function unit(string $imei): object { return DB::table('ra_serial_units')->where('serial', $imei)->first(); }
    private function stock(int $product, ?int $branch = null): int { return (int) DB::table('ra_stocks')->where('ra_product_id', $product)->where('ra_branch_id', $branch ?? $this->high)->value('quantity'); }

    private function sell(string $imei, ?User $u = null)
    {
        $p = $this->unit($imei);
        return $this->actingAs($u ?? $this->owner)->post(route('ra.checkout.complete'), ['checkout_token' => (string) Str::uuid(), 'branch_id' => $p->ra_branch_id, 'payment_method' => 'cash', 'tendered' => '1000.00',
            'items' => [['product_id' => $p->ra_product_id, 'quantity' => 1, 'serial' => $imei]]]);
    }

    // ---------------------------------------------------------------- the switch

    public function test_with_the_switch_off_nothing_new_shows_and_the_old_pages_are_the_same(): void
    {
        $this->travelTo(now()->startOfMinute());
        $pages = ['/pos', '/pos/stock/add', '/pos/checkout', '/pos/catalog?tab=intakes&imei='.$this->imei(1)];
        $clean = fn (string $h) => preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/', '/[A-Za-z0-9]{40}/'], '', $h);
        config(['ra_scan_stock.shops' => '0']);
        $off = array_map(fn ($p) => $clean($this->actingAs($this->owner)->get($p)->assertOk()->getContent()), $pages);
        foreach ($off as $i => $h) foreach (['/pos/stock/in', '/pos/checkout/scan', 'Scan a phone', 'imei2', 'raScanAdd("', $this->imei(1)] as $x) $this->assertStringNotContainsString($x, $h, $pages[$i]);
        foreach (['/pos/stock/in', '/pos/stock/in/look', '/pos/stock/in/models', '/pos/checkout/scan', '/pos/checkout/scan/look'] as $p) $this->get($p)->assertNotFound();
        $this->post('/pos/stock/in', $this->form([$this->imei(1)]))->assertNotFound();
        $this->post('/pos/checkout/scan/take-out', ['imei' => $this->imei(1), 'kind' => 'lost', 'why' => 'Not here'])->assertNotFound();
        $this->assertSame(0, DB::table('ra_serial_units')->count());
        // Another shop's switch, and a missing table, are the same as off.
        config(['ra_scan_stock.shops' => (string) ($this->shop + 1000)]);
        foreach ($pages as $i => $p) $this->assertSame($off[$i], $clean($this->get($p)->getContent()), $p);
        config(['ra_scan_stock.shops' => (string) $this->shop]);
        $this->assertTrue(S::on($this->shop));
        Schema::drop('ra_unit_second_imeis');
        $this->assertFalse(S::on($this->shop));
        $this->get('/pos')->assertOk()->assertDontSee('Scan a phone');
    }

    public function test_stock_already_added_stays_when_it_is_switched_off(): void
    {
        $this->add([[$this->imei(1), $this->imei(2)]])->assertSessionHasNoErrors();
        config(['ra_scan_stock.shops' => '0']);
        $this->assertSame('in_stock', $this->unit($this->imei(1))->status);
        $this->actingAs($this->owner)->get('/pos/inventory')->assertOk()->assertSee('iPhone 13');
        $this->sell($this->imei(1))->assertSessionHasNoErrors();
        $this->assertSame('sold', $this->unit($this->imei(1))->status);
    }

    public function test_all_leaves_phone_traders_alone_but_a_shop_named_by_number_gets_it(): void
    {
        [$other] = $this->make('two');
        config(['ra_phone_trade.shops' => (string) $this->shop, 'ra_scan_stock.shops' => 'all']);
        $this->assertFalse(S::on($this->shop));
        $this->assertTrue(S::on($other));
        config(['ra_scan_stock.shops' => (string) $this->shop]);
        $this->assertTrue(S::on($this->shop));
        $this->assertFalse(S::on($other));
        $this->add([$this->imei(1)])->assertSessionHasNoErrors();
        $this->out($this->imei(1))->assertOk()->assertSee('£250.00');
        $this->actingAs($this->owner)->get(route('ra.phones.add'))->assertOk(); // the trader's own page is still there
    }

    public function test_the_overview_cards_open_the_scanner_first_and_the_menu_lists_both_pages(): void
    {
        $cards = function (User $u) {
            preg_match_all('~<a class="main" href="([^"]+)"><strong>([^<]+)~', $this->actingAs($u)->get('/pos')->assertOk()->getContent(), $m);
            return array_map('html_entity_decode', array_combine($m[2], $m[1]));
        };
        $c = $cards($this->owner);
        $this->assertSame([route('ra.scan-stock.in'), route('ra.scan-stock.out')], [$c['Stock In'], $c['Stock Out']]);
        $this->get('/pos')->assertSee('Add parts and accessories')->assertSee('Buy a device from a customer')->assertSee('Start a sale');
        $c = $cards($this->cashier);
        $this->assertArrayNotHasKey('Stock In', $c);
        $this->assertSame(route('ra.scan-stock.out'), $c['Stock Out']);
        foreach (['trade', 'both'] as $mode) {
            DB::table('ra_shops')->where('id', $this->shop)->update(['business_mode' => $mode]);
            $this->assertSame(route('ra.scan-stock.in'), $cards($this->owner)['Stock In'], $mode);
        }
        // The app's Menu is this list.
        $ids = fn (User $u) => array_column(\App\Services\RaAppWeb::pages($u), 'id');
        $this->assertSame([], array_diff(['ra.scan-stock.in', 'ra.scan-stock.out'], $ids($this->owner)));
        config(['ra_scan_stock.shops' => '0']);
        $this->assertSame([], array_intersect(['ra.scan-stock.in', 'ra.scan-stock.out'], $ids($this->owner)));
        // The page itself: scanner box, parts one tap below.
        config(['ra_scan_stock.shops' => (string) $this->shop]);
        $this->get('/pos/stock/in')->assertOk()->assertSee('data-camera-scan="imei"', false)->assertSee('data-camera-auto', false)->assertSee(route('ra.stock-wizard'))->assertSee('ra-camera-scan.js');
    }

    // ---------------------------------------------------------------- who may

    public function test_roles(): void
    {
        $a = $this->imei(1);
        foreach ([[$this->owner, 200, 200], [$this->manager, 200, 200], [$this->cashier, 403, 200], [$this->tech, 403, 403]] as [$u, $in, $out]) {
            $this->actingAs($u)->get('/pos/stock/in')->assertStatus($in);
            $this->get("/pos/stock/in/look?imei=$a")->assertStatus($in);
            $this->get('/pos/stock/in/models?q=iphone')->assertStatus($in);
            $this->get('/pos/checkout/scan')->assertStatus($out);
        }
        foreach ([$this->cashier, $this->tech] as $u) $this->add([$a], [], $u)->assertForbidden();
        $this->assertSame(0, DB::table('ra_serial_units')->count());
        $this->add([$a], [], $this->manager)->assertSessionHasNoErrors();
        // Counter staff can sell it, and never see or use "take it out".
        $this->out($a, $this->cashier)->assertOk()->assertSee('id="ss-sell"', false)->assertDontSee('without a sale');
        $this->post('/pos/checkout/scan/take-out', ['imei' => $a, 'kind' => 'lost', 'why' => 'Not here'])->assertForbidden();
        $this->assertSame('in_stock', $this->unit($a)->status);
        $this->sell($a, $this->cashier)->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/pos/stock/in')->assertRedirect();
    }

    public function test_a_mismatched_second_imei_never_crosses_shops(): void
    {
        [$other] = $this->make('other');
        $first = $this->imei(1);
        $second = $this->imei(2);
        $this->add([[$first, $second]])->assertSessionHasNoErrors();
        $unit = (int) $this->unit($first)->id;
        // A stale mapping is possible because the table has no composite foreign key.
        DB::table('ra_unit_second_imeis')->where('ra_serial_unit_id', $unit)->update(['ra_shop_id' => $other]);
        $this->assertNull(S::unit($this->shop, $first)->second);
        $this->assertNull(S::unit($other, $second));
        $this->expectException(ValidationException::class);
        S::second($other, $unit, $this->imei(3));
    }

    public function test_a_manager_stays_in_their_branches_and_shops_never_mix(): void
    {
        $this->add([$this->imei(1)], ['branch_id' => $this->market], $this->manager)->assertSessionHasErrors('branch_id');
        $this->assertSame(0, DB::table('ra_serial_units')->count());
        $this->add([$this->imei(1)], ['branch_id' => $this->market])->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post('/pos/checkout/scan/take-out', ['imei' => $this->imei(1), 'kind' => 'lost', 'why' => 'Not here'])->assertSessionHasErrors('imei');
        $this->out($this->imei(1), $this->manager)->assertSee('At another branch')->assertDontSee('without a sale');
        $this->actingAs($this->manager)->getJson("/pos/checkout/scan/look?branch=$this->market&imei=".$this->imei(1))->assertForbidden();

        [$two, $b] = $this->make('two');
        $them = $this->person('owner', $two, []);
        config(['ra_scan_stock.shops' => "$this->shop,$two"]);
        $this->in($this->imei(1), $them)->assertOk()->assertSee('Add to stock')->assertDontSee('Apple iPhone 13');
        $this->out($this->imei(1), $them)->assertSee('Not in your stock')->assertDontSee('Apple iPhone 13');
        $this->actingAs($them)->getJson('/pos/stock/in/models?q=iphone')->assertExactJson(['models' => [], 'products' => []]);
        $mine = $this->unit($this->imei(1))->ra_product_id;
        $this->add([$this->imei(2)], ['branch_id' => $b, 'product_id' => $mine], $them)->assertSessionHasErrors('model');
        $this->add([$this->imei(2)], ['branch_id' => $this->high], $them)->assertSessionHasErrors('branch_id');
        $this->add([[$this->imei(1), $this->imei(3)]], ['branch_id' => $b], $them)->assertSessionHasNoErrors(); // the same IMEI in another shop is that shop's own
        $this->assertSame(2, DB::table('ra_serial_units')->where('serial', $this->imei(1))->count());
        $this->out($this->imei(3), $this->owner)->assertSee('Not in your stock');
    }

    // ---------------------------------------------------------------- Stock In

    public function test_a_new_phone_goes_in_with_the_details_checked_and_stays_off_the_website(): void
    {
        $sup = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Supplies', 'created_at' => now(), 'updated_at' => now()]);
        $a = $this->imei(1);
        $this->in($a)->assertOk()->assertSee("We don't know this one yet", false)->assertSee('Where did it come from')->assertSee('value="'.$this->high.'" selected', false);
        $this->add([$a], ['supplier_id' => $sup, 'paid' => '180.50'])->assertRedirect(route('ra.scan-stock.in'))->assertSessionHas('message', 'Added Apple iPhone 13 128GB Blue Good to High Street. Scan the next one.');
        $u = $this->unit($a);
        $p = DB::table('ra_products')->find($u->ra_product_id);
        $this->assertSame([$this->high, 'in_stock', 25000, 0, 1, 1], [(int) $u->ra_branch_id, $u->status, (int) $p->price_pence, (int) $p->publish_website, (int) $p->serialized, $this->stock($p->id)]);
        $d = DB::table('ra_unit_details')->where('ra_serial_unit_id', $u->id)->first();
        $this->assertSame([18050, $sup], [(int) $d->purchase_pence, (int) $d->ra_po_supplier_id]);
        $m = DB::table('ra_stock_movements')->where('serial', $a)->sole();
        $this->assertSame([1, 'purchase', $this->owner->id], [(int) $m->quantity_change, $m->reason, (int) $m->user_id]);
        // The same details find the same product next time; another colour is another one.
        $this->add([$this->imei(2)], ['from' => 'opening_stock'])->assertSessionHasNoErrors();
        $this->add([$this->imei(3)], ['colour' => 'Red'])->assertSessionHasNoErrors();
        $this->assertSame((int) $p->id, (int) $this->unit($this->imei(2))->ra_product_id);
        $this->assertSame('opening_stock', DB::table('ra_stock_movements')->where('serial', $this->imei(2))->value('reason'));
        $this->assertSame(2, DB::table('ra_products')->count());
    }

    public function test_the_first_eight_digits_suggest_the_model_from_the_shops_own_phones(): void
    {
        $this->add([$this->imei(1), $this->imei(2)])->assertSessionHasNoErrors();
        $this->add([$this->imei(3)], ['colour' => 'Red'])->assertSessionHasNoErrors();
        $this->add([$this->imei(4, '35111111')], ['make' => 'Samsung', 'model' => 'Galaxy S21'])->assertSessionHasNoErrors();
        $this->get('/pos/stock/in')->assertSee('Galaxy S21'); // the message about the last one, shown once
        $this->in($this->imei(9))->assertSee('This looks like Apple iPhone 13.')->assertSee('Apple iPhone 13 128GB Red Good')->assertDontSee('Galaxy S21')->assertSee('value="iPhone 13"', false);
        $this->in($this->imei(9, '35999999'))->assertDontSee('This looks like')->assertSee('Search for the model');
        $this->in($this->imei(9, '35111111'))->assertSee('This looks like Samsung Galaxy S21.');
        // By name, from the shop's own models and products.
        DB::table('ra_catalog_devices')->insert(['ra_shop_id' => $this->shop, 'brand' => 'Google', 'model' => 'Pixel 7', 'created_at' => now(), 'updated_at' => now()] + (Schema::hasColumn('ra_catalog_devices', 'category') ? ['category' => 'Phones'] : []));
        $j = $this->getJson('/pos/stock/in/models?q=pixel')->assertOk()->json();
        $this->assertSame([['make' => 'Google', 'model' => 'Pixel 7']], $j['models']);
        $this->assertCount(2, $this->getJson('/pos/stock/in/models?q=iphone 13')->json('products'));
        $this->assertSame([], $this->getJson('/pos/stock/in/models?q=100%25')->json('products'));
    }

    public function test_only_a_real_imei_is_taken(): void
    {
        foreach (['5012345678900', '35000000000001', '350000000000011', str_repeat('0', 15), '89014103211118510720', 'ABC123456789012', $this->imei(1).'1'] as $bad) {
            $this->in($bad)->assertOk()->assertSee('not an IMEI')->assertDontSee('id="ss-add"', false);
            $this->out($bad)->assertOk()->assertSee('not an IMEI');
            $this->add([$bad])->assertSessionHasErrors('imei');
        }
        $this->add([[$this->imei(1), '12345']])->assertSessionHasErrors('imei');
        $this->assertSame(0, DB::table('ra_serial_units')->count());
        $spaced = trim(chunk_split($this->imei(1), 4, ' '));
        $this->in(urlencode($spaced))->assertSee('id="ss-add"', false);
        $this->add([$spaced])->assertSessionHasNoErrors();
        $this->assertSame($this->imei(1), DB::table('ra_serial_units')->value('serial'));
    }

    public function test_already_in_stock_says_where_and_adds_nothing(): void
    {
        $a = $this->imei(1);
        $this->add([$a], ['branch_id' => $this->market])->assertSessionHasNoErrors();
        $this->in($a)->assertOk()->assertSee('Already in stock')->assertSee('Apple iPhone 13 128GB Blue Good is in stock at Market.')->assertDontSee('id="ss-add"', false);
        $this->getJson("/pos/stock/in/look?imei=$a")->assertJson(['ok' => false])->assertJsonPath('say', 'Already in stock. Apple iPhone 13 128GB Blue Good is in stock at Market.');
        $this->add([$this->imei(2), $a])->assertSessionHasErrors('imei'); // all or none
        $this->add([$this->imei(2), $this->imei(2)])->assertSessionHasErrors('imei');
        $this->assertSame(1, DB::table('ra_serial_units')->count());
        $this->assertSame(1, DB::table('ra_stock_movements')->count());
        // Typed with spaces long ago, it is still the same phone.
        DB::table('ra_serial_units')->update(['serial' => trim(chunk_split($a, 5, ' '))]);
        $this->in($a)->assertSee('Already in stock');
        foreach (['in_transit' => 'on its way to another branch', 'pending_verification' => 'waiting for its buy-in check', 'refurbishing' => 'being refurbished', 'held' => 'on hold'] as $s => $say) {
            DB::table('ra_serial_units')->update(['status' => $s]);
            $this->in($a)->assertSee('Already in stock')->assertSee($say);
            $this->add([$a])->assertSessionHasErrors('imei');
        }
    }

    public function test_two_people_adding_the_same_phone_get_one_phone(): void
    {
        $a = $this->imei(1);
        // Both forms were open before either was saved.
        $this->in($a)->assertSee('id="ss-add"', false);
        $this->in($a, $this->manager)->assertSee('id="ss-add"', false);
        $this->add([$a])->assertSessionHasNoErrors();
        $this->add([$a], [], $this->manager)->assertSessionHasErrors('imei')->assertRedirect(route('ra.scan-stock.in', ['imei' => $a]));
        $this->get(route('ra.scan-stock.in', ['imei' => $a]))->assertSee('Already in stock');
        $this->assertSame([1, 1], [DB::table('ra_serial_units')->count(), $this->stock($this->unit($a)->ra_product_id)]);
        // Someone else's row lands between our check and our save: the database refuses, and nothing of ours is kept.
        $b = $this->imei(2); $p = (int) $this->unit($a)->ra_product_id; $done = false;
        DB::listen(function ($q) use (&$done, $b, $p) {
            if ($done || !str_starts_with($q->sql, 'insert') || !str_contains($q->sql, 'ra_stocks')) return;
            $done = true;
            DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->high, 'ra_product_id' => $p, 'serial' => $b, 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->add([$b])->assertSessionHasErrors();
        $this->assertTrue($done);
        $this->assertSame(1, $this->stock($p));
    }

    public function test_a_phone_sold_before_shows_the_date_and_the_two_ways_back(): void
    {
        $a = $this->imei(1);
        $this->add([$a])->assertSessionHasNoErrors();
        $this->travelTo('2026-12-20 23:30:00');
        $this->sell($a)->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->sole(); $r = 'RA-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT);
        $this->travelBack();
        $page = $this->in($a)->assertOk()->assertSee('Sold before')->assertSee('sold on 20 December 2026')->assertSee('Customer return')->assertSee('Bought back')->assertDontSee('id="ss-add"', false);
        $page->assertSee(e(route('ra.returns.index', ['receipt' => $r])), false);
        $this->get(route('ra.returns.index', ['receipt' => $r]))->assertOk()->assertSee($r);
        $this->add([$a])->assertSessionHasErrors('imei');
        $this->assertSame('sold', $this->unit($a)->status);
        // Stock Out: the date and the receipt, and no way to sell it twice.
        $this->out($a)->assertSee('Already sold')->assertSee('20 December 2026')->assertSee($r)->assertSee(route('ra.sales.show', $sale->id))->assertDontSee('id="ss-sell"', false);
        $this->sell($a)->assertSessionHasErrors();
        $this->assertSame(1, DB::table('ra_sales')->count());
        // Bought back: today's Buy a device page with the IMEI and the phone filled in.
        $u = $this->unit($a);
        $url = route('ra.catalog.index', ['tab' => 'intakes', 'branch' => $this->high, 'product' => $u->ra_product_id, 'imei' => $a]);
        $this->in($a)->assertSee(e($url), false);
        $this->get($url)->assertOk()->assertSee('name="serial" required maxlength="120" value="'.$a.'"', false)->assertSee('<option value="'.$u->ra_product_id.'" data-offers-url="'.route('ra.catalog.intake.offers', $u->ra_product_id).'" selected', false);
        $buy = ['buyback_form' => 1, 'customer_request_key' => (string) Str::uuid(), 'product_id' => $u->ra_product_id, 'customer_id' => 'new', 'new_name' => 'Sam Sample', 'branch_id' => $this->market, 'serial' => $a, 'imei2' => $this->imei(2), 'acquisition_price' => '90', 'payment_method' => 'cash'];
        $this->post(route('ra.catalog.intake'), $buy)->assertSessionHasNoErrors();
        $now = $this->unit($a);
        $this->assertSame([$u->id, 'in_stock', $this->market, null, 1, 0], [$now->id, $now->status, (int) $now->ra_branch_id, $now->ra_sale_id, $this->stock($u->ra_product_id, $this->market), $this->stock($u->ra_product_id)]);
        $in = DB::table('ra_catalog_buy_intakes')->sole();
        $this->assertSame([$u->id, 9000, 'Sam Sample'], [$in->serial_unit_id, (int) $in->acquisition_pence, DB::table('ra_customers')->where('id', $in->customer_id)->value('name')]);
        $this->assertSame($sale->id, DB::table('ra_sale_lines')->where('ra_serial_unit_id', $u->id)->value('ra_sale_id')); // the old sale keeps its line
        $this->in($this->imei(2))->assertSee('Already in stock');
        $this->post(route('ra.catalog.intake'), ['customer_request_key' => (string) Str::uuid(), 'new_name' => 'Other Person'] + $buy)->assertSessionHasErrors('serial');
        $this->assertSame(1, DB::table('ra_catalog_buy_intakes')->count());
    }

    public function test_buying_back_is_still_refused_with_the_switch_off(): void
    {
        $a = $this->imei(1);
        $this->add([$a])->assertSessionHasNoErrors(); $this->sell($a)->assertSessionHasNoErrors();
        config(['ra_scan_stock.shops' => '0']);
        $this->post(route('ra.catalog.intake'), ['customer_request_key' => (string) Str::uuid(), 'product_id' => $this->unit($a)->ra_product_id, 'customer_id' => 'new', 'new_name' => 'Sam Sample', 'branch_id' => $this->high, 'serial' => $a, 'acquisition_price' => '90', 'payment_method' => 'cash'])->assertSessionHasErrors(['serial' => 'IMEI or serial already exists in this shop.']);
    }

    public function test_bought_from_a_customer_goes_on_to_buy_a_device(): void
    {
        $r = $this->add([[$this->imei(1), $this->imei(2)]], ['from' => 'customer'])->assertSessionHasNoErrors();
        $p = DB::table('ra_products')->sole();
        $r->assertRedirect(route('ra.catalog.index', ['tab' => 'intakes', 'branch' => $this->high, 'product' => $p->id, 'imei' => $this->imei(1), 'imei2' => $this->imei(2)]));
        $this->assertSame([0, 0], [DB::table('ra_serial_units')->count(), (int) $p->publish_website]);
        $this->get($r->headers->get('Location'))->assertOk()->assertSee('value="'.$this->imei(1).'"', false)->assertSee('value="'.$this->imei(2).'"', false)->assertSee('value="'.$this->high.'" selected', false);
        $this->add([$this->imei(3), $this->imei(4)], ['from' => 'customer'])->assertSessionHasErrors('from');
        $this->actingAs($this->owner)->post(route('ra.features.preference', 'retail-buyback'), ['enabled' => 0, 'confirmed' => 1]);
        $this->in($this->imei(3))->assertOk()->assertDontSee('Bought from a customer');
        $this->add([$this->imei(3)], ['from' => 'customer'])->assertSessionHasErrors('from');
    }

    public function test_a_buyback_held_for_checks_waits_before_it_counts(): void
    {
        $a = $this->imei(1);
        $this->add([$a])->assertSessionHasNoErrors(); $this->sell($a)->assertSessionHasNoErrors();
        config(['ra_buyback.hold_until_verified' => true]);
        $p = $this->unit($a)->ra_product_id;
        $this->post(route('ra.catalog.intake'), ['customer_request_key' => (string) Str::uuid(), 'product_id' => $p, 'customer_id' => 'new', 'new_name' => 'Sam Sample', 'branch_id' => $this->high, 'serial' => $a, 'acquisition_price' => '90', 'payment_method' => 'cash',
            'seller_ownership_declared' => 1, 'seller_declaration_reference' => 'FORM-0001'])->assertSessionHasNoErrors();
        $this->assertSame(['pending_verification', 0, 1], [$this->unit($a)->status, $this->stock($p), DB::table('ra_buyback_release_evidence')->where('ra_serial_unit_id', $this->unit($a)->id)->count()]);
        $this->out($a)->assertSee('waiting for its buy-in check')->assertDontSee('id="ss-sell"', false);
    }

    public function test_a_box_with_two_imeis_is_one_phone_found_by_either(): void
    {
        [$a, $b] = [$this->imei(1), $this->imei(2, '35222222')];
        $this->in($a, null, "&imei2=$b")->assertOk()->assertSee('name="items[0][second]" value="'.$b.'"', false);
        $this->add([[$a, $b]])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_serial_units')->count());
        foreach ([$a, $b] as $i) {
            $this->in($i)->assertSee('Already in stock');
            $this->out($i)->assertSee('Apple iPhone 13 128GB Blue Good')->assertSee(e(route('ra.checkout', ['branch' => $this->high, 'scan' => $a])), false);
        }
        $this->in($this->imei(8), null, "&imei2=$b")->assertSee('Already in stock'); // the camera read the other one first
        // The till and the search at the top find it by the second number too.
        $this->getJson(route('ra.checkout.lookup', ['branch_id' => $this->high, 'q' => $b, 'mode' => 'scan']))->assertJsonPath('result', 'exact')->assertJsonPath('query', $b)->assertJsonPath('items.0.serial', $a)->assertJsonPath('items.0.can_add', true);
        $this->assertSame('device', $this->getJson(route('ra.lookup', ['q' => $b]))->json('results.0.type'));
        // Nobody can add the second number as a phone of its own: here, on Add stock or on Buy a device.
        $this->add([$b])->assertSessionHasErrors('imei');
        $this->add([[$this->imei(5), $b]])->assertSessionHasErrors('imei');
        $this->add([[$this->imei(5), $this->imei(6)], $this->imei(6)])->assertSessionHasErrors('imei');
        $this->post(route('ra.stock-wizard.save'), ['product_id' => $this->unit($a)->ra_product_id, 'branch_id' => $this->high, 'serials' => $b, 'reason' => 'purchase'])->assertSessionHasErrors('serials');
        $this->assertSame(1, DB::table('ra_serial_units')->count());
        $this->assertSame($b, $this->unitSecond($a));
        // The first eight digits of either suggest the model.
        $this->in($this->imei(9, '35222222'))->assertSee('This looks like Apple iPhone 13.');
    }

    private function unitSecond(string $imei): ?string { return DB::table('ra_unit_second_imeis')->where('ra_serial_unit_id', $this->unit($imei)->id)->value('imei'); }

    public function test_more_of_the_same_phone_and_a_price_that_changes(): void
    {
        $this->add([$this->imei(1)])->assertSessionHasNoErrors();
        $p = (int) $this->unit($this->imei(1))->ra_product_id;
        $this->getJson('/pos/stock/in/look?imei='.$this->imei(2).'&imei2='.$this->imei(3))->assertExactJson(['ok' => true, 'imei' => $this->imei(2), 'second' => $this->imei(3), 'say' => 'Added to the list.']);
        $this->add([$this->imei(2), $this->imei(3), $this->imei(4)], ['product_id' => $p, 'make' => '', 'model' => '', 'storage' => '', 'condition' => '', 'price' => '£239.99'])->assertSessionHasNoErrors()->assertSessionHas('message', 'Added 3 × Apple iPhone 13 128GB Blue Good to High Street. Scan the next one.');
        $this->assertSame([4, 23999], [$this->stock($p), (int) DB::table('ra_products')->where('id', $p)->value('price_pence')]);
        foreach (['price' => ['', '0', 'abc', '-5', $this->imei(1)], 'condition' => [''], 'storage' => ['', '3GB'], 'model' => [''], 'from' => ['', 'found']] as $k => $all) foreach ($all as $v) $this->add([$this->imei(7)], [$k => $v])->assertSessionHasErrors($k);
        $this->assertSame(4, DB::table('ra_serial_units')->count());
    }

    public function test_phones_already_counted_without_an_imei_are_not_counted_twice(): void
    {
        $old = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'iPhone 13 128GB', 'sku' => 'OLD13', 'category' => 'Phones', 'price_pence' => 25000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['iPhone 13 case', 'Accessories'], ['iPhone 13 screen', null], ['iPhone 13 Pro 128GB', 'Phones'], ['iPhone 13 256GB', 'Phones']] as $i => [$n, $c]) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => $n, 'sku' => "X$i", 'category' => $c, 'price_pence' => 1000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->high, 'ra_product_id' => $id, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->high, 'ra_product_id' => $old, 'quantity' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $this->add([$this->imei(1)])->assertSessionHasErrors('counted');
        $this->assertSame(0, DB::table('ra_serial_units')->count());
        $this->get(route('ra.scan-stock.in', ['imei' => $this->imei(1)]))->assertSee('one of the 2 × iPhone 13 128GB', false)->assertDontSee('iPhone 13 case')->assertDontSee('× iPhone 13 Pro', false)->assertDontSee('× iPhone 13 256GB', false);
        $this->add([$this->imei(1)], ['counted' => (string) ($old + 1)])->assertSessionHasErrors('counted');
        $this->add([$this->imei(1)], ['counted' => (string) $old])->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [$this->stock($old), $this->stock($this->unit($this->imei(1))->ra_product_id)]);
        $this->add([$this->imei(2), $this->imei(3)], ['counted' => (string) $old])->assertSessionHasErrors('counted'); // only one left
        $this->assertSame([1, 1], [$this->stock($old), DB::table('ra_serial_units')->count()]);
        $this->add([$this->imei(2)], ['counted' => 'no'])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [$this->stock($old), $this->stock($this->unit($this->imei(1))->ra_product_id)]);
    }

    // ---------------------------------------------------------------- Stock Out

    public function test_sell_goes_to_the_basket_and_stock_changes_only_when_the_sale_is_finished(): void
    {
        $a = $this->imei(1);
        $this->add([$a])->assertSessionHasNoErrors();
        $p = (int) $this->unit($a)->ra_product_id;
        $url = route('ra.checkout', ['branch' => $this->high, 'scan' => $a]);
        $this->out($a, $this->cashier)->assertOk()->assertSee('£250.00')->assertSee('In stock at High Street')->assertSee(e($url), false);
        $this->get($url)->assertOk()->assertSee('window.raScanAdd("'.$a.'")', false);
        $this->get(route('ra.checkout', ['branch' => $this->high, 'scan' => '123");alert(1)//']))->assertOk()->assertDontSee('alert(1)', false);
        $this->assertSame(['in_stock', 1], [$this->unit($a)->status, $this->stock($p)]);
        $this->sell($a, $this->cashier)->assertSessionHasNoErrors();
        $this->assertSame(['sold', 0], [$this->unit($a)->status, $this->stock($p)]);
    }

    public function test_not_known_at_another_branch_or_held(): void
    {
        $a = $this->imei(1);
        $this->out($a)->assertSee('Not in your stock')->assertSee('Add it to stock')->assertSee(e(route('ra.scan-stock.in', ['imei' => $a])), false);
        $this->out($a, $this->cashier)->assertSee('Not in your stock')->assertSee('Ask a manager to add it.')->assertDontSee('Add it to stock');
        $this->add([$a], ['branch_id' => $this->market])->assertSessionHasNoErrors();
        $this->out($a, $this->cashier)->assertSee('At another branch')->assertSee('in stock at Market')->assertDontSee('id="ss-sell"', false);
        $look = fn (int $b) => $this->actingAs($this->owner)->getJson("/pos/checkout/scan/look?branch=$b&imei=$a")->assertOk()->json();
        $this->assertStringContainsString('at Market', $look($this->high)['say']);
        $this->assertFalse($look($this->high)['can']);
        $this->assertTrue($look($this->market)['can']);
        // Held for an online order.
        $u = $this->unit($a);
        Schema::disableForeignKeyConstraints();
        DB::table('ra_serial_units')->where('id', $u->id)->update(['ra_branch_id' => $this->high]);
        DB::table('ra_stocks')->where('ra_product_id', $u->ra_product_id)->update(['ra_branch_id' => $this->high]);
        DB::statement('PRAGMA defer_foreign_keys = ON');
        $hold = ['ra_stripe_payment_attempt_id' => 1, 'ra_shop_id' => $this->shop, 'ra_branch_id' => $this->high, 'ra_product_id' => $u->ra_product_id, 'quantity' => 1, 'status' => 'reserved', 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()];
        foreach ([$a, null] as $serial) { // that very phone, or one of this kind when it is the only one left
            DB::table('ra_stripe_stock_reservations')->insert($hold + ['serial' => $serial]);
            $this->out($a)->assertSee('Held')->assertSee('held for an online order')->assertSee('at High Street')->assertDontSee('id="ss-sell"', false)->assertDontSee('without a sale');
            $this->in($a)->assertSee('Already in stock')->assertSee('held for an online order');
            $this->sell($a)->assertSessionHasErrors();
            $this->post('/pos/checkout/scan/take-out', ['imei' => $a, 'kind' => 'lost', 'why' => 'Not here'])->assertSessionHasErrors('imei');
            DB::table('ra_stripe_stock_reservations')->delete();
        }
        $this->assertSame('in_stock', $this->unit($a)->status);
        $this->out($a)->assertSee('id="ss-sell"', false);
    }

    public function test_a_faulty_or_lost_phone_leaves_with_who_when_and_why_and_can_come_back(): void
    {
        $a = $this->imei(1);
        $this->add([[$a, $this->imei(2)]])->assertSessionHasNoErrors();
        $p = (int) $this->unit($a)->ra_product_id;
        $this->out($a, $this->manager)->assertSee('Take it out without a sale');
        foreach ([['kind' => 'faulty', 'why' => ''], ['kind' => 'faulty', 'why' => '   '], ['kind' => '', 'why' => 'Screen dead'], ['kind' => 'sold', 'why' => 'Screen dead']] as $bad) $this->post('/pos/checkout/scan/take-out', ['imei' => $a] + $bad)->assertSessionHasErrors();
        $this->assertSame('in_stock', $this->unit($a)->status);
        $this->travelTo('2026-12-30 10:15:00');
        $this->post('/pos/checkout/scan/take-out', ['imei' => $this->imei(2), 'kind' => 'faulty', 'why' => 'Screen dead'])->assertRedirect(route('ra.scan-stock.out'))->assertSessionHasNoErrors();
        $this->travelBack();
        $this->assertSame(['removed', 0], [$this->unit($a)->status, $this->stock($p)]);
        $e = DB::table('ra_unit_events')->where('kind', 'taken_out')->sole();
        $this->assertSame([$this->manager->id, 'faulty', 'Screen dead'], [(int) $e->user_id, $e->now, $e->note]);
        $m = DB::table('ra_stock_movements')->where('quantity_change', -1)->sole();
        $this->assertSame(['damage', $this->manager->id, $a], [$m->reason, (int) $m->user_id, $m->serial]);
        $this->actingAs($this->owner)->get('/pos/checkout/scan')->assertSee('Phones taken out without a sale')->assertSee('Faulty: Screen dead')->assertSee($this->manager->name)->assertSee('30 December 2026, 10:15');
        $this->actingAs($this->cashier)->get('/pos/checkout/scan')->assertDontSee('Screen dead');
        $this->post('/pos/checkout/scan/take-out', ['imei' => $a, 'kind' => 'lost', 'why' => 'Again'])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/checkout/scan/take-out', ['imei' => $a, 'kind' => 'lost', 'why' => 'Again'])->assertSessionHasErrors('imei');
        // Found or mended: the same phone goes back in on its own record.
        $this->in($a)->assertSee('You had this phone before')->assertSee('Screen dead')->assertSee('id="ss-add"', false);
        $this->add([$a], ['product_id' => $p, 'from' => 'opening_stock'])->assertSessionHasNoErrors();
        $this->assertSame(['in_stock', 1, 1], [$this->unit($a)->status, $this->stock($p), DB::table('ra_serial_units')->count()]);
        $this->sell($a)->assertSessionHasNoErrors();
    }

    public function test_the_table_can_be_taken_away_and_put_back(): void
    {
        $m = require database_path('migrations/2026_12_31_235000_create_ra_unit_second_imeis.php');
        $m->down(); $this->assertFalse(Schema::hasTable('ra_unit_second_imeis'));
        $this->actingAs($this->owner)->get('/pos/checkout')->assertOk();
        $m->up(); $m->up(); $this->assertTrue(S::on($this->shop));
        DB::table('ra_unit_second_imeis')->insert(['ra_serial_unit_id' => 1, 'ra_shop_id' => $this->shop, 'imei' => $this->imei(1)]);
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('ra_unit_second_imeis')->insert(['ra_serial_unit_id' => 2, 'ra_shop_id' => $this->shop, 'imei' => $this->imei(1)]);
    }

    public function test_the_simpler_overview_has_both_scan_links_and_keeps_its_own_tasks(): void
    {
        $states = array_fill_keys(['retail-stock', 'retail-checkout', 'retail-catalogue', 'retail-trade'], ['enabled' => true]);
        $show = fn (User $u) => \App\Services\RaSimplerOverview::for($u, $states, $this->high);
        $boss = $this->owner; $till = $this->cashier;
        foreach (['retail', 'trade'] as $mode) {
            DB::table('ra_shops')->where('id', $this->shop)->update(['business_mode' => $mode]);
            config(['ra_scan_stock.shops' => '0']);
            $off = $show($boss);
            $this->assertNotContains('Scan a phone out', array_column($off['more'], 'label'));
            config(['ra_scan_stock.shops' => (string) $this->shop]);
            $on = $show($boss);
            $this->assertSame($off['tasks'], $on['tasks'], $mode);
            $this->assertSame(['Scan a phone out', 'Scan a phone in'], array_values(array_intersect(array_column($on['more'], 'label'), ['Scan a phone in', 'Scan a phone out'])));
            $links = array_column($show($till)['more'], 'label');
            $this->assertContains('Scan a phone out', $links);
            $this->assertNotContains('Scan a phone in', $links);
        }
    }
}
