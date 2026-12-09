<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Accounting\SimulatedProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** POS accounting export against the simulated provider (Q-POSACC-2..6). Synthetic data only. */
class RaAccountingSyncTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaShop $other; private User $owner; private User $manager; private User $otherOwner;
    private RaBranch $high; private RaBranch $market; private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_accounting.simulated' => true]);
        SimulatedProvider::$failWith = null;
        $this->travelTo('2027-02-10 09:00:00');
        $this->shop = RaShop::create(['name' => 'Acc Shop', 'slug' => 'acc-shop', 'contact_email' => 'acc@example.test', 'status' => 'approved']);
        $this->other = RaShop::create(['name' => 'Other Shop', 'slug' => 'acc-other', 'contact_email' => 'acc-o@example.test', 'status' => 'approved']);
        $mk = fn ($e, $shop, $role) => User::create(['name' => $e, 'email' => "$e@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->owner = $mk('acc-owner', $this->shop->id, 'owner');
        $this->manager = $mk('acc-manager', $this->shop->id, 'manager');
        $this->otherOwner = $mk('acc-other-owner', $this->other->id, 'owner');
        $this->high = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->market = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Market Hall', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CASE-1', 'name' => 'Case', 'price_pence' => 1200, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function entitle(int $shop): void
    {
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => 'accounting-sync']);
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $shop, 'feature' => 'accounting-sync'], ['enabled' => true]);
    }

    /** A completed sale: lines as [gross pence, vat bps]; tenders as [method => pence]. */
    private function sale(int $branch, string $at, array $lines, array $tenders): int
    {
        $total = array_sum(array_column($lines, 0));
        $vat = array_sum(array_map(fn ($l) => intdiv($l[0] * $l[1], 10000 + $l[1]), $lines));
        $id = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $branch, 'subtotal_pence' => $total - $vat, 'vat_pence' => $vat, 'total_pence' => $total,
            'paid_pence' => $total, 'payment_method' => array_key_first($tenders), 'status' => 'completed', 'created_at' => $at, 'updated_at' => $at]);
        foreach ($lines as [$gross, $bps]) {
            DB::table('ra_sale_lines')->insert(['ra_sale_id' => $id, 'ra_product_id' => $this->product, 'product_name' => 'Case', 'sku' => 'CASE-1', 'quantity' => 1, 'unit_pence' => $gross,
                'line_pence' => $gross, 'vat_bps' => $bps, 'vat_pence' => intdiv($gross * $bps, 10000 + $bps), 'created_at' => $at, 'updated_at' => $at]);
        }
        foreach ($tenders as $m => $p) DB::table('ra_payments')->insert(['ra_sale_id' => $id, 'method' => $m, 'amount_pence' => $p, 'created_at' => $at, 'updated_at' => $at]);

        return $id;
    }

    /** Refunds the first line of a sale in full, with its credit note. */
    private function refund(int $sale, string $at, string $method = 'cash'): void
    {
        $s = DB::table('ra_sales')->find($sale);
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->first();
        $ret = DB::table('ra_sale_returns')->insertGetId(['ra_shop_id' => $s->ra_shop_id, 'ra_branch_id' => $s->ra_branch_id, 'ra_sale_id' => $sale, 'status' => 'completed', 'reason' => 'Faulty', 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_sale_return_lines')->insert(['ra_sale_return_id' => $ret, 'ra_sale_line_id' => $line->id, 'quantity' => 1, 'amount_pence' => $line->line_pence, 'vat_pence' => $line->vat_pence, 'created_at' => $at, 'updated_at' => $at]);
        $ref = DB::table('ra_sale_refunds')->insertGetId(['ra_shop_id' => $s->ra_shop_id, 'ra_branch_id' => $s->ra_branch_id, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $ret, 'amount_pence' => $line->line_pence,
            'method' => $method, 'status' => 'completed', 'reason' => 'Faulty', 'idempotency_key' => (string) Str::uuid(), 'completed_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_credit_notes')->insert(['ra_shop_id' => $s->ra_shop_id, 'ra_branch_id' => $s->ra_branch_id, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $ret, 'ra_sale_refund_id' => $ref,
            'total_pence' => $line->line_pence, 'vat_pence' => $line->vat_pence, 'net_pence' => $line->line_pence - $line->vat_pence, 'issued_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function connect(?User $u = null): void
    {
        $this->actingAs($u ?? $this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'simulated', 'organisation_id' => 'sim-org-1',
            'confirm_name' => 'Sample Phones Ltd (test organisation)'])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function mapAll(): void
    {
        $this->actingAs($this->owner)->post('/pos/settings/accounting/mappings', ['map' => ['sales' => '200', 'refunds' => '200', 'vat:2000' => 'OUTPUT2', 'vat:0' => 'ZERORATEDOUTPUT',
            'payment:cash' => '090', 'payment:card' => '091', 'payment:gift_card' => '820']])->assertSessionHasNoErrors();
    }

    /** Connected on 3 Feb so 3–9 Feb can be sent. */
    private function connectedSince(string $date): object
    {
        $this->connect();
        DB::table('ra_accounting_connections')->where('ra_shop_id', $this->shop->id)->update(['sync_from' => $date]);

        return DB::table('ra_accounting_connections')->where('ra_shop_id', $this->shop->id)->first();
    }

    public function test_feature_is_in_no_plan_and_owner_only(): void
    {
        $this->assertSame(0, DB::table('ra_feature_entitlements')->where('feature', 'accounting-sync')->count());
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertNotFound();
        $this->entitle($this->shop->id);
        $this->actingAs($this->manager)->get('/pos/settings/accounting')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertOk()->assertSee('Simulated provider (staging only)')->assertSee('Xero')->assertSee('Not available yet');
        // Real providers cannot be chosen until test organisations and secure setup exist.
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'xero', 'organisation_id' => 'x', 'confirm_name' => 'x'])->assertSessionHasErrors('provider');
        config(['ra_accounting.simulated' => false]);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'simulated', 'organisation_id' => 'sim-org-1', 'confirm_name' => 'Sample Phones Ltd (test organisation)'])->assertSessionHasErrors('provider');
        $this->assertSame(0, DB::table('ra_accounting_connections')->count());
    }

    public function test_wrong_organisation_confirmation_and_second_provider_are_blocked(): void
    {
        $this->entitle($this->shop->id);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'simulated', 'organisation_id' => 'sim-org-1', 'confirm_name' => 'Demo Repairs Ltd (test organisation)'])->assertSessionHasErrors('confirm_name');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'simulated', 'organisation_id' => 'not-mine', 'confirm_name' => 'x'])->assertSessionHasErrors('organisation_id');
        $this->connect();
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'simulated', 'organisation_id' => 'sim-org-2', 'confirm_name' => 'Demo Repairs Ltd (test organisation)'])->assertSessionHasErrors('provider');
        $conn = DB::table('ra_accounting_connections')->where('ra_shop_id', $this->shop->id)->first();
        $this->assertSame('sim-org-1', $conn->organisation_id);
        $this->assertSame('2027-02-10', substr($conn->sync_from, 0, 10)); // no backfill: only days from connection
        $this->assertNotNull($conn->credentials);
        $this->assertStringNotContainsString('simulated', $conn->credentials); // stored encrypted
    }

    public function test_preview_daily_summary_per_branch_and_vat_rate_with_refund_linked(): void
    {
        $this->entitle($this->shop->id);
        $conn = $this->connectedSince('2027-02-03');
        $s1 = $this->sale($this->high->id, '2027-02-08 10:00:00', [[1200, 2000], [500, 0]], ['card' => 1700]);
        $this->sale($this->high->id, '2027-02-08 15:00:00', [[2400, 2000]], ['gift_card' => 1000, 'cash' => 1400]);
        $this->sale($this->market->id, '2027-02-08 11:00:00', [[600, 2000]], ['cash' => 600]);
        $this->refund($s1, '2027-02-08 17:00:00', 'card');
        $voided = $this->sale($this->high->id, '2027-02-08 16:00:00', [[9900, 2000]], ['cash' => 9900]);
        DB::table('ra_sale_voids')->insert(['ra_shop_id' => $this->shop->id, 'ra_sale_id' => $voided, 'status' => 'approved', 'reason' => 'Mistake', 'created_at' => now(), 'updated_at' => now()]);

        $rows = collect(app(\App\Services\Accounting\AccountingSync::class)->preview($conn, '2027-02-08', '2027-02-08'))->keyBy('branch_id');
        $h = $rows[$this->high->id];
        $this->assertSame([0 => ['net' => 500, 'vat' => 0], 2000 => ['net' => 3000, 'vat' => 600]], $h['sales']);
        $this->assertSame([2000 => ['net' => 1000, 'vat' => 200]], $h['credits']); // refund linked to the original line's rate
        $this->assertSame(['card' => 1700, 'cash' => 1400, 'gift_card' => 1000], $h['payments']);
        $this->assertSame(['card' => 1200], $h['refunds']);
        $this->assertSame(0, $h['totals']['unreconciled']);
        $this->assertCount(2, $h['sale_ids']); // the voided sale is left out
        $this->assertSame('needs_mapping', $h['state']);
        $this->assertSame(600, $rows[$this->market->id]['totals']['sales_gross']); // each branch has its own summary
        $this->assertSame(['cash' => 600], $rows[$this->market->id]['payments']);
    }

    public function test_sync_posts_each_day_once_and_retries_without_duplicates(): void
    {
        $this->entitle($this->shop->id);
        $conn = $this->connectedSince('2027-02-03');
        $this->sale($this->high->id, '2027-02-08 10:00:00', [[1200, 2000]], ['card' => 1200]);
        $this->sale($this->market->id, '2027-02-08 11:00:00', [[600, 2000]], ['cash' => 600]);
        $this->sale($this->high->id, '2027-02-01 10:00:00', [[800, 2000]], ['cash' => 800]); // before the connection: never sent
        $this->mapAll();

        // Provider down: recorded as failed, nothing posted.
        SimulatedProvider::$failWith = 'Provider timeout';
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-01', 'to' => '2027-02-09'])->assertRedirect();
        $this->assertSame(2, DB::table('ra_accounting_sync_items')->where('status', 'failed')->count());
        $this->assertSame(0, DB::table('ra_accounting_simulated_postings')->count());

        // Retry succeeds; a second run sends nothing more.
        SimulatedProvider::$failWith = null;
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-01', 'to' => '2027-02-09']);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-01', 'to' => '2027-02-09']);
        $this->assertSame(2, DB::table('ra_accounting_simulated_postings')->count());
        $this->assertSame(2, DB::table('ra_accounting_sync_items')->where('status', 'sent')->count());
        $this->assertSame([2], DB::table('ra_accounting_sync_items')->pluck('attempts')->unique()->values()->all());
        $this->assertFalse(DB::table('ra_accounting_sync_items')->where('business_date', 'like', '2027-02-01%')->exists());

        // Totals posted match the POS source.
        $posted = DB::table('ra_accounting_simulated_postings')->get()->map(fn ($p) => json_decode($p->payload, true));
        $this->assertSame(1800, $posted->sum(fn ($p) => collect($p['sales']['lines'])->sum(fn ($l) => $l['net_pence'] + $l['vat_pence'])));
        $this->assertSame(1800, $posted->sum(fn ($p) => collect($p['payments'])->sum('amount_pence')));
        $this->assertSame('OUTPUT2', $posted->first()['sales']['lines'][0]['tax_code']);

        // A later change to a sent day is flagged, never re-posted.
        $this->sale($this->high->id, '2027-02-08 18:00:00', [[300, 2000]], ['cash' => 300]);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-08', 'to' => '2027-02-08']);
        $this->assertSame(2, DB::table('ra_accounting_simulated_postings')->count());
        $this->assertStringContainsString('Figures changed after sending', DB::table('ra_accounting_sync_items')->where('ra_branch_id', $this->high->id)->value('last_error'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'accounting.sync')->exists());
    }

    public function test_refund_day_posts_a_credit_note_linked_to_its_sale(): void
    {
        $this->entitle($this->shop->id);
        $this->connectedSince('2027-02-03');
        $sale = $this->sale($this->high->id, '2027-02-05 10:00:00', [[1200, 2000]], ['card' => 1200]);
        $this->mapAll();
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-05', 'to' => '2027-02-05']);
        $this->refund($sale, '2027-02-06 12:00:00', 'card');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-06', 'to' => '2027-02-06']);
        $p = json_decode(DB::table('ra_accounting_simulated_postings')->orderByDesc('id')->value('payload'), true);
        $this->assertNull($p['sales']);
        $this->assertSame([['description' => 'POS sales 2027-02-06 at 20% VAT', 'account' => '200', 'tax_code' => 'OUTPUT2', 'net_pence' => 1000, 'vat_pence' => 200]], $p['credit_note']['lines']);
        $this->assertSame([['account' => '091', 'method' => 'card', 'amount_pence' => 1200]], $p['refunds']);
        $this->assertSame(1, count($p['source']['credit_notes']));
    }

    public function test_unmapped_or_unreconciled_days_are_not_sent(): void
    {
        $this->entitle($this->shop->id);
        $conn = $this->connectedSince('2027-02-03');
        $this->sale($this->high->id, '2027-02-07 10:00:00', [[1200, 2000]], ['bank_transfer' => 1200]);
        $this->mapAll(); // bank_transfer is not mapped
        $this->sale($this->market->id, '2027-02-07 10:00:00', [[1000, 2000]], ['cash' => 900]); // takings short by £1
        $rows = collect(app(\App\Services\Accounting\AccountingSync::class)->preview($conn, '2027-02-07', '2027-02-07'))->keyBy('branch_id');
        $this->assertSame('needs_mapping', $rows[$this->high->id]['state']);
        $this->assertSame(['payment:bank_transfer'], $rows[$this->high->id]['missing']);
        $this->assertSame('unreconciled', $rows[$this->market->id]['state']);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-07', 'to' => '2027-02-07']);
        $this->assertSame(0, DB::table('ra_accounting_simulated_postings')->count());
        $this->actingAs($this->owner)->get('/pos/settings/accounting?from=2027-02-07&to=2027-02-07')->assertOk()
            ->assertSee('Needs account mapping')->assertSee('Payments: Bank Transfer')->assertSee("Takings don't match sales");
    }

    public function test_pause_and_disconnect_stop_new_syncs_and_shops_are_isolated(): void
    {
        $this->entitle($this->shop->id);
        $this->entitle($this->other->id);
        $this->connectedSince('2027-02-03');
        $this->sale($this->high->id, '2027-02-08 10:00:00', [[1200, 2000]], ['card' => 1200]);
        $this->mapAll();
        $this->actingAs($this->owner)->post('/pos/settings/accounting/status', ['action' => 'pause']);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-08', 'to' => '2027-02-08'])->assertSessionHasErrors('sync');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/status', ['action' => 'disconnect']);
        $conn = DB::table('ra_accounting_connections')->where('ra_shop_id', $this->shop->id)->first();
        $this->assertSame(['disconnected', null], [$conn->status, $conn->credentials]);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-08', 'to' => '2027-02-08'])->assertSessionHasErrors('sync');
        $this->assertSame(0, DB::table('ra_accounting_simulated_postings')->count());

        // The other shop sees no connection, history or mapping of this shop and cannot act on it.
        $this->actingAs($this->otherOwner)->get('/pos/settings/accounting')->assertOk()->assertDontSee('Sample Phones Ltd (test organisation) <span', false)->assertSee('Connect an accounting organisation');
        $this->actingAs($this->otherOwner)->post('/pos/settings/accounting/mappings', ['map' => ['sales' => '999']])->assertNotFound();
        $this->assertSame(0, DB::table('ra_accounting_mappings')->where('remote_code', '999')->count());
    }
}
