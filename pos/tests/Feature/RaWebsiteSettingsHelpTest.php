<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaWebsiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Website settings: stars, ? help, the WhatsApp link from a number, and email chips on Site settings and Branches. */
class RaWebsiteSettingsHelpTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $shop = RaShop::create(['name' => 'Help Shop', 'slug' => 'help-shop', 'contact_email' => 'help@example.test', 'status' => 'approved']);
        $b = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'High Street', 'is_active' => true]);
        DB::table('ra_shops')->where('id', $shop->id)->update(['main_branch_id' => $b->id]);

        return User::forceCreate(['name' => 'Owner', 'email' => 'help-owner@example.test', 'password' => bcrypt('x'), 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    public function test_the_link_is_made_from_the_number_as_people_write_it(): void
    {
        foreach (['07700 900123' => '447700900123', '+44 (0)7700 900123' => '447700900123', '0044 7700 900123' => '447700900123', '447700900123' => '447700900123', '+92 300 1234567' => '923001234567'] as $typed => $made) {
            $this->assertSame('https://wa.me/'.$made, RaWebsiteSettings::whatsappLink((string) $typed), (string) $typed);
        }
        $this->assertNull(RaWebsiteSettings::whatsappLink(' '));
        foreach (['123', 'call me', '07700 900123 x', '+0'] as $bad) {
            try { RaWebsiteSettings::whatsappLink($bad); $this->fail($bad); } catch (ValidationException $e) { $this->assertArrayHasKey('whatsapp_number', $e->errors()); }
        }
        $this->assertSame('+447700900123', RaWebsiteSettings::whatsappNumber('https://api.whatsapp.com/send?phone=447700900123'));
        $this->assertSame('', RaWebsiteSettings::whatsappNumber('https://wa.me/message/ABC123'));
    }

    public function test_site_settings_save_a_number_and_keep_a_special_link(): void
    {
        $u = $this->owner(); $link = fn () => DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('whatsapp_url');
        $save = fn (array $in) => $this->actingAs($u)->post('/pos/website/settings/site', $in + ['name' => 'Help Shop']);
        $save(['whatsapp_number' => '07700 900123', 'recipients' => "one@example.test\ntwo@example.test"])->assertSessionHasNoErrors();
        $this->assertSame('https://wa.me/447700900123', $link());
        $page = $this->actingAs($u)->get('/pos/website/settings/site')->assertOk()->assertSee('value="+447700900123"', false)->assertSee('data-email-chips="10"', false)
            ->assertSee('will appear on your website and mobile apps')->assertSee("one@example.test\ntwo@example.test", false);
        $this->assertGreaterThan(12, substr_count($page->getContent(), 'class="ws-pop"'));
        $this->assertSame(1, substr_count($page->getContent(), 'title="Compulsory"')); // the business name only: the website address is optional
        $save(['whatsapp_number' => 'nope'])->assertSessionHasErrors('whatsapp_number');
        $this->assertSame('https://wa.me/447700900123', $link());
        $save(['whatsapp_number' => ''])->assertSessionHasNoErrors();
        $this->assertNull($link());
        // A link without a number stays when the box is left empty, until it is ticked away.
        DB::table('ra_shops')->where('id', $u->ra_shop_id)->update(['whatsapp_url' => 'https://wa.me/message/ABC123']);
        $save(['whatsapp_number' => ''])->assertSessionHasNoErrors();
        $this->assertSame('https://wa.me/message/ABC123', $link());
        $save(['whatsapp_number' => '', 'remove_whatsapp' => 1])->assertSessionHasNoErrors();
        $this->assertNull($link());
    }

    public function test_a_branch_has_the_same_help(): void
    {
        $u = $this->owner(); $b = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->value('id');
        foreach (['/pos/website/settings/branches/'.$b, '/pos/website/settings/branches/new'] as $at) {
            $page = $this->actingAs($u)->get($at)->assertOk()->assertSee('in front of the subway station')->assertSee('data-email-chips="10"', false);
            $this->assertSame(1, substr_count($page->getContent(), 'title="Compulsory"'));
        }
    }

    public function test_the_terms_give_35_days_for_a_price_rise_and_30_to_cancel(): void
    {
        $this->get(route('ra.legal.terms'))->assertOk()->assertSee('at least 35 days’ notice of a price rise', false)->assertSee('cancelling needs 30 days’ notice', false)->assertSee('Last updated 27 December 2026');
    }
}
