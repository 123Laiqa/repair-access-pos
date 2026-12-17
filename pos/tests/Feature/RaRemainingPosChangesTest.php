<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Dot's brief of 17 Dec 2026 "Remaining POS frontend and backend changes": items 6, 13, 14 and 19. Synthetic data only. */
class RaRemainingPosChangesTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Brief Shop', 'slug' => 'brief-shop', 'contact_email' => 'brief@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Brief Owner', 'email' => 'b-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'Brief Manager', 'email' => 'b-manager@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_appointment_settings_show_monday_to_sunday_hours_from_the_branch_schedule(): void
    {
        config(['ra_website_widget.appointments_enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/appointments')->assertOk()->assertSee('No weekly hours set for this branch yet');
        DB::table('ra_branches')->where('id', $this->branch->id)->update(['hours_structured' => true]);
        foreach (range(1, 6) as $d) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->branch->id, 'weekday' => $d, 'closed' => false,
            'opens' => '09:00', 'closes' => $d === 6 ? '16:00' : '17:30', 'created_at' => now(), 'updated_at' => now()]);
        $page = $this->actingAs($this->owner)->get('/pos/appointments')->assertOk()
            ->assertSeeInOrder(['Opening hours', 'Monday', '09:00 to 17:30', 'Saturday', '09:00 to 16:00', 'Sunday', 'Closed', 'Reminder emails'])
            ->assertSee(route('ra.website.settings.branches.edit', $this->branch->id), false);
        // Managers see the hours but the branch schedule stays the owner's to change.
        $this->actingAs($this->manager)->get('/pos/appointments')->assertOk()->assertSee('09:00 to 17:30')
            ->assertSee('The shop owner can change these hours.')->assertDontSee(route('ra.website.settings.branches.edit', $this->branch->id), false);
    }

    public function test_booking_widget_opens_from_the_website_management_hub(): void
    {
        config(['ra_website_widget.widget_enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/website-management')->assertOk()->assertSee('Website booking widget')
            ->assertSee(route('ra.website-widget'), false)->assertDontSee('<span class="nav-icon">⌘</span> Website booking widget', false);
        config(['ra_website_widget.widget_enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/website-management')->assertOk()->assertDontSee('Website booking widget');
    }

    public function test_free_imei_format_check_is_separate_from_provider_checks_and_saves_nothing(): void
    {
        config(['ra_connections.imei_checks_enabled' => true, 'ra_connections.imei_provider' => 'fake']);
        $this->actingAs($this->owner)->get('/pos/device-checks')->assertOk()->assertSee('Free format check')
            ->assertSee('does not tell you whether the phone is lost, stolen, blocked or on finance');
        $this->actingAs($this->owner)->post('/pos/device-checks/format', ['format_imei' => '490154203237518'])->assertRedirect('/pos/device-checks');
        $this->actingAs($this->owner)->get('/pos/device-checks')->assertSee('The format is valid.')->assertSee('This is not a lost, stolen or finance check.');
        $this->actingAs($this->owner)->post('/pos/device-checks/format', ['format_imei' => '490154203237519']);
        $this->actingAs($this->owner)->get('/pos/device-checks')->assertSee("This isn't a valid IMEI.", false)->assertSee('check digit');
        $this->actingAs($this->owner)->post('/pos/device-checks/format', ['format_imei' => '1234']);
        $this->actingAs($this->owner)->get('/pos/device-checks')->assertSee('This one has 4 digits.');
        $this->assertSame(0, DB::table('ra_device_checks')->count(), 'format checks are not saved or charged');
        $this->assertSame(0, DB::table('ra_audit_logs')->where('action', 'device_check.run')->count());
        // A simulated provider result is never shown as a plain "Clear".
        $this->actingAs($this->owner)->post('/pos/device-checks', ['imei' => '490154203237518', 'reason' => 'buying', 'branch_id' => $this->branch->id]);
        $this->actingAs($this->owner)->get('/pos/device-checks')->assertSee('Test result, not a real check:');
        config(['ra_connections.imei_checks_enabled' => false]);
        $this->actingAs($this->owner)->post('/pos/device-checks/format', ['format_imei' => '490154203237518'])->assertForbidden();
    }

    public function test_marketing_tips_show_text_with_optional_banner_or_video(): void
    {
        config(['services.crm' => ['url' => 'https://crm.example.test', 'installation' => 'test-install', 'secret' => str_repeat('s', 40)]]);
        $tips = [
            ['publish_on' => now()->toDateString(), 'is_today' => true, 'title' => 'Window poster', 'body' => 'Put a poster up.',
                'image_url' => 'https://cdn.example.test/poster.jpg', 'image_alt' => 'A sample shop window poster'],
            ['publish_on' => now()->subDay()->toDateString(), 'is_today' => false, 'title' => 'Short video', 'body' => 'Film a repair.',
                'video_url' => 'https://cdn.example.test/repair.mp4', 'captions_url' => 'https://cdn.example.test/repair.vtt'],
            ['publish_on' => now()->subDays(2)->toDateString(), 'is_today' => false, 'title' => 'No alt text', 'body' => 'x', 'image_url' => 'https://cdn.example.test/no-alt.jpg'],
            ['publish_on' => now()->subDays(3)->toDateString(), 'is_today' => false, 'title' => 'Plain link', 'body' => 'x', 'image_url' => 'javascript:alert(1)', 'image_alt' => 'bad'],
            ['publish_on' => now()->subDays(4)->toDateString(), 'is_today' => false, 'title' => 'Text only', 'body' => 'Just words.'],
        ];
        Http::fake(['crm.example.test/*' => Http::response(['data' => $tips], 200)]);
        $html = $this->actingAs($this->owner)->get('/pos/daily-tips')->assertOk()
            ->assertSee('<img src="https://cdn.example.test/poster.jpg" alt="A sample shop window poster"', false)
            ->assertSee('<track kind="captions" src="https://cdn.example.test/repair.vtt"', false)
            ->assertDontSee('no-alt.jpg')->assertDontSee('javascript:alert')->assertSee('Just words.')->getContent();
        $this->assertStringNotContainsString('autoplay', $html);
        $this->assertSame(2, substr_count($html, 'class="tip has-media"'));
    }
}
