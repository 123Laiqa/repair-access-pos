<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Services\{RaPosGuide, RaSupportAnswers};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Route};
use Tests\TestCase;

/** Eva opens the page that was asked for, and knows where the settings and connections are. Made-up shop only. */
class RaPosGuideTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_live_chat.enabled' => true, 'ra_storefront_themes.enabled' => true, 'ra_agent_chat.shops' => 'all', 'ra_agent_chat.enabled' => true, 'ra_support_chat.enabled' => true]);
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Guide Phones', 'slug' => 'guide-phones', 'contact_email' => 'g@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "guide-$role@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        [$this->owner, $this->cashier] = [$make('owner'), $make('cashier')];
    }

    private function to(User $u, string $say): ?array
    {
        $this->actingAs($u);
        return RaPosGuide::open($u, $say);
    }

    public function test_a_page_opens_by_its_own_name(): void
    {
        foreach ([
            'take me to the repair booking offers page' => '/pos/website/repair-offers', // the owner's own words, 29 Dec 2026: this opened Repairs
            'Eva, can you take me to Repair Booking Offers please' => '/pos/website/repair-offers', 'open the repare booking offer page' => '/pos/website/repair-offers',
            'open repairs' => '/pos/repairs', 'open repair booking' => '/pos/repairs/fast/new', 'go to checkout' => '/pos/checkout', 'open the till' => '/pos/checkout',
            'take me to the live chat settings' => '/pos/live-chat/settings', 'open stripe settings' => '/pos/settings/stripe', 'open card machine settings' => '/pos/settings/card-terminals',
            'where is privacy lock?' => '/pos/settings/privacy-lock', 'take me home' => '/pos', 'open collect and return' => '/pos/website/settings/services',
        ] as $say => $path) $this->assertSame($path, $this->to($this->owner, $say)[1] ?? null, $say);

        // Questions about figures, or for one record, are not a page.
        foreach (['show me sales today', 'find a customer', 'how many repairs are open', 'why is the sky blue'] as $say) $this->assertNull($this->to($this->owner, $say), $say);
        // Nothing is opened on a guess.
        $this->assertNull($this->to($this->owner, 'take me to the moon page')[1]);
        $this->assertStringContainsString('Which one', $this->to($this->owner, 'open settings')[0]);
    }

    public function test_a_page_that_is_not_theirs_is_explained_and_never_swapped_for_another(): void
    {
        $this->assertSame(['Repair booking offers is only for the shop owner.', null], $this->to($this->cashier, 'take me to the repair booking offers page'));
        $this->assertSame(['VAT settings is only for the shop owner.', null], $this->to($this->cashier, 'open vat settings'));
        [$text, $path] = $this->to($this->owner, 'open gift cards');
        $this->assertStringContainsString('not switched on', $text);
        $this->assertNull($path);
        $mine = array_column(RaPosGuide::pages($this->cashier), 'path');
        foreach (['/pos/settings/stripe', '/pos/website/repair-offers', '/pos/staff', '/pos/tax-settings', '/pos/reports'] as $p) $this->assertNotContains($p, $mine);
        $this->actingAs($this->cashier);
        $this->assertStringNotContainsString('Stripe', RaPosGuide::spoken($this->cashier));
    }

    public function test_settings_and_connections_are_answered_from_our_own_guide(): void
    {
        $this->actingAs($this->owner);
        $ask = fn (string $q) => (string) RaSupportAnswers::pagesFor($this->owner, $q);
        $this->assertStringContainsString('/pos/website/settings/services', $ask('how do I switch on collect and return?'));
        $this->assertStringContainsString('/pos/live-chat/settings', $ask('how to turn on live chat on my website'));
        $this->assertStringContainsString("coming soon. It can't be connected yet.", $ask('is xero connected?'));
        $this->assertStringContainsString('on hold', $ask('connect eBay'));
        config(['ra_xero.enabled' => true]);
        $this->assertStringContainsString('/pos/settings/accounting', $ask('how do I connect xero'));
        // "Turn on" something that is a setting, not one of the Plugins switches.
        $this->assertStringContainsString('/pos/website/settings/services', app(\App\Services\AgentPro\AgentPro::class)->quick($this->owner, 'turn on collect and return')[0]);
        foreach (['why is the sky blue?', 'my computer is broken', 'thank you so much for that'] as $q) $this->assertSame('', $ask($q));
        // Every line names a real page, and none of them holds a key, an address or a price.
        foreach (config('ra_pos_guide') as $route => $g) {
            $this->assertTrue(Route::has($route), $route);
            $this->assertDoesNotMatchRegularExpression('/£|@|https?:|\d{5}/', $g[1], $route);
        }
        $this->assertStringContainsString('# Settings and connections', RaPosGuide::spoken($this->owner));
        $this->assertStringEndsWith('/pos/website/repair-offers', EvaVoice::pages($this->owner)['Repair booking offers']['url']);
    }

    public function test_the_typed_chat_goes_there(): void
    {
        $r = $this->actingAs($this->owner)->postJson('/pos/agent/messages', ['body' => 'take me to the repair booking offers page', 'token' => 'token-000001'])->assertSuccessful();
        $r->assertJsonPath('go', '/pos/website/repair-offers')->assertJsonPath('messages.1.text', 'Opening Repair booking offers.');
        $this->get('/pos/website/repair-offers')->assertOk()->assertSee('Repair booking offers');
    }
}
