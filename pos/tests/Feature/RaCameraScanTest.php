<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaCameraScanTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-cs', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        return User::query()->forceCreate(['name' => 'Owner', 'email' => 'cs-owner@fix.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
    }

    public function test_scanner_script_loads_only_when_switched_on_and_code_fields_are_marked(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->get('/pos/products')->assertOk()->assertDontSee('ra-camera-scan.js');
        config(['ra_camera_scan.enabled' => true]);
        $html = $this->actingAs($owner)->get('/pos/products')->assertOk()->getContent();
        $this->assertStringContainsString('js/ra-camera-scan.js', $html);
        $this->assertStringContainsString('js/vendor/zxing/zxing-0.21.3.min.js', $html);
        $this->assertMatchesRegularExpression('/<input data-camera-scan[^>]*name="barcode"/', $html);
        $this->assertFileExists(public_path('js/ra-camera-scan.js'));
        $this->assertFileExists(public_path('js/vendor/zxing/zxing-0.21.3.min.js'));
        $this->assertFileExists(public_path('js/vendor/zxing/LICENSE'));
    }

    public function test_checkout_search_presses_enter_after_a_camera_scan(): void
    {
        $view = file_get_contents(resource_path('views/ra/operations/partials/checkout_search.blade.php')).file_get_contents(resource_path('views/ra/operations/partials/checkout_bulk.blade.php'));
        $this->assertStringContainsString('id="ra-cart-search" data-camera-scan="enter"', $view);
        $this->assertStringContainsString('<textarea id="ra-bulk-serials" data-camera-scan', $view);
    }
}
