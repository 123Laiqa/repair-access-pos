<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Signatures on a paired customer display: right ticket and quote version, expiry, cancellation. Synthetic data only. */
class RaDisplaySignaturesTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $repair; private int $quote;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'DS Shop', 'slug' => 'ds-shop', 'contact_email' => 'ds@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'DS Owner', 'email' => 'ds-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'DS Branch', 'is_active' => true]);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Cus', 'created_at' => now(), 'updated_at' => now()]);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $customer,
            'device_brand' => 'Sample', 'device_model' => 'Tab', 'fault' => 'Port', 'status' => 'awaiting_approval', 'created_at' => now(), 'updated_at' => now()]);
        $this->quote = $this->quoteVersion(1, 4500);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'customer-display-signatures', 'enabled' => true]);
    }

    private function quoteVersion(int $v, int $pence): int
    {
        return DB::table('ra_repair_quote_versions')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_repair_id' => $this->repair,
            'version' => $v, 'amount_pence' => $pence, 'description' => 'Charging port replacement', 'status' => 'awaiting_decision', 'created_by' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(60, 20); imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 2, 10, 58, 12, imagecolorallocate($img, 0, 0, 0));
        ob_start(); imagepng($img); return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    /** @return array{0:int,1:string} display id and device token */
    private function pairedDisplay(): array
    {
        $p = $this->actingAs($this->owner)->postJson('/pos/customer-displays/pair', ['branch_id' => $this->branch->id, 'name' => 'Counter tablet'])->assertCreated()->json();
        $dev = $this->postJson('/api/v1/display/pair', ['pairing_code' => $p['pairing_code']])->assertCreated()->json();
        $this->postJson('/api/v1/display/pair', ['pairing_code' => $p['pairing_code']])->assertNotFound(); // single use
        return [$p['display_id'], $dev['device_token']];
    }

    private function send(int $display, ?int $quote = null)
    {
        return $this->actingAs($this->owner)->postJson('/pos/customer-displays/signatures', ['display_id' => $display, 'repair_id' => $this->repair, 'quote_version_id' => $quote ?? $this->quote]);
    }

    public function test_display_signs_the_exact_ticket_and_version(): void
    {
        [$display, $token] = $this->pairedDisplay();
        $req = $this->send($display)->assertCreated()->json();
        $current = $this->withToken($token)->getJson('/api/v1/display/current')->assertOk()->json('request');
        $this->assertSame($req['request_id'], $current['request_id']);
        $this->assertSame(4500, $current['terms']['amount_pence']);
        $body = ['signature' => $this->png(), 'signed_name' => 'Cus', 'quote_version' => 1, 'terms_sha256' => $current['terms_sha256']];
        // Wrong version or terms are refused.
        $this->withToken($token)->postJson('/api/v1/display/requests/'.$req['request_id'].'/sign', ['quote_version' => 2] + $body)->assertStatus(409);
        $this->withToken($token)->postJson('/api/v1/display/requests/'.$req['request_id'].'/sign', $body)->assertOk()->assertJsonPath('replayed', false);
        $this->withToken($token)->postJson('/api/v1/display/requests/'.$req['request_id'].'/sign', $body)->assertOk()->assertJsonPath('replayed', true);
        $saved = $this->actingAs($this->owner)->getJson('/pos/customer-displays/signatures/'.$req['request_id'])->assertOk()->json();
        $this->assertSame('signed', $saved['status']);
        $this->assertSame(1, $saved['quote_version']);
        $this->assertStringStartsWith('data:image/png;base64,', $saved['signature_png']);
        $this->assertSame('awaiting_decision', DB::table('ra_repair_quote_versions')->where('id', $this->quote)->value('status')); // evidence only
        $this->withToken($token)->getJson('/api/v1/display/current')->assertOk()->assertJsonPath('request', null);
    }

    public function test_expired_and_cancelled_requests_are_rejected(): void
    {
        [$display, $token] = $this->pairedDisplay();
        $req = $this->send($display)->json();
        $hash = $this->withToken($token)->getJson('/api/v1/display/current')->json('request.terms_sha256');
        $this->actingAs($this->owner)->postJson('/pos/customer-displays/signatures/'.$req['request_id'].'/cancel')->assertOk();
        $this->withToken($token)->postJson('/api/v1/display/requests/'.$req['request_id'].'/sign', ['signature' => $this->png(), 'quote_version' => 1, 'terms_sha256' => $hash])->assertStatus(410);
        $req2 = $this->send($display)->json();
        $this->travel(11)->minutes();
        $this->withToken($token)->getJson('/api/v1/display/current')->assertJsonPath('request', null);
        $this->withToken($token)->postJson('/api/v1/display/requests/'.$req2['request_id'].'/sign', ['signature' => $this->png(), 'quote_version' => 1, 'terms_sha256' => $hash])->assertStatus(410);
    }

    public function test_quote_change_or_newer_version_blocks_signing(): void
    {
        [$display, $token] = $this->pairedDisplay();
        $req = $this->send($display)->json();
        $hash = $this->withToken($token)->getJson('/api/v1/display/current')->json('request.terms_sha256');
        DB::table('ra_repair_quote_versions')->where('id', $this->quote)->update(['amount_pence' => 9900]);
        $this->withToken($token)->postJson('/api/v1/display/requests/'.$req['request_id'].'/sign', ['signature' => $this->png(), 'quote_version' => 1, 'terms_sha256' => $hash])->assertStatus(409);
        $this->quoteVersion(2, 5000);
        $this->send($display)->assertStatus(409); // version 1 is no longer the latest
        DB::table('ra_repair_quote_versions')->where('version', 2)->update(['status' => 'approved']);
        $this->send($display, (int) DB::table('ra_repair_quote_versions')->where('version', 2)->value('id'))->assertStatus(409);
    }

    public function test_unpaired_revoked_and_other_shop_displays_are_refused(): void
    {
        $this->getJson('/api/v1/display/current')->assertStatus(401);
        $this->withToken('not-a-real-token')->getJson('/api/v1/display/current')->assertStatus(401);
        [$display, $token] = $this->pairedDisplay();
        $other = RaShop::create(['name' => 'O', 'slug' => 'o-ds', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-ds@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->id, 'feature' => 'customer-display-signatures', 'enabled' => true]);
        $this->actingAs($otherOwner)->postJson('/pos/customer-displays/signatures', ['display_id' => $display, 'repair_id' => $this->repair, 'quote_version_id' => $this->quote])->assertNotFound();
        $this->actingAs($this->owner)->postJson('/pos/customer-displays/'.$display.'/revoke')->assertOk();
        $this->withToken($token)->getJson('/api/v1/display/current')->assertStatus(401);
        // Bad image data is refused.
        [$d2, $t2] = $this->pairedDisplay();
        $req = $this->send($d2)->json();
        $hash = $this->withToken($t2)->getJson('/api/v1/display/current')->json('request.terms_sha256');
        $this->withToken($t2)->postJson('/api/v1/display/requests/'.$req['request_id'].'/sign', ['signature' => 'data:image/png;base64,AAAA', 'quote_version' => 1, 'terms_sha256' => $hash])->assertStatus(422);
    }

    public function test_staff_screens_pair_and_send_the_latest_quote(): void
    {
        $this->actingAs($this->owner)->get('/pos/customer-displays')->assertOk()->assertSee('No displays paired yet.');
        $send = '/pos/customer-displays/signatures/send?repair='.$this->repair;
        $this->actingAs($this->owner)->get($send)->assertOk()->assertSee('No display is paired at this repair');
        $code = $this->actingAs($this->owner)->postJson('/pos/customer-displays/pair', ['branch_id' => $this->branch->id, 'name' => 'Front tablet'])->assertCreated()->json('pairing_code');
        $this->postJson('/api/v1/display/pair', ['pairing_code' => $code])->assertCreated();
        $this->quoteVersion(2, 5200);
        $this->actingAs($this->owner)->get($send)->assertOk()->assertSee('Front tablet')->assertSee('£52.00')->assertSee('Send to display');
        $this->actingAs($this->owner)->get('/pos/customer-displays')->assertSee('Front tablet')->assertSee('Paired');
        $detail = $this->actingAs($this->owner)->get('/pos/repairs/'.$this->repair);
        if ($detail->isRedirect()) $detail = $this->actingAs($this->owner)->get($detail->headers->get('Location'));
        $detail->assertSee('Customer signature');
        $other = \App\Models\RaShop::create(['name' => 'DS2', 'slug' => 'ds2', 'contact_email' => 'ds2@example.test', 'status' => 'approved']);
        $stranger = User::create(['name' => 'DS2 Owner', 'email' => 'ds2-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->id, 'feature' => 'customer-display-signatures', 'enabled' => true]);
        $this->actingAs($stranger)->get($send)->assertNotFound();
    }
}
