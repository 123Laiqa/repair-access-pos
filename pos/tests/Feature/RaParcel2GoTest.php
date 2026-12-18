<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Parcel2Go price comparison (RA_PARCEL2GO). Parcel2Go's sandbox is faked; quotes only. */
class RaParcel2GoTest extends TestCase
{
    use RefreshDatabase;

    public function test_off_by_default_owner_connects_staff_compare_and_nothing_is_booked(): void
    {
        $shop = RaShop::create(['name' => 'P2 Shop', 'slug' => 'p2-shop', 'contact_email' => 'p2@example.test', 'status' => 'approved']);
        $owner = User::create(['name' => 'O', 'email' => 'p2-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $manager = User::create(['name' => 'M', 'email' => 'p2-man@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $cashier = User::create(['name' => 'C', 'email' => 'p2-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $secret = str_repeat('s', 24);
        Http::fake(function (HttpRequest $r) use ($secret) {
            if (!str_starts_with($r->url(), 'https://sandbox.parcel2go.com/')) return Http::response([], 404);
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/auth/connect/token') return $r['client_secret'] === $secret ? Http::response(['access_token' => 'tok', 'expires_in' => 3600]) : Http::response(['error' => 'invalid_client'], 400);
            if ($path === '/api/quotes' && $r->hasHeader('Authorization', 'Bearer tok')) return Http::response(['Quotes' => [
                ['Service' => ['Name' => 'Next Day', 'CourierName' => 'DPD'], 'TotalPrice' => 8.99, 'TotalPriceExVat' => 7.49, 'EstimatedDeliveryDate' => '2026-12-21T00:00:00'],
                ['Service' => ['Name' => 'Standard', 'CourierName' => 'Evri'], 'TotalPrice' => 3.49, 'TotalPriceExVat' => 2.91, 'EstimatedDeliveryDate' => '2026-12-22T00:00:00'],
            ]]);
            return Http::response([], 404);
        });
        $this->actingAs($owner)->get('/pos/parcel2go')->assertForbidden();
        config(['ra_parcel2go.enabled' => true]);
        $this->actingAs($cashier)->get('/pos/parcel2go')->assertForbidden();
        $this->actingAs($manager)->post('/pos/parcel2go', ['client_id' => 'client-1', 'secret' => $secret, 'sandbox' => 1])->assertForbidden();
        $this->actingAs($owner)->post('/pos/parcel2go', ['client_id' => 'client-1', 'secret' => 'wrong-secret-12345', 'sandbox' => 1])->assertSessionHasErrors('parcel2go');
        $this->actingAs($owner)->post('/pos/parcel2go', ['client_id' => 'client-1', 'secret' => $secret, 'sandbox' => 1])->assertRedirect('/pos/parcel2go');
        $this->assertStringNotContainsString($secret, DB::table('ra_parcel2go_settings')->value('secret_encrypted'));
        $form = ['from_postcode' => 'BB11 1AA', 'to_postcode' => 'M1 1AE', 'weight_g' => 400, 'length' => 20, 'width' => 15, 'height' => 5, 'value' => '120.00'];
        $this->actingAs($manager)->post('/pos/parcel2go/quote', ['to_postcode' => 'nope'] + $form)->assertSessionHasErrors('to_postcode');
        $html = $this->actingAs($manager)->post('/pos/parcel2go/quote', $form)->assertOk()->assertSee('Evri')->assertSee('£3.49')->assertSee('2026-12-21')->getContent();
        $this->assertLessThan(strpos($html, 'DPD'), strpos($html, 'Evri'), 'cheapest first');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/quotes') && $r['Parcels'][0]['Weight'] == 0.4 && $r['DeliveryAddress']['Postcode'] === 'M1 1AE');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/orders'));
        $this->actingAs($manager)->get('/pos/parcel2go')->assertOk()->assertDontSee('Client secret');
    }
}
