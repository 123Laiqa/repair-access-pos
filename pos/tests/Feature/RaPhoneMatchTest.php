<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{GridPhones, OldWords, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A phone trader's old POS, word by word and in its order (switch RA_PHONE_MATCH_SHOPS), and the trader's phones on the price pages.
 * Made-up people, phones and numbers.
 */
class RaPhoneMatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_matched_lists_and_exports_respect_the_assigned_branch_and_shop(): void
    {
        $this->stock($this->owner, $this->branch->id, 1, 1, 'First model', 'A', '120');
        $this->stock($this->owner, $this->second->id, 2, 1, 'Second model', 'B', '150');
        $units = DB::table('ra_serial_units')->where('ra_shop_id', $this->shop)->orderBy('id')->get();
        foreach ($units as $unit) {
            \App\Services\Phones\PhoneMoves::put($unit, 'technician', $this->owner->id, null, 'Synthetic check');
        }
        $pending = '/pos/phones/moves?view=pending';
        $done = '/pos/phones/moves?view=completed';
        $this->actingAs($this->manager)->get($pending)->assertOk()->assertSee($this->imei(1))->assertDontSee($this->imei(2));
        $this->get('/pos/phones/moves?view=tech')->assertOk()->assertViewHas('pendingNow', fn ($people) => $people->sum('units') === 1);
        $this->get('/pos/phones?place=technician')->assertOk()->assertSee('Synthetic check')->assertDontSee($this->imei(2));
        $csv = $this->get($pending.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString($this->imei(1), $csv);
        $this->assertStringNotContainsString($this->imei(2), $csv);
        $this->get('/pos/phones/other-items?catalogue=1&branch='.$this->second->id)->assertForbidden();
        $this->get($done)->assertOk()->assertDontSee($this->imei(1));
        \App\Services\Phones\PhoneMoves::put($units[0], 'qc', $this->owner->id, null, 'Check display');
        $this->get($pending)->assertOk()->assertDontSee($this->imei(1));
        $this->get($done)->assertOk()->assertSee($this->imei(1));
        $this->get('/pos/phones?place=qc')->assertOk()->assertSee('Check display');
        $this->get('/pos/phones/moves?view=model')->assertOk()->assertSee('Black');
        $this->actingAs($this->other)->get($pending)->assertNotFound();
        $this->get('/pos/phones/other-items?catalogue=1')->assertNotFound();
        $this->actingAs($this->person('desk', 'cashier', $this->shop))->get($pending)->assertForbidden();
        config(['ra_phone_layout.match' => '0']);
        $this->actingAs($this->owner)->get($done)->assertNotFound();
    }

    public function test_stock_comparison_is_read_only_and_availability_uses_sellable_stock(): void
    {
        $this->stock($this->owner, $this->branch->id, 1, 1, 'Sample model', 'A', '120');
        $this->actingAs($this->owner)->get('/pos/phones/reorder?view=comparison')->assertOk()
            ->assertSee('Sample model')->assertDontSee('name="pick[]"', false);
        $this->get('/pos/phones/reorder')->assertOk()->assertSee('Sellable IMEIs')
            ->assertViewHas('rows', fn ($rows) => $rows->first()->sellable === 1 && $rows->first()->grade === 'A');
        $this->get('/pos/phones/names?of=model')->assertOk()->assertSee('Black')->assertSee('128');
        $this->get('/pos/phones/items')->assertOk()->assertSee('Product active');
        $lookup = ['branch_id' => $this->branch->id, 'q' => 'Sample'];
        $this->postJson('/pos/phones/orders/find', $lookup)->assertOk()
            ->assertJsonPath('rows.0.details.model', 'Sample model')->assertJsonPath('rows.0.details.grade', 'A');
        $this->get('/pos/phones/levels?show=available')->assertOk()->assertSee('Sample model');
        $this->get('/pos/phones/levels?show=empty')->assertOk()->assertDontSee('Sample model');
        $this->get('/pos/phones/other-items?catalogue=1')->assertOk()->assertSee('Non-IMEI items');
        $this->get('/pos/accounts?show=balances')->assertOk()->assertSee('Debtors &amp; Creditors', false);
        $this->actingAs($this->other)->getJson('/pos/phones/levels?show=empty')->assertUnprocessable();
    }

    public function test_owner_ranges_sorting_and_blank_template(): void
    {
        $path = '/pos/accounts/profit?by=month&from=2025-01-14&to=2025-02-05';
        $this->actingAs($this->owner)->get($path)->assertOk()
            ->assertSee('14 Jan 2025 to 31 Jan 2025')->assertSee('1 Feb 2025 to 5 Feb 2025');
        $this->assertStringContainsString('14 Jan 2025 to 31 Jan 2025', $this->get($path.'&format=csv')->assertOk()->streamedContent());
        $this->getJson('/pos/accounts/profit?from=2025-01-02&to=2025-01-01')->assertUnprocessable();
        $this->getJson('/pos/accounts/trial-balance?sort=unexpected')->assertUnprocessable();
        $this->get('/pos/accounts/trial-balance?sort=low')->assertOk()->assertViewHas('sort', 'low');
        $this->get('/pos/accounts/import/example?blank=1')->assertOk()->assertDownload();
        $this->actingAs($this->manager)->get($path)->assertForbidden();
        $this->get('/pos/accounts/import/example?blank=1')->assertForbidden();
        $this->actingAs($this->other)->get('/pos/accounts/import/example?blank=1')->assertForbidden();
    }

    public function test_review_entries_and_report_downloads_are_scoped(): void
    {
        $merge = '/pos/accounts?merge=1';
        $single = '/pos/phones/returns/new/supplier?single=1';
        $trial = '/pos/accounts/trial-balance?output=pdf&sort=high';
        $rank = '/pos/phones/activity?form=customers&ranking=1&output=pdf&limit=10';
        $guide = '/pos/phones/repairs/new?guide=1';
        $chat = '/pos/accounts/sent?channel=whatsapp';
        $chart = '/pos/phones/dashboard?chart=sales';
        $this->actingAs($this->owner)->get($merge)->assertOk()->assertSee('Merge accounts');
        $this->get($single)->assertOk()->assertSee('Scan or type one')->assertDontSee('name="supplier_id"', false);
        $this->getJson($single.'&serial=ONE%20TWO')->assertUnprocessable();
        $this->get($single.'&serial=TEST123')->assertRedirect(route('ra.phones.return', ['kind' => 'supplier', 'imeis' => 'TEST123']));
        $this->get('/pos/phones/trade-in')->assertOk()->assertSee('Choose a customer account')->assertSee('<option>Computer</option>', false);
        $this->get($guide)->assertOk()->assertSee('Shop repair guide');
        $this->get($chat)->assertOk()->assertSee('does not confirm');
        foreach ([$rank, $trial] as $url) {
            $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload();
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->assertStringContainsString('%%EOF', $pdf->getContent());
        }
        $this->assertStringContainsString('Period', $this->get($chart)->assertOk()->streamedContent());
        $this->assertStringContainsString('Quantity', $this->get('/pos/phones/dashboard?chart=items')->assertOk()->streamedContent());
        $this->actingAs($this->manager)->get($merge)->assertForbidden();
        $this->get($trial)->assertForbidden();
        $this->actingAs($this->person('cash', 'cashier', $this->shop))->get($rank)->assertForbidden();
        $this->get($chart)->assertForbidden();
        $this->actingAs($this->other);
        foreach ([$merge, $single, $trial, $guide, $chat, $chart] as $url) $this->get($url)->assertNotFound();
        $this->get('/pos/phones/trade-in')->assertOk()->assertDontSee('<option>Computer</option>', false);
        $this->get($rank)->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function test_accessory_views_and_exports_keep_tenant_branch_and_price_switches(): void
    {
        $stock = '/pos/phones/other-items?view=stock';
        $rates = '/pos/phones/other-items?view=rates';
        foreach ([[$this->shop, $this->branch->id, 'Green case'], [$this->shop, $this->second->id, 'Yellow case'],
            [$this->other->ra_shop_id, DB::table('ra_branches')->where('ra_shop_id', $this->other->ra_shop_id)->value('id'), 'Pink case']] as [$shop, $branch, $name]) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $name, 'name' => $name, 'price_pence' => 150]);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_product_id' => $id, 'ra_branch_id' => $branch, 'quantity' => 7]);
        }
        $this->actingAs($this->manager)->get($stock)->assertOk()->assertSee('Green case')->assertDontSee('Yellow case')->assertDontSee('Pink case');
        $csv = $this->get($stock.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Green case', $csv);
        $this->assertStringNotContainsString('Yellow case', $csv);
        $this->assertStringNotContainsString('Pink case', $csv);
        $this->get($stock.'&branch='.$this->second->id)->assertForbidden();
        config(['ra_spt.price_grid_all_shops' => false, 'ra_spt.shop_ids' => []]);
        $this->get($rates)->assertForbidden();
        config(['ra_spt.price_grid_all_shops' => true]);
        $this->actingAs($this->owner)->get($rates)->assertOk()->assertSee('Green case')->assertDontSee('Pink case');
        $this->actingAs($this->other)->get($stock)->assertNotFound();
        $this->get($rates)->assertNotFound();
    }

    public function test_read_only_flags_tax_and_seller_tools(): void
    {
        config(['ra_financial.actions_enabled' => false, 'ra_seller_id.shops' => '0', 'ra_price_page.shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/phones/trade-in')->assertOk()->assertDontSee('id="sid-phone"', false);
        $this->get('/pos/phones/orders/new')->assertOk()->assertDontSee('<th>Tax Cat</th>', false);
        $shop = $this->shop;
        DB::table('ra_shops')->where('id', $shop)->update(['business_mode' => 'trade', 'status' => 'approved']);
        foreach (['buying-tools', 'damaged-stock'] as $feature) {
            DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $shop, 'feature' => $feature, 'enabled' => 1]);
        }
        config(['ra_seller_id.shops' => (string) $shop, 'ra_price_page.shops' => (string) $shop, 'ra_price_grids.enabled' => true]);
        DB::table('ra_tax_settings')->insert(['ra_shop_id' => $shop, 'vat_registration_status' => 'registered', 'vat_number' => 'GB123456789', 'margin_scheme_enabled' => 1]);
        $this->get('/pos/phones/orders/new')->assertOk()->assertDontSee('<th>Tax Cat</th>', false);
        DB::table('ra_branch_tax_settings')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $this->branch->id, 'vat_registration_status' => 'registered', 'tax_treatment' => 'margin_preparation', 'vat_number' => 'GB123456789']);
        $this->get('/pos/phones/orders/new')->assertOk()->assertSeeInOrder(['<th>Tax Cat</th>', '<th>Category</th>', '<th>Make</th>', '<th>Model</th>', '<th>Grade</th>'], false);
        $this->get('/pos/phones/trade-in')->assertOk()->assertSee('id="sid-phone"', false)->assertSee('id="sid-code"', false);
        $this->get('/pos/phones')->assertOk()->assertSeeInOrder(['Non-IMEI Broken Stock', 'B2B IMEI', 'B2B Non-IMEI Items', 'Stock Alert', 'Non-IMEI Items']);
        foreach (['ra.damaged-stock.index', 'ra.price-lists.trade', 'ra.buying.low'] as $name) $this->get(route($name))->assertOk();
        $this->actingAs($this->other)->get('/pos/phones/trade-in')->assertOk()->assertDontSee('id="sid-phone"', false);
        $this->assertFalse(config('ra_financial.actions_enabled'));
    }

    public function test_explicit_model_links_and_actor_history_only(): void
    {
        config(['ra_financial.actions_enabled' => false]);
        $shop = $this->shop;
        $device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'brand' => 'Apple', 'model' => 'Testmodel']);
        $this->stock($this->owner, $this->branch->id, 1, 2, 'Testmodel', 'A', '120');
        $this->stock($this->owner, $this->second->id, 3, 1, 'Testmodel', 'B', '100');
        foreach ([$shop, $this->other->ra_shop_id] as $id) {
            $item = DB::table('ra_products')->insertGetId(['ra_shop_id' => $id, 'name' => 'Test case', 'sku' => 'CASE', 'price_pence' => 1]);
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $id, 'product_id' => $item, 'device_id' => $device, 'channel' => 'accessory']);
        }
        $this->actingAs($this->owner)->get('/pos/phones/names?of=model')->assertOk()
            ->assertViewHas('list', fn ($list) => $list->first()['linked'] === 1 && $list->first()['ever'] === 3);
        $units = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->orderBy('id')->pluck('id');
        $labels = ['layout' => 'a4_65', 'copies' => 1, 'as' => 'csv', 'units' => $units->implode(',')];
        $csv = $this->actingAs($this->manager)->post('/pos/phones/labels', $labels)->assertOk()->streamedContent();
        $this->assertStringContainsString($this->imei(1), $csv);
        $this->assertStringNotContainsString($this->imei(3), $csv);
        $this->actingAs($this->other)->post('/pos/phones/labels', $labels)->assertNotFound();
        $this->actingAs($this->manager)->get('/pos/phones/names?of=model')->assertOk()
            ->assertViewHas('list', fn ($list) => $list->first()['ever'] === 2);
        foreach ([$this->owner, $this->other] as $u) DB::table('ra_audit_logs')->insert([
            'ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'phones.synthetic_'.$u->id,
            'details' => json_encode(['private' => 'hidden detail']), 'created_at' => now(),
        ]);
        $this->actingAs($this->owner)->get('/pos/phones/user-activity')->assertOk()->assertSee('phones.synthetic_'.$this->owner->id)
            ->assertDontSee('phones.synthetic_'.$this->other->id)->assertDontSee('hidden detail')->assertSee('Unavailable');
        $this->actingAs($this->other)->get('/pos/phones/user-activity')->assertOk()->assertDontSee('Staff account ID');
    }

    public function test_history_uses_linked_records_without_financial_actions(): void
    {
        config(['ra_financial.actions_enabled' => false]);
        $shop = $this->shop;
        $scope = ['ra_shop_id' => $shop, 'ra_branch_id' => $this->branch->id];
        $this->stock($this->owner, $this->branch->id, 1, 1, 'Fixture', 'A', '120');
        $batch = DB::table('ra_phone_batches')->where($scope)->first();
        DB::table('ra_phone_batches')->where('id', $batch->id)->update(['trade_in' => 1]);
        $account = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $batch->ra_po_supplier_id)->value('id')
            ?? DB::table('ra_trade_accounts')->insertGetId(['ra_shop_id' => $shop, 'kind' => 'supplier', 'name' => 'Fixture', 'ra_po_supplier_id' => $batch->ra_po_supplier_id]);
        foreach (['cash', 'bank', 'card'] as $method) {
            $h = hash('sha256', $batch->request_key.'|pay|'.$method);
            $key = substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
            DB::table('ra_account_money')->insert(['ra_branch_id' => $method === 'card' ? $this->second->id : $this->branch->id,
                'removed_at' => $method === 'bank' ? now() : null, 'request_key' => $key, 'request_hash' => 'synthetic', 'direction' => 'out',
                'account_id' => $account, 'method' => $method, 'pence' => 1234, 'left_pence' => 1234, 'paid_on' => now()->toDateString(),
                'created_by' => $this->owner->id, 'allocations' => '[]'] + $scope);
        }
        config(['ra_seller_id.shops' => (string) $shop]);
        DB::table('ra_seller_ids')->insert(['ra_shop_id' => $shop, 'ra_phone_batch_id' => $batch->id, 'notice_at' => now(), 'notice_how' => 'signed']);
        $this->actingAs($this->owner)->get('/pos/phones/trade-ins')->assertOk()->assertSee('Signed')->assertSee('Cash £12.34')->assertDontSee('Bank transfer £12.34')->assertDontSee('Card £12.34')->assertDontSee($batch->request_key);
        $this->get('/pos/phones/deliveries/'.$batch->id)->assertOk()->assertSee('id="ph-labels"', false);
        $this->actingAs($this->manager)->get('/pos/phones/trade-ins')->assertOk()->assertDontSee('Recorded payout');
        $sale = DB::table('ra_sales')->insertGetId($scope + ['subtotal_pence' => 100, 'vat_pence' => 0, 'total_pence' => 100, 'paid_pence' => 0, 'payment_method' => 'cash']);
        $back = DB::table('ra_sale_returns')->insertGetId($scope + ['ra_sale_id' => $sale, 'reason' => '[Wrong Item] Synthetic note']);
        $id = DB::table('ra_phone_returns')->insertGetId($scope + ['kind' => 'customer', 'money' => 'bank', 'returned_on' => now()->toDateString(),
            'unit_count' => 1, 'request_key' => (string) Str::uuid(), 'request_hash' => 'fixture', 'created_by' => $this->owner->id]);
        DB::table('ra_phone_return_units')->insert(['ra_phone_return_id' => $id, 'ra_serial_unit_id' => DB::table('ra_serial_units')->where($scope)->value('id'), 'ra_sale_id' => $sale, 'ra_sale_return_id' => $back]);
        $url = '/pos/phones/returns?kind=customer';
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Wrong Item')->assertSee('Bank transfer')->assertDontSee('Synthetic note');
        DB::table('ra_sale_returns')->where('id', $back)->update(['ra_branch_id' => $this->second->id]);
        $this->get($url)->assertOk()->assertDontSee('Wrong Item')->assertSee('Unavailable');
    }

    public function test_operation_counts_and_serial_validation(): void
    {
        config(['ra_financial.actions_enabled' => false]);
        $url = '/pos/phones/moves?view=batches';
        foreach ([[$this->owner, 2], [$this->owner, 0], [$this->owner, null], [$this->other, 50]] as [$actor, $n]) {
            \App\Services\Phones\PhoneTrade::audit($actor->ra_shop_id, $actor->id, 'phones.moved', ['phones' => 71, 'moved' => $n, 'note' => 'Not for export']);
        }
        $this->actingAs($this->owner)->get($url)->assertOk()
            ->assertViewHas('list', fn ($list) => $list->pluck('moved')->all() === ['Unavailable', 0, 2]);
        $export = $this->get($url.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Not for export', $export);
        $this->actingAs($this->manager)->get($url)->assertForbidden();
        $this->actingAs($this->other)->get($url)->assertNotFound();
        foreach (['Computer' => 1, 'Earbuds' => 0, 'Gadget' => 0, 'Misc' => 0] as $type => $ready) {
            $check = PhoneStock::check($this->shop, [['type' => $type, 'make' => 'Example', 'model' => 'Fixture',
                'purchase' => '10', 'sale' => '20', 'imei' => 'TESTSERIAL123']]);
            $this->assertSame($ready, $check['ready'], $type);
        }
    }

    private User $owner; private User $manager; private User $other; private RaBranch $branch; private RaBranch $second; private int $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other] = $this->shop('two');
        $this->shop = (int) $this->owner->ra_shop_id;
        $this->second = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Second one', 'address' => '2 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 2ST']);
        $this->manager = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        // Both shops have the phone trader screens. Only the first is matched to its old POS.
        config(['ra_phone_trade.shops' => $this->shop.','.$this->other->ra_shop_id, 'ra_phone_layout.match' => (string) $this->shop, 'ra_financial.actions_enabled' => true]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "match-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "match-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(User $by, int $branch, int $from, int $n, string $model, string $grade, string $sale): void
    {
        PhoneStock::save((int) $by->ra_shop_id, $branch, (int) $by->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'model' => $model, 'capacity' => '128', 'grade' => $grade, 'colour' => 'Black', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => $sale], range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => 'D'.$from, 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    /** The headings of the first table on a page, in order. */
    private function heads(string $html): array
    {
        preg_match('/<thead>(.*?)<\/thead>/s', $html, $m);
        preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $m[1] ?? '', $all);
        return array_values(array_filter(array_map(fn ($h) => trim(html_entity_decode(strip_tags($h))), $all[1]), 'strlen'));
    }

    public function test_with_the_switch_off_every_word_and_order_is_as_before(): void
    {
        config(['ra_phone_layout.match' => '0']);
        $this->stock($this->owner, (int) $this->branch->id, 1, 2, 'iPhone 13', 'A', '150');
        $page = $this->actingAs($this->owner)->get('/pos/phones')->assertOk()->assertSee('Prices and costs')->assertSee('Move phones')->assertDontSee('Rate &amp; Costs', false)->assertDontSee('Item Movement');
        $this->assertSame(['Date', 'Place', 'Days here', 'IMEI', 'Type', 'Make', 'Model', 'Grade', 'Capacity', 'Colour', 'Extra info', 'Purchase', 'Extra costs', 'Sale price', 'Supplier', 'Branch'], $this->heads($page->getContent()));
        $this->assertSame(['at' => ['Added', 'time'], 'pence' => ['Cost', 'money']], OldWords::columns($this->owner, 'extra-costs', ['at' => ['Added', 'time'], 'pence' => ['Cost', 'money']]));
        $this->assertFalse(OldWords::for($this->owner));
    }

    public function test_the_menu_uses_the_old_names_in_the_old_order_for_the_matched_shop_only(): void
    {
        $this->stock($this->owner, (int) $this->branch->id, 1, 1, 'iPhone 13', 'A', '150');
        $page = $this->actingAs($this->owner)->get('/pos/phones')->assertOk()
            // the quick links, then the groups, in the old order
            ->assertSeeInOrder(['Quick Links', 'Create Sale', 'Create Sales Return', 'Trade-in', 'New Shop Repair', 'Receive Payment', 'Dashboard', 'Stock', 'Rate &amp; Costs', 'Rate List B2B', 'Stock Alert', 'Accounts', 'Locations', 'Items', 'Purchases', 'Sales', 'Shop Repairs', 'Item Movement', 'Users', 'AI Reporting', 'Settings', 'All other pages'], false)
            ->assertSeeInOrder(['IMEI Stock', 'IMEI QC Stock', 'IMEI Repair Stock', 'IMEI Unprocessed Stock', 'Non IMEI', 'Non-IMEI Stock', 'Rate &amp; Costs', 'IMEI', 'Add Bulk Extra Cost/Info', 'Items with Extra Costs', 'Set Min Quantity', 'IMEI', 'Sold vs Stock'], false)
            ->assertSee('href="'.route('ra.phones.levels').'"', false)->assertDontSee('Stock against orders')->assertSeeInOrder(['Sold vs Stock', 'More', 'Show Items Below Stock Minimum Level Only'])
            ->assertSeeInOrder(['Accounts', 'Create', 'View', 'Import', 'Accounting', 'Receive Payment', 'Make Payment', 'Create JV', 'REPORTING', 'Dashboard', 'Activity Report', 'Monthly Expenses', 'Customers to chase', 'End of day', 'Ledger', 'Financial reporting', 'They owe you', 'You owe', 'Profitable Customers', 'Profit &amp; Loss', 'Trial Balance'], false)
            ->assertSeeInOrder(['IMEI Items', 'Manage', 'Manufacturers', 'Item Models', 'Item Gradings', 'Purchases', 'Purchase Order', 'Reorder', 'Parcel', 'Add New Parcel', 'Import Parcel', 'Existing', 'View Inprocess', 'View Processed', 'Returns', 'Create Bulk Return', 'View Returns'], false)
            ->assertSeeInOrder(['Create Bulk Sale', 'View Sales', 'Sale Orders', 'Create', 'View Unprocessed', 'View Processed', 'Returns', 'Create Bulk Return', 'View Returns', 'Trade-ins', 'Create Trade-in', 'View Trade-ins', 'More', 'Draft sales'], false)
            ->assertSeeInOrder(['Shop Repairs', 'New Shop Repair', 'Items View', 'View Repairs Pending', 'All Shop Repairs', 'Customer View', 'Reports', 'Handover Report', 'Repairs Summary Report', 'Repairs by Client', 'Scan', 'Scan to Add Repair', 'Scan to Hand Over', 'More', 'Technicians', 'Item Movement', 'REPAIRS', 'Repair Summary', 'MOVEMENT', 'Move Items / Extra Cost &amp; Info', 'Item Move Logs', 'Movement Summary Table', 'Users', 'View Activity', 'View Whatsapp Activity'], false)
            ->assertSee('placeholder="Enter IMEI or barcode..."', false) // the search box in the top bar
            ->assertDontSee('Prices and costs')->assertDontSee('Move phones')->assertDontSee('Ask, help and settings');
        // No page of ours left the menu: every link the usual phone menu has is still there.
        config(['ra_phone_layout.match' => '0']);
        preg_match_all('/<a class="nav-link[^"]*" href="([^"]+)"/', explode('All other pages', $this->get('/pos/phones')->getContent())[0], $before);
        config(['ra_phone_layout.match' => (string) $this->shop]);
        preg_match_all('/<a class="nav-link[^"]*" href="([^"]+)"/', explode('All other pages', $page->getContent())[0], $after);
        $this->assertSame([], array_values(array_diff($before[1], $after[1])), 'no page of ours left the menu, so Eva and the staff app still find every one');
        // Locations opens the places a phone can be in, as the old POS has it. Branches stay under All other pages.
        $this->get('/pos/phones')->assertSee(route('ra.phones.names', ['of' => 'place']), false);

        // The other trader, and a manager of the matched shop: one keeps our words, the other gets the old ones.
        $this->actingAs($this->other)->get('/pos/phones')->assertOk()->assertSee('Prices and costs')->assertDontSee('Rate &amp; Costs', false)->assertSee('placeholder="Search IMEI, SKU or product"', false);
        $this->actingAs($this->manager)->get('/pos/phones')->assertOk()->assertSee('Rate &amp; Costs', false)->assertDontSee('Create JV')->assertDontSee('Trial Balance'); // owner only, as before
        $this->assertTrue(OldWords::for($this->manager));
        $this->assertFalse(OldWords::for($this->other));
        $this->assertFalse(OldWords::for($this->person('cas', 'cashier', $this->shop)));
        // A shop that is named in the switch but has no phone trader screens gets nothing.
        config(['ra_phone_trade.shops' => '0']);
        $this->assertFalse(OldWords::for($this->owner));
    }

    public function test_lists_use_the_old_headings_in_the_old_order_and_keep_their_values(): void
    {
        $this->stock($this->owner, (int) $this->branch->id, 1, 2, 'iPhone 13', 'A', '150');
        $unit = (int) DB::table('ra_serial_units')->where('ra_shop_id', $this->shop)->min('id');
        PhoneStock::cost($this->shop, $unit, (int) $this->owner->id, 1250, 'New screen');
        $this->actingAs($this->owner);

        // Stock > IMEI STOCK: the old headings first, in the old order. Ours that the old POS doesn't have come after.
        $this->assertSame(['Date', 'At Location Days', 'IMEI', 'Category', 'Manufacturer', 'Model', 'Grade', 'Capacity', 'Colour', 'Extra Info', 'Purchase', 'sale price', 'Supplier', 'Place', 'Extra costs', 'Branch', 'Actions'], $this->heads($this->get('/pos/phones')->assertOk()->getContent()));
        // Items > IMEI Items
        $this->assertSame(['ID', 'Created At', 'Imei', 'Manufacturer', 'Model', 'Capacity', 'Grade', 'Supplier', 'Current Location', 'Purchase Price', 'Extra Cost / Info'], array_slice($this->heads($this->get('/pos/phones/items')->assertOk()->getContent()), 0, 11));
        // Rate & Costs > IMEI
        $this->assertSame(['Set-Rate', 'Type', 'Manufacturer', 'Model', 'Grade', 'Capacity', 'Total'], array_slice($this->heads($this->get('/pos/phones/prices')->assertOk()->getContent()), 0, 7));
        // The titles the owner's list gives.
        $this->get('/pos/phones/items')->assertSee('<h1>All IMEI Items</h1>', false);
        $this->get('/pos/phones/prices')->assertSee('<h1>Items Set Rate (IMEI)</h1>', false);
        $this->get('/pos/phones/levels?show=low')->assertOk()->assertSee('<h1>IMEI Set Minimum Stock Quantity Stock</h1>', false);
        $this->get('/pos/phones/levels')->assertOk()->assertSee('<h1>IMEI Set Minimum Stock Quantity Stock</h1>', false); // the old page has this title for every choice, and opens on Show All
        // Rate & Costs > Items with Extra Costs: all eight, and the file has the same headings and the same line.
        $this->assertSame(['Added', 'IMEI', 'Item', 'Grade', 'Location', 'Description', 'Amount', 'Added By'], array_slice($this->heads($this->get('/pos/phones/costs?list=1')->assertOk()->getContent()), 0, 8));
        $csv = $this->get('/pos/phones/costs?list=1&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Added,IMEI,Item,Grade,Location,Description,Amount,"Added By"', $csv);
        $this->assertStringContainsString($this->imei(1), $csv);
        $this->assertStringContainsString('New screen', $csv);
        $this->assertStringContainsString('12.5', $csv);
        // Accounts > View
        $this->assertSame(['Cur.', 'Created At', 'Company', 'Contact Name', 'Company Number', 'Visit Again Days', 'Last Ledger Entry', 'Vat Number'], array_slice($this->heads($this->get('/pos/accounts')->assertOk()->getContent()), 0, 8));
        $this->get('/pos/accounts')->assertSee('Account-Balance');
        // With dates the balance says which day it is for, and that stays.
        $this->get('/pos/accounts?from='.now()->subDay()->toDateString().'&to='.now()->toDateString())->assertOk()->assertSee('Balance on')->assertDontSee('Account-Balance');
        // Purchases > View Inprocess and View Processed
        $this->assertSame(['Id', 'Created At', 'Company', 'Contact', 'Location', 'Expected Qty', 'Entered Qty', 'Note', 'User.name'], array_slice($this->heads($this->get('/pos/phones/deliveries?state=finished')->assertOk()->getContent()), 0, 9));
        // Purchases > View Returns and Sales > View Returns are one list with two sets of words.
        $this->assertSame(['id', 'Created At', 'Company', 'Contact', 'Qty', 'Amount before adjustments', 'Discount', 'Extra charges', 'Grand Total', 'Note', 'User.name'], array_slice($this->heads($this->get('/pos/phones/returns?kind=supplier')->assertOk()->getContent()), 0, 11));
        $this->assertSame(['id', 'Created At', 'Account', 'Qty', 'Original amount', 'Retained', 'Grand Total', 'Returned To', 'Note', 'User.name'], array_slice($this->heads($this->get('/pos/phones/returns?kind=customer')->assertOk()->getContent()), 0, 10));
        // Sales: the extra balance column follows the original fields.
        $this->assertSame(['id', 'Created At', 'Company', 'Contact', 'Qty', 'Amount Total', 'Discount', 'Grand Total', 'Note', 'Type', 'User.name', 'Payment Type', 'Left to pay'], array_slice($this->heads($this->get('/pos/accounts/sales')->assertOk()->getContent()), 0, 13));
        // Accounts > Customers to chase: the old columns in the old order, then ours
        $this->assertSame(['Company', 'Contact Name', 'Company Number', 'Visit Again Days', 'Last Activity', 'Mobile', 'Phone', 'City', 'Account-Balance', 'Days ago', 'Sales', 'Spent', 'Actions'], array_slice($this->heads($this->get('/pos/accounts/visits')->assertOk()->getContent()), 0, 13));
        // Shop Repairs
        $this->assertSame(['id', 'Created At', 'Customer Name', 'Contact', 'Item Details', 'Fault', 'ETA', 'Status'], array_slice($this->heads($this->get('/pos/phones/repairs?show=pending')->assertOk()->getContent()), 0, 8));
        $this->assertSame(['id', 'Created At', 'Customer Name', 'Contact', 'Item Details', 'Fault', 'Cost', 'Repaired', 'Status', 'Repairer', 'Handed Over'], array_slice($this->heads($this->get('/pos/phones/repairs?show=all')->assertOk()->getContent()), 0, 11));
        // Item Movement: the log keeps its own order, the summary takes the old one.
        $this->assertSame(['Event ID', 'Items per event', 'Created At', 'IMEI', 'Item', 'From', 'To Location', 'Note', 'By'], array_slice($this->heads($this->get('/pos/phones/moves')->assertOk()->getContent()), 0, 9));
        $this->assertSame(['Date', 'Moved In Location', 'Item Name', 'Capacity', 'Colour', 'Grade', 'Total'], array_slice($this->heads($this->get('/pos/phones/moves?view=model')->assertOk()->getContent()), 0, 7));

        // Searching under a heading and sorting by it still work, since only the words changed.
        $this->get('/pos/phones/costs?list=1&f[what]=screen')->assertOk()->assertSee('New screen');
        $this->get('/pos/phones/costs?list=1&f[what]=battery')->assertOk()->assertDontSee('New screen');
        $this->get('/pos/phones?f[make]=apple')->assertOk()->assertSee($this->imei(1));
        $this->get('/pos/phones?f[make]=nokia')->assertOk()->assertDontSee($this->imei(1));

        // The other trader's lists keep our words.
        $this->stock($this->other, (int) DB::table('ra_branches')->where('ra_shop_id', $this->other->ra_shop_id)->value('id'), 50, 1, 'iPhone 12', 'B', '90');
        $this->actingAs($this->other)->get('/pos/phones/prices')->assertOk()->assertSee('<h1>Phone prices</h1>', false);
        $this->assertSame(['Name', 'Last bought'], array_slice($this->heads($this->actingAs($this->other)->get('/pos/accounts/visits')->assertOk()->getContent()), 0, 2));
        $this->assertSame(['Date', 'Place', 'Days here', 'IMEI', 'Type', 'Make'], array_slice($this->heads($this->actingAs($this->other)->get('/pos/phones')->assertOk()->assertDontSee($this->imei(1))->getContent()), 0, 6));
    }

    public function test_every_old_word_stands_for_a_column_or_page_that_exists_and_nothing_else_changes(): void
    {
        $all = OldWords::all();
        foreach ($all['lists'] as $list => $map) {
            $cols = array_fill_keys(array_keys($map), ['Ours', 'text']) + ['own' => ['Kept', 'num']];
            if ($list === 'accounts') $cols['balance'] = ['Balance', 'text'];
            $out = OldWords::columns($this->owner, strtok($list, ':'), $cols, str_contains($list, ':') ? substr($list, strpos($list, ':') + 1) : null);
            $this->assertSame(array_values($map), array_slice(array_column($out, 0), 0, count($map)), $list);
            $this->assertSame(['Kept', 'num'], $out['own'], 'a column the old POS does not have stays');
            $this->assertEqualsCanonicalizing(array_keys($cols), array_keys($out), 'no column is lost or added');
            foreach ($out as $c) $this->assertSame($c[1], $c[1] === 'num' ? 'num' : 'text', 'only the heading changes');
        }
        foreach ($all['menu'] as [$title, $lines]) foreach ($lines as $line) if (is_array($line)) $this->assertTrue(\Illuminate\Support\Facades\Route::has($line[1]), $line[1]);
        $this->assertSame(['x' => ['Ours']], OldWords::columns($this->owner, 'a-list-with-no-old-page', ['x' => ['Ours']]));
        $this->assertSame(['at' => ['Added']], OldWords::columns(null, 'extra-costs', ['at' => ['Added']]));
    }

    public function test_a_parcels_rate_and_the_small_texts_where_a_setting_reaches_further(): void
    {
        // "Rate" on a parcel is the one purchase price, or each different price, never an average. The average is "Avg Cost".
        $batch = PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, [
            ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Black', 'imei' => $this->imei(1), 'purchase' => '90', 'sale' => '150'],
            ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Black', 'imei' => $this->imei(2), 'purchase' => '112', 'sale' => '150'],
            ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 14', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Black', 'imei' => $this->imei(3), 'purchase' => '200', 'sale' => '300'],
        ], ['new_supplier' => 'North Supply', 'reference' => 'D1', 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()]);
        $id = (int) DB::table('ra_phone_batches')->where('ra_shop_id', $this->shop)->max('id');
        $this->actingAs($this->owner)->get('/pos/phones/deliveries/'.$id)->assertOk()->assertSeeInOrder(['Rate', 'Avg Cost', '£90.00 , £112.00', '£202.00', '£101.00']); // each price under Rate, their sum under Amount, the average under Avg Cost
        // Three settings keep the old name, with a line of ours where ours reaches further.
        $this->get('/pos/phones/settings')->assertOk()->assertSeeInOrder(['Require a note on sales with a device', 'on every bulk sale'])->assertSeeInOrder(['Do an exact match on Non-IMEI search', 'accessory search on a bulk sale']);
        $this->get('/pos/accounts/wording')->assertOk()->assertSeeInOrder(['Receipt printer repair terms', 'A4 repair booking paper']);
        // Another trader sees none of it.
        $this->actingAs($this->other)->get('/pos/phones/settings')->assertOk()->assertDontSee('on every bulk sale')->assertDontSee('Require a note on sales with a device');
    }

    public function test_the_price_pages_show_a_traders_own_phones_and_prices(): void
    {
        config(['ra_phone_layout.match' => '0']); // this part doesn't hang on the words
        $this->stock($this->owner, (int) $this->branch->id, 1, 3, 'iPhone 13', 'A', '150');
        $this->stock($this->owner, (int) $this->second->id, 10, 2, 'iPhone 13', 'B', '120');
        $this->stock($this->other, (int) DB::table('ra_branches')->where('ra_shop_id', $this->other->ra_shop_id)->value('id'), 50, 1, 'iPhone 12', 'C', '77');

        // The owner sees every branch: a row for the model, a column for each grade, the phones' own price and how many.
        $this->actingAs($this->owner)->get('/pos/grids/devices')->assertOk()
            ->assertSeeInOrder(['Your phones in stock', '5 phones', 'Apple iPhone 13 128GB', '£150.00', '3 in stock', '£120.00', '2 in stock'])
            ->assertDontSee('iPhone 12')->assertDontSee('£77.00')->assertDontSee('£100.00'); // not the other shop's, and never a cost
        $shown = GridPhones::shown($this->owner, 'ra.grid.devices');
        $this->assertSame(['A', 'B'], $shown['grades']);
        $this->assertSame(5, $shown['n']);
        // A manager sees the branches they work at.
        $this->actingAs($this->manager)->get('/pos/grids/devices')->assertOk()->assertSee('3 phones')->assertSee('£150.00')->assertDontSee('£120.00');
        // The other trader sees its own phone only.
        $this->actingAs($this->other)->get('/pos/grids/devices')->assertOk()->assertSee('iPhone 12')->assertSee('£77.00')->assertDontSee('iPhone 13');

        // Only on the price pages, and not on the tab for what the shop pays.
        $this->assertNull(GridPhones::shown($this->owner, 'ra.phones'));
        $this->assertNull(GridPhones::shown($this->owner, 'ra.prices', 'sell'));
        $this->assertNotNull(GridPhones::shown($this->owner, 'ra.prices', 'buy'));
        $this->assertNotNull(GridPhones::shown($this->owner, 'ra.price-grid'));
        $this->actingAs($this->owner)->get('/pos/phones')->assertOk()->assertDontSee('Your phones in stock');
        // A shop without the phone trader screens, and a cashier, get the page as it was.
        $this->assertNull(GridPhones::shown($this->person('cas', 'cashier', $this->shop), 'ra.grid.devices'));
        config(['ra_phone_trade.shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/grids/devices')->assertOk()->assertDontSee('Your phones in stock');
    }
}
