<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Staging brief 14 Dec (03:08): Soft Access company VAT on its service invoices. Synthetic shops; nothing is charged. */
class RaCompanyVatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $owner; private int $shop; private int $free;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-01 00:05', 'Europe/London'));
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "VAT $s", 'slug' => "vat-$s", 'contact_email' => "v-$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->shop = $shop('a'); $this->free = $shop('b');
        $mk = fn ($role, $shop) => User::query()->forceCreate(['name' => $role, 'email' => Str::random(8).'@example.test', 'password' => bcrypt('x-synthetic'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->admin = $mk('super_admin', null); $this->owner = $mk('owner', $this->shop);
        // A standard-rated £100 monthly service, and £0 for the second shop.
        foreach ([[null, '100'], [$this->free, '0']] as [$s, $fixed]) {
            $this->actingAs($this->admin)->post('/admin/billing/rules', ['fee_type' => 'monthly_subscription', 'ra_shop_id' => $s, 'fixed' => $fixed,
                'effective_from' => now()->format('Y-m-d\TH:i'), 'reason' => 'Synthetic test rate'])->assertSessionHasNoErrors();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bill(string $period, string $on): object
    {
        Carbon::setTestNow(Carbon::parse($on, 'Europe/London'));
        $this->actingAs($this->admin)->post('/admin/billing/charges', ['period' => $period])->assertSessionHasNoErrors();
        return DB::table('ra_platform_statements')->where('ra_shop_id', $this->shop)->where('period', $period)->first();
    }

    private function vat(array $in)
    {
        return $this->actingAs($this->admin)->post('/admin/billing/vat', $in);
    }

    public function test_vat_is_off_by_default_and_shows_net_prices(): void
    {
        $this->actingAs($this->admin)->get('/admin/billing')->assertOk()->assertSee('Soft Access VAT on service invoices')->assertSee('VAT off: statements show net prices only');
        $st = $this->bill('2026-11', '2026-11-20 10:00');
        $this->assertSame(10000, (int) $st->total_pence);
        $this->assertSame(10000, (int) $st->net_pence);
        $this->assertSame(0, (int) $st->vat_pence);
        $this->assertNull($st->vat_rate_bps);
        $this->actingAs($this->owner)->get('/pos/billing')->assertOk()->assertSee('£100.00')->assertDontSee('VAT no.');
    }

    public function test_vat_on_adds_twenty_percent_and_zero_stays_zero(): void
    {
        $this->vat(['vat_enabled' => '1', 'vat_number' => 'GB 123 4567 89', 'effective_from' => '2026-11-01'])->assertSessionHasNoErrors();
        $st = $this->bill('2026-11', '2026-11-20 10:00');
        $this->assertSame([10000, 2000, 12000, 2000, 'GB123456789'], [(int) $st->net_pence, (int) $st->vat_pence, (int) $st->total_pence, (int) $st->vat_rate_bps, $st->vat_number]);
        $this->actingAs($this->owner)->get('/pos/billing')->assertOk()->assertSee('Net £100.00 · VAT 20% £20.00')->assertSee('Total £120.00')->assertSee('VAT no. GB123456789');
        $this->actingAs($this->admin)->get('/admin/billing')->assertOk()->assertSee('£20.00 (20%)');
        $this->assertSame(0, DB::table('ra_platform_statements')->where('ra_shop_id', $this->free)->count(), '£0 creates no charge and no statement');
        $this->assertSame(0, \App\Services\RaCompanyVat::vatOn(0, 2000));
        $this->assertSame(1, \App\Services\RaCompanyVat::vatOn(5, 2000), 'rounded to the nearest penny');
    }

    public function test_effective_date_is_respected_and_issued_statements_are_not_rewritten(): void
    {
        $nov = $this->bill('2026-11', '2026-11-20 10:00');   // issued before registration
        $this->vat(['vat_enabled' => '1', 'vat_number' => 'GB123456789', 'effective_from' => '2026-12-10'])->assertSessionHasNoErrors();
        $early = $this->bill('2026-12', '2026-12-09 23:30');   // the day before the effective date (UK time)
        $this->assertNull($early->vat_rate_bps);
        $this->assertSame(10000, (int) $early->total_pence);
        DB::table('ra_platform_statements')->where('id', $early->id)->delete();
        DB::table('ra_platform_charges')->where('period', '2026-12')->delete();
        $dec = $this->bill('2026-12', '2026-12-10 09:00');
        $this->assertSame(12000, (int) $dec->total_pence);

        // Rebuilding, waiving or switching VAT off never rewrites what was issued.
        $this->bill('2026-11', '2026-12-11 09:00');
        $this->assertSame(10000, (int) DB::table('ra_platform_statements')->where('id', $nov->id)->value('total_pence'));
        $this->vat(['vat_number' => 'GB123456789', 'effective_from' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertSame(12000, (int) DB::table('ra_platform_statements')->where('id', $dec->id)->value('total_pence'));
        $charge = DB::table('ra_platform_charges')->where('ra_platform_statement_id', $dec->id)->value('id');
        $this->actingAs($this->admin)->post("/admin/billing/charges/$charge/waive", ['reason' => 'Goodwill'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0], array_map('intval', array_values((array) DB::table('ra_platform_statements')->where('id', $dec->id)->first(['net_pence', 'vat_pence', 'total_pence']))));
        $this->assertSame(2, DB::table('ra_platform_billing_audit')->where('action', 'company_vat.changed')->count());
    }

    public function test_vat_settings_are_validated_and_super_admin_only(): void
    {
        $this->vat(['vat_enabled' => '1', 'effective_from' => '2026-11-01'])->assertSessionHasErrors('vat_number');
        $this->vat(['vat_enabled' => '1', 'vat_number' => 'GB123456789'])->assertSessionHasErrors('effective_from');
        $this->vat(['vat_enabled' => '1', 'vat_number' => '12345', 'effective_from' => '2026-11-01'])->assertSessionHasErrors('vat_number');
        $this->actingAs($this->owner)->post('/admin/billing/vat', ['vat_enabled' => '1', 'vat_number' => 'GB123456789', 'effective_from' => '2026-11-01'])->assertForbidden();
        $this->assertSame(0, DB::table('ra_company_vat_settings')->count());
        // Shop VAT settings are a separate thing and untouched.
        $this->assertSame(0, DB::table('ra_audit_logs')->count());
    }
}
