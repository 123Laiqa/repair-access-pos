<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** POS AI chat: a plain how-to answer from the worker, beside the unchanged feature on/off flow. */
class RaAiFeatureChatAnswerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private string $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->person('one'); $this->run = (string) Str::uuid();
        config(['ra_ai_feature_chat.shops' => (string) $this->owner->ra_shop_id, 'ra_ai_feature_chat.worker_verifier' => hash('sha256', 'sample-worker')]);
    }

    private function person(string $n): User
    {
        $shop = RaShop::create(['name' => "Sample $n", 'slug' => "ai-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;

        return User::forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    /** The owner asks and the worker picks it up. */
    private function ask(): string
    {
        $id = $this->actingAs($this->owner)->postJson(route('ra.ai-feature-chat.index'), ['message' => 'How do I book a repair?'])->assertStatus(202)->json('id');
        $this->withToken('sample-worker')->postJson($this->worker('claim'), ['run_id' => $this->run])->assertOk()->assertJsonPath('id', $id);

        return $id;
    }

    private function worker(string $end): string
    {
        $uri = collect(app('router')->getRoutes())->first(fn ($r) => str_ends_with($r->getActionName(), 'RaAiFeatureChatController@'.($end === 'claim' ? 'claim' : 'finish')))->uri();

        return '/'.str_replace(['{job}'], $end, $uri);
    }

    private function finish(string $id, array $d) { return $this->withToken('sample-worker')->postJson($this->worker($id), $d + ['run_id' => $this->run, 'features' => []]); }

    private function state(string $id) { return $this->actingAs($this->owner)->getJson(route('ra.ai-feature-chat.index').'/'.$id)->assertOk(); }

    private function apply(string $id) { return $this->actingAs($this->owner)->postJson(route('ra.ai-feature-chat.index').'/'.$id.'/apply'); }

    public function test_an_answer_is_shown_to_its_owner_and_can_not_be_applied(): void
    {
        $id = $this->ask(); $text = "Open <b>Book Repair</b>.\nPick the model.";
        $this->finish($id, ['intent' => 'answer', 'text' => $text])->assertNoContent();
        $this->state($id)->assertExactJson(['status' => 'answer', 'text' => $text]);
        $before = RaShopFeatures::states((int) $this->owner->ra_shop_id);
        $this->apply($id)->assertStatus(409);
        $this->assertSame($before, RaShopFeatures::states((int) $this->owner->ra_shop_id));
        $other = $this->person('two'); config(['ra_ai_feature_chat.shops' => '*']);
        $this->actingAs($other)->getJson(route('ra.ai-feature-chat.index').'/'.$id)->assertNotFound();
    }

    public function test_bad_answers_are_refused_and_nothing_is_saved(): void
    {
        $id = $this->ask(); $key = array_key_first(RaShopFeatures::DEFINITIONS);
        $this->finish($id, ['intent' => 'answer'])->assertJsonValidationErrors('text');
        $this->finish($id, ['intent' => 'answer', 'text' => '  '])->assertJsonValidationErrors('text');
        $this->finish($id, ['intent' => 'answer', 'text' => str_repeat('a', 2001)])->assertJsonValidationErrors('text');
        $this->finish($id, ['intent' => 'answer', 'text' => 'Hello', 'features' => [['key' => $key, 'enabled' => false]]])->assertJsonValidationErrors('features');
        $this->withToken('wrong')->postJson($this->worker($id), ['run_id' => $this->run, 'intent' => 'answer', 'text' => 'Hello', 'features' => []])->assertUnauthorized();
        $this->assertSame('running', DB::table('ra_ai_feature_requests')->where('id', $id)->value('status'));
        $this->assertNull(DB::table('ra_ai_feature_requests')->where('id', $id)->value('result'));
    }

    public function test_no_other_kind_of_reply_can_save_words(): void
    {
        $key = array_key_first(RaShopFeatures::DEFINITIONS);
        foreach (['clarify' => [], 'unsupported' => [], 'offline' => [], 'inspect' => [], 'change' => [['key' => $key, 'enabled' => false]]] as $intent => $features) {
            $this->travel(2)->minutes(); // past the limit on asking
            $id = $this->ask();
            $this->finish($id, ['intent' => $intent, 'text' => 'Smuggled words', 'features' => $features])->assertNoContent();
            $this->assertStringNotContainsString('Smuggled', (string) DB::table('ra_ai_feature_requests')->where('id', $id)->value('result'), $intent);
            $this->state($id)->assertJsonMissingPath('text');
        }
    }

    public function test_switching_a_feature_still_waits_for_the_owners_apply(): void
    {
        $shop = (int) $this->owner->ra_shop_id;
        $key = collect(RaShopFeatures::states($shop))->filter(fn ($f) => $f['enabled'] && $f['entitled'])->keys()->first(); $this->assertNotNull($key);
        $id = $this->ask();
        $this->finish($id, ['intent' => 'change', 'features' => [['key' => $key, 'enabled' => false]]])->assertNoContent();
        $this->state($id)->assertJsonPath('status', 'review');
        $this->assertTrue(RaShopFeatures::states($shop)[$key]['enabled']);
        $this->apply($id)->assertOk()->assertJsonPath('status', 'applied');
        $this->assertFalse(RaShopFeatures::states($shop)[$key]['enabled']);
    }
}
