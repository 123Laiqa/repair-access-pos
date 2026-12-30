<?php

namespace Tests\Feature;

use App\Services\Phones\{GridPhones, PhoneRules};
use App\Services\TradeSite\TradeSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\Support\PhoneTraderShop;
use Tests\TestCase;

/** The price grid and phones with a price of their own, and one price everywhere a phone is sold. Made-up shop, people and numbers. */
class RaPhoneGridTest extends TestCase
{
    use PhoneTraderShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->trader();
        config(['ra_phone_layout.prices' => (string) $this->shop]);
    }

    private function check(array $d, ?\App\Models\User $as = null): array
    {
        return $this->actingAs($as ?? $this->owner)->postJson('/pos/phones/grid-prices/check', $d)->assertOk()->json();
    }

    private function till(array $items, array $extra = [], ?\App\Models\User $as = null)
    {
        return $this->actingAs($as ?? $this->cashier)->post('/pos/checkout', $extra + ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => 'cash', 'tendered' => '5000.00', 'items' => $items]);
    }

    private function line(int $n): array
    {
        return ['product_id' => $this->product($n), 'quantity' => 1, 'serial' => $this->imei($n)];
    }

    private function last(): int
    {
        return (int) DB::table('ra_sales')->orderByDesc('id')->value('total_pence');
    }

    public function test_a_grid_change_asks_and_only_the_persons_choice_changes_a_phone(): void
    {
        $this->stock(1, 3); $this->stock(4, 1, ['sale' => '320']); $this->stock(5, 1, ['grade' => 'B', 'sale' => '250']); $this->stock(6, 1, ['capacity' => '256', 'sale' => '340']);
        $cells = $this->grid('280');
        $this->assertSame([['d' => $this->model, 'g' => 128, 'key' => $this->grade('Grade A')]], $cells);
        // Going live by itself has changed no phone.
        $this->assertSame([30000, 30000, 30000, 32000, 25000, 34000], array_map(fn ($n) => $this->own($n), range(1, 6)));
        $x = $this->check(['cells' => $cells]);
        $this->assertSame(4, $x['phones']); $this->assertCount(1, $x['rows']);
        $this->assertSame([4, 30000, 32000, 28000, 0, 'Black'], array_map(fn ($k) => $x['rows'][0][$k], ['n', 'from', 'to', 'new', 'below', 'colour']));
        $this->assertArrayNotHasKey('ids', $x['rows'][0]);
        // Keeping them is doing nothing. Updating gives exactly those phones the grid price, with who and when in each phone's history.
        $this->postJson('/pos/phones/grid-prices', ['keys' => [$x['rows'][0]['key']]])->assertOk()->assertJson(['phones' => 4, 'web' => 0, 'message' => '4 phones now have the grid price.']);
        $this->assertSame([28000, 28000, 28000, 28000, 25000, 34000], array_map(fn ($n) => $this->own($n), range(1, 6)));
        $this->assertSame(4, DB::table('ra_unit_events')->where('kind', 'sale')->where('user_id', $this->owner->id)->where('now', '£280.00')->count());
        $this->assertSame(1, DB::table('ra_audit_logs')->where('ra_shop_id', $this->shop)->where('action', 'phones.grid_price')->count());
        $this->assertSame(0, $this->check(['cells' => $cells])['phones']);
        // A price below what the phones cost is pointed out.
        $this->assertSame(4, $this->check(['cells' => $this->grid('150')])['rows'][0]['below']);
    }

    public function test_an_answer_to_an_old_question_saves_nothing(): void
    {
        $this->stock(1, 2);
        $key = $this->check(['cells' => $this->grid('280')])['rows'][0]['key'];
        $this->stock(3, 1); // one more came in
        $this->postJson('/pos/phones/grid-prices', ['keys' => [$key]])->assertStatus(422)->assertJsonValidationErrors('keys');
        $key = $this->check([])['rows'][0]['key'];
        $this->grid('270'); // the grid moved on
        $this->postJson('/pos/phones/grid-prices', ['keys' => [$key]])->assertStatus(422);
        foreach (['x', $this->product(1).'-zz', '1'] as $bad) $this->postJson('/pos/phones/grid-prices', ['keys' => [$bad]])->assertStatus(422);
        $this->assertSame([30000, 30000, 30000], array_map(fn ($n) => $this->own($n), [1, 2, 3]));
    }

    public function test_a_colour_with_its_own_grid_price_keeps_it_and_is_named(): void
    {
        $this->stock(1, 2); $this->stock(3, 1, ['colour' => 'Blue']); $this->stock(4, 2, ['colour' => 'Gold', 'sale' => '310']);
        $x = $this->check(['cells' => $this->grid('280')]);
        $this->assertSame(['Black', 'Blue'], array_column($x['rows'], 'colour')); $this->assertSame(3, $x['phones']);
        $this->assertSame([['colour' => 'Gold', 'price' => 31000]], $x['colours']);
        $x = $this->check(['cells' => $this->grid('305', ['c' => 'Gold'])]);
        $this->assertSame([['Gold', 2, 30500]], array_map(fn ($r) => [$r['colour'], $r['n'], $r['new']], $x['rows']));
    }

    public function test_a_phone_that_came_before_its_model_is_matched_by_its_words_and_the_rest_are_listed(): void
    {
        $this->stock(1, 2, ['model' => 'iPhone 14', 'sale' => '400']); // no such model in the shop's list yet
        $this->stock(3, 1, ['grade' => 'Pristine']);
        $new = $this->model('iPhone 14');
        $x = $this->check(['cells' => $this->grid('380', ['d' => $new])]);
        $this->assertSame([[2, 38000]], array_map(fn ($r) => [$r['n'], $r['new']], $x['rows']));
        $page = $this->get('/pos/phones/grid-prices')->assertOk()->assertSee('2 phones have their own price')->assertSee('Not on the price grid')->assertSee('“Pristine” is not a grade on the price grid.');
        $this->assertStringNotContainsString($this->imei(1), $page->getContent());
        $this->postJson('/pos/phones/grid-prices', ['keys' => [$x['rows'][0]['key']]])->assertOk();
        $this->assertSame([38000, 38000, 30000], [$this->own(1), $this->own(2), $this->own(3)]);
    }

    public function test_other_shops_branches_people_and_switches(): void
    {
        $this->stock(1, 2); $this->stock(3, 1, ['branch' => $this->second]);
        $cells = $this->grid('280');
        // A manager answers for their own branch and is told about the other.
        $x = $this->check(['cells' => $cells], $this->manager);
        $this->assertSame([2, 1], [$x['phones'], $x['elsewhere']]);
        $this->postJson('/pos/phones/grid-prices', ['keys' => [$x['rows'][0]['key']]])->assertOk();
        $this->assertSame([28000, 28000, 30000], [$this->own(1), $this->own(2), $this->own(3)]);
        $key = $this->check([], $this->owner)['rows'][0]['key'];
        $this->actingAs($this->manager)->postJson('/pos/phones/grid-prices', ['keys' => [$key]])->assertStatus(422);
        // Without the tick for prices, or as a cashier or another shop, there is no question and no page.
        PhoneRules::save($this->shop, (int) $this->owner->id, [], [$this->manager->id => ['prices']]);
        $this->postJson('/pos/phones/grid-prices/check', [])->assertForbidden();
        $this->actingAs($this->cashier)->postJson('/pos/phones/grid-prices/check', [])->assertForbidden();
        $this->actingAs($this->other)->postJson('/pos/phones/grid-prices/check', [])->assertNotFound();
        config(['ra_phone_trade.shops' => 'all', 'ra_phone_layout.prices' => 'all']);
        $this->actingAs($this->other)->postJson('/pos/phones/grid-prices', ['keys' => [$key]])->assertStatus(422);
        $this->assertSame(0, $this->check([], $this->other)['phones']);
        $this->assertSame(30000, $this->own(3));
        // Off by default, and off for a shop on the usual menu.
        foreach ([['ra_phone_layout.prices' => '0'], ['ra_phone_layout.prices' => 'all', 'usual' => 1]] as $set) {
            config(array_diff_key($set, ['usual' => 1]));
            if (isset($set['usual'])) PhoneRules::save($this->shop, (int) $this->owner->id, ['menu' => 'usual'] + PhoneRules::DEFAULTS, []);
            $this->assertFalse(GridPhones::on($this->shop));
            $this->actingAs($this->owner)->get('/pos/phones/grid-prices')->assertNotFound();
            $this->get('/pos/prices/buy/check')->assertOk()->assertDontSee('ra-grid-phones.js', false);
            $this->get('/pos/checkout')->assertOk()->assertDontSee('ra-phone-till.js', false);
        }
        $this->assertSame('0', (string) (require config_path('ra_phone_layout.php'))['prices']);
    }

    public function test_the_other_two_grids_ask_as_well(): void
    {
        $this->stock(1, 1); $this->stock(2, 1, ['grade' => 'Pristine', 'sale' => '290']);
        config(['ra_spt.price_grid_all_shops' => true]);
        $this->actingAs($this->owner)->get('/pos/price-grid')->assertOk()->assertSee('ra-grid-phones.js', false);
        $this->get('/pos/price-grid?show=stock')->assertOk()->assertDontSee('ra-grid-phones.js', false);
        // That grid shows each product by itself, so the product's price is what counts, whatever the grade.
        $this->postJson('/pos/price-grid/cell', ['product_id' => $this->product(2), 'mode' => 'till', 'value' => '275'])->assertOk();
        $this->assertSame([[1, 29000, 27500]], array_map(fn ($r) => [$r['n'], $r['from'], $r['new']], $this->check(['products' => [$this->product(2)]])['rows']));
        $this->get('/pos/prices/buy/check')->assertOk()->assertSee('ra-grid-phones.js', false);
        config(['ra_price_page.shops' => '0', 'ra_device_sheet.shops' => (string) $this->shop]);
        $this->get('/pos/grids/devices')->assertOk()->assertSee('ra-grid-phones.js', false);
        $this->get('/pos/phones/prices')->assertOk()->assertSee('Compare with the price grid');
    }

    public function test_till_bulk_sale_price_list_and_trade_website_show_one_price(): void
    {
        config(['ra_trade_site.enabled' => true, 'ra_till_discounts.multibuy_enabled' => true]);
        [$web] = $this->makeShop('web');
        DB::table('ra_trade_sites')->insert(['web_shop_id' => $web->ra_shop_id, 'stock_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $site = TradeSite::forStock($this->shop);
        $this->stock(1, 3);
        $everywhere = function (int $n) use ($site) {
            $find = $this->actingAs($this->owner)->postJson('/pos/phones/sale/find', ['branch_id' => $this->branch->id, 'q' => $this->imei($n)])->assertOk()->json('rows.0.p');
            $list = preg_match('/£(\d+\.\d\d)/', $this->get('/pos/phones/list?price=own')->assertOk()->getContent(), $m) ? (int) round((float) $m[1] * 100) : null;
            $due = $this->actingAs($this->cashier)->postJson('/pos/checkout/amount-due', ['items' => [$this->line($n)]])->assertOk()->json('total_pence');
            $scan = $this->getJson('/pos/checkout/lookup?branch_id='.$this->branch->id.'&q='.$this->imei($n))->assertOk()->json('items.0');
            $row = $this->postJson('/pos/checkout/phone-prices', ['branch_id' => $this->branch->id, 'serials' => [$this->imei($n)]])->assertOk()->json('prices.'.$this->imei($n).'.p');
            $bulk = $this->postJson('/pos/checkout/bulk-lines', ['branch_id' => $this->branch->id, 'lines' => $this->imei($n)]);
            return ['bulk sale' => $find, 'website' => TradeSite::lines($site)[0]['p'], 'amount due' => $due, 'scan' => $scan['unit_pence'], 'till row' => $row, 'price list' => $list ?? 'none', 'till list' => $bulk->isOk() ? $bulk->json('rows.0.unit_pence') : $bulk->getStatusCode()];
        };
        $this->assertSame([30000], array_values(array_unique($everywhere(1))), json_encode($everywhere(1)));
        $line = TradeSite::lines($site)[0]['k'];
        TradeSite::price($site, (int) $this->owner->id, $line, '315', null); // the owner typed one for the website
        $x = $this->check(['cells' => $this->grid('280')]);
        $this->assertSame(31500, $x['rows'][0]['web']);
        // Kept: every place but the website's typed price still shows the phone's own.
        $this->assertSame(30000, $everywhere(1)['bulk sale']); $this->assertSame(30000, $everywhere(1)['amount due']);
        $this->actingAs($this->owner)->postJson('/pos/phones/grid-prices', ['keys' => [$x['rows'][0]['key']]])->assertOk()->assertJson(['phones' => 3, 'web' => 1]);
        $this->assertSame([28000], array_values(array_unique($everywhere(1))), json_encode($everywhere(1)));
        $this->till([$this->line(1)])->assertRedirect(); $this->assertSame(28000, $this->last());
        // Only the website still differs: that is a line of its own.
        TradeSite::price($site, (int) $this->owner->id, $line, '290', null);
        $x = $this->check([]); $this->assertSame([0, 0, 29000], [$x['phones'], $x['rows'][0]['n'], $x['rows'][0]['web']]);
        $this->actingAs($this->owner)->postJson('/pos/phones/grid-prices', ['keys' => [$x['rows'][0]['key']]])->assertOk()->assertJson(['phones' => 0, 'web' => 1]);
        $this->assertSame(28000, TradeSite::lines($site)[0]['p']);
    }

    public function test_the_till_charges_each_phones_own_price_with_offers_and_discounts(): void
    {
        config(['ra_till_discounts.enabled' => true, 'ra_till_discounts.multibuy_enabled' => true]);
        $this->stock(1, 1); $this->stock(2, 1, ['sale' => '320']); $this->stock(3, 1);
        DB::table('ra_unit_details')->where('ra_serial_unit_id', DB::table('ra_serial_units')->where('serial', $this->imei(3))->value('id'))->update(['sale_pence' => null]);
        DB::table('ra_products')->where('id', $this->product(1))->update(['price_pence' => 29000]);
        $cart = [$this->line(1), $this->line(2), $this->line(3)];
        $due = fn ($extra = []) => $this->actingAs($this->cashier)->postJson('/pos/checkout/amount-due', ['items' => $cart] + $extra)->assertOk()->json();
        $this->assertSame(30000 + 32000 + 29000, $due()['total_pence']);
        // Two phones for £500: the two dearest join, and the till and the sale agree to the penny.
        $this->actingAs($this->owner)->post('/pos/discounts/offers', ['name' => 'Two phones', 'kind' => 'bundle', 'buy_qty' => 2, 'bundle_price' => '500', 'category' => 'Devices'])->assertRedirect();
        $q = $due(); $this->assertSame(91000, $q['base_pence']); $this->assertSame('Two phones', $q['offers'][0]['name']);
        $this->assertEqualsWithDelta(50000 + 29000, $q['total_pence'], 3);
        $this->till($cart)->assertRedirect();
        $this->assertSame($q['total_pence'], $this->last());
        $sale = (int) DB::table('ra_sales')->max('id');
        $this->assertSame(3, DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->count());
        $this->assertSame([$this->product(1)], DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->distinct()->pluck('ra_product_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, (int) DB::table('ra_stocks')->where('ra_product_id', $this->product(1))->where('ra_branch_id', $this->branch->id)->value('quantity'));
        // A manual discount comes off the phone's own price.
        DB::table('ra_multibuy_offers')->update(['active' => 0]);
        $this->stock(7, 1, ['sale' => '400']);
        $cart = [$this->line(7)]; $extra = ['discount_percent' => 10, 'discount_reason' => 'Scratched back'];
        $this->assertSame(36000, $this->actingAs($this->owner)->postJson('/pos/checkout/amount-due', ['items' => $cart] + $extra)->json('total_pence'));
        $this->till($cart, $extra, $this->owner)->assertRedirect(); $this->assertSame(36000, $this->last());
    }

    public function test_with_the_switch_off_the_till_charges_what_it_did_before(): void
    {
        config(['ra_phone_layout.prices' => '0', 'ra_till_discounts.multibuy_enabled' => true]);
        $this->stock(1, 1, ['sale' => '300']); $this->stock(2, 1, ['sale' => '350']);
        $this->assertSame(60000, $this->actingAs($this->cashier)->postJson('/pos/checkout/amount-due', ['items' => [$this->line(1), $this->line(2)]])->json('total_pence'));
        $this->till([$this->line(1), $this->line(2)])->assertRedirect(); $this->assertSame(60000, $this->last());
        $this->actingAs($this->cashier)->postJson('/pos/checkout/phone-prices', ['branch_id' => $this->branch->id, 'serials' => ['x']])->assertNotFound();
    }

    private function price(int $n): int
    {
        return (int) DB::table('ra_products')->where('id', $this->product($n))->value('price_pence');
    }

    private function phonePrice(string $price, ?\App\Models\User $as = null)
    {
        $page = $this->actingAs($as ?? $this->owner)->get('/pos/phones/prices?q=iPhone+13')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/data-key="([0-9a-f]{20})" data-n="(\d+)"/', $page, $m));
        return $this->postJson('/pos/phones/prices', ['key' => $m[1], 'count' => $m[2], 'price' => $price])->assertOk();
    }

    public function test_a_new_price_on_the_phones_reaches_the_products_price_too(): void
    {
        $this->stock(1, 2); $this->stock(3, 1, ['colour' => 'Blue', 'sale' => '320']);
        $this->actingAs($this->owner)->postJson('/pos/prices/buy/cell', ['d' => $this->model, 'g' => 128, 'key' => $this->grade('Grade A'), 'price' => '300'])->assertOk();
        // One phone by itself: only that phone, and the till still charges it.
        $id = (int) DB::table('ra_serial_units')->where('serial', $this->imei(1))->value('id');
        $this->postJson("/pos/phones/unit/$id", ['what' => 'sale', 'value' => '270'])->assertOk();
        $this->assertSame([27000, 30000, 30000], [$this->own(1), $this->own(2), $this->price(1)]);
        $this->till([$this->line(1)])->assertRedirect(); $this->assertSame(27000, $this->last());
        // The last one of its kind: the product follows.
        $id = (int) DB::table('ra_serial_units')->where('serial', $this->imei(2))->value('id');
        $this->actingAs($this->owner)->postJson("/pos/phones/unit/$id", ['what' => 'sale', 'value' => '265'])->assertOk();
        $this->assertSame([26500, 32000], [$this->price(2), $this->price(3)]);
        // The whole kind from Phone prices: every colour, and nothing is left that differs from the grid.
        $this->phonePrice('255');
        $this->assertSame([25500, 25500, 25500, 25500], [$this->own(2), $this->own(3), $this->price(2), $this->price(3)]);
        $this->assertSame(0, $this->check([])['phones']);
        $this->assertGreaterThan(0, DB::table('ra_audit_logs')->where('ra_shop_id', $this->shop)->where('action', 'phones.product_price')->count());
        // And the grid can still move them all afterwards.
        $this->assertSame(2, $this->check(['cells' => $this->grid('245')])['phones']);
    }

    public function test_the_products_price_stays_when_another_branch_has_its_own_or_the_switch_is_off(): void
    {
        $this->stock(1, 1); $this->stock(2, 1, ['branch' => $this->second]);
        $this->phonePrice('250', $this->manager);
        $this->assertSame([25000, 30000, 30000], [$this->own(1), $this->own(2), $this->price(1)]);
        $this->phonePrice('240'); $this->assertSame(24000, $this->price(1));
        config(['ra_phone_layout.prices' => '0']);
        $this->phonePrice('230'); $this->assertSame([23000, 24000], [$this->own(1), $this->price(1)]);
        // Another shop's product is never touched, whatever number is sent.
        config(['ra_phone_layout.prices' => 'all', 'ra_phone_trade.shops' => 'all']);
        $this->assertSame(0, GridPhones::lead((int) $this->other->ra_shop_id, (int) $this->other->id, [$this->product(1)], true));
        $this->assertSame(24000, $this->price(1));
    }

    public function test_a_phone_with_no_place_on_the_grid_updates_its_product_as_well(): void
    {
        $this->stock(1, 2, ['model' => 'iPhone 14', 'sale' => '400']);
        $x = $this->check(['cells' => $this->grid('380', ['d' => $this->model('iPhone 14')])]);
        $this->postJson('/pos/phones/grid-prices', ['keys' => [$x['rows'][0]['key']]])->assertOk();
        $this->assertSame([38000, 38000], [$this->own(1), $this->price(1)]);
    }

    public function test_the_tills_price_check_stays_in_its_shop_and_branch(): void
    {
        $this->stock(1, 1); $this->stock(2, 1, ['branch' => $this->second]);
        $ask = fn ($u, $b) => $this->actingAs($u)->postJson('/pos/checkout/phone-prices', ['branch_id' => $b, 'serials' => [$this->imei(1), $this->imei(2)]]);
        $this->assertSame([$this->imei(1)], array_map('strval', array_keys($ask($this->cashier, $this->branch->id)->assertOk()->json('prices'))));
        $ask($this->cashier, $this->second->id)->assertForbidden();
        config(['ra_phone_trade.shops' => 'all', 'ra_phone_layout.prices' => 'all']);
        $ask($this->other, $this->branch->id)->assertForbidden();
        $ask($this->other, (int) DB::table('ra_branches')->where('ra_shop_id', $this->other->ra_shop_id)->value('id'))->assertOk()->assertExactJson(['prices' => []]);
    }
}
