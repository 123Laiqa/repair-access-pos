<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\EvaExpressions;
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Eva's small human sounds (owner, 30 Dec 2026): on for every shop unless switched off or narrowed, never dropping the AI rule. Google is faked. */
class RaEvaExpressionsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $n): User
    {
        $shop = RaShop::create(['name' => "Shop $n", 'slug' => "sounds-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::create(['name' => "Person $n", 'email' => "sounds-$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    private function heard(User $u, string $mode = 'live'): string
    {
        $this->actingAs($u)->postJson('/pos/eva/start', ['mode' => $mode])->assertOk();
        return (string) data_get(Http::recorded()->last()[0]->data(), 'bidiGenerateContentSetup.systemInstruction.parts.0.text');
    }

    public function test_off_by_default_and_can_be_switched_off_or_narrowed_to_one_shop(): void
    {
        $this->assertSame('0', (require base_path('config/ra_eva_expressions.php'))['shops']);
        config(['ra_eva_expressions.shops' => 'all']);
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['name' => 'auth_tokens/sample'])]);
        [$one, $two] = [$this->owner('one'), $this->owner('two')];
        config(['ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => 'all']);
        RaPlatformAccounts::save('gemini', ['api_key' => 'sample-'.str_repeat('k', 12)], $one->id);

        $this->assertStringContainsString('# Small human sounds', $this->heard($two));
        config(['ra_eva_expressions.shops' => '']);
        $this->assertStringNotContainsString('# Small human sounds', $this->heard($one));
        config(['ra_eva_expressions.shops' => (string) $one->ra_shop_id]);
        foreach (['live', 'ptt'] as $mode) {
            $text = $this->heard($one, $mode);
            $this->assertStringContainsString('# Small human sounds', $text);
            $this->assertStringContainsString('None at all in an answer that says a price', $text);
            $this->assertStringContainsString('If asked, say plainly that you are an AI.', $text);
        }
        $this->assertStringNotContainsString('# Small human sounds', $this->heard($two));
    }

    public function test_the_owners_training_call_has_them_once_any_shop_does(): void
    {
        $told = fn (array $setup) => str_contains($setup['systemInstruction']['parts'][0]['text'], '# Small human sounds');
        $plain = ['systemInstruction' => ['parts' => [['text' => 'Guide.']]]];
        foreach (['' => false, '0' => false, '23' => true, 'all' => true] as $shops => $heard) {
            config(['ra_eva_expressions.shops' => (string) $shops]);
            $this->assertSame($heard, $told(EvaExpressions::add($plain)), "setting '$shops'");
        }
    }
}
