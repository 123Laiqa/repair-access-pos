<?php

namespace Tests\Feature\Connector;

use App\Services\AgentPro\HandsRules;
use App\Services\Connector\ClaudePilot;
use App\Services\Connector\Requests;
use App\Services\Marketing\Screens\JobChannels;
use App\Services\Phones\PhoneMenu;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class ClaudePilotTest extends ConnectorCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config(['ra_phone_trade.shops' => '24', 'ra_phone_layout.eva_changes' => '', 'ra_connector.claude_trader_shops' => '24']);
        $this->assertSame(24, $this->shop->id);
        $this->assertTrue(PhoneMenu::on($this->owner));
        $this->switches($this->shop, true, true);
    }

    public function test_phone_trader_permissions_and_replay(): void
    {
        $this->model('Apple', 'iPhone 13', ['LCD screen' => '89.99']);
        $key = $this->key($this->manager);
        $price = fn () => $this->tool($key, 'prepare_price_change', ['repairs' => [['model' => 'iPhone 13', 'repair' => 'screen', 'price' => '71']]]);
        foreach (['/pos/grids/repairs/cell', '/pos/products', '/pos/inventory/adjust'] as $path) {
            $this->assertSame('person', HandsRules::group('POST', $path, [], $this->manager));
            $this->assertSame('person', Requests::needs($this->manager, 'POST', $path, [], 'chatgpt'));
        }
        config(['ra_connector.claude_trader_shops' => '']);
        $this->assertStringContainsString('switched off', $price()['refused']);
        config(['ra_connector.claude_trader_shops' => '24']);
        $r = $price();
        $this->assertSame('yes_in_chat', $r['needs'] ?? null, json_encode($r));
        $confirm = fn ($words) => $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => $words]);
        foreach (['maybe', 'false', 'yes but wait'] as $reply) {
            $this->assertTrue($confirm($reply)['_wrong']);
        }
        DB::table('ra_phone_people')->insert(['user_id' => $this->manager->id, 'ra_shop_id' => 24, 'updated_by' => $this->owner->id, 'off' => '["prices","stock_in"]']);
        $this->assertTrue($confirm('yes')['_wrong']);
        $this->assertStringContainsString('role', $price()['refused']);
        $this->assertSame('person', Requests::needs($this->manager, 'POST', '/pos/inventory/adjust', [], 'claude'));
        $this->assertSame(8999, $this->price('iPhone 13', 'LCD screen'));
        DB::table('ra_phone_people')->where('user_id', $this->manager->id)->update(['off' => '["prices"]']);
        $this->assertSame('tap', Requests::needs($this->manager, 'POST', '/pos/inventory/adjust', ['change' => 1], 'claude'));
        $this->assertSame('person', Requests::needs($this->manager, 'POST', '/pos/inventory/adjust?price=1', ['change' => 1], 'claude'));
        $this->assertSame('person', Requests::needs($this->manager, 'POST', '/pos/inventory/adjust', ['price' => '1'], 'claude'));
        DB::table('ra_phone_people')->where('user_id', $this->manager->id)->update(['off' => '[]']);
        $this->assertSame('done', $confirm('yes')['status']);
        $this->assertSame(7100, $this->price('iPhone 13', 'LCD screen'));
        $this->assertSame('done', $confirm('yes')['status']);
        $this->assertSame('yes_in_chat', $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/products', 'boxes' => ['name' => 'Sample']])['needs']);
        $this->assertSame('tap', $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/inventory/adjust', 'boxes' => ['quantity' => 1]])['needs']);
        Http::assertNothingSent();
    }

    public function test_booking_question_and_strict_ticks(): void
    {
        config(['ra_marketing.screens' => '24']);
        DB::table('ra_marketing_rules')->insert(['ra_shop_id' => 24, 'is_on' => 1, 'started_at' => now()]);
        $this->model('Apple', 'iPhone 13', ['LCD screen' => '89.99']);
        $key = $this->key($this->owner);
        $book = fn ($a) => $this->tool($key, 'prepare_repair_booking', $a + ['model' => 'iPhone 13', 'repairs' => ['screen'], 'walk_in' => 'yes']);
        foreach ([[], ['found_by' => 'other']] as $a) {
            $this->assertSame(JobChannels::ANSWERS, $book($a)['found_by']);
        }
        $this->assertSame(0, DB::table('ra_connector_requests')->count());
        $this->assertTrue($book(['found_by' => 'friend', 'walk_in' => 'false'])['_wrong']);
        $this->assertTrue($book(['found_by' => 'friend', 'walk_in' => 'perhaps'])['_wrong']);
        $r = $book(['found_by' => 'friend']);
        $this->assertSame('yes_in_chat', $r['needs']);
        $this->assertSame('done', $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['status']);
        $this->assertSame('friend', DB::table('ra_repair_channels')->where('ra_shop_id', 24)->value('channel'));
        Http::assertNothingSent();
    }

    public function test_return_references_require_the_native_receipt_and_visibility(): void
    {
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => 24, 'name' => 'Sample case', 'sku' => 'CASE', 'price_pence' => 1250, 'cost_pence' => 300, 'vat_bps' => 2000]);
        $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => 24, 'ra_branch_id' => $this->b->id, 'ra_customer_id' => $this->customer('Private Person'), 'subtotal_pence' => 1000, 'vat_pence' => 250, 'total_pence' => 1250, 'paid_pence' => 1250, 'payment_method' => 'cash', 'created_at' => now()]);
        $line = DB::table('ra_sale_lines')->insertGetId(['ra_sale_id' => $sale, 'ra_product_id' => $product, 'product_name' => 'Sample case', 'sku' => 'CASE', 'quantity' => 1, 'unit_pence' => 1250, 'line_pence' => 1250, 'vat_bps' => 2000, 'vat_pence' => 250]);
        $this->switches($this->two, true, true);
        $read = fn ($u) => $this->tool($this->key($u), 'open_pos_page', ['address' => '/pos/returns?receipt=RA-'.$sale]);
        foreach ([$this->other, $this->manager, $this->bench] as $u) {
            $this->assertTrue($read($u)['_wrong']);
        }
        $r = $read($this->owner);
        $this->assertSame([['sale_line_id' => $line, 'available' => 1, 'item' => 'Sample case']], $r['items']);
        $this->assertStringNotContainsString('Private', json_encode($r));
        $key = $this->key($this->owner);
        $form = $this->tool($key, 'prepare_pos_form', ['address' => '/pos/returns?receipt=RA-'.$sale, 'form' => $r['form']['form'], 'boxes' => ['reason' => 'Changed mind', 'reason_category' => 'unwanted', 'receipt_verified' => 'yes', 'items' => [['sale_line_id' => $line, 'quantity' => 1]]]]);
        $this->assertSame('tap', $form['needs'] ?? null, json_encode($form));
        $job = fn ($items) => $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/returns', 'boxes' => ['sale_id' => $sale, 'items' => $items, 'reason' => 'Changed mind', 'reason_category' => 'unwanted', 'receipt_verified' => 'no']]);
        $this->assertStringContainsString('sale_line_id', $job([])['refused']);
        $this->assertTrue($job([['sale_line_id' => $line + 1, 'quantity' => 1]])['_wrong']);
        $r = $job([['sale_line_id' => $line, 'quantity' => 1]]);
        $this->assertSame('tap', $r['needs']);
        $this->assertContains('no', array_column($r['with'], 'now'));
        $this->assertTrue($this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['_wrong']);
        $this->switches($this->shop, true, false);
        $this->assertTrue($read($this->owner)['_wrong']);
        $this->assertSame(0, DB::table('ra_sale_returns')->count());
        Http::assertNothingSent();
    }

    public function test_product_and_stock_jobs_keep_native_approval_and_validation(): void
    {
        $key = $this->key($this->owner);
        $job = fn ($path, $boxes) => $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/'.$path, 'boxes' => $boxes]);
        $product = ['name' => 'Synthetic case', 'sku' => 'TEST-24', 'cost' => '4', 'price' => '10', 'vat_bps' => 2000, 'serialized' => 'false', 'is_active' => 'yes'];
        $this->assertTrue($job('products', ['serialized' => 'perhaps'] + $product)['_wrong']);
        $r = $job('products', $product);
        $this->assertSame('yes_in_chat', $r['needs']);
        $this->assertSame('done', $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['status']);
        $row = DB::table('ra_products')->where('ra_shop_id', 24)->where('sku', 'TEST-24')->first();
        $this->assertSame(0, (int) $row->serialized);
        $this->assertSame(1, (int) $row->is_active);
        $r = $job('inventory/adjust', ['product_id' => $row->id, 'branch_id' => $this->a->id, 'change' => 2, 'reason' => 'opening_stock']);
        $this->assertSame('tap', $r['needs']);
        $this->assertTrue($this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['_wrong']);
        $this->assertSame(0, DB::table('ra_stocks')->where('ra_product_id', $row->id)->count());
        foreach (['SQLSTATE[123] /tmp/abc.php', 'private@example.test', 'RuntimeException in vendor'] as $raw) {
            $this->assertStringNotContainsString($raw, ClaudePilot::reason(422, [$raw]));
            $this->assertStringNotContainsString($raw, ClaudePilot::reason(500, [$raw]));
        }
        Http::assertNothingSent();
    }

    public function test_checkout_card_displays_the_unchanged_default_and_a_different_selection(): void
    {
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => 24, 'name' => 'Sample case', 'sku' => 'CASE', 'price_pence' => 1250, 'cost_pence' => 300, 'vat_bps' => 2000, 'is_active' => 1]);
        $key = $this->key($this->withCode($this->owner));
        $page = $this->tool($key, 'open_pos_page', ['address' => '/pos/checkout']);
        $form = collect($page['forms'] ?? [])->firstWhere('goes_to', 'POST /pos/checkout');
        $this->assertNotNull($form, json_encode(array_column($page['forms'] ?? [], 'goes_to')));
        foreach ([[], ['payment_method' => 'card_recorded']] as $extra) {
            $r = $this->tool($key, 'prepare_pos_form', ['address' => '/pos/checkout', 'form' => $form['form'], 'boxes' => $extra + ['branch_id' => $this->a->id, 'items' => [['product_id' => $product, 'quantity' => 1]], 'tendered' => '12.50']]);
            $this->assertSame('tap', $r['needs'] ?? null, json_encode($r));
            $this->assertTrue($this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['_wrong']);
            $this->app['auth']->forgetGuards();
            $this->withoutHeader('Authorization');
            $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->get('/pos/connected-apps/yes/'.$r['reference'])->assertOk()->assertSee('Payment method')->assertSee($extra ? 'Card' : 'Cash');
            $this->tap($this->manager, $r['reference'])->assertNotFound();
            $this->tap($this->owner, $r['reference'], false);
            $this->assertSame('declined', $this->tool($key, 'check_request', ['reference' => $r['reference']])['status']);
        }
        $this->assertSame(0, DB::table('ra_sales')->count());
        Http::assertNothingSent();
    }

    public function test_sensitive_requests_cannot_use_chat_other_people_or_an_old_card(): void
    {
        $key = $this->key($this->owner);
        $id = $this->customer('Keep this sample');
        $this->assertSame('tap', Requests::needs($this->owner, 'POST', '/pos/refunds/1/complete', [], 'claude'));
        if (! config('ra_financial.actions_enabled')) {
            $this->assertTrue($this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/refunds/1/complete', 'boxes' => []])['_wrong']);
        }
        foreach ([
            'DELETE /pos/branches/'.$this->b->id => [],
            'PATCH /pos/customers/'.$id => ['marketing_opt_in' => 'true'],
        ] as $job => $boxes) {
            $r = $this->tool($key, 'prepare_pos_job', compact('job', 'boxes'));
            $this->assertSame('tap', $r['needs'] ?? null, json_encode($r));
            $ref = $r['reference'];
            $this->assertTrue($this->tool($key, 'confirm_request', ['reference' => $ref, 'words' => 'yes'])['_wrong']);
            $this->tap($this->other, $ref)->assertNotFound();
            $this->tap($this->manager, $ref)->assertNotFound();
            $this->tap($this->owner, $ref, false);
            $this->tap($this->owner, $ref);
            $this->assertSame('declined', $this->tool($key, 'check_request', ['reference' => $ref])['status']);
        }
        $this->assertTrue((bool) $this->b->fresh()->is_active);
        $this->assertSame(0,DB::table('ra_sale_refunds')->count());
        Http::assertNothingSent();
    }
}
