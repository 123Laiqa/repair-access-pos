<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentChat\RaAgentChat;
use App\Services\AgentPro\EvaCost;
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** "Eva, you're expensive" (owner, 30 Dec 2026): easier ways are suggested, only to someone who can use them. Google is faked. */
class RaEvaCostTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $shop = RaShop::create(['name' => 'Cost Shop', 'slug' => 'cost', 'contact_email' => 'c@example.test', 'status' => 'approved'])->id;
        $user = fn (string $role) => User::create(['name' => ucfirst($role), 'email' => "cost-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        [$this->owner, $this->manager] = [$user('owner'), $user('manager')];
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => (string) $shop, 'ra_agent_pro.enabled' => true, 'ra_agent_pro.paid_ai' => false, 'ra_platform_accounts.enabled' => true,
            'ra_agent_pro.voice_shops' => (string) $shop, 'ra_agent_pro.voice_long_shops' => 'all', 'ra_google_drive.enabled' => true, 'ra_google_drive.client_id' => 'sample-id', 'ra_google_drive.client_secret' => 'sample-secret']);
        RaPlatformAccounts::save('gemini', ['api_key' => 'sample-key'], $this->owner->id);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['name' => 'auth_tokens/sample'])]);
    }

    private function heard(User $u): string
    {
        $this->actingAs($u)->postJson('/pos/eva/start')->assertOk();
        return (string) data_get(Http::recorded()->last()[0]->data(), 'bidiGenerateContentSetup.systemInstruction.parts.0.text');
    }

    private function connectDrive(): void
    {
        DB::table('ra_google_drive_connections')->insert(['ra_shop_id' => $this->owner->ra_shop_id, 'folder_id' => 'sample-folder', 'folder_name' => 'POS', 'refresh_token_encrypted' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_call_offers_only_what_this_person_can_use(): void
    {
        $text = $this->heard($this->owner);
        $this->assertStringContainsString('# If they say you are expensive', $text);
        $this->assertStringContainsString('type to you in the Repair Agent chat', $text);
        $this->assertStringContainsString('Want me to explain how it works?', $text);
        $this->assertStringContainsString('within about five minutes', $text);

        config(['ra_google_drive.enabled' => false]);
        $this->assertStringNotContainsString('connect Google Drive. Ask', $this->heard($this->owner));
        config(['ra_google_drive.enabled' => true, 'ra_agent_chat.shops' => '0']);
        $text = $this->heard($this->owner);
        $this->assertStringNotContainsString('type to you in the Repair Agent chat', $text);
        $this->assertStringContainsString('connect Google Drive. Ask', $text);

        $this->connectDrive();
        $this->assertStringNotContainsString('# If they say you are expensive', $this->heard($this->owner));
    }

    public function test_drive_is_not_offered_without_google_keys_or_to_anyone_but_the_owner(): void
    {
        $plain = ['systemInstruction' => ['parts' => [['text' => 'Guide.']]]];
        $told = fn (User $u) => EvaCost::add($plain, $u, true)['systemInstruction']['parts'][0]['text'];
        $this->assertStringContainsString('connect Google Drive', $told($this->owner));
        $this->assertStringNotContainsString('type to you', $told($this->owner)); // already typing
        $this->assertSame('Guide.', $told($this->manager));
        config(['ra_google_drive.client_secret' => '']);
        $this->assertSame('Guide.', $told($this->owner));
    }

    public function test_the_typed_chat_suggests_and_explains_only_after_a_yes(): void
    {
        $say = fn (string $words) => (string) RaAgentChat::reply($this->owner, $words)[0];
        $first = $say("You're too expensive");
        $this->assertStringContainsString('by typing, instead of on a call', $first);
        $this->assertStringContainsString('Want me to explain how it works?', $first);
        $this->assertStringNotContainsString('five minutes', $first);
        $this->assertStringContainsString('within about five minutes', $say('yes please'));
        $this->assertStringNotContainsString('five minutes', $say('yes')); // asked once
        $say('Eva costs too much');
        $say('no thanks');
        $this->assertStringNotContainsString('five minutes', $say('yes'));
        foreach (['A customer says you are too expensive', 'Your screen repair is too expensive', 'This battery is expensive', 'Are these cables expensive?'] as $other) {
            $this->assertNull(EvaCost::reply($this->owner, ' '.trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($other))).' '), $other);
        }
    }

    public function test_the_words_reach_the_chat_window(): void
    {
        $r = $this->actingAs($this->owner)->postJson('/pos/agent/messages', ['body' => 'you are so expensive', 'token' => 'cost-000001', 'chat' => null])->assertOk();
        $this->assertStringContainsString('Want me to explain how it works?', (string) collect($r->json('messages'))->last()['text']);
    }
}
