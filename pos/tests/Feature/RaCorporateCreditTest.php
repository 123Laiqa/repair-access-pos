<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaCorporateCredit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Q09 corporate credit: terms, limit, overdue/over-limit booking guard, payments. Synthetic data only. */
class RaCorporateCreditTest extends TestCase
{
    private User $owner;
    private User $outsider;
    private int $accountId;
    private int $batchId;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);
        DB::purge('sqlite');
        Schema::create('ra_shops', function (Blueprint $t) { $t->id(); $t->string('status', 40); });
        DB::table('ra_shops')->insert([['id' => 1, 'status' => 'approved'], ['id' => 2, 'status' => 'approved']]);
        foreach ([
            '2026_11_02_230000_create_ra_corporate_pilot.php',
            '2026_11_02_230300_create_ra_corporate_closeouts.php',
            '2026_11_02_230400_create_ra_corporate_billing_decisions.php',
            '2026_11_02_230500_create_ra_corporate_invoice_preparations.php',
            '2026_11_02_230600_create_ra_corporate_finance_handovers.php',
            '2026_12_10_040000_add_ra_corporate_credit.php',
        ] as $m) { (require database_path('migrations/'.$m))->up(); }
        $this->owner = $this->user(201, 1, 'owner');
        $this->outsider = $this->user(202, 2, 'owner');
        $this->accountId = DB::table('ra_corporate_accounts')->insertGetId(['shop_id' => 1, 'name' => 'Synthetic Co', 'created_at' => now(), 'updated_at' => now()]);
        $this->batchId = DB::table('ra_corporate_batches')->insertGetId(['shop_id' => 1, 'account_id' => $this->accountId, 'status' => 'draft', 'created_by' => 201, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(int $id, int $shop, string $role): User
    {
        $u = new User(); $u->id = $id; $u->ra_shop_id = $shop; $u->ra_status = 'active'; $u->ra_role = $role; $u->exists = true;
        return $u;
    }

    private function invoice(int $grossMinor, string $preparedAt, ?string $handedAt = null): int
    {
        static $n = 0; $n++;
        $batch = DB::table('ra_corporate_batches')->insertGetId(['shop_id' => 1, 'account_id' => $this->accountId, 'status' => 'closed', 'created_by' => 201, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('ra_corporate_invoice_preparations')->insertGetId([
            'shop_id' => 1, 'batch_id' => $batch, 'draft_id' => 900 + $n, 'internal_reference' => 'PREP-TEST'.$n,
            'billing_name' => 'Synthetic Co', 'billing_address' => 'Test address', 'description' => 'Synthetic',
            'currency' => 'GBP', 'net_minor' => $grossMinor, 'vat_rate_basis_points' => 0, 'vat_minor' => 0,
            'gross_minor' => $grossMinor, 'status' => 'prepared_not_issued', 'prepared_by' => 201,
            'prepared_at' => $preparedAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($handedAt) DB::table('ra_corporate_finance_handovers')->insert(['shop_id' => 1, 'preparation_id' => $id, 'batch_id' => $batch, 'handover_reference' => 'H'.$n, 'handed_to' => 'Finance', 'note' => 'n', 'actor_id' => 201, 'handed_at' => $handedAt, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    private function enable(int $terms = 30, ?string $limit = null): void
    {
        $this->actingAs($this->owner)->post("/pos/corporate/accounts/{$this->accountId}/credit", [
            'credit_enabled' => '1', 'credit_terms_days' => $terms, 'credit_limit' => $limit,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function book(array $extra = [])
    {
        return $this->actingAs($this->owner)->from("/pos/corporate/accounts/{$this->accountId}")
            ->post("/pos/corporate/accounts/{$this->accountId}/batches", ['devices' => "Laptop A\nTablet B"] + $extra);
    }

    private function account(): object { return DB::table('ra_corporate_accounts')->find($this->accountId); }

    public function test_credit_is_off_by_default_and_never_blocks_booking(): void
    {
        $a = $this->account();
        $this->assertFalse((bool) $a->credit_enabled);
        $this->assertSame(30, (int) $a->credit_terms_days);
        $this->invoice(50000, now()->subDays(90)->toDateTimeString());
        $status = app(RaCorporateCredit::class)->status(1, $a);
        $this->assertFalse($status['blocked']);
        $this->assertSame(50000, $status['outstanding']);
        $this->book()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('ra_corporate_events')->where('kind', 'credit_override')->count());
    }

    public function test_settings_accept_only_approved_terms_and_store_limit_in_pence(): void
    {
        $this->actingAs($this->owner)->post("/pos/corporate/accounts/{$this->accountId}/credit", ['credit_enabled' => '1', 'credit_terms_days' => 45])
            ->assertSessionHasErrors('credit_terms_days');
        foreach ([7, 14, 30, 60] as $t) { $this->enable($t); $this->assertSame($t, (int) $this->account()->credit_terms_days); }
        $this->enable(14, '1500.50');
        $a = $this->account();
        $this->assertTrue((bool) $a->credit_enabled);
        $this->assertSame(150050, (int) $a->credit_limit_minor);
        $this->assertSame(201, (int) $a->credit_updated_by);
        $this->enable(14, null);
        $this->assertNull($this->account()->credit_limit_minor);
    }

    public function test_due_date_uses_terms_from_handover_or_preparation(): void
    {
        $this->enable(14);
        $this->invoice(10000, now()->subDays(20)->toDateTimeString());                               // due 6 days ago
        $this->invoice(20000, now()->subDays(20)->toDateTimeString(), now()->subDays(5)->toDateTimeString()); // due in 9 days
        $this->invoice(30000, now()->subDays(14)->toDateTimeString());                               // due today: not overdue
        $s = app(RaCorporateCredit::class)->status(1, $this->account());
        $this->assertSame(60000, $s['outstanding']);
        $this->assertSame(10000, $s['overdue']);
        $this->assertSame(1, $s['overdue_count']);
        $this->assertSame(['overdue', 'open', 'open'], array_column($s['invoices'], 'state'));
        $this->assertTrue($s['blocked']);
    }

    public function test_overdue_account_needs_override_reason_which_is_audited(): void
    {
        $this->enable(7);
        $this->invoice(12000, now()->subDays(10)->toDateTimeString());
        $before = DB::table('ra_corporate_batches')->count();
        $this->book()->assertRedirect("/pos/corporate/accounts/{$this->accountId}")->assertSessionHasErrors('credit_override_reason');
        $this->book(['credit_override_reason' => 'ok'])->assertSessionHasErrors('credit_override_reason');
        $this->assertSame($before, DB::table('ra_corporate_batches')->count());
        $this->book(['credit_override_reason' => 'Client confirmed payment run on Friday'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($before + 1, DB::table('ra_corporate_batches')->count());
        $ev = DB::table('ra_corporate_events')->where('kind', 'credit_override')->first();
        $this->assertNotNull($ev);
        $this->assertSame(201, (int) $ev->actor_id);
        $this->assertStringContainsString('1 overdue invoice (£120.00)', $ev->note);
        $this->assertStringContainsString('payment run on Friday', $ev->note);
    }

    public function test_over_limit_blocks_and_payment_clears_it(): void
    {
        $this->enable(60, '100.00');
        $prep = $this->invoice(15000, now()->subDays(2)->toDateTimeString());
        $s = app(RaCorporateCredit::class)->status(1, $this->account());
        $this->assertTrue($s['over_limit']);
        $this->assertSame(0, $s['overdue']);
        $this->book()->assertSessionHasErrors('credit_override_reason');
        $this->actingAs($this->owner)->post("/pos/corporate/accounts/{$this->accountId}/credit/payments", [
            'preparation_id' => $prep, 'paid_on' => now()->toDateString(), 'reference' => 'BACS 123',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_corporate_events')->where('kind', 'credit_payment_recorded')->count());
        $s = app(RaCorporateCredit::class)->status(1, $this->account());
        $this->assertSame(0, $s['outstanding']);
        $this->assertFalse($s['blocked']);
        $this->book()->assertRedirect()->assertSessionHasNoErrors();
        // a second payment for the same invoice is refused; future dates are refused
        $this->actingAs($this->owner)->post("/pos/corporate/accounts/{$this->accountId}/credit/payments", ['preparation_id' => $prep, 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrors('preparation_id');
        $p2 = $this->invoice(100, now()->toDateTimeString());
        $this->actingAs($this->owner)->post("/pos/corporate/accounts/{$this->accountId}/credit/payments", ['preparation_id' => $p2, 'paid_on' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('paid_on');
        $this->assertSame(1, DB::table('ra_corporate_credit_settlements')->count());
    }

    private function closedBatch(?string $amountExVat): int
    {
        $batch = DB::table('ra_corporate_batches')->insertGetId(['shop_id' => 1, 'account_id' => $this->accountId, 'reference' => 'DONE-'.($amountExVat ?? 'x'), 'status' => 'closed', 'created_by' => 201, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_corporate_closeouts')->insert(['shop_id' => 1, 'batch_id' => $batch, 'closed_by' => 201, 'handover_reference' => 'HO', 'closed_at' => now()->subDays(90), 'created_at' => now(), 'updated_at' => now()]);
        if ($amountExVat !== null) DB::table('ra_corporate_billing_drafts')->insert(['shop_id' => 1, 'batch_id' => $batch, 'description' => 'Synthetic work', 'amount_ex_vat' => $amountExVat, 'vat_rate' => 20, 'created_by' => 201, 'created_at' => now(), 'updated_at' => now()]);
        return $batch;
    }

    /** Q09-a/b: completed but unbilled work is shown for information and never blocks; unpaid prepared invoices do. */
    public function test_unbilled_completed_work_is_information_only(): void
    {
        $this->enable(7, '100.00');
        $this->closedBatch('500.00');   // £600.00 incl. VAT, closed 90 days ago, far over the limit and terms
        $this->closedBatch(null);        // no billing draft yet: unpriced
        $s = app(RaCorporateCredit::class)->status(1, $this->account());
        $this->assertCount(2, $s['unbilled']);
        $this->assertSame(60000, $s['unbilled_minor']);
        $this->assertSame(1, $s['unbilled_unpriced']);
        $this->assertSame(0, $s['outstanding']);
        $this->assertFalse($s['over_limit']);
        $this->assertFalse($s['blocked']);
        $this->book()->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get("/pos/corporate/accounts/{$this->accountId}")->assertOk()
            ->assertSee('Completed, not yet invoiced')->assertSee('£600.00')->assertSee('Not priced yet');

        // once a batch is prepared as an invoice it leaves the information list and counts towards the block
        $prep = $this->invoice(15000, now()->subDays(1)->toDateTimeString());
        $s = app(RaCorporateCredit::class)->status(1, $this->account());
        $this->assertCount(2, $s['unbilled']);
        $this->assertSame(15000, $s['outstanding']);
        $this->assertTrue($s['blocked']);
        $prepBatch = DB::table('ra_corporate_invoice_preparations')->where('id', $prep)->value('batch_id');
        DB::table('ra_corporate_closeouts')->insert(['shop_id' => 1, 'batch_id' => $prepBatch, 'closed_by' => 201, 'handover_reference' => 'HO', 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertCount(2, app(RaCorporateCredit::class)->status(1, $this->account())['unbilled']);
        // another shop's closed work never shows
        $other = DB::table('ra_corporate_batches')->insertGetId(['shop_id' => 2, 'account_id' => $this->accountId, 'status' => 'closed', 'created_by' => 202, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_corporate_closeouts')->insert(['shop_id' => 2, 'batch_id' => $other, 'closed_by' => 202, 'handover_reference' => 'X', 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertCount(2, app(RaCorporateCredit::class)->status(1, $this->account())['unbilled']);
    }

    public function test_cashier_and_other_shop_cannot_change_credit_or_record_payments(): void
    {
        $prep = $this->invoice(100, now()->toDateTimeString());
        $this->actingAs($this->outsider)->post("/pos/corporate/accounts/{$this->accountId}/credit", ['credit_enabled' => '1', 'credit_terms_days' => 30])->assertNotFound();
        $this->actingAs($this->outsider)->post("/pos/corporate/accounts/{$this->accountId}/credit/payments", ['preparation_id' => $prep, 'paid_on' => now()->toDateString()])->assertNotFound();
        $cashier = $this->user(203, 1, 'cashier');
        $this->actingAs($cashier)->post("/pos/corporate/accounts/{$this->accountId}/credit", ['credit_enabled' => '1', 'credit_terms_days' => 30])->assertForbidden();
        $this->assertFalse((bool) $this->account()->credit_enabled);
        $this->assertSame(0, DB::table('ra_corporate_credit_settlements')->count());
        // an invoice from another account of the same shop cannot be settled through this account
        $other = DB::table('ra_corporate_accounts')->insertGetId(['shop_id' => 1, 'name' => 'Other', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post("/pos/corporate/accounts/{$other}/credit/payments", ['preparation_id' => $prep, 'paid_on' => now()->toDateString()])->assertNotFound();
    }

    public function test_migration_rolls_back_cleanly(): void
    {
        (require database_path('migrations/2026_12_10_040000_add_ra_corporate_credit.php'))->down();
        $this->assertFalse(Schema::hasTable('ra_corporate_credit_settlements'));
        $this->assertFalse(Schema::hasColumn('ra_corporate_accounts', 'credit_enabled'));
        $this->assertFalse(RaCorporateCredit::installed());
        $this->book()->assertRedirect()->assertSessionHasNoErrors();
    }
}
