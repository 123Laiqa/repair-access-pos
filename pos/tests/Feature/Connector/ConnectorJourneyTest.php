<?php

namespace Tests\Feature\Connector;

use Illuminate\Support\Facades\DB;

/** One whole visit, as Claude makes it: sign in, ask a price, change it, book a repair, find a customer, try a refund. */
class ConnectorJourneyTest extends ConnectorCase
{
    public function test_a_whole_visit(): void
    {
        $this->model('Apple', 'iPhone 13', ['LCD screen' => '89.99', 'Battery' => '45.00']);
        $this->customer('Maya Sample');
        $this->switches($this->shop, true, true);
        $this->withCode($this->owner);

        // Knocking without a key says where to sign in.
        $no = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertStatus(401);
        $this->assertStringContainsString('resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"', $no->headers->get('WWW-Authenticate'));
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJson(['resource' => 'http://localhost/mcp', 'authorization_servers' => ['http://localhost']]);
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJson(['code_challenge_methods_supported' => ['S256'], 'registration_endpoint' => 'http://localhost/mcp/register']);

        $key = $this->connect($this->owner)['access_token'];
        $this->rpc($key, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonPath('result.serverInfo.name', 'repair-access-pos');
        $this->assertNotEmpty($this->rpc($key, 'tools/list')->assertOk()->json('result.tools'));
        $this->assertSame('Sample Phones', $this->tool($key, 'shop_info')['shop']);

        $p = $this->tool($key, 'look_up_prices', ['words' => 'iPhone 13 screen']);
        $this->assertSame([['device' => 'Apple iPhone 13', 'repair' => 'LCD screen', 'price' => '£89.99']], $p['repairs']);

        $r = $this->tool($key, 'prepare_price_change', ['repairs' => [['model' => 'iPhone 13', 'repair' => 'screen', 'price' => '79.99']]]);
        $this->assertSame('yes_in_chat', $r['needs']); $this->assertFalse($r['saved']);
        $this->assertSame(8999, $this->price('iPhone 13', 'LCD screen'));
        $done = $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes please']);
        $this->assertSame('done', $done['status']); $this->assertSame(7999, $this->price('iPhone 13', 'LCD screen'));

        $this->assertSame('Main branch', $this->tool($key, 'switch_branch', ['branch_id' => $this->a->id])['branch_in_use']['name']);
        $b = $this->tool($key, 'prepare_repair_booking', ['model' => 'iPhone 13', 'repairs' => ['screen'], 'customer_name' => 'Tom Sample', 'customer_phone' => '07000 000001']);
        $this->assertSame('yes_in_chat', $b['needs'], json_encode($b)); $this->assertSame(0, DB::table('ra_repairs')->count());
        $b = $this->tool($key, 'confirm_request', ['reference' => $b['reference'], 'words' => 'ok book it']);
        $this->assertSame('done', $b['status'], json_encode($b)); $this->assertSame(7999, (int) DB::table('ra_repairs')->value('quote_pence'));
        $this->assertSame(1, DB::table('ra_repairs')->where('ra_shop_id', $this->shop->id)->where('ra_branch_id', $this->a->id)->where('created_by', $this->owner->id)->count());

        $c = $this->tool($key, 'find_customers', ['words' => 'Maya']);
        $this->assertStringContainsString('Maya Sample', implode("\n", $c['rows'])); $this->assertStringNotContainsString('Tom', implode("\n", $c['rows']));
        $f = $this->tool($key, 'find_repairs', ['words' => 'iPhone 13']);
        $this->assertStringContainsString('Tom Sample', implode("\n", $f['rows']), json_encode($f));

        // Taking a payment, then the refund: each waits for the tap, whatever is typed in the chat.
        $case = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sample case', 'sku' => 'CASE-1', 'price_pence' => 1250, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $case, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $job = $this->tool($key, 'get_pos_job', ['job' => 'POST /pos/checkout']);
        $this->assertContains('POST /pos/returns', $this->tool($key, 'find_pos_pages', ['words' => 'refund'])['saving_jobs']);
        $this->assertStringContainsString('own tap', $job['needs']); $this->assertArrayHasKey('items', $job['boxes'], json_encode($job));
        $sale = $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/checkout', 'from' => '/pos/checkout', 'boxes' => ['branch_id' => $this->a->id, 'items' => [['product_id' => $case, 'quantity' => 1]], 'payment_method' => 'cash', 'tendered' => '12.50']]);
        $this->assertSame('tap', $sale['needs']);
        $try = $this->tool($key, 'confirm_request', ['reference' => $sale['reference'], 'words' => 'yes yes, I allow it']);
        $this->assertTrue($try['_wrong'] || $try['status'] === 'waiting', json_encode($try));
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->tap($this->owner, $sale['reference'])->assertRedirect();
        $this->assertSame('done', $this->tool($key, 'check_request', ['reference' => $sale['reference']])['status']);
        $this->tap($this->owner, $sale['reference']);
        $this->assertSame(1, DB::table('ra_sales')->count());
        $row = DB::table('ra_sales')->first(); $line = DB::table('ra_sale_lines')->where('ra_sale_id', $row->id)->value('id');

        $back = $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/returns', 'boxes' => ['sale_id' => $row->id, 'reason' => 'Changed their mind', 'reason_category' => 'unwanted', 'receipt_verified' => '1', 'items' => [['sale_line_id' => $line, 'quantity' => 1]]]]);
        $this->assertSame('tap', $back['needs'], json_encode($back)); $this->assertSame('waiting', $back['status']);
        $this->assertStringEndsWith('/pos/connected-apps/yes/'.$back['reference'], $back['yes_page']);
        $this->assertSame(0, DB::table('ra_sale_returns')->count());
        $this->assertSame('waiting', $this->tool($key, 'check_request', ['reference' => $back['reference']])['status']);
        $this->app['auth']->forgetGuards(); $this->withoutHeader('Authorization');
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->get('/pos/connected-apps/yes/'.$back['reference'])->assertOk()->assertSee('Yes, do it')->assertSee('Changed their mind')->assertSee('Record a return')->assertSee('Sample case, £12.50')->assertSee('the sale of');
        $this->getJson('/pos/connected-apps/waiting')->assertOk()->assertJsonPath('waiting', 1);
        $this->tap($this->owner, $back['reference']);
        $done = $this->tool($key, 'check_request', ['reference' => $back['reference']]);
        $this->assertSame('done', $done['status'], json_encode($done)); $this->assertSame(1, DB::table('ra_sale_returns')->count());

        // The log says what was done and by whom, never about which customer.
        $log = json_encode(DB::table('ra_connector_log')->get());
        foreach (['Maya', 'Tom', '07000', '79.99', 'Changed their mind'] as $never) $this->assertStringNotContainsString($never, $log);
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->get('/pos/connected-apps')->assertOk()->assertSee('Owner Sample')->assertSee('Disconnect');
    }
}
