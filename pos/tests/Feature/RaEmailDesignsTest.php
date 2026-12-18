<?php

namespace Tests\Feature;

use App\Services\Email\RaEmailDesigns as E;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Customer email designs: 30 emails x 4 designs, colour per email, live preview, test send. Synthetic data only. */
class RaEmailDesignsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private User $owner; private User $manager; private User $otherOwner; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $mk = fn ($n) => DB::table('ra_shops')->insertGetId(['name' => $n, 'slug' => \Illuminate\Support\Str::slug($n), 'contact_email' => \Illuminate\Support\Str::slug($n).'@example.test', 'phone' => '01282 000 000', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->shop = $mk('Sample Email Shop'); $this->other = $mk('Other Sample Shop');
        $u = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $e, 'password' => bcrypt('synthetic-'.$e), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->owner = $u($this->shop, 'owner', 'owner@example.test');
        $this->manager = $u($this->shop, 'manager', 'manager@example.test');
        $this->otherOwner = $u($this->other, 'owner', 'other@example.test');
        $this->admin = $u(null, 'super_admin', 'admin@example.test');
    }

    public function test_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/settings/customer-emails')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/settings/customer-emails/quote_ready/preview')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/email-designs')->assertNotFound();
    }

    public function test_all_120_designs_compile_with_sample_data_and_keep_the_shop_details(): void
    {
        config(['ra_email_designs.enabled' => true]);
        $this->assertCount(30, E::templates());
        foreach (array_keys(E::templates()) as $key) {
            foreach (array_keys(E::DESIGNS) as $design) {
                $out = E::render($this->shop, $key, [], $design, '#0F766E', true);
                $this->assertStringContainsString('Sample Email Shop', $out['html'], "$design/$key");
                $this->assertStringContainsString('#0F766E', $out['html'], "$design/$key colour");
                $this->assertStringNotContainsString('{{', $out['html'], "$design/$key unrendered");
                $this->assertNotSame('', $out['subject']);
                if (E::templates()[$key]['marketing']) $this->assertStringContainsStringIgnoringCase('unsubscribe', $out['html'], "$design/$key unsubscribe");
            }
        }
    }

    public function test_layout_survives_long_details_and_any_colour(): void
    {
        config(['ra_email_designs.enabled' => true]);
        DB::table('ra_shops')->where('id', $this->shop)->update(['name' => str_repeat('Very Long Sample Repair Shop Name ', 4)]);
        $long = ['shop_address' => str_repeat('Unit 5, Long Sample Industrial Estate, ', 4).'Burnley BB11 1AA',
            'shop_phones' => [['label' => 'Shop', 'number' => '01282 000 000', 'tel' => '+441282000000'], ['label' => 'Mobile', 'number' => '07700 900000', 'tel' => '+447700900000'], ['label' => 'Trade', 'number' => '01282 000 001', 'tel' => '+441282000001']]];
        foreach (['#FACC15', '#FFFFFF', '#000000', '#0F3D6E'] as $c) {
            $cols = E::colours($c);
            $this->assertContains($cols['brand_on_color'], ['#FFFFFF', '#111111']);
            foreach (array_keys(E::DESIGNS) as $d) {
                $html = E::render($this->shop, 'ready_for_collection', $long, $d, $c, true)['html'];
                $this->assertStringContainsString('07700 900000', $html);
                $this->assertStringContainsString($cols['brand_ink'], $html);
            }
        }
        $this->assertSame('#111111', E::colours('#FACC15')['brand_on_color'], 'yellow gets dark text');
        $this->assertSame('#FFFFFF', E::colours('#0F3D6E')['brand_on_color']);
        $this->assertSame([200, 20], E::fitLogo(1000, 100));
        $this->assertSame([52, 52], E::fitLogo(400, 400));
        $this->assertSame([26, 52], E::fitLogo(100, 200));
    }

    public function test_owner_picks_design_and_colour_with_preview_and_test_send(): void
    {
        config(['ra_email_designs.enabled' => true]);
        Mail::fake();
        $this->actingAs($this->manager)->get('/pos/settings/customer-emails')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/settings/customer-emails')->assertOk()->assertSee('Ready for collection')->assertSee('Newsletter')->assertSee('Marketing');
        $s = E::settings($this->shop);
        $this->assertSame(['classic', null, true], [$s['quote_ready']['design'], $s['quote_ready']['color'], $s['quote_ready']['enabled']]);
        $this->assertFalse($s['newsletter']['enabled'], 'marketing emails start off');

        $this->actingAs($this->owner)->get('/pos/settings/customer-emails/quote_ready')->assertOk()->assertSee('Classic')->assertSee('Bold')->assertSee('Send a test email to owner@example.test');
        $this->actingAs($this->owner)->get('/pos/settings/customer-emails/quote_ready/preview?design=bold&color=%23B42318')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee('#B42318', false)->assertSee('Sample Email Shop');
        $this->actingAs($this->owner)->get('/pos/settings/customer-emails/not_a_template')->assertNotFound();

        $this->actingAs($this->owner)->post('/pos/settings/customer-emails/quote_ready', ['design' => 'modern', 'color_mode' => 'custom', 'color' => '#0f766e', 'enabled' => 1])->assertRedirect();
        $this->actingAs($this->owner)->from('/pos/settings/customer-emails/quote_ready')->post('/pos/settings/customer-emails/quote_ready', ['design' => 'modern', 'color_mode' => 'custom', 'color' => 'red'])->assertSessionHasErrors('color');
        $this->actingAs($this->owner)->from('/pos/settings/customer-emails/quote_ready')->post('/pos/settings/customer-emails/quote_ready', ['design' => 'fancy', 'color_mode' => 'brand'])->assertSessionHasErrors('design');
        $this->assertSame(['modern', '#0F766E'], [E::setting($this->shop, 'quote_ready')['design'], E::setting($this->shop, 'quote_ready')['color']]);
        $this->assertSame('classic', E::setting($this->other, 'quote_ready')['design'], 'other shops unaffected');

        $this->actingAs($this->owner)->post('/pos/settings/customer-emails/quote_ready/test', ['design' => 'modern', 'color' => '#0F766E'])->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'owner@example.test'));
        $this->actingAs($this->owner)->post('/pos/settings/customer-emails/apply-all', ['design' => 'minimal', 'confirm' => 1])->assertRedirect();
        $s = E::settings($this->shop);
        $this->assertSame(['minimal', '#0F766E', 'minimal', false], [$s['quote_ready']['design'], $s['quote_ready']['color'], $s['newsletter']['design'], $s['newsletter']['enabled']]);
        $this->actingAs($this->owner)->post('/pos/settings/customer-emails/quote_ready/reset')->assertRedirect();
        $this->assertSame('classic', E::setting($this->shop, 'quote_ready')['design']);
        $this->actingAs($this->owner)->post('/pos/settings/customer-emails/reset-all', ['confirm' => 1])->assertRedirect();
        $this->assertSame(0, DB::table('ra_shop_email_settings')->where('ra_shop_id', $this->shop)->count());
    }

    public function test_shop_logo_is_scaled_into_the_box(): void
    {
        config(['ra_email_designs.enabled' => true]);
        Storage::fake('local');
        $img = imagecreatetruecolor(800, 100); ob_start(); imagepng($img); $png = ob_get_clean();
        Storage::disk('local')->put('website-media/'.$this->shop.'/logo-abcdefgh12345678.png', $png);
        DB::table('ra_shops')->where('id', $this->shop)->update(['logo_path' => $this->shop.'/logo-abcdefgh12345678.png']);
        $v = E::shopVars($this->shop);
        $this->assertSame([200, 25, false], [$v['logo_width'], $v['logo_height'], $v['show_shop_name_with_logo']]);
        $html = E::render($this->shop, 'welcome', [], 'classic', null, true)['html'];
        $this->assertStringContainsString('logo-abcdefgh12345678.png', $html);
    }

    public function test_super_admin_can_switch_a_design_off_and_emails_fall_back_to_classic(): void
    {
        config(['ra_email_designs.enabled' => true]);
        E::save($this->shop, $this->owner->id, 'welcome', 'bold', null, true);
        $this->actingAs($this->owner)->post('/admin/email-designs', ['design' => 'bold', 'off' => 1])->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/email-designs')->assertOk()->assertSee('Bold');
        $this->actingAs($this->admin)->post('/admin/email-designs', ['design' => 'classic', 'off' => 1])->assertSessionHasErrors('design');
        $this->actingAs($this->admin)->post('/admin/email-designs', ['design' => 'bold', 'off' => 1])->assertRedirect();
        $this->assertSame('classic', E::setting($this->shop, 'welcome')['design']);
        $this->actingAs($this->owner)->get('/pos/settings/customer-emails/welcome')->assertOk()->assertDontSee('value="bold"', false);
    }
}
