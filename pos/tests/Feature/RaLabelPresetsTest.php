<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaLabels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Remaining POS changes (17 Dec): broad label presets, custom mm sizes per printer, test print.
class RaLabelPresetsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private User $owner; private User $staff; private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_website_widget.labels_enabled' => true]);
        $this->shop = RaShop::create(['name' => 'Label Shop', 'slug' => 'label-shop', 'contact_email' => 'l@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'l-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->staff = User::create(['name' => 'Staff', 'email' => 'l-staff@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'staff', 'ra_status' => 'active']);
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-label', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $this->otherOwner = User::create(['name' => 'Other Owner', 'email' => 'l-other@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    private function preset(array $over = []): array
    {
        return $over + ['printer' => 'Front desk', 'name' => 'Price tag', 'page' => 'roll', 'orientation' => 'portrait', 'w_mm' => '45', 'h_mm' => '28'];
    }

    public function test_existing_sizes_are_kept_and_broad_presets_added(): void
    {
        foreach (['a4_65', 'a4_24', 'roll_50x25', 'shelf_a4_21', 'a4_21', 'a4_14', 'a4_8', 'roll_38x25', 'roll_62x29', 'roll_102x152'] as $k) {
            $this->assertArrayHasKey($k, RaLabels::LAYOUTS);
        }
        foreach (RaLabels::LAYOUTS as $k => $l) {
            if ($l['page'] !== 'A4') continue;
            $this->assertLessThanOrEqual(210.05, $l['left'] + $l['cols'] * $l['w'] + ($l['cols'] - 1) * $l['gapx'], "$k fits A4 width");
            $this->assertLessThanOrEqual(297.05, $l['top'] + $l['rows'] * $l['h'] + ($l['rows'] - 1) * $l['gapy'], "$k fits A4 height");
        }
    }

    public function test_owner_saves_a_roll_size_and_prints_a_test_page_at_that_size(): void
    {
        $this->actingAs($this->owner)->post('/pos/labels/presets', $this->preset(['orientation' => 'landscape']))->assertRedirect('/pos/labels');
        $id = (int) DB::table('ra_label_presets')->value('id');
        $this->actingAs($this->staff)->get('/pos/labels')->assertOk()->assertSee('Front desk · Price tag (28 x 45 mm, landscape)')->assertDontSee('Save label size');
        $page = $this->actingAs($this->staff)->post('/pos/labels/print', ['layout' => 'custom:'.$id, 'test' => 1])->assertOk();
        $page->assertSee('size:28mm 45mm', false)->assertSee('Sample product label')->assertSee('RA-R1001')->assertSee('Test page with sample labels');
        $this->assertSame(0, DB::table('ra_audit_logs')->where('action', 'labels.printed')->count(), 'A test page uses no shop records.');
    }

    public function test_saving_the_same_printer_and_name_updates_it(): void
    {
        $this->actingAs($this->owner)->post('/pos/labels/presets', $this->preset());
        $this->actingAs($this->owner)->post('/pos/labels/presets', $this->preset(['w_mm' => '50']));
        $this->assertSame(1, DB::table('ra_label_presets')->count());
        $this->assertEquals(50.0, (float) DB::table('ra_label_presets')->value('w_mm'));
    }

    public function test_a4_sheets_that_do_not_fit_are_refused(): void
    {
        $this->actingAs($this->owner)->post('/pos/labels/presets', $this->preset(['page' => 'a4', 'w_mm' => '70', 'h_mm' => '40', 'cols' => 3, 'rows' => 8, 'left_mm' => 5]))
            ->assertSessionHasErrors('w_mm');
        $this->assertSame(0, DB::table('ra_label_presets')->count());
        $this->actingAs($this->owner)->post('/pos/labels/presets', $this->preset(['page' => 'a4', 'w_mm' => '70', 'h_mm' => '37', 'cols' => 3, 'rows' => 8]))
            ->assertSessionHasNoErrors();
    }

    public function test_staff_cannot_save_and_other_shops_cannot_use_or_delete(): void
    {
        $this->actingAs($this->staff)->post('/pos/labels/presets', $this->preset())->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/labels/presets', $this->preset());
        $id = (int) DB::table('ra_label_presets')->value('id');
        $this->actingAs($this->otherOwner)->post('/pos/labels/print', ['layout' => 'custom:'.$id, 'test' => 1])->assertSessionHasErrors('layout');
        $this->actingAs($this->otherOwner)->post("/pos/labels/presets/$id/delete")->assertNotFound();
        $this->actingAs($this->staff)->post("/pos/labels/presets/$id/delete")->assertForbidden();
        $this->actingAs($this->owner)->post("/pos/labels/presets/$id/delete")->assertRedirect('/pos/labels');
        $this->assertSame(0, DB::table('ra_label_presets')->count());
    }

    public function test_unknown_layout_and_flag_off_are_refused(): void
    {
        $this->actingAs($this->staff)->post('/pos/labels/print', ['layout' => 'nope', 'test' => 1])->assertSessionHasErrors('layout');
        config(['ra_website_widget.labels_enabled' => false]);
        $this->actingAs($this->owner)->post('/pos/labels/presets', $this->preset())->assertForbidden();
    }
}
