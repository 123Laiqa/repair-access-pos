<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Talk to Eva (owner, 24 Dec 2026): test shop only, key never leaves the server, minutes capped. Google is faked. */
class RaEvaVoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->other] = [$this->owner('one'), $this->owner('two')];
        config(['ra_agent_pro.enabled' => true, 'ra_agent_pro.paid_ai' => false, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => (string) $this->owner->ra_shop_id]);
        $this->key = 'sample-'.str_repeat('k', 12);
    }

    private function owner(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Hidden Shop $n", 'slug' => "eva-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::create(['name' => "Hidden Person $n", 'email' => "eva-$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function connect($answer = null): void
    {
        RaPlatformAccounts::save('gemini', ['api_key' => $this->key], $this->other->id);
        Http::fake(['generativelanguage.googleapis.com/*' => $answer ?? Http::response(['name' => 'auth_tokens/sample pass'])]);
    }

    private function used(): int
    {
        return (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->owner->ra_shop_id)->value('voice_seconds');
    }

    public function test_only_the_owner_of_a_named_shop_can_open_it(): void
    {
        $this->assertSame('', (require base_path('config/ra_agent_pro.php'))['voice_shops']);
        $this->connect();
        $this->get('/pos/eva')->assertRedirect();
        $this->actingAs($this->other)->get('/pos/eva')->assertNotFound();
        $this->actingAs($this->other)->postJson('/pos/eva/start')->assertNotFound();
        $this->actingAs($this->owner('three', 'manager', $this->owner->ra_shop_id))->postJson('/pos/eva/start')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/eva')->assertOk()->assertSee('30 test minutes left today')->assertDontSee($this->key);
        $labels = fn ($u) => collect($this->actingAs($u)->getJson(route('ra.find_pages'))->assertOk()->json('items'))->pluck('label');
        $this->assertTrue($labels($this->owner)->contains('Talk to Eva'));
        $this->assertFalse($labels($this->other)->contains('Talk to Eva'));
        config(['ra_agent_pro.voice_shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/eva')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_without_a_key_it_says_where_to_save_it_and_counts_nothing(): void
    {
        $this->actingAs($this->owner)->get('/pos/eva')->assertOk()->assertSee('Google Gemini API')->assertDontSee('id="eva-go"', false);
        $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertStatus(409);
        $this->assertSame(0, $this->used());
    }

    public function test_the_browser_gets_a_short_one_use_pass_and_never_the_key_or_shop_details(): void
    {
        $this->connect();
        $this->freezeSecond();
        $r = $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk()->assertJson(['model' => 'models/gemini-live-1', 'seconds' => 300]);
        $this->assertStringEndsWith('BidiGenerateContentConstrained?access_token=auth_tokens%2Fsample%20pass', $r->json('url'));
        $this->assertStringNotContainsString($this->key, $r->getContent());
        Http::assertSent(function ($q) {
            $s = $q['bidiGenerateContentSetup'];
            return $q->url() === 'https://generativelanguage.googleapis.com/v1beta/auth_tokens' && $q->hasHeader('x-goog-api-key', $this->key) && $q['uses'] === 1
                && $q['expireTime'] === now()->addSeconds(315)->utc()->format('Y-m-d\TH:i:s\Z')
                && $s['generationConfig']['speechConfig'] === ['languageCode' => 'en-GB', 'voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => 'Kore']]]
                && !isset($s['tools']) && str_contains($q->body(), '"inputAudioTranscription":{}')
                && !preg_match('/Hidden (Shop|Person)|example\.test/', $q->body());
        });
    }

    public function test_unused_time_comes_back_once_and_only_to_the_caller(): void
    {
        $this->connect();
        $this->freezeSecond();
        $call = $this->actingAs($this->owner)->postJson('/pos/eva/start')->json('call');
        $this->assertSame(300, $this->used());
        $this->travel(40)->seconds();
        config(['ra_agent_pro.voice_shops' => $this->owner->ra_shop_id.','.$this->other->ra_shop_id]);
        $this->actingAs($this->other)->postJson('/pos/eva/end', ['call' => $call])->assertOk();
        $this->assertSame(300, $this->used());
        $this->actingAs($this->owner)->postJson('/pos/eva/end', ['call' => $call])->assertOk()->assertJson(['left' => 1760]);
        $this->actingAs($this->owner)->postJson('/pos/eva/end', ['call' => $call])->assertOk();
        $this->assertSame(40, $this->used());
    }

    public function test_the_day_limit_stops_calls_and_a_refused_key_costs_nothing(): void
    {
        $this->connect(Http::response(['error' => ['message' => 'bad '.$this->key]], 400));
        $r = $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertStatus(502);
        $this->assertStringContainsString('did not accept the Gemini key', $r->json('message'));
        $this->assertStringNotContainsString($this->key, $r->getContent());
        $this->assertSame(0, $this->used());
        DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->owner->ra_shop_id)->update(['voice_seconds' => 1790]);
        $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertStatus(429);
        $this->assertSame(1790, $this->used());
    }
}
