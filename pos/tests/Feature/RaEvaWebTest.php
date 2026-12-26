<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\EvaVoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Eva searches the web in a call: only in the named shops, and only in the chat that shows Google's links. */
class RaEvaWebTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $n): User
    {
        $shop = RaShop::create(['name' => "Sample $n", 'slug' => "web-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    public function test_only_the_named_shop_can_search(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_eva_web.php'))['shops']);
        $a = $this->person('a'); $b = $this->person('b'); $all = "$a->ra_shop_id,$b->ra_shop_id";
        config(['ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all, 'ra_eva_web.shops' => (string) $a->ra_shop_id]);
        $one = json_encode(EvaVoice::setup($a, 'x', 'live')); $two = json_encode(EvaVoice::setup($b, 'x', 'live'));
        $this->assertStringContainsString('{"googleSearch":{}}', $one); $this->assertStringContainsString('Looking things up on the web', $one); $this->assertStringContainsString('"open_page"', $one);
        $this->assertStringNotContainsString('googleSearch', $two); $this->assertStringNotContainsString('Looking things up on the web', $two);
        // Without the screen that shows where the answer came from, she can't search.
        config(['ra_eva_hands.shops' => '0']); $this->assertFalse(EvaVoice::web($a)); $this->assertStringNotContainsString('googleSearch', json_encode(EvaVoice::setup($a, 'x', 'live')));
        config(['ra_eva_web.shops' => '0', 'ra_eva_hands.shops' => $all]); $this->assertFalse(EvaVoice::web($a));
    }
}
