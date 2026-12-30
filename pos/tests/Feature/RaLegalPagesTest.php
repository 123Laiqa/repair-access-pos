<?php

namespace Tests\Feature;

use App\Http\Middleware\RaPortalBoundary;
use App\Models\User;
use App\Services\RaCompanyDetails;
use App\Support\RaPortalHosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * Terms of service and Privacy policy (owner's request, 17 Dec 2026): full wording in the POS, company details left for
 * the owner to fill in from Super Admin, and the trial terms quoted from the same settings the sign-up form uses.
 * Synthetic data and example.test host names only.
 */
class RaLegalPagesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::query()->forceCreate(['name' => ucfirst($role), 'email' => $role.'-'.Str::random(6).'@example.test',
            'password' => bcrypt('x-synthetic'), 'ra_role' => $role, 'ra_status' => 'active']);
    }

    public function test_terms_show_the_approved_trial_schedule_and_placeholders_until_details_are_filled(): void
    {
        $page = $this->get('/terms')->assertOk()->assertSee('Terms of service');
        $page->assertSee('The first 30 days are free.', false)
            ->assertSee('Cancel within the first 7 days and you pay nothing.', false)
            ->assertSee('on day 8 we collect £20 as an advance payment for your first paid period, days 31 to 60', false)
            ->assertSee('Cancel before your trial ends and we refund that advance payment in full.', false)
            ->assertSee('We collect each payment 10 days before the period it pays for starts', false)
            ->assertSee('cancelling needs 30 days’ notice', false)
            ->assertSee('All website themes are currently standard themes', false)
            ->assertSee('To be added')
            ->assertDontSee('[Company');
    }

    public function test_privacy_policy_is_public_and_links_back_to_the_processing_terms(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('How we handle your data')
            ->assertSee(route('ra.legal.terms').'#processing', false)
            ->assertSee('ico.org.uk')
            ->assertSee('To be added');
    }

    public function test_super_admin_fills_in_the_company_details_and_both_pages_show_them(): void
    {
        $this->actingAs($this->user('super_admin'))->get('/admin/company-details')->assertOk()->assertSee('Company legal name');
        $this->post('/admin/company-details', [
            'legal_name' => 'Example Repairs Ltd', 'registered_address' => "1 Sample Street\nTesttown TE1 1ST",
            'company_number' => '01234567', 'ico_number' => 'ZA000000', 'contact_email' => 'hello@example.test', 'contact_phone' => '01234 567890',
            'sales_site_host' => 'https://www.example.test/',
        ])->assertRedirect(route('ra.admin.company'));

        $row = DB::table('ra_company_details')->first();
        $this->assertSame('www.example.test', $row->sales_site_host);
        $this->assertTrue(RaCompanyDetails::complete());

        foreach (['/terms', '/privacy'] as $path) {
            $this->get($path)->assertOk()->assertSee('Example Repairs Ltd')->assertSee('1 Sample Street')
                ->assertSee('01234567 (registered in England and Wales)')->assertSee('ZA000000')
                ->assertSee('mailto:hello@example.test', false)->assertSee('tel:01234567890', false)->assertDontSee('To be added');
        }

        // No ICO number or phone yet: those rows go, and no placeholder is left on either page.
        $this->post('/admin/company-details', ['legal_name' => 'Example Repairs Ltd', 'registered_address' => '1 Sample Street', 'company_number' => '01234567', 'contact_email' => 'hello@example.test'])->assertRedirect();
        config(['ra_mobile_staff.privacy_section' => true]);
        foreach (['/terms', '/privacy'] as $path) $this->get($path)->assertOk()->assertDontSee('To be added')->assertDontSee('ICO registration')->assertDontSee('<dt>Phone</dt>', false)->assertSee('Last updated '.($path === '/terms' ? '27' : '30').' December 2026');
        $this->get('/privacy')->assertSee('Repair Access is provided by Example Repairs Ltd.')->assertSee('website, username and email address of a sign-in')->assertSee('Google, when you talk to Eva on the POS website, so')->assertSeeInOrder(['<b>Camera:</b>', '<b>Barcode reader:</b> on Android it is made by Google. It sends Google technical details about the phone and how the reader is working, but not what the camera sees.', '<b>Microphone:</b> the app does not use it.', '<b>Bluetooth and location:</b> the app does not use them. We do not track where you are.', 'The app has no advertising.', 'Eva and the microphone on the POS website', 'Eva, the AI assistant, is on the POS website and not in the phone app.', 'Google also gets what Eva needs', 'What we keep.', 'Video maker.</b> If your shop films a clip'], false);
        config(['ra_mobile_staff.privacy_section' => false]);
        $this->get('/privacy')->assertDontSee('Our phone app')->assertSee('Talking to Eva')->assertSee('Eva and the microphone on the POS website')->assertSee('Pictures of sellers and their ID: two years')->assertSee('typed chats have no set end date')->assertDontSee('up to 12 months');

        // Saving again with empty fields clears them, back to the placeholder.
        $this->post('/admin/company-details', ['legal_name' => 'Example Repairs Ltd'])->assertRedirect();
        $this->get('/terms')->assertSee('Example Repairs Ltd')->assertSee('To be added');
        $this->assertSame(1, DB::table('ra_company_details')->count());
    }

    public function test_only_an_active_super_admin_can_change_the_details(): void
    {
        $this->actingAs($this->user('owner'))->get('/admin/company-details')->assertForbidden();
        $this->post('/admin/company-details', ['legal_name' => 'Someone Else Ltd'])->assertForbidden();
        $this->assertSame(0, DB::table('ra_company_details')->count());
    }

    public function test_bad_values_are_refused(): void
    {
        $this->actingAs($this->user('super_admin'));
        $this->from('/admin/company-details')->post('/admin/company-details', ['sales_site_host' => 'not a host'])
            ->assertRedirect('/admin/company-details')->assertSessionHasErrors('sales_site_host');
        $this->post('/admin/company-details', ['contact_email' => 'nope'])->assertSessionHasErrors('contact_email');
        $this->post('/admin/company-details', ['company_number' => '<b>1</b>'])->assertSessionHasErrors('company_number');
        $this->assertSame(0, DB::table('ra_company_details')->count());
    }

    public function test_sales_website_address_from_super_admin_fixes_the_sign_up_page_links(): void
    {
        config(['ra_trial.enabled' => true, 'ra_portals.public_site_host' => '']);
        $this->assertNull(RaPortalHosts::salesSiteBase());

        RaCompanyDetails::save(['sales_site_host' => 'sales.example.test'], 1);
        $this->assertSame('https://sales.example.test', RaPortalHosts::salesSiteBase());

        $this->get('/start-trial')->assertOk()
            ->assertSee('href="https://sales.example.test/features"', false)
            ->assertSee('href="https://sales.example.test/pricing"', false)
            ->assertSee('href="https://sales.example.test/demo"', false)
            ->assertSee('href="'.route('ra.legal.terms').'"', false)
            ->assertSee('id="terms-link"', false)->assertSee('id="privacy-link"', false);

        // The server setting still wins when it is set.
        config(['ra_portals.public_site_host' => 'env.example.test']);
        $this->assertSame('https://env.example.test', RaPortalHosts::salesSiteBase());
    }

    public function test_both_portal_addresses_serve_the_legal_pages(): void
    {
        config(['ra_portals.enabled' => true, 'ra_portals.staff_host' => 'staff.example.test', 'ra_portals.operator_host' => 'operator.example.test']);
        foreach (['staff.example.test', 'operator.example.test'] as $host) {
            $this->assertTrue($this->served($host, '/terms'), $host);
            $this->assertTrue($this->served($host, '/privacy'), $host);
        }
        $this->assertFalse($this->served('elsewhere.example.test', '/terms'));
    }

    private function served(string $host, string $path): bool
    {
        $served = false;
        try {
            app(RaPortalBoundary::class)->handle(Request::create('https://'.$host.$path), function () use (&$served) {
                $served = true;

                return response('ok');
            });
        } catch (HttpExceptionInterface) {
            return false;
        }

        return $served;
    }

    /** Draft words about recording who has a login at each shop (owner, 31 Dec 2026): off until he has read them. */
    public function test_the_words_about_logins_and_access_levels_stay_off_until_switched_on(): void
    {
        $words = ['/terms' => 'We record who has a login at your shop', '/privacy' => 'Who has a login at each shop'];
        foreach ($words as $page => $w) { $this->get($page)->assertOk()->assertDontSee($w); $this->get("$page?draft=1")->assertOk()->assertDontSee($w)->assertDontSee('solicitor'); }
        $this->actingAs($this->user('owner'))->get('/terms?draft=1')->assertDontSee($words['/terms']);
        $this->actingAs($this->user('super_admin'));
        foreach ($words as $page => $w) { $this->get("$page?draft=1")->assertOk()->assertSee($w)->assertSee('A solicitor should check them')->assertSee('<mark>', false); $this->get($page)->assertDontSee($w); }
        config(['ra_legal.support_access' => true, 'ra_legal.support_access_updated' => '2027-01-15']);
        foreach ($words as $page => $w) $this->get("$page?draft=1")->assertOk()->assertSee($w)->assertSee('Last updated 15 January 2027')->assertDontSee('solicitor')->assertDontSee('<mark>', false);
    }
}
