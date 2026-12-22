<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 18 Dec 2026: Website Management as a few steps the shop follows, skipping optional ones. */
class RaWebsiteSetupStepsTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $name): array
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => strtolower(str_replace(' ', '-', $name)), 'contact_email' => strtolower($name[0]).'@example.test',
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => $role.'@'.$shop.'.setup.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        return [$shop, $mk('owner'), $mk('manager')];
    }

    public function test_steps_in_order_with_optional_skip_and_all_settings_still_reachable(): void
    {
        [$shop, $owner, $manager] = $this->shop('Sample Phones');
        $page = $this->actingAs($owner)->get('/pos/website-management')->assertOk()->assertSee('Set up your website')->assertSee('0 of', false);
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'data-step="payments"'), strpos($html, 'data-step="details"'));
        $this->assertStringContainsString('data-step="details" data-state="current"', $html);
        $this->assertStringContainsString('Newsletter subscribers', $html);
        $this->actingAs($owner)->get('/pos/website-management?view=all')->assertOk()->assertSee('Site settings')->assertSee('Step-by-step setup');

        $this->actingAs($owner)->post('/pos/website-management/steps/details', ['action' => 'done'])->assertRedirect();
        $this->actingAs($owner)->post('/pos/website-management/steps/extras', ['action' => 'skip'])->assertRedirect();
        $this->actingAs($owner)->post('/pos/website-management/steps/payments', ['action' => 'skip'])->assertStatus(422);   // needed, cannot skip
        $html = $this->actingAs($owner)->get('/pos/website-management')->assertSee('2 of', false)->getContent();
        $this->assertStringContainsString('data-step="branches" data-state="current"', $html);
        $this->assertStringContainsString('data-step="extras" data-state="skipped"', $html);
        $this->actingAs($owner)->post('/pos/website-management/steps/extras', ['action' => 'reopen']);
        $this->assertSame(['details' => 'done'], DB::table('ra_website_setup_steps')->where('ra_shop_id', $shop)->pluck('status', 'step')->all());
        $this->assertSame(3, DB::table('ra_audit_logs')->where('action', 'website.setup_step')->count());

        // Another shop's progress is separate; staff other than the owner cannot see or change it.
        [$other, $otherOwner] = $this->shop('Other Mobiles');
        $this->assertStringContainsString('data-step="details" data-state="current"', $this->actingAs($otherOwner)->get('/pos/website-management')->getContent());
        $this->actingAs($manager)->post('/pos/website-management/steps/branches', ['action' => 'done'])->assertForbidden();
        $this->actingAs($owner)->post('/pos/website-management/steps/unknown', ['action' => 'done'])->assertNotFound();
    }

    public function test_choosing_a_theme_is_the_first_step(): void
    {
        config(['ra_storefront_themes.enabled' => true]);
        [$shop, $owner] = $this->shop('Sample Phones');
        $this->assertSame(['design', 'details', 'branches'], array_slice(array_column(\App\Services\RaWebsiteSetup::steps($shop), 'key'), 0, 3));
        $html = $this->actingAs($owner)->get('/pos/website-management')->assertOk()->assertSee('Choose your theme')->getContent();
        $this->assertStringContainsString('data-step="design" data-state="current"', $html);
        $this->actingAs($owner)->post('/pos/website-management/steps/design', ['action' => 'skip'])->assertRedirect();
        $this->assertStringContainsString('data-step="details" data-state="current"', $this->actingAs($owner)->get('/pos/website-management')->getContent());
    }

    public function test_a_saved_domain_counts_as_done_and_finishing_every_step_shows_complete(): void
    {
        [$shop, $owner] = $this->shop('Sample Phones');
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $shop, 'domain' => 'sample-phones.test', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->get('/pos/website-management')->assertSee('Done (found automatically)');
        foreach (\App\Services\RaWebsiteSetup::steps($shop) as $s) if ($s['status'] === null) $this->actingAs($owner)->post('/pos/website-management/steps/'.$s['key'], ['action' => $s['optional'] ? 'skip' : 'done']);
        $this->actingAs($owner)->get('/pos/website-management')->assertSee('data-setup-complete', false);
    }

    public function test_switched_off_shows_the_earlier_page(): void
    {
        [, $owner] = $this->shop('Sample Phones');
        config(['ra_website_setup.enabled' => false]);
        $this->actingAs($owner)->get('/pos/website-management')->assertOk()->assertSee('Site settings')->assertDontSee('Set up your website')->assertDontSee('Step-by-step setup');
        $this->actingAs($owner)->post('/pos/website-management/steps/details', ['action' => 'done'])->assertNotFound();
    }
}
