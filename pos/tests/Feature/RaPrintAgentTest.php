<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Printing\RaPrintAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaPrintAgentTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private RaBranch $other; private User $owner; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Print Shop', 'slug' => 'print-shop', 'contact_email' => 'print@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Print Owner', 'email' => 'p-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->cashier = User::create(['name' => 'Print Cashier', 'email' => 'p-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Market', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function on(): void { config(['ra_print_agent.enabled' => true]); }

    private function addAgent(?int $branch = null): string
    {
        $res = $this->actingAs($this->owner)->post('/pos/print-agent/agents', ['branch_id' => $branch ?? $this->branch->id, 'name' => 'Front PC']);
        $res->assertStatus(201)->assertHeader('Cache-Control', 'no-store, private');
        preg_match('/rapa_[a-z0-9]{40}/', $res->getContent(), $m);
        return $m[0];
    }

    private function sale(int $branch): int
    {
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CBL', 'name' => 'USB-C cable', 'price_pence' => 999, 'created_at' => now(), 'updated_at' => now()]);
        $s = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $branch, 'subtotal_pence' => 1665, 'vat_pence' => 333, 'total_pence' => 1998,
            'paid_pence' => 2000, 'change_pence' => 2, 'payment_method' => 'cash', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_sale_lines')->insert(['ra_sale_id' => $s, 'ra_product_id' => $p, 'product_name' => 'USB-C cable', 'sku' => 'CBL', 'quantity' => 2, 'unit_pence' => 999,
            'line_pence' => 1998, 'vat_bps' => 2000, 'vat_pence' => 333, 'created_at' => now(), 'updated_at' => now()]);
        return $s;
    }

    public function test_everything_is_off_until_switched_on(): void
    {
        $this->actingAs($this->owner)->get('/pos/print-agent')->assertForbidden();
        $this->getJson('/pos/print-agent/api/jobs', ['Authorization' => 'Bearer rapa_'.str_repeat('a', 40)])->assertNotFound();
    }

    public function test_owner_adds_an_agent_and_the_key_is_shown_once_and_stored_hashed(): void
    {
        $this->on();
        $this->actingAs($this->cashier)->post('/pos/print-agent/agents', ['branch_id' => $this->branch->id])->assertForbidden();
        $token = $this->addAgent();
        $row = DB::table('ra_print_agents')->first();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->actingAs($this->owner)->get('/pos/print-agent')->assertOk()->assertSee('Front PC')->assertDontSee($token);
        $this->actingAs($this->owner)->get('/pos/print-agent/download')->assertOk()->assertDownload('ra_print_agent.py');
    }

    public function test_agent_collects_only_its_branch_jobs_and_confirms_them(): void
    {
        $this->on();
        $token = $this->addAgent();
        $otherToken = $this->addAgent($this->other->id);
        $this->getJson('/pos/print-agent/api/jobs', ['Authorization' => 'Bearer rapa_'.str_repeat('z', 40)])->assertUnauthorized();

        $sale = $this->sale($this->branch->id);
        $this->actingAs($this->cashier)->get('/pos/sales/'.$sale)->assertOk()->assertSee('Send to shop printer');
        $this->actingAs($this->cashier)->from('/pos/sales/'.$sale)->post('/pos/print-agent/sale/'.$sale)->assertRedirect('/pos/sales/'.$sale);
        $this->getJson('/pos/print-agent/api/jobs', ['Authorization' => 'Bearer '.$otherToken])->assertOk()->assertJsonCount(0, 'jobs');

        $jobs = $this->getJson('/pos/print-agent/api/jobs', ['Authorization' => 'Bearer '.$token, 'X-Agent-Version' => '1.0'])->assertOk()->json('jobs');
        $this->assertCount(1, $jobs);
        $this->assertStringContainsString('2 x £9.99', $jobs[0]['text']);
        $this->assertStringContainsString('£19.98', $jobs[0]['text']);
        foreach (explode("\n", $jobs[0]['text']) as $line) $this->assertLessThanOrEqual(48, mb_strlen($line));
        $this->getJson('/pos/print-agent/api/jobs', ['Authorization' => 'Bearer '.$token])->assertJsonCount(0, 'jobs'); // already claimed

        $this->postJson('/pos/print-agent/api/jobs/'.$jobs[0]['id'], ['status' => 'printed'], ['Authorization' => 'Bearer '.$otherToken])->assertNotFound();
        $this->postJson('/pos/print-agent/api/jobs/'.$jobs[0]['id'], ['status' => 'printed'], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame('printed', DB::table('ra_print_jobs')->value('status'));
        $this->assertSame('1.0', DB::table('ra_print_agents')->where('ra_branch_id', $this->branch->id)->value('last_seen_version'));
    }

    public function test_cashier_cannot_print_another_branch_and_buttons_need_an_agent(): void
    {
        $this->on();
        $sale = $this->sale($this->other->id);
        $this->actingAs($this->owner)->post('/pos/print-agent/sale/'.$sale)->assertStatus(422); // no agent for that branch
        $this->addAgent($this->other->id);
        $this->actingAs($this->cashier)->post('/pos/print-agent/sale/'.$sale)->assertForbidden();
        $this->assertSame(0, DB::table('ra_print_jobs')->count());
    }

    public function test_failed_jobs_retry_then_stop_and_stale_claims_return_to_the_queue(): void
    {
        $this->on();
        $token = $this->addAgent();
        $this->actingAs($this->owner)->post('/pos/print-agent/test', ['branch_id' => $this->branch->id])->assertRedirect('/pos/print-agent');
        $h = ['Authorization' => 'Bearer '.$token];
        for ($i = 1; $i <= 3; $i++) {
            $id = $this->getJson('/pos/print-agent/api/jobs', $h)->json('jobs.0.id');
            $this->assertNotNull($id, "try $i");
            $this->postJson('/pos/print-agent/api/jobs/'.$id, ['status' => 'failed', 'error' => "Paper out\x07"], $h)->assertOk();
        }
        $job = DB::table('ra_print_jobs')->first();
        $this->assertSame('failed', $job->status);
        $this->assertSame('Paper out', $job->error);

        $this->actingAs($this->owner)->post('/pos/print-agent/test', ['branch_id' => $this->branch->id]);
        $this->getJson('/pos/print-agent/api/jobs', $h)->assertJsonCount(1, 'jobs');
        $this->travel(6)->minutes();
        $this->getJson('/pos/print-agent/api/jobs', $h)->assertJsonCount(1, 'jobs'); // never confirmed, so offered again
    }

    public function test_removed_agent_is_refused_and_repair_ticket_shows_first_name_only(): void
    {
        $this->on();
        $token = $this->addAgent();
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Priya Shah', 'phone' => '07700900000', 'created_at' => now(), 'updated_at' => now()]);
        $r = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $c, 'device_brand' => 'Apple',
            'device_model' => 'iPhone 14', 'fault' => 'Screen cracked', 'quote_pence' => 12900, 'created_at' => now(), 'updated_at' => now()]);
        $this->followingRedirects()->actingAs($this->owner)->get('/pos/repairs/'.$r)->assertOk()->assertSee('Print ticket');
        [, $text] = RaPrintAgent::repairTicketText($this->shop->id, $r);
        $this->assertStringContainsString('Customer: Priya', $text);
        $this->assertStringNotContainsString('Shah', $text);
        $this->assertStringNotContainsString('07700900000', $text);
        $this->actingAs($this->owner)->post('/pos/print-agent/agents/'.DB::table('ra_print_agents')->value('id').'/revoke')->assertRedirect('/pos/print-agent');
        $this->getJson('/pos/print-agent/api/jobs', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
