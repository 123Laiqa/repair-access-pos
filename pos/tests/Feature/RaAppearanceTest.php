<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaAppearance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RaAppearanceTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $other;
    private User $owner;
    private User $manager;
    private User $cashier;
    private User $cashier2;
    private User $rival;

    private const MINE = ['colours' => ['accent' => '#1f7a4d', 'heading' => '#12321f', 'text' => '#25392d', 'page' => '#f2f7f3', 'sidebar' => '#ffffff'], 'text_mode' => 'manual', 'font' => 'verdana'];
    private const SHOP = ['colours' => ['accent' => '#a3245a', 'heading' => '#3a0f22', 'text' => '#3b2530', 'page' => '#fbf3f6', 'sidebar' => '#ffffff'], 'text_mode' => 'manual', 'font' => 'georgia'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_appearance.enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Look Phones', 'slug' => 'look-phones', 'contact_email' => 'l@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Rival Phones', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role).' '.$email, 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@look.test', $this->shop);
        $this->manager = $mk('manager', 'manager@look.test', $this->shop);
        $this->cashier = $mk('cashier', 'cashier@look.test', $this->shop);
        $this->cashier2 = $mk('cashier', 'cashier2@look.test', $this->shop);
        $this->rival = $mk('owner', 'owner@rival.test', $this->other);
    }

    private function cssSeenBy(User $u): string
    {
        return RaAppearance::cssFor($u->fresh());
    }

    public function test_off_by_default_everything_is_404_and_nothing_is_injected(): void
    {
        config(['ra_appearance.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/settings/appearance')->assertNotFound();
        $this->post('/pos/settings/appearance/mine', self::MINE)->assertNotFound();
        $this->post('/pos/settings/appearance/shop', self::SHOP)->assertNotFound();
        $this->post('/pos/settings/appearance/preview', self::MINE)->assertNotFound();
        $this->assertSame('', $this->cssSeenBy($this->owner));
        $this->assertSame(0, DB::table('ra_user_appearance')->count() + DB::table('ra_shop_appearance')->count());
    }

    public function test_standard_look_injects_nothing(): void
    {
        $this->assertSame('', RaAppearance::css(RaAppearance::productLook()));
        $this->assertSame('', $this->cssSeenBy($this->cashier));
        $this->actingAs($this->cashier)->get('/pos/settings/appearance')->assertOk()->assertSee('the standard look')->assertSee('Save for me')
            ->assertDontSee('Save as shop default')->assertDontSee('Who can change the shop default');
    }

    public function test_preview_returns_css_and_saves_nothing(): void
    {
        $r = $this->actingAs($this->cashier)->postJson('/pos/settings/appearance/preview', self::MINE)->assertOk();
        $this->assertStringContainsString('#1f7a4d', $r->json('css'));
        $this->assertStringContainsString('Verdana', $r->json('css'));
        $this->assertSame(0, DB::table('ra_user_appearance')->count());
        $this->assertSame('', $this->cssSeenBy($this->cashier));
    }

    public function test_cashier_saves_own_look_and_only_they_see_it(): void
    {
        $this->actingAs($this->cashier)->post('/pos/settings/appearance/mine', self::MINE)->assertSessionHas('message');
        $this->assertStringContainsString('#1f7a4d', $this->cssSeenBy($this->cashier));
        // Survives a new request (another session or device) because it is stored per user.
        $this->get('/pos/settings/appearance')->assertOk()->assertSee('your own look')->assertSee('id="ra-look"', false)->assertSee('#1f7a4d');
        foreach ([$this->owner, $this->manager, $this->cashier2, $this->rival] as $u) $this->assertSame('', $this->cssSeenBy($u));
        $this->assertNull(RaAppearance::shopLook($this->shop));
        $this->assertSame($this->shop, (int) DB::table('ra_user_appearance')->value('ra_shop_id'));
    }

    public function test_shop_default_is_inherited_until_a_user_picks_their_own(): void
    {
        $this->actingAs($this->owner)->post('/pos/settings/appearance/shop', self::SHOP)->assertSessionHas('message');
        foreach ([$this->owner, $this->manager, $this->cashier, $this->cashier2] as $u) $this->assertStringContainsString('#a3245a', $this->cssSeenBy($u));
        $this->assertSame('', $this->cssSeenBy($this->rival));
        $this->actingAs($this->cashier)->post('/pos/settings/appearance/mine', self::MINE);
        $this->assertStringContainsString('#1f7a4d', $this->cssSeenBy($this->cashier));
        $this->assertStringContainsString('#a3245a', $this->cssSeenBy($this->cashier2));
        // Reset mine falls back to the shop default, not the standard look.
        $this->post('/pos/settings/appearance/mine/reset')->assertSessionHas('message', 'Back to your shop’s default look.');
        $this->assertStringContainsString('#a3245a', $this->cssSeenBy($this->cashier));
        // The owner resets the shop default: everyone without their own look returns to standard.
        $this->actingAs($this->owner)->post('/pos/settings/appearance/shop/reset')->assertSessionHas('message');
        $this->assertSame('', $this->cssSeenBy($this->cashier));
    }

    public function test_only_owner_and_granted_staff_change_the_shop_default(): void
    {
        foreach ([$this->manager, $this->cashier] as $u) {
            $this->actingAs($u)->post('/pos/settings/appearance/shop', self::SHOP)->assertForbidden();
            $this->post('/pos/settings/appearance/shop/reset')->assertForbidden();
            $this->post('/pos/settings/appearance/editors', ['editors' => [$u->id]])->assertForbidden();
        }
        // Another shop's user id is ignored when the owner grants editors.
        $this->actingAs($this->owner)->post('/pos/settings/appearance/editors', ['editors' => [$this->manager->id, $this->rival->id]])->assertSessionHas('message');
        $this->assertSame([$this->manager->id], DB::table('ra_appearance_editors')->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->actingAs($this->manager)->get('/pos/settings/appearance')->assertSee('Save as shop default');
        $this->post('/pos/settings/appearance/shop', self::SHOP)->assertSessionHas('message');
        $this->assertSame((int) $this->manager->id, (int) DB::table('ra_shop_appearance')->value('updated_by'));
        $this->actingAs($this->owner)->post('/pos/settings/appearance/editors', ['editors' => []]);
        $this->actingAs($this->manager)->post('/pos/settings/appearance/shop', self::MINE)->assertForbidden();
        // The rival owner's shop default never touches this shop.
        $this->actingAs($this->rival)->post('/pos/settings/appearance/shop', self::MINE);
        $this->assertStringContainsString('#a3245a', $this->cssSeenBy($this->cashier));
    }

    public function test_invalid_colour_and_poor_contrast_are_refused(): void
    {
        $bad = self::MINE;
        $bad['colours']['accent'] = 'blue;}body{display:none';
        $this->actingAs($this->cashier)->post('/pos/settings/appearance/mine', $bad)->assertSessionHasErrors('colours.accent');
        $low = self::MINE;
        $low['colours']['text'] = '#c8c8c8';
        $this->post('/pos/settings/appearance/mine', $low)->assertSessionHasErrors('colours.text');
        $font = self::MINE;
        $font['font'] = 'comic-sans';
        $this->post('/pos/settings/appearance/mine', $font)->assertSessionHasErrors('font');
        $this->assertSame(0, DB::table('ra_user_appearance')->count());
        // Short hex is accepted and expanded; auto text mode picks a readable colour.
        $auto = self::MINE;
        $auto['colours']['accent'] = '#0a6';
        $auto['colours']['text'] = '#c8c8c8';
        $auto['text_mode'] = 'auto';
        $this->post('/pos/settings/appearance/mine', $auto)->assertSessionHasNoErrors();
        $look = RaAppearance::userLook($this->cashier);
        $this->assertSame('#00aa66', $look['colours']['accent']);
        $this->assertGreaterThanOrEqual(4.5, RaAppearance::contrast($look['colours']['text'], '#ffffff'));
        $this->assertGreaterThanOrEqual(4.5, RaAppearance::contrast($look['colours']['text'], $look['colours']['page']));
    }

    public function test_every_preset_meets_contrast_and_derived_colours_stay_readable(): void
    {
        foreach (RaAppearance::PRESETS as $key => [$name, $set]) {
            [$look, $errors] = RaAppearance::normalise(['colours' => $set, 'text_mode' => 'manual', 'font' => 'default']);
            $this->assertSame([], $errors, $key);
            $css = RaAppearance::css($look);
            preg_match('/--brand:(#[0-9a-f]{6})/', $css, $m);
            if ($key !== 'classic') $this->assertGreaterThanOrEqual(4.5, RaAppearance::contrast($m[1], '#ffffff'), "$key links");
        }
        // A pale accent still gives readable button text and darker links.
        [$look] = RaAppearance::normalise(['colours' => ['accent' => '#ffd43b'] + self::MINE['colours'], 'text_mode' => 'manual', 'font' => 'default']);
        $css = RaAppearance::css($look);
        $this->assertStringContainsString('color:#1b2430', $css); // dark text on the yellow button
        preg_match('/--brand:(#[0-9a-f]{6})/', $css, $m);
        $this->assertGreaterThanOrEqual(4.5, RaAppearance::contrast($m[1], '#ffffff'));
    }

    public function test_tampered_stored_values_fall_back_safely(): void
    {
        DB::table('ra_user_appearance')->insert(['user_id' => $this->cashier->id, 'ra_shop_id' => $this->shop, 'font' => '"><script>',
            'colours' => json_encode(['accent' => 'red;}</style><script>', 'heading' => '#3a0f22']), 'created_at' => now(), 'updated_at' => now()]);
        $css = $this->cssSeenBy($this->cashier);
        $this->assertStringNotContainsString('<', $css);
        $this->assertStringContainsString('#2583eb', $css); // accent fell back to the standard colour
        $this->assertStringContainsString('#3a0f22', $css);
    }

    public function test_match_my_logo_suggests_a_readable_palette_without_saving(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->getJson('/pos/settings/appearance/match-logo')->assertNotFound()->assertJsonPath('message', fn ($m) => str_contains($m, 'No readable logo'));
        $img = imagecreatetruecolor(120, 60);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledrectangle($img, 10, 10, 110, 50, imagecolorallocate($img, 230, 40, 40));
        ob_start(); imagepng($img); $png = ob_get_clean();
        $path = $this->shop.'/logo-abcdefghijklmnop.png';
        Storage::disk('local')->put('website-media/'.$path, $png);
        DB::table('ra_shops')->where('id', $this->shop)->update(['logo_path' => $path]);
        $r = $this->getJson('/pos/settings/appearance/match-logo')->assertOk();
        $look = $r->json('look');
        [$red, $green, $blue] = sscanf($look['colours']['accent'], '#%02x%02x%02x');
        $this->assertTrue($red > $green + 60 && $red > $blue + 60, 'accent should be red, got '.$look['colours']['accent']);
        $this->assertSame([], RaAppearance::contrastErrors($look));
        $this->assertSame(0, DB::table('ra_shop_appearance')->count() + DB::table('ra_user_appearance')->count());
        // A path that does not match the stored-logo pattern is never read.
        DB::table('ra_shops')->where('id', $this->shop)->update(['logo_path' => '../../.env']);
        $this->getJson('/pos/settings/appearance/match-logo')->assertNotFound();
    }

    public function test_pilot_list_limits_appearance_to_named_shops(): void
    {
        DB::table('ra_shop_appearance')->insert(['ra_shop_id' => $this->other, 'colours' => json_encode(self::MINE['colours']), 'font' => 'default', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/settings/appearance/shop', self::SHOP);
        config(['ra_appearance.shops' => [$this->shop]]);
        $this->assertStringContainsString('#a3245a', $this->cssSeenBy($this->cashier));
        $this->assertSame('', $this->cssSeenBy($this->rival)); // stored look ignored outside the pilot
        $this->actingAs($this->rival)->get('/pos/settings/appearance')->assertNotFound();
        $this->post('/pos/settings/appearance/mine', self::MINE)->assertNotFound();
        $this->actingAs($this->cashier)->get('/pos/settings/appearance')->assertOk();
        config(['ra_appearance.shops' => []]);
        $this->assertStringContainsString('#1f7a4d', $this->cssSeenBy($this->rival));
    }

    public function test_platform_and_inactive_accounts_are_refused(): void
    {
        $admin = User::query()->forceCreate(['name' => 'Platform', 'email' => 'admin@look.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'super_admin', 'ra_status' => 'active', 'ra_shop_id' => null]);
        $this->actingAs($admin)->get('/pos/settings/appearance')->assertForbidden();
        DB::table('users')->where('id', $this->cashier2->id)->update(['ra_status' => 'suspended']);
        $this->actingAs($this->cashier2->fresh())->post('/pos/settings/appearance/mine', self::MINE)->assertForbidden();
        DB::table('ra_shops')->where('id', $this->other)->update(['status' => 'pending']);
        $this->actingAs($this->rival->fresh())->get('/pos/settings/appearance')->assertForbidden();
    }
}
