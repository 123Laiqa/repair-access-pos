<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaEstimates as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Estimates and leads. Synthetic data only. */
class RaEstimatesTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 12:00:00');
        [$this->shop, $this->owner, $this->a] = $this->make('est');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Est Two', 'is_active' => true]);
        $this->cashier = User::create(['name' => 'Est cashier', 'email' => 'est-c@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => 'estimates', 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function body(array $with = []): array
    {
        return $with + ['branch_id' => $this->a->id, 'name' => 'Sample Person', 'phone' => '07000 000001', 'device_brand' => 'Apple', 'device_model' => 'iPhone 14', 'valid_until' => '2026-07-20', 'discount' => '10',
            'lines' => [['name' => 'Screen', 'quantity' => '1', 'price' => '90.00', 'vat' => '2000'], ['name' => 'Postage', 'quantity' => '2', 'price' => '5', 'vat' => '0'], ['name' => '', 'quantity' => '1', 'price' => '', 'vat' => '2000']]];
    }

    private function estimate(array $with = []): int
    {
        $this->post('/pos/estimates', $this->body($with))->assertSessionHasNoErrors()->assertRedirect();
        return (int) DB::table('ra_estimates')->max('id');
    }

    public function test_totals_share_the_discount_before_vat(): void
    {
        $l = fn ($q, $p, $v) => ['quantity' => $q, 'unit_pence' => $p, 'vat_bps' => $v];
        // £90 at 20% and £10 at nil, £10 off: £81 of it carries VAT, so £13.50.
        $this->assertSame(['total' => 9000, 'vat' => 1350, 'discount' => 1000], S::totals([$l(1, 9000, 2000), $l(2, 500, 0)], 1000));
        $this->assertSame(0, S::totals([$l(1, 100, 2000)], 100)['vat']);
        $this->actingAs($this->owner)->post('/pos/estimates', $this->body(['discount' => '500']))->assertSessionHasErrors('discount');
        $this->assertSame(0, DB::table('ra_estimates')->count());
    }

    public function test_make_change_answer_and_book_once(): void
    {
        $this->actingAs($this->cashier);
        $id = $this->estimate();
        $this->assertSame(2, DB::table('ra_estimate_lines')->count());
        $this->get("/pos/estimates/$id")->assertOk()->assertSee(S::number($id))->assertSee('£90.00')->assertSee('£13.50')->assertSee('This is an estimate, not an invoice');
        $this->post("/pos/estimates/$id/status", ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->post("/pos/estimates/$id", $this->body(['discount' => '']))->assertSessionHasNoErrors();
        $e = DB::table('ra_estimates')->find($id);
        $this->assertSame(['draft', 10000, null], [$e->status, (int) $e->total_pence, $e->decided_at]);
        $this->post("/pos/estimates/$id/book")->assertRedirect();
        $this->post("/pos/estimates/$id/book")->assertRedirect();
        $r = DB::table('ra_repairs')->sole();
        $this->assertSame(['pending', 10000, 'Screen + 2 x Postage', 'iPhone 14'], [$r->status, (int) $r->quote_pence, $r->fault, $r->device_model]);
        $this->assertStringContainsString(S::number($id), $r->notes);
        $this->assertSame('Sample Person', DB::table('ra_customers')->where('id', $r->ra_customer_id)->value('name'));
        $this->assertSame(1, DB::table('ra_repair_events')->where('ra_repair_id', $r->id)->count());
        $this->post("/pos/estimates/$id", $this->body())->assertSessionHasErrors('status');
        $this->post("/pos/estimates/$id/status", ['status' => 'declined'])->assertSessionHasErrors('status');
        $this->get("/pos/estimates/$id/edit")->assertRedirect();
        // The same phone again: the saved customer has to be chosen, never guessed.
        $two = $this->estimate();
        $this->post("/pos/estimates/$two/book")->assertSessionHasErrors('name');
        $this->post("/pos/estimates/$two", $this->body(['customer_id' => $r->ra_customer_id]))->assertSessionHasNoErrors();
        $this->post("/pos/estimates/$two/book")->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('ra_repairs')->where('ra_customer_id', $r->ra_customer_id)->count());
    }

    public function test_declined_or_deviceless_estimates_are_not_booked(): void
    {
        $this->actingAs($this->owner);
        $id = $this->estimate();
        $this->post("/pos/estimates/$id/status", ['status' => 'declined']);
        $this->post("/pos/estimates/$id/book")->assertSessionHasErrors('status');
        $id = $this->estimate(['device_model' => '', 'phone' => '07000 000002']);
        $this->post("/pos/estimates/$id/book")->assertSessionHasErrors('device_model');
        $this->assertSame([0, 0], [DB::table('ra_repairs')->count(), DB::table('ra_customers')->count()]);
    }

    public function test_list_filters_and_out_of_date(): void
    {
        $this->actingAs($this->owner);
        $this->estimate(['name' => 'First Person']);
        $two = $this->estimate(['name' => 'Second Person', 'valid_until' => '2026-08-30', 'branch_id' => $this->b->id]);
        $this->travelTo('2026-07-25 12:00:00');
        $this->get('/pos/estimates?status=expired')->assertOk()->assertSee('First Person')->assertDontSee('Second Person');
        $this->get('/pos/estimates?status=draft')->assertSee('Second Person')->assertDontSee('First Person');
        $this->get('/pos/estimates?q='.S::number($two))->assertSee('Second Person')->assertDontSee('First Person');
        $this->get('/pos/estimates?q=%25')->assertDontSee('Second Person');
        $this->get('/pos/estimates?from=2026-07-16')->assertDontSee('Second Person');
        $this->actingAs($this->cashier)->get('/pos/estimates')->assertSee('First Person')->assertDontSee('Second Person');
    }

    public function test_leads_from_first_call_to_booking(): void
    {
        $this->actingAs($this->cashier);
        $body = ['branch_id' => $this->a->id, 'name' => 'Lead Person', 'phone' => '07000 000009', 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'problem' => 'Cracked screen', 'source' => 'phone', 'value' => '80', 'follow_up' => '2026-07-15T14:30', 'status' => 'new'];
        $this->post('/pos/leads', ['phone' => ''] + $body)->assertSessionHasErrors('phone');
        $this->post('/pos/leads', $body)->assertSessionHasNoErrors();
        $l = DB::table('ra_leads')->sole();
        $this->assertSame('2026-07-15 13:30:00', substr($l->follow_up_at, 0, 19)); // UK summer time
        $this->get('/pos/leads?status=due')->assertOk()->assertSee('Lead Person')->assertSee('15 Jul, 14:30')->assertSee('Phone call');
        $this->post("/pos/leads/$l->id/notes", ['note' => 'Asked for a price'])->assertSessionHasNoErrors();
        $this->assertSame('contacted', DB::table('ra_leads')->value('status'));
        $this->get("/pos/leads/$l->id")->assertSee('Asked for a price');
        $this->get("/pos/estimates/new?lead=$l->id")->assertSee('Lead Person')->assertSee('Cracked screen');
        $id = $this->estimate(['lead_id' => $l->id, 'name' => 'Lead Person', 'phone' => '07000 000009']);
        $this->assertSame('quoted', DB::table('ra_leads')->value('status'));
        $this->post("/pos/estimates/$id/book")->assertSessionHasNoErrors();
        $this->assertSame('won', DB::table('ra_leads')->value('status'));
        $this->get('/pos/leads?status=won')->assertSee('Lead Person');
        $this->post("/pos/leads/$l->id", ['status' => 'lost', 'lost_reason' => 'Too dear'] + $body)->assertSessionHasNoErrors();
        $this->assertSame('Too dear', DB::table('ra_leads')->value('lost_reason'));
    }

    public function test_other_shops_branches_and_switch(): void
    {
        $this->actingAs($this->owner);
        $id = $this->estimate(['branch_id' => $this->b->id]);
        $this->actingAs($this->cashier)->get("/pos/estimates/$id")->assertNotFound();
        $this->post('/pos/estimates', $this->body(['branch_id' => $this->b->id]))->assertForbidden();
        [, $other, $ob] = $this->make('other');
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'S', 'name' => 'Screen part', 'price_pence' => 5000, 'cost_pence' => 1, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/pos/estimates/products?q=screen')->assertOk()->assertJsonCount(1);
        $this->actingAs($other);
        $this->getJson('/pos/estimates/products?q=screen')->assertJsonCount(0);
        foreach (["/pos/estimates/$id", "/pos/estimates/$id/edit"] as $u) $this->get($u)->assertNotFound();
        foreach (["/pos/estimates/$id/book", "/pos/estimates/$id/status", "/pos/estimates/$id"] as $u) $this->post($u, ['status' => 'sent'])->assertNotFound();
        $mine = $this->estimate(['branch_id' => $ob->id, 'lines' => [['name' => 'X', 'quantity' => 1, 'price' => '20', 'vat' => 0, 'product' => $product]]]);
        $this->assertNull(DB::table('ra_estimate_lines')->where('ra_estimate_id', $mine)->value('ra_product_id'));
        DB::table('ra_feature_preferences')->delete();
        foreach (['/pos/estimates', '/pos/leads', '/pos/estimates/new'] as $u) $this->get($u)->assertForbidden();
    }

    public function test_erasing_a_customer_clears_their_estimates_and_leads(): void
    {
        config(['ra_customer_comms.erasure_enabled' => true]);
        $this->actingAs($this->owner);
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Person', 'phone' => '07000 000001', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->estimate(['customer_id' => $c, 'imei' => '490154203237518', 'notes' => 'Private']);
        $this->post('/pos/leads', ['branch_id' => $this->a->id, 'customer_id' => $c, 'name' => 'Sample Person', 'problem' => 'Private', 'source' => 'phone', 'status' => 'new'])->assertSessionHasNoErrors();
        $lead = DB::table('ra_leads')->value('id');
        $this->post("/pos/leads/$lead/notes", ['note' => 'Private']);
        \App\Services\RaCustomerErasure::erase($this->shop, $c, $this->owner->id, 'REQ-1', '2026-07-15');
        $e = DB::table('ra_estimates')->find($id); $l = DB::table('ra_leads')->find($lead);
        $this->assertSame(['Erased customer', null, null, null], [$e->name, $e->phone, $e->imei, $e->notes]);
        $this->assertSame(['Erased customer', null, 0], [$l->name, $l->problem, DB::table('ra_lead_notes')->count()]);
        $this->assertSame(9000, (int) $e->total_pence);
    }
}
