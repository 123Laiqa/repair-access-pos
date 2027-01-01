<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Connections\RaDeviceChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RaImeiConsentTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/pos/imei-consent/';

    private const PURPOSE = ['purpose' => 'device-handover-v1'];

    private User $a;

    private User $b;

    private int $unit;

    private string $serial;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('review/imei_consent.php'))->up();
        config(['imei_review.key' => random_bytes(32)]);
        foreach (['a', 'b'] as $name) {
            $shop = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => 'fake-'.$name, 'contact_email' => $name.'@example.test', 'status' => 'approved']);
            $this->$name = User::forceCreate(['name' => $name, 'email' => $name.'@example.test', 'password' => 'synthetic-password', 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        }
        $shop = $this->a->ra_shop_id;
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Test', 'is_active' => 1]);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Fake', 'sku' => 'fixture', 'price_pence' => 1, 'serialized' => true]);
        foreach (range(0, 9) as $digit) {
            if ($serial = RaDeviceChecks::normalise(str_repeat('0', 13).'1'.$digit)) {
                $this->serial = $serial;
                break;
            }
        }
        $this->unit = DB::table('ra_serial_units')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'serial' => $this->serial]);
    }

    private function grant(): string
    {
        return $this->actingAs($this->a)->postJson(self::PATH.'grant', self::PURPOSE + [
            'unit' => $this->unit, 'recipient' => $this->b->ra_shop_id, 'consent' => true,
        ])->assertCreated()->json('id');
    }

    private function check(string $id, bool $match, ?string $imei = null): void
    {
        $this->actingAs($this->b)->postJson(self::PATH.'check', self::PURPOSE + ['id' => $id, 'imei' => $imei ?? $this->serial])
            ->assertOk()->assertExactJson(['match' => $match])->assertHeaderContains('Cache-Control', 'no-store');
    }

    public function test_default_off_and_ownership(): void
    {
        $this->postJson(self::PATH.'grant')->assertUnauthorized();
        $this->actingAs($this->a)->postJson(self::PATH.'grant')->assertNotFound();
        config(['imei_review.enabled' => true]);
        $data = self::PURPOSE + ['unit' => $this->unit, 'recipient' => $this->a->ra_shop_id];
        $this->actingAs($this->b)->postJson(self::PATH.'grant', $data)->assertUnprocessable();
        $this->postJson(self::PATH.'grant', $data + ['consent' => true])->assertNotFound();
        $this->assertDatabaseCount('ra_imei_consents', 0);
        $id = $this->grant();
        $this->postJson(self::PATH.'check', self::PURPOSE + ['id' => $id, 'imei' => $this->serial])->assertExactJson(['match' => false]);
        $this->actingAs($this->b)->postJson(self::PATH.'withdraw', compact('id'))->assertNotFound();
        $this->postJson(self::PATH.'status', compact('id'))->assertNotFound();
        $this->postJson(self::PATH.'check', ['id' => $id, 'purpose' => 'marketing'])->assertForbidden();
        $this->b->forceFill(['ra_role' => 'manager'])->save();
        $this->postJson(self::PATH.'check', self::PURPOSE + compact('id'))->assertForbidden();
        $this->assertDatabaseHas('ra_imei_consents', ['id' => $id, 'status' => 'active']);
    }

    public function test_single_attempt_and_rolling_shop_limit(): void
    {
        config(['imei_review.enabled' => true]);
        $before = DB::table('ra_serial_units')->get();
        $id = $this->grant();
        $tag = DB::table('ra_imei_consents')->where('id', $id)->value('tag');
        $this->check($id, true);
        $second = $this->grant();
        $this->assertNotSame($tag, DB::table('ra_imei_consents')->where('id', $second)->value('tag'));
        $this->check($id, false);
        $this->check($second, false, str_repeat('0', 15));
        $this->check($second, false);
        $this->check($id, false);
        $this->postJson(self::PATH.'check', self::PURPOSE + compact('id'))->assertStatus(429);
        $this->assertDatabaseHas('ra_imei_events', ['outcome' => 'limited']);
        $this->assertDatabaseHas('ra_imei_events', ['consent' => $id, 'outcome' => 'matched']);
        $this->assertEquals($before, DB::table('ra_serial_units')->get());
        foreach (['ra_imei_consents', 'ra_imei_events'] as $table) {
            $this->assertStringNotContainsString($this->serial, DB::table($table)->get()->toJson());
        }
        $this->travel(61)->seconds();
        $this->check($id, false);
    }

    public function test_withdrawal_expiry_and_source_changes(): void
    {
        config(['imei_review.enabled' => true]);
        $id = $this->grant();
        $this->postJson(self::PATH.'status', compact('id'))->assertJsonPath('status', 'active');
        $this->postJson(self::PATH.'withdraw', compact('id'))->assertJsonPath('status', 'withdrawn');
        $this->assertDatabaseHas('ra_imei_consents', ['id' => $id, 'tag' => null]);
        $this->check($id, false);
        $id = $this->grant();
        $this->travel(10)->minutes();
        $this->check($id, false);
        $this->assertDatabaseHas('ra_imei_consents', ['id' => $id, 'status' => 'expired']);
        $id = $this->grant();
        DB::table('ra_serial_units')->where('id', $this->unit)->update(['status' => 'sold']);
        $this->check($id, false);
    }

    public function test_eligibility_rechecked_and_withdrawal_survives_grant_limit(): void
    {
        config(['imei_review.enabled' => true]);
        $id = $this->grant();
        DB::table('ra_branches')->where('ra_shop_id', $this->a->ra_shop_id)->update(['is_active' => false]);
        $this->check($id, false);
        DB::table('ra_branches')->where('ra_shop_id', $this->a->ra_shop_id)->update(['is_active' => true]);
        $id = $this->grant();
        DB::table('ra_shops')->where('id', $this->a->ra_shop_id)->update(['status' => 'suspended']);
        $this->check($id, false);
        DB::table('ra_shops')->where('id', $this->a->ra_shop_id)->update(['status' => 'approved']);
        $id = $this->grant();
        $this->grant();
        $current = $this->grant();
        $this->assertDatabaseHas('ra_imei_consents', ['id' => $id, 'status' => 'replaced', 'tag' => null]);
        $this->postJson(self::PATH.'grant', self::PURPOSE)->assertStatus(429);
        $this->postJson(self::PATH.'withdraw', ['id' => $current])->assertJsonPath('status', 'withdrawn');
        $this->check($current, false);
        $this->check($id, false);
        $this->assertDatabaseCount('ra_imei_consents', 5);
    }

    public function test_key_is_required_for_enrolment(): void
    {
        config(['imei_review.enabled' => true, 'imei_review.key' => null]);
        $this->actingAs($this->a)->postJson(self::PATH.'grant', self::PURPOSE + [
            'unit' => $this->unit, 'recipient' => $this->b->ra_shop_id, 'consent' => true,
        ])->assertStatus(503);
        $this->assertDatabaseCount('ra_imei_consents', 0);
        config(['imei_review.key' => random_bytes(32)]);
        $id = $this->grant();
        $this->postJson(self::PATH.'withdraw', compact('id'))->assertJsonPath('status', 'withdrawn');
        $this->check($id, false);
    }

    public function test_review_schema_rolls_back_independently(): void
    {
        (require database_path('review/imei_consent.php'))->down();
        foreach (['ra_imei_consents', 'ra_imei_events'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertDatabaseHas('ra_serial_units', ['id' => $this->unit, 'serial' => $this->serial]);
    }
}
