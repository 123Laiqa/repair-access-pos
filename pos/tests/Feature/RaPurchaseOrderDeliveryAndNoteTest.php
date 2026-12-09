<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** PO expected delivery date and per-message supplier cover note. Synthetic data only. */
class RaPurchaseOrderDeliveryAndNoteTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $order;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_financial.actions_enabled' => true, 'mail.default' => 'array', 'mail.from.address' => 'orders@example.test']);
        $this->shop = RaShop::create(['name' => 'PO Shop', 'slug' => 'po-shop', 'contact_email' => 'po@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'PO Owner', 'email' => 'po-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'PO Branch', 'is_active' => true]);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'PO-1', 'name' => 'Battery', 'price_pence' => 2000, 'cost_pence' => 800, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $supplier = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sample Parts Ltd', 'email' => 'supplier@example.test', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/purchase-orders', ['ra_branch_id' => $this->branch->id, 'supplier_id' => $supplier,
            'lines' => [['product_id' => $product, 'quantity' => 5, 'unit_cost' => '8.00']]])->assertRedirect();
        $this->order = (int) DB::table('ra_purchase_orders')->value('id');
    }

    private function previewHash(?string $note = null): string
    {
        $html = $this->actingAs($this->owner)->get('/pos/purchase-orders/'.$this->order.'/dispatch'.($note !== null ? '?cover_note='.urlencode($note) : ''))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="snapshot_sha256" value="([a-f0-9]{64})"/', $html, $m));
        return $m[1];
    }

    public function test_older_orders_without_a_date_still_work_and_date_is_editable(): void
    {
        $this->assertNull(DB::table('ra_purchase_orders')->value('expected_delivery_on'));
        $this->actingAs($this->owner)->get('/pos/purchase-orders/'.$this->order.'/receive')->assertOk()->assertSee('Expected delivery: not set');
        $date = now()->addDays(3)->toDateString();
        $this->actingAs($this->owner)->postJson('/pos/purchase-orders/'.$this->order.'/expected-delivery', ['expected_delivery_on' => $date])->assertOk();
        $this->actingAs($this->owner)->get('/pos/purchase-orders/'.$this->order.'/receive')->assertOk()->assertSee(now()->addDays(3)->format('j M Y'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'po.expected_delivery_changed')->count());
        // Clearing is allowed; a cancelled order cannot change.
        $this->actingAs($this->owner)->postJson('/pos/purchase-orders/'.$this->order.'/expected-delivery', ['expected_delivery_on' => null])->assertOk();
        $this->assertNull(DB::table('ra_purchase_orders')->value('expected_delivery_on'));
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/status', ['action' => 'cancel']);
        $this->actingAs($this->owner)->postJson('/pos/purchase-orders/'.$this->order.'/expected-delivery', ['expected_delivery_on' => $date])->assertStatus(422);
    }

    public function test_other_shop_cannot_change_the_date(): void
    {
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-po', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-po@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($otherOwner)->postJson('/pos/purchase-orders/'.$this->order.'/expected-delivery', ['expected_delivery_on' => now()->addDay()->toDateString()])->assertNotFound();
    }

    public function test_cover_note_is_previewed_saved_in_the_snapshot_and_sent_as_saved(): void
    {
        $this->actingAs($this->owner)->postJson('/pos/purchase-orders/'.$this->order.'/expected-delivery', ['expected_delivery_on' => now()->addDays(2)->toDateString()])->assertOk();
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/status', ['action' => 'submit']);
        $note = "Hi team,\r\nplease deliver before noon.";
        $hash = $this->previewHash($note);
        $this->assertNotSame($hash, $this->previewHash());
        $key = (string) Str::uuid();
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch', ['dispatch_key' => $key, 'snapshot_sha256' => $hash, 'cover_note' => $note])->assertRedirect();
        $dispatch = DB::table('ra_purchase_order_dispatches')->first();
        $snapshot = json_decode($dispatch->snapshot, true);
        $this->assertSame("Hi team,\nplease deliver before noon.", $snapshot['cover_note']);
        $this->assertSame(now()->addDays(2)->toDateString(), $snapshot['expected_delivery_on']);
        // Same key with different wording is refused; same key and wording replays.
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch', ['dispatch_key' => $key, 'snapshot_sha256' => $hash, 'cover_note' => 'Other words'])->assertStatus(409);
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch', ['dispatch_key' => $key, 'snapshot_sha256' => $hash, 'cover_note' => $note])->assertRedirect();
        $this->assertSame(1, DB::table('ra_purchase_order_dispatches')->count());
        // The note without a matching preview hash is refused.
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch', ['dispatch_key' => (string) Str::uuid(), 'snapshot_sha256' => $hash, 'cover_note' => 'Changed after preview'])->assertStatus(409);

        $send = ['dispatch_key' => $key, 'snapshot_sha256' => $dispatch->snapshot_sha256, 'confirm_send' => '1'];
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch/'.$dispatch->id.'/send', $send)->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch/'.$dispatch->id.'/send', $send)->assertRedirect();
        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('please deliver before noon.', $messages[0]->getOriginalMessage()->getTextBody());
        $this->assertSame('accepted', DB::table('ra_purchase_order_dispatches')->value('status'));
        $draft = $this->actingAs($this->owner)->get('/pos/purchase-orders/'.$this->order.'/dispatch/'.$dispatch->id.'/email-draft')->assertOk()->getContent();
        $this->assertStringContainsString('please deliver before noon.', base64_decode(preg_replace('/\s+/', '', substr($draft, strpos($draft, "\r\n\r\n") + 4))));
    }

    public function test_date_change_after_preparing_requires_a_fresh_email(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/status', ['action' => 'submit']);
        $hash = $this->previewHash('Thanks');
        $key = (string) Str::uuid();
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch', ['dispatch_key' => $key, 'snapshot_sha256' => $hash, 'cover_note' => 'Thanks'])->assertRedirect();
        $dispatch = DB::table('ra_purchase_order_dispatches')->first();
        $this->actingAs($this->owner)->postJson('/pos/purchase-orders/'.$this->order.'/expected-delivery', ['expected_delivery_on' => now()->addDays(5)->toDateString()])->assertOk();
        $this->actingAs($this->owner)->post('/pos/purchase-orders/'.$this->order.'/dispatch/'.$dispatch->id.'/send', ['dispatch_key' => $key, 'snapshot_sha256' => $dispatch->snapshot_sha256, 'confirm_send' => '1'])->assertStatus(409);
        Mail::assertNothingSent();
    }
}
