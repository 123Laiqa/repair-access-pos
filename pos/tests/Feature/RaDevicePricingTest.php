<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DevicePricing\RaDevicePricing;
use App\Services\DevicePricing\RaReferencePrices;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Dot's 17 Dec brief: device catalogue, reference prices and the shop's Device buying & selling prices. Synthetic data only. */
class RaDevicePricingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $owner; private User $cashier; private User $staff; private User $otherOwner;
    private int $shop; private int $other; private int $model; private int $device; private int $otherDevice; private int $cash; private int $voucher; private int $retail;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_reference_prices.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $mk = fn ($n) => DB::table('ra_shops')->insertGetId(['name' => "Sample $n", 'slug' => "sample-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'] + $now);
        $this->shop = $mk('a'); $this->other = $mk('b');
        $type = DB::table('ra_master_catalogue')->insertGetId(['parent_id' => 0, 'kind' => 'type', 'name' => 'Sample Phones']);
        $brand = DB::table('ra_master_catalogue')->insertGetId(['parent_id' => $type, 'kind' => 'brand', 'name' => 'Samplebrand']);
        $this->model = DB::table('ra_master_catalogue')->insertGetId(['parent_id' => $brand, 'kind' => 'model', 'name' => 'Sample Phone 1', 'storage_options' => json_encode([64, 128])]);
        DB::table('ra_master_catalogue')->insert(['parent_id' => $brand, 'kind' => 'model', 'name' => 'Sample Phone 1 Plus', 'storage_options' => json_encode([128])]);
        foreach ([$this->shop, $this->other] as $s) {
            $dev = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $s, 'brand' => 'Samplebrand', 'model' => 'Sample Phone 1', 'active' => 1, 'master_id' => $this->model] + $now);
            foreach ([64, 128] as $gb) DB::table('ra_sell_valuations')->insert(['ra_shop_id' => $s, 'device_id' => $dev, 'storage_gb' => $gb, 'grade' => 'Good', 'offer_pence' => 10000] + $now);
            DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $s, 'feature' => 'device-pricing'], ['enabled' => true]);
            if ($s === $this->shop) $this->device = $dev; else $this->otherDevice = $dev;
        }
        $user = fn ($n, $role, $shop) => User::query()->forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->admin = $user('super', 'super_admin', null);
        $this->owner = $user('owner', 'owner', $this->shop);
        $this->cashier = $user('cashier', 'cashier', $this->shop);
        $this->staff = $user('crmstaff', 'manager', null);
        $this->otherOwner = $user('owner2', 'owner', $this->other);
        $this->cash = (int) DB::table('ra_reference_sources')->where('key', 'cex-cash')->value('id');
        $this->voucher = (int) DB::table('ra_reference_sources')->where('key', 'cex-voucher')->value('id');
        $this->retail = (int) DB::table('ra_reference_sources')->where('key', 'back-market')->value('id');
    }

    private function approve(int $source, array $uses = ['show', 'suggest', 'apply']): void
    {
        app(RaReferencePrices::class)->updateSource($source, ['status' => 'approved', 'licence_note' => 'Synthetic test licence note', 'allowed_uses' => $uses], $this->admin->id);
    }

    private function refs(int $source, array $rows): void
    {
        $svc = app(RaReferencePrices::class);
        $svc->ingest($source, $rows, 'manual', $this->admin->id);
        $svc->review(DB::table('ra_reference_prices')->where('review_status', 'pending')->pluck('id')->all(), 'accepted', $this->admin->id);
    }

    private function offers(int $shop): array
    {
        return DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->orderBy('storage_gb')->pluck('offer_pence', 'storage_gb')->map(fn ($v) => (int) $v)->all();
    }

    public function test_off_by_default_and_role_checks(): void
    {
        config(['ra_reference_prices.enabled' => false]);
        $this->actingAs($this->admin)->get(route('ra.reference-prices'))->assertNotFound();
        $this->actingAs($this->owner)->get(route('ra.device-pricing'))->assertNotFound();
        config(['ra_reference_prices.enabled' => true]);
        $this->actingAs($this->owner)->get(route('ra.reference-prices'))->assertForbidden();
        $this->actingAs($this->staff)->get(route('ra.reference-prices'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('ra.reference-prices'))->assertOk()->assertSee('Price sources')->assertSee('Phone Warehouse (name and site to confirm)');
        $this->actingAs($this->owner)->get(route('ra.device-pricing'))->assertOk()->assertSee('Device buying');
        $this->actingAs($this->owner)->get(route('ra.device-pricing', ['side' => 'sell']))->assertOk();
        $this->actingAs($this->cashier)->get(route('ra.device-pricing'))->assertForbidden();
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->where('feature', 'device-pricing')->update(['enabled' => false]);
        $this->actingAs($this->owner)->get(route('ra.device-pricing'))->assertForbidden();
    }

    public function test_feature_is_registered_off_by_default_and_grouped(): void
    {
        $this->assertArrayHasKey('device-pricing', RaShopFeatures::DEFINITIONS);
        $this->assertContains('device-pricing', RaShopFeatures::DEFAULT_OFF);
        $this->assertContains('device-pricing', collect(RaShopFeatures::GROUPS)->flatten()->all());
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->delete();
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'device-pricing'));
    }

    public function test_listed_crm_staff_can_enter_and_review_but_not_approve_sources(): void
    {
        config(['ra_reference_prices.editor_user_ids' => [$this->staff->id]]);
        $this->actingAs($this->staff)->get(route('ra.reference-prices'))->assertOk();
        $this->actingAs($this->staff)->postJson(route('ra.reference-prices.store'), ['source_id' => $this->cash, 'rows' => [
            ['brand' => 'Samplebrand', 'model' => 'Sample Phone 1', 'storage' => '128GB', 'grade' => 'good', 'price_pence' => 15000],
        ]])->assertCreated()->assertJson(['saved' => 1, 'matched' => 1]);
        $this->actingAs($this->staff)->post(route('ra.reference-prices.source', $this->cash), ['status' => 'approved', 'licence_note' => 'Trying to approve', 'allowed_uses' => ['apply']])->assertForbidden();
        $this->actingAs($this->staff)->post(route('ra.reference-prices.seed'))->assertForbidden();
    }

    public function test_sources_start_unapproved_and_approval_needs_a_licence_note(): void
    {
        $this->assertSame(6, DB::table('ra_reference_sources')->count());
        $this->assertSame(0, DB::table('ra_reference_sources')->where('status', 'approved')->count());
        $this->assertSame(0, DB::table('ra_reference_sources')->whereNotNull('url')->count());
        $this->actingAs($this->admin)->post(route('ra.reference-prices.source', $this->cash), ['status' => 'approved', 'allowed_uses' => ['apply']])->assertSessionHasErrors('licence_note');
        $this->actingAs($this->admin)->post(route('ra.reference-prices.source', $this->cash), ['status' => 'approved', 'licence_note' => 'Written permission on file'])->assertSessionHasErrors('allowed_uses');
        $this->actingAs($this->admin)->post(route('ra.reference-prices.source', $this->cash), ['status' => 'approved', 'url' => 'http://insecure.example', 'licence_note' => 'Written permission on file', 'allowed_uses' => ['show']])->assertSessionHasErrors('url');
        $this->actingAs($this->admin)->post(route('ra.reference-prices.source', $this->cash), ['status' => 'approved', 'licence_note' => 'Written permission on file', 'allowed_uses' => ['show', 'bogus']])->assertSessionHasNoErrors();
        $src = DB::table('ra_reference_sources')->find($this->cash);
        $this->assertSame('approved', $src->status);
        $this->assertSame(['show'], json_decode($src->allowed_uses, true));
        $this->assertNotNull($src->licence_checked_at);
        $this->assertFalse(RaReferencePrices::canUse($src, 'apply'));
    }

    public function test_rows_match_exactly_one_model_and_wait_for_review(): void
    {
        $svc = app(RaReferencePrices::class);
        $n = $svc->ingest($this->cash, [
            ['brand' => 'Samplebrand', 'model' => 'Sample Phone 1', 'storage' => '128', 'grade' => 'Good', 'price_pence' => 15000],
            ['model' => 'Unknown Phone', 'grade' => 'Good', 'price_pence' => 100],
            ['brand' => 'Samplebrand', 'model' => 'Sample Phone 1', 'storage' => '512', 'grade' => 'Good', 'price_pence' => 100],
            ['brand' => 'Samplebrand', 'model' => 'Sample Phone 1', 'grade' => 'Mint-ish', 'price_pence' => 100],
            ['brand' => 'Samplebrand', 'model' => 'Sample Phone 1', 'grade' => 'Good', 'price_pence' => 100, 'currency' => 'EUR'],
        ], 'manual', $this->admin->id);
        $this->assertSame(['saved' => 5, 'matched' => 1, 'unmatched' => 4, 'ambiguous' => 0], $n);
        $this->assertSame(5, DB::table('ra_reference_prices')->where('review_status', 'pending')->count());
        // Pending rows are never used.
        $this->assertNull($svc->current($this->cash, $this->model, 128, 'Good'));
        // Bad rows reject the whole batch.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->ingest($this->cash, [['model' => 'Sample Phone 1', 'grade' => 'Good', 'price_pence' => -5]], 'manual', null);
    }

    public function test_accept_only_matched_rows_and_csv_entry(): void
    {
        $csv = "brand,model,storage,grade,price_pence,link\nSamplebrand,Sample Phone 1,64GB,Good,9000,https://example.test/a\n,Nobody Phone,,Good,100,";
        $this->actingAs($this->admin)->post(route('ra.reference-prices.store'), ['source_id' => $this->cash, 'csv' => $csv])->assertSessionHasNoErrors();
        $ids = DB::table('ra_reference_prices')->pluck('id')->all();
        $this->actingAs($this->admin)->post(route('ra.reference-prices.review'), ['ids' => $ids, 'decision' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_reference_prices')->where('review_status', 'accepted')->count());
        $this->assertSame(1, DB::table('ra_reference_prices')->where('review_status', 'pending')->where('match_status', 'unmatched')->count());
        $this->assertNotNull(DB::table('ra_reference_sources')->where('id', $this->cash)->value('last_success_at'));
        $this->actingAs($this->admin)->get(route('ra.reference-prices'))->assertOk()->assertSee('Nobody Phone')->assertSee('£90.00');
    }

    public function test_buyback_bulk_preview_apply_undo_with_fingerprint(): void
    {
        $this->approve($this->cash);
        $this->refs($this->cash, [
            ['model' => 'Sample Phone 1', 'storage' => 64, 'grade' => 'Good', 'price_pence' => 12000],
            ['model' => 'Sample Phone 1', 'storage' => 128, 'grade' => 'Good', 'price_pence' => 15000],
        ]);
        $in = ['side' => 'buy', 'source_id' => $this->cash, 'adjust_type' => 'percent', 'adjust_value' => -1000, 'round' => 'pound'];
        $pv = $this->actingAs($this->owner)->postJson(route('ra.device-pricing.preview'), $in)->assertOk()->json();
        $this->assertCount(2, $pv['lines']);
        $this->assertSame([64 => 10000, 128 => 10000], $this->offers($this->shop), 'Preview changes nothing');
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.apply'), $in + ['fingerprint' => str_repeat('0', 64), 'confirm' => true])->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.apply'), $in + ['fingerprint' => $pv['fingerprint']])->assertStatus(422);
        $run = $this->actingAs($this->owner)->postJson(route('ra.device-pricing.apply'), $in + ['fingerprint' => $pv['fingerprint'], 'confirm' => true])->assertOk()->json('run_id');
        $this->assertSame([64 => 10800, 128 => 13500], $this->offers($this->shop));
        $this->assertSame([64 => 10000, 128 => 10000], $this->offers($this->other), 'Other shop untouched');
        // A price changed since is kept on undo.
        DB::table('ra_sell_valuations')->where('ra_shop_id', $this->shop)->where('storage_gb', 64)->update(['offer_pence' => 11111]);
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.undo', $run))->assertOk()->assertJson(['restored' => 1, 'kept' => 1]);
        $this->assertSame([64 => 11111, 128 => 10000], $this->offers($this->shop));
        $this->actingAs($this->otherOwner)->postJson(route('ra.device-pricing.undo', $run))->assertNotFound();
    }

    public function test_buy_and_sell_sources_stay_separate(): void
    {
        $this->approve($this->cash); $this->approve($this->voucher); $this->approve($this->retail);
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.preview'), ['side' => 'buy', 'source_id' => $this->voucher])->assertStatus(422)->assertJsonValidationErrors('source_id');
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.preview'), ['side' => 'buy', 'source_id' => $this->retail])->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.preview'), ['side' => 'sell', 'source_id' => $this->cash])->assertStatus(422);
        $this->approve($this->retail, ['show']);
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.preview'), ['side' => 'sell', 'source_id' => $this->retail])->assertStatus(422);
    }

    public function test_stale_references_are_skipped(): void
    {
        $this->approve($this->cash);
        $this->refs($this->cash, [['model' => 'Sample Phone 1', 'storage' => 64, 'grade' => 'Good', 'price_pence' => 12000, 'observed_at' => now()->subDays(3)->toIso8601String()]]);
        $pv = app(RaDevicePricing::class)->preview($this->shop, app(RaDevicePricing::class)->params(['side' => 'buy', 'source_id' => $this->cash]));
        $this->assertSame([], $pv['lines']);
        $this->assertCount(2, $pv['skipped']);
        $this->assertStringContainsString('stale', collect($pv['skipped'])->pluck('reason')->join(' '));
    }

    public function test_selling_drafts_never_touch_stock_or_products(): void
    {
        $this->approve($this->retail);
        $this->refs($this->retail, [['model' => 'Sample Phone 1', 'storage' => 128, 'grade' => 'Like new', 'price_pence' => 30000]]);
        $products = DB::table('ra_products')->count(); $stock = DB::table('ra_stocks')->count();
        $in = ['side' => 'sell', 'source_id' => $this->retail, 'adjust_type' => 'fixed', 'adjust_value' => -1000];
        $pv = $this->actingAs($this->owner)->postJson(route('ra.device-pricing.preview'), $in)->json();
        $this->assertSame('sell_new', $pv['lines'][0]['target']);
        $run = $this->actingAs($this->owner)->postJson(route('ra.device-pricing.apply'), $in + ['fingerprint' => $pv['fingerprint'], 'confirm' => true])->assertOk()->json('run_id');
        $this->assertSame(29000, (int) DB::table('ra_device_sell_prices')->where('ra_shop_id', $this->shop)->value('price_pence'));
        $this->assertSame([$products, $stock], [DB::table('ra_products')->count(), DB::table('ra_stocks')->count()]);
        // Manual colour-specific price, then suggestions fall back colour → any colour.
        $this->actingAs($this->owner)->post(route('ra.device-pricing.manual'), ['side' => 'sell', 'device_id' => $this->device, 'storage_gb' => '128', 'colour' => 'Blue', 'grade' => 'Like new', 'price' => '310'])->assertSessionHasNoErrors();
        $s = $this->actingAs($this->owner)->getJson(route('ra.device-pricing.suggest', ['device_id' => $this->device, 'storage_gb' => 128, 'colour' => 'Blue', 'grade' => 'Like new']))->assertOk()->json();
        $this->assertSame(31000, $s['suggested_price_pence']);
        $this->assertSame(29000, $this->actingAs($this->owner)->getJson(route('ra.device-pricing.suggest', ['device_id' => $this->device, 'storage_gb' => 128, 'colour' => 'Red', 'grade' => 'Like new']))->json('suggested_price_pence'));
        $this->assertCount(1, $s['references']);
        $this->actingAs($this->owner)->getJson(route('ra.device-pricing.suggest', ['device_id' => $this->otherDevice, 'grade' => 'Good']))->assertNotFound();
        // Undo removes the new draft.
        $this->actingAs($this->owner)->postJson(route('ra.device-pricing.undo', $run))->assertOk();
        $this->assertSame(1, DB::table('ra_device_sell_prices')->where('ra_shop_id', $this->shop)->count());
        $this->actingAs($this->owner)->get(route('ra.device-pricing', ['side' => 'sell']))->assertOk()->assertSee('Blue')->assertSee('£310.00');
    }

    public function test_recurring_rule_runs_within_limit_and_pauses_on_stale_or_unapproved(): void
    {
        $this->approve($this->cash);
        $this->refs($this->cash, [
            ['model' => 'Sample Phone 1', 'storage' => 64, 'grade' => 'Good', 'price_pence' => 10500],
            ['model' => 'Sample Phone 1', 'storage' => 128, 'grade' => 'Good', 'price_pence' => 20000],
        ]);
        $this->actingAs($this->owner)->post(route('ra.device-pricing.rule'), ['side' => 'buy', 'source_id' => $this->cash, 'adjust_type' => 'percent', 'adjust_amount' => '0', 'max_change_percent' => '10', 'recurring' => '1'])->assertSessionHasNoErrors();
        Artisan::call('ra:device-prices-recurring');
        $this->assertSame([64 => 10500, 128 => 10000], $this->offers($this->shop), 'Over-limit change left for review');
        $this->assertSame('recurring', DB::table('ra_device_price_runs')->value('mode'));
        DB::table('ra_reference_prices')->update(['observed_at' => now()->subDays(5)]);
        Artisan::call('ra:device-prices-recurring');
        $rule = DB::table('ra_device_price_rules')->first();
        $this->assertFalse((bool) $rule->active);
        $this->assertStringContainsString('stale', $rule->paused_reason);
        $this->actingAs($this->owner)->post(route('ra.device-pricing.rule-toggle', $rule->id))->assertSessionHasNoErrors();
        DB::table('ra_reference_sources')->where('id', $this->cash)->update(['status' => 'paused']);
        Artisan::call('ra:device-prices-recurring');
        $this->assertFalse((bool) DB::table('ra_device_price_rules')->value('active'));
        $this->actingAs($this->otherOwner)->post(route('ra.device-pricing.rule-run', $rule->id))->assertNotFound();
    }

    public function test_agent_handoff_needs_token_and_rows_wait_for_review(): void
    {
        $this->postJson(route('ra.reference-prices.agent'), ['source_key' => 'cex-cash', 'rows' => []])->assertNotFound();
        config(['ra_reference_prices.agent_token_sha256' => hash('sha256', 'synthetic-test-token')]);
        $this->postJson(route('ra.reference-prices.agent'), ['source_key' => 'cex-cash', 'rows' => []])->assertUnauthorized();
        $this->withToken('wrong')->postJson(route('ra.reference-prices.agent'), ['source_key' => 'cex-cash', 'rows' => [['model' => 'x', 'grade' => 'Good', 'price_pence' => 1]]])->assertUnauthorized();
        $this->withToken('synthetic-test-token')->postJson(route('ra.reference-prices.agent'), ['source_key' => 'nope', 'rows' => [['model' => 'x', 'grade' => 'Good', 'price_pence' => 1]]])->assertStatus(422);
        $this->withToken('synthetic-test-token')->postJson(route('ra.reference-prices.agent'), ['source_key' => 'cex-cash', 'rows' => [
            ['model' => 'Sample Phone 1', 'storage' => '64GB', 'grade' => 'Good', 'price_pence' => 9000],
        ]])->assertCreated()->assertJson(['saved' => 1, 'matched' => 1]);
        $this->assertSame(['pending', 'agent'], [DB::table('ra_reference_prices')->value('review_status'), DB::table('ra_reference_prices')->value('entered_via')]);
        $this->withToken('synthetic-test-token')->getJson(route('ra.reference-prices.agent-sources'))->assertOk()->assertJsonCount(6, 'sources');
    }

    public function test_device_list_loads_as_unpublished_drafts_and_is_repeatable(): void
    {
        $this->actingAs($this->admin)->post(route('ra.reference-prices.seed'))->assertSessionHasNoErrors();
        $count = DB::table('ra_master_catalogue')->count();
        $iphone = DB::table('ra_master_catalogue')->where('kind', 'model')->where('name', 'iPhone 16 Pro')->first();
        $this->assertNotNull($iphone);
        $this->assertFalse((bool) $iphone->published);
        $this->assertContains(1024, json_decode($iphone->storage_options, true));
        $this->actingAs($this->admin)->post(route('ra.reference-prices.seed'))->assertSessionHasNoErrors();
        $this->assertSame($count, DB::table('ra_master_catalogue')->count());
        $this->actingAs($this->admin)->post(route('ra.reference-prices.specs', $iphone->id), ['storage' => '128, 256, 512, 1TB', 'colours' => 'Black Titanium, White Titanium', 'checked' => '1'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('ra_master_catalogue')->where('id', $iphone->id)->value('specs_checked_at'));
        $this->assertFalse((bool) DB::table('ra_master_catalogue')->where('id', $iphone->id)->value('published'));
        $this->actingAs($this->admin)->get(route('ra.reference-prices', ['brand' => 'Apple']))->assertOk()->assertSee('iPhone 16 Pro');
    }
}
