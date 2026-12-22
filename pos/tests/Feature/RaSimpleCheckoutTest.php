<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 22 Dec call: simpler checkout layout. It must offer every field and payment choice the earlier one had. Synthetic data only. */
class RaSimpleCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample', 'slug' => 'sample', 'contact_email' => 's@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['High Street', 'Market'] as $b) DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => $b, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_products')->insert(['ra_shop_id' => $shop, 'name' => 'Sample case', 'sku' => 'S-1', 'price_pence' => 1200, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'o@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        foreach (['gift-cards', 'loyalty-points', 'staff-commissions'] as $f) $this->actingAs($this->owner)->post(route('ra.features.preference', $f), ['enabled' => 1]);
    }

    /** @return array{names: list<string>, methods: list<string>, actions: list<string>} */
    private function form(bool $simple): array
    {
        config(['ra_layouts.simple_checkout' => $simple]);
        $html = $this->actingAs($this->owner)->get('/pos/checkout')->assertOk()->getContent();
        $this->assertSame($simple, str_contains($html, 'id="ck-basket"'));
        $list = function (string $re) use ($html) { preg_match_all($re, $html, $m); $v = array_values(array_unique($m[1])); sort($v); return $v; };
        preg_match('~<select name="payment_method".*?</select>~s', $html, $m);
        preg_match_all('~<option value="([a-z_]+)"~', $m[0], $o);
        return ['names' => $list('~<(?:input|select|textarea|button)\b[^>]*\sname="([^"]+)"~'), 'methods' => $o[1], 'actions' => $list('~\b(?:formaction|action)="([^"]+)"~')];
    }

    public function test_the_simple_layout_offers_the_same_fields_payments_and_actions(): void
    {
        $old = $this->form(false);
        $this->assertContains('gift_card', $old['methods']);
        $this->assertContains('tenders[__INDEX__][amount]', $old['names']);
        $this->assertSame($old, $this->form(true));
    }

    public function test_every_layout_places_the_buttons_its_own_way_and_keeps_every_field(): void
    {
        config(['ra_starter_menus.enabled' => true]);
        DB::table('ra_shops')->update(['menu_style' => 'starter_retail']);
        $standard = $this->form(true);
        foreach (['till' => ['id="ck-go"'], 'workshop' => ['ck ck-left', 'Book in a repair'], 'counter' => ['id="ck-go"', 'id="ck-save"']] as $layout => $has) {
            $this->post('/pos/layouts', ['layout' => $layout])->assertRedirect('/pos/layouts');
            $this->assertSame($standard, $this->form(true), $layout);
            $page = $this->get('/pos/checkout');
            foreach ($has as $h) $page->assertSee($h, false);
        }
        // After a refused sale the payment choices stay open, so the message and the fields are both in view.
        $this->from('/pos/checkout')->followingRedirects()->post(route('ra.checkout.complete'), ['payment_method' => 'cash'])->assertOk()->assertSee('<div id="ck-payment" >', false);
    }
}
