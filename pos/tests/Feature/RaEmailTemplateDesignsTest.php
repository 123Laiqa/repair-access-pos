<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\Email\RaEmailDesigns;
use App\Services\RaEmailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Email Management > Templates in the four customer email designs, with a full-page View (owner, 21 Dec call).
 * Behind RA_EMAIL_TEMPLATE_DESIGNS (previews) and RA_EMAIL_TEMPLATE_DESIGNS_SENDING (real sends). Synthetic data only.
 */
class RaEmailTemplateDesignsTest extends TestCase
{
    use RefreshDatabase;

    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_business_email.enabled' => true, 'ra_business_email.management_enabled' => true, 'ra_business_email.provisioning_enabled' => false,
            'mail.default' => 'array']);
        foreach (['a' => 'Alpha Phones', 'b' => 'Beta Mobiles'] as $k => $name) {
            $shop = RaShop::create(['name' => $name, 'slug' => $k.'-shop', 'contact_email' => $k.'@example.test', 'status' => 'approved']);
            $mk = fn ($role, $who) => User::create(['name' => "$name $who", 'email' => "$k-$who@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
            $this->s[$k] = ['shop' => (int) $shop->id, 'owner' => $mk('owner', 'owner'), 'manager' => $mk('manager', 'manager'), 'cashier' => $mk('cashier', 'cashier')];
        }
    }

    private function frame(User $u, string $q)
    {
        return $this->actingAs($u)->get('/pos/email/templates/preview/frame?'.$q);
    }

    public function test_switch_off_keeps_the_templates_page_and_emails_as_before(): void
    {
        $m = $this->s['a']['manager'];
        $page = $this->actingAs($m)->get('/pos/email/templates')->assertOk();
        $page->assertDontSee('data-template-view', false)->assertDontSee('data-template-design', false)->assertDontSee('data-template-viewer', false);
        // The plain layout: no design shell.
        $this->frame($m, 'ref=platform:booking_confirmation&design=bold')->assertOk()->assertDontSee('Powered by Repair Access POS')->assertSee('Sam Taylor');
        $this->actingAs($m)->post('/pos/email/templates/design', ['design' => 'modern'])->assertNotFound();
        $this->assertSame(0, DB::table('ra_shop_email_settings')->count());
    }

    public function test_every_template_shows_in_all_four_designs_with_the_shop_details(): void
    {
        config(['ra_email_designs.library' => true]);
        $m = $this->s['a']['manager'];
        $lib = app(RaEmailTemplates::class);
        foreach ($lib->list($this->s['a']['shop']) as $t) {
            foreach (array_keys(RaEmailDesigns::DESIGNS) as $d) {
                $html = $this->frame($m, http_build_query(['ref' => $t['ref'], 'design' => $d]))->assertOk()->assertHeader('Content-Security-Policy')->getContent();
                $this->assertStringContainsString('Alpha Phones', $html, "$d/{$t['ref']}");
                $this->assertStringContainsString('Powered by Repair Access POS', $html, "$d/{$t['ref']} footer");
                $this->assertStringContainsString(RaEmailDesigns::brandColor($this->s['a']['shop']), $html, "$d/{$t['ref']} colour");
                $this->assertStringNotContainsString('{{', $html, "$d/{$t['ref']} unrendered");
                $this->assertStringNotContainsString('Beta Mobiles', $html);
            }
        }
        // The designs differ: Minimal has its serif heading, Modern its dark footer, Bold its black badge style.
        $this->frame($m, 'ref=platform:booking_confirmation&design=minimal')->assertSee("Georgia,'Times New Roman',serif", false);
        $this->frame($m, 'ref=platform:booking_confirmation&design=modern')->assertSee('background:#18181B', false);
        // Heading is the email's subject; the body keeps the sample details.
        $this->frame($m, 'ref=platform:booking_confirmation&design=classic')->assertSee('<h1', false)->assertSee('Sam Taylor');
    }

    public function test_values_and_bodies_stay_escaped_inside_the_designs(): void
    {
        config(['ra_email_designs.library' => true, 'ra_email_designs.library_sending' => true]);
        $t = ['subject' => 'Hi {{customer_name}}', 'body_html' => '<p>Hello {{customer_name}}</p><script>alert(1)</script><p><a href="javascript:alert(1)">x</a></p>'];
        $out = RaEmailTemplates::render($t, ['customer_name' => '<b onmouseover=x>Sam</b>'], 'blank', '', $this->s['a']['shop']);
        $this->assertStringNotContainsString('<script', $out['html']);
        $this->assertStringNotContainsString('javascript:', $out['html']);
        $this->assertStringNotContainsString('<b onmouseover', $out['html']);
        $this->assertStringContainsString('&lt;b onmouseover=x&gt;Sam&lt;/b&gt;', $out['html']);
        DB::table('ra_shops')->where('id', $this->s['a']['shop'])->update(['name' => 'Alpha <i>Phones</i>']);
        $out = RaEmailTemplates::render($t, ['customer_name' => 'Sam'], 'blank', '', $this->s['a']['shop']);
        $this->assertStringNotContainsString('<i>Phones</i>', $out['html']);
    }

    public function test_managers_save_the_design_owners_and_managers_only_and_per_shop(): void
    {
        config(['ra_email_designs.library' => true]);
        [$a, $b] = [$this->s['a']['shop'], $this->s['b']['shop']];
        $this->actingAs($this->s['a']['cashier'])->get('/pos/email/templates')->assertForbidden();
        $this->actingAs($this->s['a']['cashier'])->post('/pos/email/templates/design', ['design' => 'bold'])->assertForbidden();

        $page = $this->actingAs($this->s['a']['manager'])->get('/pos/email/templates')->assertOk();
        $page->assertSee('data-template-design', false)->assertSee('data-template-view', false)->assertSee('data-template-viewer', false)->assertSee('>View</button>', false);
        // Looking at another design changes nothing until it is chosen.
        $this->actingAs($this->s['a']['manager'])->get('/pos/email/templates?design=bold')->assertOk()->assertSee('Use Bold for my templates');
        $this->assertSame('classic', RaEmailDesigns::librarySetting($a)['design']);

        $this->actingAs($this->s['a']['manager'])->post('/pos/email/templates/design', ['design' => 'bold'])->assertRedirect();
        $this->assertSame('bold', RaEmailDesigns::librarySetting($a)['design']);
        $this->assertSame('classic', RaEmailDesigns::librarySetting($b)['design']);
        $this->actingAs($this->s['a']['manager'])->post('/pos/email/templates/design', ['design' => 'neon'])->assertSessionHasErrors('design');
        $this->assertSame('bold', RaEmailDesigns::librarySetting($a)['design']);
        // The saved design is what the frame shows without ?design=, and an unknown ?design= falls back to it.
        $this->frame($this->s['a']['manager'], 'ref=platform:booking_confirmation')->assertSee('font-weight:900', false);
        $this->frame($this->s['a']['manager'], 'ref=platform:booking_confirmation&design=neon')->assertSee('font-weight:900', false);
        // The 30 customer email settings are untouched.
        $this->assertCount(30, RaEmailDesigns::settings($a));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('ra_shop_id', $a)->where('action', 'email_designs.library_saved')->count());
    }

    public function test_a_design_super_admin_switched_off_falls_back_to_classic(): void
    {
        config(['ra_email_designs.library' => true]);
        $a = $this->s['a']['shop'];
        RaEmailDesigns::saveLibrary($a, (int) $this->s['a']['owner']->id, 'modern');
        DB::table('ra_email_design_blocks')->insert(['design' => 'modern', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('classic', RaEmailDesigns::librarySetting($a)['design']);
        $this->frame($this->s['a']['manager'], 'ref=platform:booking_confirmation&design=modern')->assertOk()->assertDontSee('background:#18181B', false);
    }

    public function test_real_sends_use_the_design_only_with_the_sending_switch(): void
    {
        $t = ['subject' => 'Thanks {{customer_name}}', 'body_html' => '<p>Hello {{customer_name}}</p>'];
        $a = $this->s['a']['shop'];
        config(['ra_email_designs.library' => true]);
        $this->assertStringNotContainsString('Powered by Repair Access POS', RaEmailTemplates::render($t, ['customer_name' => 'Sam'], 'blank', '', $a)['html']);
        $this->assertStringContainsString('Powered by Repair Access POS', RaEmailTemplates::render($t, ['customer_name' => 'Sam'], 'blank', '', $a, null, true)['html']);
        config(['ra_email_designs.library_sending' => true]);
        $out = RaEmailTemplates::render($t, ['customer_name' => 'Sam'], 'blank', '', $a);
        $this->assertStringContainsString('Powered by Repair Access POS', $out['html']);
        $this->assertSame('Thanks Sam', $out['subject']);
        $this->assertSame('Hello Sam', $out['text']);
        // Without a shop (older callers) the plain layout stays.
        $this->assertStringNotContainsString('Powered by Repair Access POS', RaEmailTemplates::render($t, ['customer_name' => 'Sam'])['html']);
    }

    public function test_customer_emails_page_is_linked_for_owners_when_switched_on(): void
    {
        $this->actingAs($this->s['a']['owner'])->get('/pos/email/templates')->assertOk()->assertDontSee('/pos/settings/customer-emails', false);
        config(['ra_email_designs.enabled' => true]);
        $this->actingAs($this->s['a']['owner'])->get('/pos/email/templates')->assertOk()->assertSee('/pos/settings/customer-emails', false);
        $this->actingAs($this->s['a']['manager'])->get('/pos/email/templates')->assertOk()->assertDontSee('/pos/settings/customer-emails', false);
        // Design thumbnails on the edit page are frames of the HTML preview, not broken images.
        $this->actingAs($this->s['a']['owner'])->get('/pos/settings/customer-emails/quote_ready')->assertOk()
            ->assertSee('class="ed-thumb"', false)->assertDontSee('&thumb=1', false);
    }

    public function test_the_release_check_renders_every_shop_and_saves_nothing(): void
    {
        $this->artisan('ra:email-template-designs-check')->expectsOutputToContain('CHECK=not run')->assertSuccessful();
        config(['ra_email_designs.library' => true]);
        $this->artisan('ra:email-template-designs-check')->expectsOutputToContain('0 failed')->expectsOutputToContain('CHECK=ok')->assertSuccessful();
        $this->assertSame(0, DB::table('ra_shop_email_settings')->count());
    }
}
