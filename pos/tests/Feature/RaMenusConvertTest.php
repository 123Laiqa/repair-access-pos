<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Moving existing shops onto the starter sidebar: layout only, audited, repeatable and reversible. Synthetic data. */
class RaMenusConvertTest extends TestCase
{
    use RefreshDatabase;

    private int $retail; private int $trade; private int $chose; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $mk = fn ($slug, $mode, $style) => DB::table('ra_shops')->insertGetId(['name' => "Shop $slug", 'slug' => $slug, 'contact_email' => "$slug@example.test",
            'status' => 'approved', 'business_mode' => $mode, 'menu_style' => $style] + $now);
        $this->retail = $mk('old-retail', 'retail', null);
        $this->trade = $mk('old-trade', 'trade', null);
        $this->chose = $mk('chose-full', 'retail', 'full');
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->retail, 'name' => 'Main', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'menus-owner@fix.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->retail]);
    }

    private function style(int $id): ?string { return DB::table('ra_shops')->where('id', $id)->value('menu_style'); }

    public function test_dry_run_changes_nothing_and_list_is_read_only(): void
    {
        $this->artisan('ra:menus', ['--list' => true])->expectsOutputToContain('#'.$this->retail.' Shop old-retail')->assertSuccessful();
        $this->artisan('ra:menus', ['--shops' => "{$this->retail},{$this->trade}", '--dry-run' => true])->expectsOutputToContain('DRY RUN')->assertSuccessful();
        $this->assertNull($this->style($this->retail));
        $this->assertSame(0, DB::table('ra_menu_style_changes')->count());
    }

    public function test_convert_uses_each_shops_mode_skips_owner_choice_and_is_repeatable(): void
    {
        $before = DB::table('ra_shops')->where('id', $this->retail)->first();
        $this->artisan('ra:menus', ['--shops' => "{$this->retail},{$this->trade},{$this->chose}"])->expectsOutputToContain('CONVERTED=2')->assertSuccessful();
        $this->assertSame('starter_retail', $this->style($this->retail));
        $this->assertSame('starter_trade', $this->style($this->trade));
        $this->assertSame('full', $this->style($this->chose));
        // Only the sidebar column changed.
        $after = DB::table('ra_shops')->where('id', $this->retail)->first();
        $this->assertEquals(array_merge((array) $before, ['menu_style' => 'starter_retail']), (array) $after);
        // Running it again changes nothing.
        $this->artisan('ra:menus', ['--shops' => "{$this->retail},{$this->trade}"])->expectsOutputToContain('CONVERTED=0')->assertSuccessful();
        $this->assertSame(2, DB::table('ra_menu_style_changes')->count());
    }

    public function test_converted_shop_gets_the_starter_sidebar_when_switched_on(): void
    {
        config(['ra_starter_menus.enabled' => true]);
        $this->artisan('ra:menus', ['--shops' => (string) $this->retail])->assertSuccessful();
        $this->actingAs($this->owner)->followingRedirects()->get('/pos/menu/settings')->assertOk()->assertSee('Use the full sidebar');
    }

    public function test_revert_restores_exactly_and_keeps_later_owner_choices(): void
    {
        $this->artisan('ra:menus', ['--shops' => "{$this->retail},{$this->trade}"])->assertSuccessful();
        DB::table('ra_shops')->where('id', $this->trade)->update(['menu_style' => 'full']); // owner switched since
        $this->artisan('ra:menus', ['--revert' => 'last'])->expectsOutputToContain('REVERTED=1')->assertSuccessful();
        $this->assertNull($this->style($this->retail));
        $this->assertSame('full', $this->style($this->trade));
    }
}
