<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\{EvaLessons, EvaVoice};
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** The owner teaches Eva from the CRM (25 Dec 2026). Signed calls only; shops hear a lesson only once it is live. Google is faked. */
class RaEvaTrainingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sample-crm-secret';
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.crm.installation' => 'sample-pos', 'services.crm.secret' => self::SECRET, 'ra_agent_pro.enabled' => true, 'ra_agent_pro.eva_training' => true,
            'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => 'all']);
        $shop = RaShop::create(['name' => 'Sample', 'slug' => 'eva-train', 'contact_email' => 'a@example.test', 'status' => 'approved'])->id;
        $this->owner = User::create(['name' => 'Olive', 'email' => 'o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
        RaPlatformAccounts::save('gemini', ['api_key' => 'sample-kkkkkkkkkkkk'], $this->owner->id);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['name' => 'auth_tokens/sample'])]);
    }

    private function crm(string $method, string $path = '', array $body = [], string $secret = self::SECRET)
    {
        $path = '/api/v1/eva-training'.$path;
        $json = $method === 'GET' ? '' : json_encode($body + ['by' => 'Taylor']);
        $ts = (string) time();
        return $this->call($method, $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RA_INSTALLATION' => 'sample-pos', 'HTTP_X_RA_TIMESTAMP' => $ts,
            'HTTP_X_RA_SIGNATURE' => hash_hmac('sha256', "$ts\n$method\n$path\n".hash('sha256', $json), $secret)], $json);
    }

    private function told(): string
    {
        return (string) data_get(Http::recorded()->last()[0]->data(), 'bidiGenerateContentSetup.systemInstruction.parts.0.text');
    }

    public function test_only_the_crm_can_use_it_and_only_when_switched_on(): void
    {
        $this->assertFalse((require base_path('config/ra_agent_pro.php'))['eva_training']);
        $this->getJson('/api/v1/eva-training')->assertUnauthorized();
        $this->actingAs($this->owner)->postJson('/api/v1/eva-training/lessons', ['text' => 'x', 'source' => 'said', 'by' => 'me'])->assertUnauthorized();
        $this->crm('GET', '', [], 'wrong')->assertUnauthorized();
        $this->crm('GET')->assertOk()->assertJson(['lessons' => [], 'left' => 1800, 'connected' => true])->assertDontSee('sample-kkkk');
        config(['ra_agent_pro.eva_training' => false]);
        $this->crm('GET')->assertNotFound();
        $this->crm('POST', '/start')->assertNotFound();
    }

    public function test_a_lesson_is_tried_in_training_first_and_reaches_shops_only_when_live(): void
    {
        $id = $this->crm('POST', '/lessons', ['text' => 'Call the till the front desk.', 'source' => 'said'])->assertOk()->json('lessons.0.id');
        $this->crm('POST', '/start', ['mode' => 'live'])->assertOk()->assertJsonPath('hands', true)->assertDontSee('sample-kkkk');
        $this->assertStringContainsString('Call the till the front desk.', $this->told());
        $this->assertStringContainsString('save_lesson', json_encode(Http::recorded()->last()[0]->data()));
        $this->assertStringNotContainsString("You don't learn from calls", $this->told());

        $shop = fn () => $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk();
        $shop();
        $this->assertStringNotContainsString('front desk', $this->told());
        $this->assertStringNotContainsString('save_lesson', json_encode(Http::recorded()->last()[0]->data()));
        $this->crm('POST', "/lessons/$id", ['status' => 'live'])->assertOk()->assertJsonPath('lessons.0.status', 'live')->assertJsonPath('lessons.0.changed_by', 'Taylor');
        $shop();
        $this->assertStringContainsString('Call the till the front desk.', $this->told());
        $this->assertStringContainsString('Page list', $this->told());

        // New words are tried again first; switching off or deleting takes it away.
        $this->crm('POST', "/lessons/$id", ['text' => 'Call the till the shop desk.'])->assertOk()->assertJsonPath('lessons.0.status', 'trying');
        $this->assertSame('', EvaLessons::guide());
        $this->crm('POST', "/lessons/$id", ['status' => 'off'])->assertOk();
        $this->assertSame('', EvaLessons::guide(true));
        $this->crm('POST', "/lessons/$id/delete")->assertOk()->assertJson(['lessons' => []]);
        $this->crm('POST', "/lessons/$id/delete")->assertNotFound();
    }

    public function test_private_things_and_too_much_text_are_refused(): void
    {
        foreach (['', '4242 4242 4242 4242 is the test card', 'write to sam@example.test', 'the password is hunter22', 'Call 07700 900123', str_repeat('long ', 900)] as $bad) {
            $this->crm('POST', '/lessons', ['text' => $bad, 'source' => 'pasted'])->assertStatus(422);
        }
        $this->crm('POST', '/lessons', ['text' => "An iPhone 14 screen takes 45 minutes.\nWarranty is 12 months. Never ask for a password.", 'source' => 'pasted'])->assertOk();
        for ($i = 0; $i < 6; $i++) $this->crm('POST', '/lessons', ['text' => str_repeat('word ', 780), 'source' => 'pasted'])->assertOk();
        $ids = DB::table('ra_eva_lessons')->orderByDesc('id')->limit(6)->pluck('id');
        foreach ($ids->take(5) as $id) $this->crm('POST', "/lessons/$id", ['status' => 'live'])->assertOk();
        $this->crm('POST', "/lessons/{$ids[5]}", ['status' => 'live'])->assertStatus(422)->assertSee('full');
    }

    public function test_training_minutes_are_capped_and_unused_time_comes_back(): void
    {
        $this->freezeSecond(); // a tick between two calls must not count as talking
        $call = $this->crm('POST', '/start')->assertOk()->assertJsonPath('seconds', 300)->json('call');
        $this->assertSame(1500, EvaVoice::trainingLeft());
        $this->travel(40)->seconds();
        $this->crm('POST', '/end', ['call' => $call])->assertOk()->assertJsonPath('left', 1760);
        $this->crm('POST', '/end', ['call' => $call])->assertOk()->assertJsonPath('left', 1760);
        for ($i = 0; $i < 6; $i++) $this->crm('POST', '/start')->assertOk();
        $this->crm('POST', '/start')->assertStatus(429);
        $this->assertSame(0, DB::table('ra_agent_pro_use')->count()); // no shop's minutes are touched
    }
}
