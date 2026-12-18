<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Diagnostics import: preview, IMEI/serial match, unmatched handling, repeated imports. Synthetic data only. */
class RaDiagnosticImportsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $repair; private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'DI Shop', 'slug' => 'di-shop', 'contact_email' => 'di@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'DI Owner', 'email' => 'di-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'DI Branch', 'is_active' => true]);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sam Ple', 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($imei) => DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $customer,
            'device_brand' => 'Sample', 'device_model' => 'Phone', 'imei_serial' => $imei, 'fault' => 'Test', 'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now()]);
        $this->repair = $mk('35-209900-176148-1');
        $this->other = $mk('990000862471854');
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'repair-diagnostics', 'enabled' => true]);
    }

    private function report(string $imei = '352099001761481', string $extra = ''): string
    {
        return json_encode(['source' => 'Sample Diag', 'tested_at' => '2026-12-01T10:00:00Z', 'device' => ['imei' => $imei, 'model' => 'Phone'],
            'results' => [['test' => 'Battery', 'result' => 'pass'], ['test' => 'Camera', 'result' => 'fail', 'detail' => 'Rear focus'], ['test' => 'NFC', 'result' => 'n/a'.$extra]]]);
    }

    private function preview(string $report, string $format = 'json')
    {
        return $this->actingAs($this->owner)->postJson('/pos/diagnostics/preview', ['branch_id' => $this->branch->id, 'report' => $report, 'format' => $format]);
    }

    public function test_preview_matches_by_imei_and_attaches_once(): void
    {
        $p = $this->preview($this->report())->assertOk()->json();
        $this->assertSame($this->repair, $p['matched_repair_id']);
        $this->assertSame(['passed' => 1, 'failed' => 1, 'other' => 1], $p['summary']);
        $this->assertSame(0, DB::table('ra_repair_events')->count()); // preview attaches nothing
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$p['import_id'].'/attach', ['repair_id' => $this->repair])->assertOk()->assertJsonPath('replayed', false);
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$p['import_id'].'/attach', ['repair_id' => $this->repair])->assertOk()->assertJsonPath('replayed', true);
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$p['import_id'].'/attach', ['repair_id' => $this->other])->assertStatus(409);
        $this->assertSame(1, DB::table('ra_repair_events')->count());
        $this->actingAs($this->owner)->getJson('/pos/diagnostics/repairs/'.$this->repair)->assertOk()->assertJsonCount(1, 'reports');
    }

    public function test_repeated_import_is_recognised(): void
    {
        $first = $this->preview($this->report())->json();
        $again = $this->preview($this->report())->assertOk()->json();
        $this->assertTrue($again['repeated']);
        $this->assertSame($first['import_id'], $again['import_id']);
        $this->assertSame(1, DB::table('ra_diagnostic_imports')->count());
    }

    public function test_unmatched_device_needs_confirmation_or_discard(): void
    {
        $p = $this->preview($this->report('111111111111111'))->assertOk()->json();
        $this->assertTrue($p['unmatched']);
        $this->assertNull($p['matched_repair_id']);
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$p['import_id'].'/attach', ['repair_id' => $this->repair])->assertStatus(422)->assertJsonValidationErrors('repair_id');
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$p['import_id'].'/attach', ['repair_id' => $this->repair, 'identity_confirmed' => true])->assertOk();
        $this->assertTrue((bool) DB::table('ra_diagnostic_imports')->value('identifier_mismatch_confirmed'));
        $q = $this->preview($this->report('222222222222222'))->json();
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$q['import_id'].'/discard')->assertOk();
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$q['import_id'].'/attach', ['repair_id' => $this->repair, 'identity_confirmed' => true])->assertStatus(409);
    }

    public function test_csv_reports_and_bad_input(): void
    {
        $csv = "imei,test,result,detail\n990000862471854,Screen,PASS,\n990000862471854,Speaker,failed,Crackle\n";
        $p = $this->preview($csv, 'csv')->assertOk()->json();
        $this->assertSame($this->other, $p['matched_repair_id']);
        $this->assertSame(['passed' => 1, 'failed' => 1, 'other' => 0], $p['summary']);
        $this->preview("imei,test,result\n1111,A,pass\n2222,B,pass\n", 'csv')->assertStatus(422);
        $this->preview('{not json')->assertStatus(422);
        $this->preview(json_encode(['device' => ['imei' => '1'], 'results' => []]))->assertStatus(422);
    }

    public function test_one_row_per_device_csv_like_phonecheck_exports(): void
    {
        $csv = "IMEI,Model,Date,Bluetooth,Wifi,Front Camera,Colour,Failed\n990000862471854,Phone 12,2026-12-02 09:30,Pass,Passed,Fail,Blue,\"Speaker; Microphone\"\n";
        $p = $this->preview($csv, 'csv')->assertOk()->json();
        $this->assertSame($this->other, $p['matched_repair_id']);
        // Bluetooth and Wifi pass; Front Camera, Speaker and Microphone fail; Colour is not a test.
        $this->assertSame(['passed' => 2, 'failed' => 3, 'other' => 0], $p['summary']);
        $this->preview("IMEI,Wifi\n1111,Pass\n2222,Pass\n", 'csv')->assertStatus(422)->assertJsonPath('errors.report.0', 'This file has 2 devices. Export or import one device per file.');
        $this->preview("Model,Wifi\nPhone,Pass\n", 'csv')->assertStatus(422);
        $this->preview("IMEI,Colour\n990000862471854,Blue\n", 'csv')->assertStatus(422)->assertJsonPath('errors.report.0', 'The report has no test results.');
    }

    public function test_switch_and_tenant_scope(): void
    {
        $other = RaShop::create(['name' => 'O', 'slug' => 'o-di', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-di@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $p = $this->preview($this->report())->json();
        $this->actingAs($otherOwner)->postJson('/pos/diagnostics/'.$p['import_id'].'/attach', ['repair_id' => $this->repair])->assertForbidden(); // switch off there
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->id, 'feature' => 'repair-diagnostics', 'enabled' => true]);
        $this->actingAs($otherOwner)->postJson('/pos/diagnostics/'.$p['import_id'].'/attach', ['repair_id' => $this->repair])->assertNotFound();
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop->id)->delete();
        $this->preview($this->report('333'))->assertForbidden();
    }

    public function test_screen_lists_reports_attached_to_the_repair_and_is_linked_from_it(): void
    {
        $id = $this->preview($this->report())->assertOk()->json('import_id');
        $this->actingAs($this->owner)->postJson('/pos/diagnostics/'.$id.'/attach', ['repair_id' => $this->repair])->assertOk();
        $this->actingAs($this->owner)->get('/pos/diagnostics?repair='.$this->repair)->assertOk()
            ->assertSee('Reports on repair RA-R'.$this->repair)->assertSee('Sample Diag')->assertSee('1 passed, 1 failed, 1 other')->assertSee('Rear focus');
        $this->actingAs($this->owner)->get('/pos/diagnostics')->assertOk()->assertSee('Upload a report')->assertDontSee('Reports on repair');
        $detail = $this->actingAs($this->owner)->get('/pos/repairs/'.$this->repair);
        if ($detail->isRedirect()) $detail = $this->actingAs($this->owner)->get($detail->headers->get('Location'));
        $detail->assertSee('Diagnostics reports');
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop->id)->where('feature', 'repair-diagnostics')->update(['enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/diagnostics')->assertForbidden();
    }
}
