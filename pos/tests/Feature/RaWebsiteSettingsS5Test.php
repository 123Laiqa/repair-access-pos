<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPaymentMethods;
use App\Services\RaPostcode;
use App\Services\RaServiceQuote;
use App\Services\RaWebsiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * S5 acceptance (S-01 … S-11) with two synthetic shops: Shop A (branches A1, A2) and Shop B (branch B1).
 * No real brand, contact or credential data is used.
 */
class RaWebsiteSettingsS5Test extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB; private int $a1; private int $a2; private int $b1;
    private User $ownerA; private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // Synthetic postcodes.io responses: BB11 1AA = shop, BB12 0AA ~ 2 miles, BB18 5AA ~ 8.5 miles, PR1 1AA ~ 25 miles.
        $pc = fn ($postcode, $lat, $lng, $district, $parish = null) => Http::response(['status' => 200, 'result' => ['postcode' => $postcode, 'latitude' => $lat, 'longitude' => $lng,
            'admin_district' => $district, 'parish' => $parish ?? "$district, unparished area", 'admin_ward' => 'Test Ward', 'admin_county' => 'Lancashire', 'region' => 'North West', 'country' => 'England']]);
        Http::fake([
            'api.postcodes.io/postcodes/BB111AA' => $pc('BB11 1AA', 53.7890, -2.2400, 'Burnley'),
            'api.postcodes.io/postcodes/BB120AA' => $pc('BB12 0AA', 53.8150, -2.2150, 'Burnley', 'Padiham'),
            'api.postcodes.io/postcodes/BB185AA' => $pc('BB18 5AA', 53.9100, -2.1800, 'Pendle', 'Barnoldswick'),
            'api.postcodes.io/postcodes/PR11AA' => $pc('PR1 1AA', 53.7590, -2.7000, 'Preston'),
            'api.postcodes.io/postcodes/OL139ZZ' => Http::response('', 500),
            'api.postcodes.io/*' => Http::response(['status' => 404, 'error' => 'Postcode not found'], 404),
        ]);
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "synthetic-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $branch = fn ($shop, $n, $pc) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => $n, 'city' => 'Testtown', 'postcode' => $pc, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        $this->a1 = $branch($this->shopA, 'Branch A1', 'BB11 1AA'); $this->a2 = $branch($this->shopA, 'Branch A2', 'BB12 2BB');
        $this->b1 = $branch($this->shopB, 'Branch B1', 'M1 1AA');
        DB::table('ra_shops')->where('id', $this->shopA)->update(['main_branch_id' => $this->a1]);
        DB::table('ra_shops')->where('id', $this->shopB)->update(['main_branch_id' => $this->b1]);
        $u = fn ($s, $e) => User::query()->forceCreate(['name' => 'Owner', 'email' => $e, 'password' => bcrypt('synthetic-pass-'.$e), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->ownerA = $u($this->shopA, 'owner-a@example.test'); $this->ownerB = $u($this->shopB, 'owner-b@example.test');
    }

    private function token(int $shop, string $scope): string
    {
        $t = 'ra122_'.substr(str_repeat(bin2hex(random_bytes(24)), 2), 0, 48);
        DB::table('ra_api_clients')->insert(['ra_shop_id' => $shop, 'name' => 'test', 'token_hash' => hash('sha256', $t), 'scope' => $scope, 'created_at' => now(), 'updated_at' => now()]);
        return $t;
    }

    private function week(string $o = '09:00', string $c = '17:00', array $closed = [7]): array
    {
        $h = [];
        foreach (range(1, 7) as $d) $h[$d] = in_array($d, $closed, true) ? ['closed' => 1] : ['opens' => $o, 'closes' => $c];
        return $h;
    }

    private function stripeReady(int $shop): void
    {
        config(['ra_stripe.checkout_enabled' => true, 'ra_financial.actions_enabled' => true, 'ra_stripe.mode' => 'test', 'app.url' => 'https://pos.example.test']);
        DB::table('ra_stripe_settings')->insert(['ra_shop_id' => $shop, 'mode' => 'test', 'publishable_key' => 'pk_test_synthetic', 'secret_key_encrypted' => Crypt::encryptString('sk_test_synthetic'),
            'webhook_secret_encrypted' => Crypt::encryptString('whsec_synthetic'), 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    // S-01 site settings save, validate and stay isolated per shop
    public function test_s01_site_settings_are_validated_and_isolated(): void
    {
        $this->actingAs($this->ownerA)->post('/pos/website/settings/site', [
            'name' => 'Synthetic A Repairs', 'website_url' => 'https://a.example.test', 'whatsapp_url' => 'https://wa.me/440000000000',
            'repair_time_minutes' => 45, 'warranty_text' => '6 months', 'review_banner_enabled' => 1, 'review_rating' => 4.8, 'review_count' => 120,
            'social' => ['facebook' => ['url' => 'https://facebook.com/synthetic-a', 'visible' => 1], 'instagram' => ['url' => 'https://instagram.com/syn-a']],
            'recipients' => "Ops@Example.test, ops@example.test\nlead@example.test",
        ])->assertSessionHasNoErrors();
        $a = DB::table('ra_shops')->find($this->shopA);
        $this->assertSame('Synthetic A Repairs', $a->name);
        $this->assertSame('Synthetic b', DB::table('ra_shops')->find($this->shopB)->name);
        $site = app(RaWebsiteSettings::class)->publicSite($this->shopA);
        $this->assertSame(['facebook' => 'https://facebook.com/synthetic-a'], $site['socials']->all()); // hidden instagram not exposed
        $this->assertEquals(4.8, $site['reviews']['rating']);
        $this->assertSame(['ops@example.test', 'lead@example.test'], app(RaWebsiteSettings::class)->recipientsFor($this->shopA, null));

        // Wrong social host, http links and a banner without figures are rejected.
        $this->actingAs($this->ownerA)->post('/pos/website/settings/site', ['name' => 'X', 'social' => ['facebook' => ['url' => 'https://evil.example/fb']]])->assertSessionHasErrors('social.facebook.url');
        $this->actingAs($this->ownerA)->post('/pos/website/settings/site', ['name' => 'X', 'website_url' => 'http://a.example'])->assertSessionHasErrors('website_url');
        $this->actingAs($this->ownerA)->post('/pos/website/settings/site', ['name' => 'X', 'review_banner_enabled' => 1])->assertSessionHasErrors('review_banner_enabled');
        // Non-owners cannot reach the screens.
        $tech = User::query()->forceCreate(['name' => 'Tech', 'email' => 't@example.test', 'password' => bcrypt('synthetic-pass-t'), 'ra_role' => 'technician', 'ra_status' => 'active', 'ra_shop_id' => $this->shopA]);
        $this->actingAs($tech)->get('/pos/website/settings/site')->assertForbidden();
        $this->actingAs($this->ownerA)->get('/pos/website/settings/site')->assertOk()->assertSee('Synthetic A Repairs');
    }

    // S-02 branch profile with full address, contact, coordinates, sanitised about and map embed
    public function test_s02_branch_profile_is_validated_and_sanitised(): void
    {
        $this->actingAs($this->ownerA)->post('/pos/website/settings/branches/'.$this->a2, [
            'name' => 'Branch A2', 'address' => '1 Test Street', 'address_line2' => 'Unit 2', 'city' => 'Testtown', 'postcode' => 'bb122bb',
            'mobile' => '07000 000000', 'landline' => '01000 000000', 'email' => 'A2@Example.test', 'latitude' => '53.789', 'longitude' => '-2.24',
            'about_html' => '<p onclick="x()">Hello <script>alert(1)</script><a href="javascript:x">bad</a> <a href="https://ok.example">ok</a></p>',
            'map_embed_src' => '<iframe src="https://www.google.com/maps/embed?pb=synthetic" width="600"></iframe>',
            'hours' => $this->week(), 'slot_minutes' => 30, 'slot_capacity' => 2,
        ])->assertSessionHasNoErrors();
        $b = DB::table('ra_branches')->find($this->a2);
        $this->assertSame('BB12 2BB', $b->postcode);
        $this->assertSame('a2@example.test', $b->email);
        $this->assertSame('https://www.google.com/maps/embed?pb=synthetic', $b->map_embed_src);
        $this->assertStringNotContainsString('script', $b->about_html);
        $this->assertStringNotContainsString('onclick', $b->about_html);
        $this->assertStringNotContainsString('javascript', $b->about_html);
        $this->assertStringContainsString('href="https://ok.example"', $b->about_html);
        $this->assertEquals(1, $b->hours_structured);

        $bad = fn ($k, $v) => $this->actingAs($this->ownerA)->post('/pos/website/settings/branches/'.$this->a2, ['name' => 'A2', $k => $v])->assertSessionHasErrors($k);
        $bad('postcode', 'NOT A POSTCODE');
        $bad('map_embed_src', 'https://evil.example/maps/embed');
        $bad('latitude', '95');
        // Cross-shop edit is a 404, never an update.
        $this->actingAs($this->ownerB)->post('/pos/website/settings/branches/'.$this->a2, ['name' => 'Hijack'])->assertNotFound();
        $this->assertSame('Branch A2', DB::table('ra_branches')->find($this->a2)->name);
    }

    // S-03 exactly one main branch; switching, guard on deactivate/archive, domain override
    public function test_s03_exactly_one_main_branch(): void
    {
        $svc = app(RaWebsiteSettings::class);
        $this->actingAs($this->ownerA)->post("/pos/website/settings/branches/{$this->a2}/main")->assertSessionHasNoErrors();
        $this->assertSame($this->a2, (int) DB::table('ra_shops')->where('id', $this->shopA)->value('main_branch_id'));
        $this->assertSame($this->b1, (int) DB::table('ra_shops')->where('id', $this->shopB)->value('main_branch_id'));
        // Repeated switching always leaves exactly one main.
        foreach ([$this->a1, $this->a2, $this->a1] as $id) $svc->setMain($this->shopA, $id);
        $site = $svc->publicSite($this->shopA);
        $this->assertCount(1, array_filter($site['branches'], fn ($b) => $b['is_main']));
        $this->assertSame($this->a1, $site['main_branch']['id']);
        // Another shop's branch cannot become main.
        $this->expectNotFoundOrValidation(fn () => $svc->setMain($this->shopA, $this->b1));
        // The main branch cannot be deactivated or archived through the legacy screen.
        $this->actingAs($this->ownerA)->patch("/pos/branches/{$this->a1}/toggle")->assertSessionHasErrors('branch');
        $this->actingAs($this->ownerA)->delete("/pos/branches/{$this->a1}")->assertSessionHasErrors('branch');
        $this->assertEquals(1, DB::table('ra_branches')->find($this->a1)->is_active);
        // An inactive branch cannot become main.
        DB::table('ra_branches')->where('id', $this->a2)->update(['is_active' => 0]);
        $this->expectNotFoundOrValidation(fn () => $svc->setMain($this->shopA, $this->a2));
        // Domain default branch overrides the shop main branch.
        DB::table('ra_branches')->where('id', $this->a2)->update(['is_active' => 1]);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shopA, 'domain' => 'a2.example.test', 'default_branch_id' => $this->a2, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame($this->a2, $svc->mainBranchId($this->shopA, 'a2.example.test'));
        $this->assertSame($this->a1, $svc->mainBranchId($this->shopA, 'other.example.test'));
        // A new shop's first branch becomes main automatically.
        $shopC = DB::table('ra_shops')->insertGetId(['name' => 'Synthetic c', 'slug' => 'synthetic-c', 'contact_email' => 'c@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $id = $svc->createBranch($shopC, ['name' => 'First', 'hours' => $this->week()]);
        $this->assertSame($id, (int) DB::table('ra_shops')->where('id', $shopC)->value('main_branch_id'));
    }

    private function expectNotFoundOrValidation(callable $fn): void
    {
        try { $fn(); $this->fail('Expected rejection'); }
        catch (ValidationException|\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertTrue(true); }
    }

    // S-04 seven-day hours and slot generation
    public function test_s04_hours_and_slots(): void
    {
        $svc = app(RaWebsiteSettings::class);
        $this->expectNotFoundOrValidation(fn () => $svc->validateHours([1 => ['opens' => '18:00', 'closes' => '09:00']] + $this->week()));
        $this->expectNotFoundOrValidation(fn () => $svc->validateHours(array_slice($this->week(), 0, 6, true)));
        $svc->updateBranch($this->shopA, $this->a1, ['name' => 'Branch A1', 'hours' => $this->week('09:00', '11:00'), 'slot_minutes' => 45, 'slot_capacity' => 1]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:00', 'Europe/London')); // Monday
        $slots = $svc->slots($this->shopA, $this->a1, '2026-12-07');
        $this->assertSame(['09:00', '09:45'], array_column($slots, 'time')); // 10:30 would end after 11:00
        $this->assertSame([], $svc->slots($this->shopA, $this->a1, '2026-12-13')); // Sunday closed
        $this->assertSame([], $svc->slots($this->shopA, $this->a1, '2026-12-06')); // past
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:10', 'Europe/London'));
        $this->assertSame(['09:45'], array_column($svc->slots($this->shopA, $this->a1, '2026-12-07'), 'time'));
        // Unstructured legacy hours offer no slots until reviewed.
        $this->assertSame([], $svc->slots($this->shopA, $this->a2, '2026-12-08'));
        Carbon::setTestNow();
    }

    // S-05 booking recipients: branch override, dedupe, customer excluded, limit
    public function test_s05_booking_recipients(): void
    {
        $svc = app(RaWebsiteSettings::class);
        $svc->saveRecipients($this->shopA, null, ['shop@example.test', 'customer@example.test']);
        $svc->saveRecipients($this->shopA, $this->a2, ['A2@example.test', 'a2@example.test']);
        $this->assertSame(['shop@example.test'], $svc->recipientsFor($this->shopA, $this->a1, 'Customer@Example.test'));
        $this->assertSame(['a2@example.test'], $svc->recipientsFor($this->shopA, $this->a2));
        $this->assertSame([], $svc->recipientsFor($this->shopB, $this->b1));
        $this->expectNotFoundOrValidation(fn () => $svc->saveRecipients($this->shopA, null, ['not-an-email']));
        $this->expectNotFoundOrValidation(fn () => $svc->saveRecipients($this->shopA, null, array_map(fn ($i) => "r$i@example.test", range(1, 11))));
        $this->expectNotFoundOrValidation(fn () => $svc->saveRecipients($this->shopA, $this->b1, ['x@example.test']));
    }

    // S-06 payment switches + workflow matrix; Stripe readiness gates online methods; Sell never charges
    public function test_s06_payment_eligibility(): void
    {
        $pay = app(RaPaymentMethods::class);
        $this->actingAs($this->ownerA)->post('/pos/website/settings/payments', [
            'methods' => ['card' => 1, 'apple_pay' => 1, 'google_pay' => 1, 'klarna' => 1, 'pay_at_store' => 1, 'paypal' => 1],
            'workflow' => ['repair' => ['card' => 1, 'pay_at_store' => 1, 'paypal' => 1], 'buy' => ['card' => 1, 'klarna' => 1, 'apple_pay' => 1], 'sell' => ['card' => 1]],
        ])->assertSessionHasNoErrors();
        // Stripe not ready: only Pay at store survives; PayPal is never offered until its provider exists.
        $this->assertSame(['pay_at_store'], $pay->eligible($this->shopA, 'repair'));
        $this->assertSame([], $pay->eligible($this->shopA, 'buy'));
        $this->stripeReady($this->shopA);
        $this->assertSame(['card', 'pay_at_store'], $pay->eligible($this->shopA, 'repair'));
        $this->assertSame(['card', 'apple_pay', 'klarna'], $pay->eligible($this->shopA, 'buy'));
        $this->assertSame([], $pay->eligible($this->shopA, 'sell'));
        $this->assertFalse($pay->workflowMatrix($this->shopA)['sell']['card']);
        // Shop B has nothing switched on.
        $this->assertSame([], $pay->eligible($this->shopB, 'repair'));
        // Server-side enforcement.
        $this->expectNotFoundOrValidation(fn () => $pay->assertAllowed($this->shopA, 'repair', 'klarna'));
        $this->expectNotFoundOrValidation(fn () => $pay->assertAllowed($this->shopA, 'sell', 'card'));
        $this->assertNull($pay->assertAllowed($this->shopA, 'sell', null));
        $this->assertSame('pay_at_store', $pay->assertAllowed($this->shopA, 'repair', 'pay_at_store'));
        $this->assertSame('due', RaPaymentMethods::stateFor('pay_at_store', 'paid'));
        $this->assertSame('paid', RaPaymentMethods::stateFor('card', 'paid'));
        $this->assertSame('failed', RaPaymentMethods::stateFor('klarna', 'declined'));
        $this->assertSame('cancelled', RaPaymentMethods::stateFor('apple_pay', 'expired'));
        $this->assertSame(['klarna'], RaPaymentMethods::stripeTypes('klarna'));
    }

    // S-07 Klarna secret inherits Stripe, override is encrypted, blank keeps, inherit clears; Stripe secret kept on blank save
    public function test_s07_klarna_and_secret_keep(): void
    {
        $pay = app(RaPaymentMethods::class);
        $this->stripeReady($this->shopA);
        $this->assertSame('inherited', $pay->klarnaSource($this->shopA, 'test'));
        $this->actingAs($this->ownerA)->post('/pos/website/settings/payments', ['klarna_secret_key' => 'pk_test_wrongtype'])->assertSessionHasErrors('klarna_secret_key');
        $this->actingAs($this->ownerA)->post('/pos/website/settings/payments', ['klarna_secret_key' => 'sk_test_klarnasynthetic'])->assertSessionHasNoErrors();
        $row = DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shopA)->first();
        $this->assertStringNotContainsString('klarnasynthetic', $row->klarna_secret_key_encrypted);
        $this->assertSame('sk_test_klarnasynthetic', Crypt::decryptString($row->klarna_secret_key_encrypted));
        $this->actingAs($this->ownerA)->post('/pos/website/settings/payments', ['klarna_secret_key' => ''])->assertSessionHasNoErrors();
        $this->assertSame('override', $pay->klarnaSource($this->shopA, 'test'));
        $this->actingAs($this->ownerA)->get('/pos/website/settings/payments')->assertOk()->assertDontSee('klarnasynthetic')->assertDontSee('sk_test_synthetic');
        $this->actingAs($this->ownerA)->post('/pos/website/settings/payments', ['klarna_inherit' => 1])->assertSessionHasNoErrors();
        $this->assertSame('inherited', $pay->klarnaSource($this->shopA, 'test'));
        // Shop B has no Stripe keys: a Klarna override is refused.
        $this->actingAs($this->ownerB)->post('/pos/website/settings/payments', ['klarna_secret_key' => 'sk_test_x'])->assertSessionHasErrors('klarna_secret_key');
        // Stripe settings: re-saving with a blank secret keeps the stored secret and the enabled state.
        $this->actingAs($this->ownerA)->post('/pos/settings/stripe', ['publishable_key' => 'pk_test_synthetic', 'secret_key' => ''])->assertSessionHasNoErrors();
        $row = DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shopA)->first();
        $this->assertSame('sk_test_synthetic', Crypt::decryptString($row->secret_key_encrypted));
        $this->assertEquals(1, $row->enabled);
        // Blank secret with no saved secret is still rejected.
        $this->actingAs($this->ownerB)->post('/pos/settings/stripe', ['publishable_key' => 'pk_test_b', 'secret_key' => ''])->assertSessionHasErrors('secret_key');
    }

    // S-08 per-workflow service methods and named charges
    public function test_s08_service_methods_and_charges(): void
    {
        $q = app(RaServiceQuote::class);
        $this->actingAs($this->ownerA)->post('/pos/website/settings/services', [
            'methods' => ['repair' => ['postal' => ['enabled' => 1, 'charge_enabled' => 1], 'in_store' => ['enabled' => 1, 'charge_enabled' => 0]], 'sell' => ['postal' => ['enabled' => 1, 'charge_enabled' => 1]]],
            'charges' => ['postal_repair' => ['label' => 'Postal repair', 'price' => '9.99', 'active' => 1], 'in_store_repair' => ['price' => '5', 'active' => 1], 'sell_by_post' => ['price' => '3.50', 'active' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(999, $q->quote($this->shopA, 'repair', 'postal')['fee_pence']);
        $this->assertSame(0, $q->quote($this->shopA, 'repair', 'in_store')['fee_pence']); // charge switched off
        $sell = $q->quote($this->shopA, 'sell', 'postal');
        $this->assertSame('deduct_from_offer', $sell['snapshot']['direction']);
        $this->assertFalse($q->quote($this->shopA, 'repair', 'collection')['available']); // not enabled
        $this->assertFalse($q->quote($this->shopA, 'gift', 'on_site')['available']);       // not a valid combination
        $this->assertFalse($q->quote($this->shopB, 'repair', 'postal')['available']);      // shop B untouched
        $this->actingAs($this->ownerA)->post('/pos/website/settings/services', ['charges' => ['postal_repair' => ['price' => '-1']]])->assertSessionHasErrors('charges.postal_repair.price');
        $this->actingAs($this->ownerA)->post('/pos/website/settings/services', ['charges' => ['postal_repair' => ['price' => '1.999']]])->assertSessionHasErrors('charges.postal_repair.price');
    }

    // S-09 mileage bands: inclusive min, exclusive max, final band inclusive; overlaps rejected
    public function test_s09_mileage_bands(): void
    {
        $q = app(RaServiceQuote::class);
        $q->saveMethods($this->shopA, ['repair' => ['collection' => ['enabled' => 1]]]);
        $q->saveBands($this->shopA, 'collect_my_device', [['min' => 5, 'max' => 10, 'price' => '10'], ['min' => 0, 'max' => 5, 'price' => '5'], ['min' => 10, 'max' => 15, 'price' => '15']]);
        $fee = fn ($m) => $q->quote($this->shopA, 'repair', 'collection', ['miles' => $m]);
        $this->assertSame(500, $fee(0)['fee_pence']);
        $this->assertSame(1000, $fee(5)['fee_pence']);
        $this->assertSame(1000, $fee(9.99)['fee_pence']);
        $this->assertSame(1500, $fee(10)['fee_pence']);
        $this->assertSame(1500, $fee(15)['fee_pence']); // last band includes its maximum
        $this->assertFalse($fee(15.01)['available']);
        $this->assertFalse($q->quote($this->shopA, 'repair', 'collection')['available']); // needs a location
        $this->expectNotFoundOrValidation(fn () => $q->saveBands($this->shopA, 'collect_my_device', [['min' => 0, 'max' => 6, 'price' => '5'], ['min' => 5, 'max' => 10, 'price' => '5']]));
        $this->expectNotFoundOrValidation(fn () => $q->saveBands($this->shopA, 'collect_my_device', [['min' => 5, 'max' => 5, 'price' => '5']]));
        $this->assertCount(3, $q->bands($this->shopA, 'collect_my_device')); // failed saves changed nothing
        // Coordinates resolve distance from the branch.
        DB::table('ra_branches')->where('id', $this->a1)->update(['latitude' => 53.0, 'longitude' => -2.0]);
        $r = $q->quote($this->shopA, 'repair', 'collection', ['branch_id' => $this->a1, 'latitude' => 53.05, 'longitude' => -2.0]);
        $this->assertSame(500, $r['fee_pence']);
        $this->assertEqualsWithDelta(3.45, $r['snapshot']['parts'][0]['miles'], 0.05);
    }

    // S-10 postcode tariffs: most specific match wins and beats mileage; replace vs add with named charge
    public function test_s10_postcode_tariffs(): void
    {
        $q = app(RaServiceQuote::class);
        $this->assertSame(['BB11 1', 'BB11', 'BB'], RaPostcode::prefixes('bb111aa'));
        $q->saveMethods($this->shopA, ['repair' => ['on_site' => ['enabled' => 1]]]);
        $q->saveTariffs($this->shopA, 'fix_at_my_address', [['prefix' => 'bb', 'price' => '30'], ['prefix' => 'BB11', 'price' => '20'], ['prefix' => 'bb11 1', 'price' => '12']]);
        $q->saveBands($this->shopA, 'fix_at_my_address', [['min' => 0, 'max' => 50, 'price' => '99']]);
        $fee = fn ($pc, $extra = []) => $q->quote($this->shopA, 'repair', 'on_site', ['postcode' => $pc] + $extra);
        $this->assertSame(1200, $fee('BB11 1XY')['fee_pence']);
        $this->assertSame(2000, $fee('BB11 9XY')['fee_pence']);
        $this->assertSame(3000, $fee('BB2 1XY')['fee_pence']);
        $this->assertSame(1200, $fee('BB11 1XY', ['miles' => 3])['fee_pence']); // tariff beats band
        $this->assertSame(9900, $fee('M1 1AA', ['miles' => 3])['fee_pence']);   // no tariff, band applies
        $this->assertFalse($fee('M1 1AA')['available']);
        $this->assertFalse($fee('garbage')['available']);
        $q->saveCharges($this->shopA, ['on_site_repair' => ['price' => '10', 'active' => 1]]);
        $this->assertSame(1200, $fee('BB11 1XY')['fee_pence']); // replace (default)
        $q->setFeeMode($this->shopA, 'add');
        $this->assertSame(2200, $fee('BB11 1XY')['fee_pence']);
        $this->expectNotFoundOrValidation(fn () => $q->saveTariffs($this->shopA, 'fix_at_my_address', [['prefix' => 'BB11', 'price' => '1'], ['prefix' => 'bb11', 'price' => '2']]));
        $this->expectNotFoundOrValidation(fn () => $q->saveTariffs($this->shopA, 'fix_at_my_address', [['prefix' => '12AB', 'price' => '1']]));
        $this->assertSame([], $q->tariffs($this->shopB, 'fix_at_my_address'));
    }

    // S-11 booking API end to end: slot, eligible payment, fee snapshot unchanged by later price edits; website API isolation
    public function test_s11_booking_snapshot_and_api_isolation(): void
    {
        $site = app(RaWebsiteSettings::class); $q = app(RaServiceQuote::class);
        $site->updateBranch($this->shopA, $this->a1, ['name' => 'Branch A1', 'hours' => $this->week('09:00', '12:00', []), 'slot_minutes' => 60, 'slot_capacity' => 1]);
        $q->saveMethods($this->shopA, ['repair' => ['in_store' => ['enabled' => 1], 'postal' => ['enabled' => 1]]]);
        $q->saveCharges($this->shopA, ['in_store_repair' => ['price' => '4.00', 'active' => 1]]);
        app(RaPaymentMethods::class)->save($this->shopA, ['methods' => ['pay_at_store' => 1], 'workflow' => ['repair' => ['pay_at_store' => 1]]]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 07:00', 'Europe/London'));
        $write = $this->token($this->shopA, 'bookings:write');
        $read = $this->token($this->shopA, 'branches:read');
        $readB = $this->token($this->shopB, 'branches:read');
        $body = fn ($id, $extra = []) => array_merge(['external_booking_id' => $id, 'branch_id' => $this->a1, 'customer_name' => 'Test Customer', 'customer_phone' => '07000000000',
            'device_brand' => 'Generic', 'device_model' => 'Model 1', 'issue' => 'Screen cracked after a drop', 'service_method' => 'in_store',
            'appointment_at' => '2026-12-07T10:00:00+00:00', 'payment_method' => 'pay_at_store'], $extra);
        $h = ['Authorization' => 'Bearer '.$write];

        $this->withHeaders($h)->postJson('/api/v1/bookings', $body('ext-1', ['payment_method' => 'card']))->assertStatus(422);
        $this->withHeaders($h)->postJson('/api/v1/bookings', $body('ext-1'))->assertCreated();
        $this->withHeaders($h)->postJson('/api/v1/bookings', $body('ext-1'))->assertOk()->assertJsonPath('meta.replayed', true); // replay is not blocked by its own slot
        $this->withHeaders($h)->postJson('/api/v1/bookings', $body('ext-2'))->assertStatus(422); // slot now full
        $this->withHeaders($h)->postJson('/api/v1/bookings', $body('ext-3', ['appointment_at' => null]))->assertStatus(422); // in-store needs a slot
        $bk = DB::table('ra_public_repair_requests')->where('ra_shop_id', $this->shopA)->first();
        $this->assertSame('due', $bk->payment_state);
        $this->assertSame(400, (int) $bk->fee_pence);
        $q->saveCharges($this->shopA, ['in_store_repair' => ['price' => '50.00', 'active' => 1]]);
        $this->assertSame(400, json_decode(DB::table('ra_public_repair_requests')->find($bk->id)->fee_snapshot, true)['total_pence']);
        // Legacy clients without the new fields still work.
        $legacy = $body('ext-4'); unset($legacy['service_method'], $legacy['appointment_at'], $legacy['payment_method']);
        $this->withHeaders($h)->postJson('/api/v1/bookings', $legacy)->assertCreated();

        // Website API: scoped by token, shows the slot as taken, never another shop's data.
        $slots = $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson("/api/v1/website/branches/{$this->a1}/slots?date=2026-12-07")->assertOk()->json('data');
        $this->assertFalse(collect($slots)->firstWhere('time', '10:00')['available']);
        $this->withHeaders(['Authorization' => 'Bearer '.$readB])->getJson("/api/v1/website/branches/{$this->a1}/slots?date=2026-12-07")->assertNotFound();
        $this->withHeaders(['Authorization' => 'Bearer '.$write])->getJson('/api/v1/website/site')->assertUnauthorized(); // wrong scope
        $siteB = $this->withHeaders(['Authorization' => 'Bearer '.$readB])->getJson('/api/v1/website/site')->assertOk()->json('data');
        $this->assertSame(['Branch B1'], array_column($siteB['branches'], 'name'));
        $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson('/api/v1/website/payment-methods?workflow=repair')->assertOk()->assertJsonPath('data.0.method', 'pay_at_store');
        $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson('/api/v1/website/payment-methods?workflow=sell')->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson('/api/v1/website/quote?workflow=repair&method=in_store')->assertOk()->assertJsonPath('data.fee_pence', 5000);
        Carbon::setTestNow();
    }

    // S-10b postcodes.io distance from the shop pin, "up to" price levels and manual town names
    public function test_s10b_postcode_distance_levels_and_towns(): void
    {
        $q = app(RaServiceQuote::class); $site = app(RaWebsiteSettings::class);
        // Shop pin comes from the branch postcode when no coordinates were typed.
        $site->updateBranch($this->shopA, $this->a1, ['name' => 'Branch A1', 'postcode' => 'BB11 1AA']);
        $b = DB::table('ra_branches')->find($this->a1);
        $this->assertEqualsWithDelta(53.789, (float) $b->latitude, 0.0001);
        $q->saveMethods($this->shopA, ['repair' => ['collection' => ['enabled' => 1]]]);
        // The user's example: up to 3 miles free, up to 5 £10, up to 10 £15 (entered out of order).
        $q->saveBands($this->shopA, 'collect_my_device', [['up_to' => '10', 'price' => '15'], ['up_to' => '3', 'price' => '0'], ['up_to' => '5', 'price' => '10'], ['up_to' => '', 'price' => '']]);
        $this->assertSame([[0.0, 3.0], [3.0, 5.0], [5.0, 10.0]], array_map(fn ($b) => [$b['min'], $b['max']], $q->bands($this->shopA, 'collect_my_device')));
        $fee = fn ($pc, $extra = []) => $q->quote($this->shopA, 'repair', 'collection', ['postcode' => $pc] + $extra);
        $near = $fee('bb120aa');
        $this->assertTrue($near['available']); $this->assertSame(0, $near['fee_pence']);
        $this->assertSame('distance_band', $near['snapshot']['parts'][0]['type']);
        $this->assertSame(1500, $fee('BB18 5AA')['fee_pence']);  // ~8.5 miles
        $far = $fee('PR1 1AA');
        $this->assertFalse($far['available']); $this->assertStringContainsString('outside', $far['reason']);
        $this->assertStringContainsString('valid UK postcode', $fee('NOPE')['reason']);
        $this->assertStringContainsString('outside', $fee('ZZ9 9ZZ')['reason']);           // real format, unknown postcode
        $down = $fee('OL13 9ZZ');
        $this->assertFalse($down['available']); $this->assertStringContainsString('try again', $down['reason']); // provider error is not "outside"
        // Manual town names: customer-typed town, or the postcode's parish/district; town beats distance.
        $q->saveTowns($this->shopA, 'collect_my_device', [['town' => 'Preston', 'price' => '25'], ['town' => 'Padiham', 'price' => '4'], ['town' => '', 'price' => '']]);
        $this->assertSame(2500, $fee('PR1 1AA')['fee_pence']);
        $this->assertSame(400, $fee('BB12 0AA')['fee_pence']);
        $this->assertSame(2500, $q->quote($this->shopA, 'repair', 'collection', ['town' => '  preston '])['fee_pence']);
        $this->expectNotFoundOrValidation(fn () => $q->saveTowns($this->shopA, 'collect_my_device', [['town' => 'Preston', 'price' => '1'], ['town' => 'PRESTON', 'price' => '2']]));
        $this->expectNotFoundOrValidation(fn () => $q->saveBands($this->shopA, 'collect_my_device', [['up_to' => '5', 'price' => '1'], ['up_to' => '5', 'price' => '2']]));
        $this->assertSame([], $q->towns($this->shopB, 'collect_my_device'));
        // Website API postcode check.
        $read = $this->token($this->shopA, 'branches:read');
        $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson('/api/v1/website/postcode/BB120AA')->assertOk()->assertJsonPath('data.town', 'Padiham');
        $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson('/api/v1/website/postcode/ZZ99ZZ')->assertNotFound();
        $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson('/api/v1/website/postcode/OL139ZZ')->assertStatus(503);
        // Admin save through the screen with levels and towns.
        $this->actingAs($this->ownerA)->post('/pos/website/settings/services', [
            'methods' => ['repair' => ['collection' => ['enabled' => 1]]],
            'bands' => ['collect_my_device' => [['up_to' => '3', 'price' => '0'], ['up_to' => '6', 'price' => '8']]],
            'towns' => ['collect_my_device' => [['town' => 'Nelson', 'price' => '12']]],
        ])->assertSessionHasNoErrors();
        $this->assertSame([['town' => 'Nelson', 'price_pence' => 1200]], $q->towns($this->shopA, 'collect_my_device'));
        $this->actingAs($this->ownerA)->get('/pos/website/settings/services')->assertOk()->assertSee('Shop pin')->assertSee('Nelson');
    }

    public function test_admin_screens_render(): void
    {
        foreach (['/pos/website/settings/branches', '/pos/website/settings/branches/new', '/pos/website/settings/branches/'.$this->a1, '/pos/website/settings/services', '/pos/website/settings/payments', '/pos/website/settings/site'] as $url) {
            $this->actingAs($this->ownerA)->get($url)->assertOk()->assertHeader('Cache-Control');
        }
        $this->actingAs($this->ownerA)->get('/pos/website/settings/branches')->assertSee('Main')->assertDontSee('Branch B1');
        $this->actingAs($this->ownerA)->post('/pos/website/settings/branches', ['name' => 'Branch A3', 'postcode' => 'BB1 1AA', 'hours' => $this->week()])->assertRedirect('/pos/website/settings/branches');
        $this->assertSame(1, DB::table('ra_branches')->where('ra_shop_id', $this->shopA)->where('name', 'Branch A3')->count());
        $this->actingAs($this->ownerA)->getJson('/pos/website/settings/services/quote?workflow=repair&method=postal')->assertOk()->assertJsonPath('available', false);
    }

    public function test_storefront_postcode_path_is_a_customer_path(): void
    {
        $this->assertTrue(\App\Support\RaDedicatedStorefront::isCustomerPath(\Illuminate\Http\Request::create('/shop-postcode.php?postcode=BB120AA')));
        $res = \App\Http\Controllers\RaWebsitePublicApiController::postcodeResponse(app(\App\Services\RaPostcodeLookup::class), 'BB12 0AA');
        $this->assertSame('Padiham', $res->getData(true)['data']['town']);
    }

    public function test_migration_rolls_back_cleanly(): void
    {
        $this->artisan('migrate:rollback', ['--path' => ['database/migrations/2026_12_06_100000_website_settings_s1_s5.php', 'database/migrations/2026_12_06_110000_add_town_tariffs.php']])->assertSuccessful();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('ra_town_tariffs'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('ra_distance_bands'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('ra_branches', 'about_html'));
        $this->artisan('migrate', ['--path' => ['database/migrations/2026_12_06_100000_website_settings_s1_s5.php', 'database/migrations/2026_12_06_110000_add_town_tariffs.php']])->assertSuccessful();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('ra_distance_bands'));
    }
}
