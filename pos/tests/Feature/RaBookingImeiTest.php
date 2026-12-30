<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Book a repair asks for the IMEI, optionally (owner, 30 Dec 2026), and pages stay still on a phone. Made-up shop. */
class RaBookingImeiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_booking_page_asks_for_the_imei_unless_the_shop_turned_it_off(): void
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Synthetic', 'slug' => 'syn-imei', 'contact_email' => 'i@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'One', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::query()->forceCreate(['name' => 'Olive', 'email' => 'i@example.test', 'password' => 'test-password-123456', 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $html = $this->actingAs($owner)->get(route('ra.fast_repair'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input data-camera-scan id="imei" name="imei_serial"(?![^>]*required)/', $html);
        $this->assertStringContainsString('id="imei-nudge"', $html); $this->assertStringContainsString('Book without it', $html);
        // On a phone a wide table slides inside its own box, never the page.
        $this->assertStringContainsString('.grid,.grid.two,.form-grid{grid-template-columns:minmax(0,1fr)}', $html);
        DB::table('ra_counter_preferences')->insert(['ra_shop_id' => $shop, 'show_imei' => false, 'show_notes' => true, 'show_technician' => true, 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->get(route('ra.fast_repair'))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="imei"', $html); $this->assertStringNotContainsString('id="imei-nudge"', $html);
    }
}
