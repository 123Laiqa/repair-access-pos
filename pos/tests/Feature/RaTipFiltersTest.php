<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Marketing idea filters on the daily tips page. CRM responses are faked; synthetic data only. */
class RaTipFiltersTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.crm' => ['url' => 'https://crm.example.test', 'installation' => 'test-install', 'secret' => str_repeat('s', 40)]]);
        $this->shop = RaShop::create(['name' => 'Tip Shop', 'slug' => 'tip-shop', 'contact_email' => 't@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'tip-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'Manager', 'email' => 'tip-m@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->a = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Alpha', 'is_active' => true]);
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Beta', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        $tips = [
            ['publish_on' => now()->toDateString(), 'is_today' => true, 'title' => 'Window poster', 'body' => 'x', 'topic' => 'Promotions', 'channels' => ['in_store']],
            ['publish_on' => now()->subDay()->toDateString(), 'is_today' => false, 'title' => 'Review replies', 'body' => 'x', 'topic' => 'Reviews', 'channels' => ['website', 'social']],
            ['publish_on' => now()->subDays(2)->toDateString(), 'is_today' => false, 'title' => 'Beta student offer', 'body' => 'x', 'topic' => 'Promotions', 'channels' => ['social'], 'branch_ids' => [$this->b->id]],
            ['publish_on' => now()->subDays(3)->toDateString(), 'is_today' => false, 'title' => 'Plain tip', 'body' => 'x'],
        ];
        Http::fake(['crm.example.test/*' => Http::response(['data' => $tips], 200)]);
    }

    private function titles($res): array
    {
        return array_column($res->assertOk()->json('tips'), 'title');
    }

    public function test_each_filter_alone_and_together_and_clearing(): void
    {
        $this->assertSame(['Window poster', 'Review replies', 'Beta student offer', 'Plain tip'], $this->titles($this->actingAs($this->owner)->getJson('/pos/daily-tips')));
        $this->assertSame(['Window poster', 'Beta student offer'], $this->titles($this->actingAs($this->owner)->getJson('/pos/daily-tips?topic=promotions')));
        // A tip without channels applies to every channel.
        $this->assertSame(['Review replies', 'Beta student offer', 'Plain tip'], $this->titles($this->actingAs($this->owner)->getJson('/pos/daily-tips?channel=social')));
        $this->assertSame(['Window poster', 'Review replies', 'Plain tip'], $this->titles($this->actingAs($this->owner)->getJson('/pos/daily-tips?branch_id='.$this->a->id)));
        $this->assertSame(['Beta student offer'], $this->titles($this->actingAs($this->owner)->getJson('/pos/daily-tips?topic=Promotions&channel=social&branch_id='.$this->b->id)));
        $this->assertSame([], $this->titles($this->actingAs($this->owner)->getJson('/pos/daily-tips?topic=Reviews&channel=in_store')));
        $this->actingAs($this->owner)->get('/pos/daily-tips?topic=Reviews&channel=in_store')->assertOk()->assertSee('No tips match these filters')->assertSee('Clear filters');
        $this->assertCount(4, $this->titles($this->actingAs($this->owner)->getJson('/pos/daily-tips?topic=&channel=&branch_id=')));
        $options = $this->actingAs($this->owner)->getJson('/pos/daily-tips')->json('options');
        $this->assertSame(['General', 'Promotions', 'Reviews'], $options['topics']);
    }

    public function test_branch_limited_tips_and_branch_choices_follow_permissions(): void
    {
        // The manager works at Alpha only: Beta's tip is hidden and Beta cannot be chosen.
        $this->assertSame(['Window poster', 'Review replies', 'Plain tip'], $this->titles($this->actingAs($this->manager)->getJson('/pos/daily-tips')));
        $this->actingAs($this->manager)->getJson('/pos/daily-tips?branch_id='.$this->b->id)->assertForbidden();
        $this->actingAs($this->manager)->getJson('/pos/daily-tips?channel=bad-value!')->assertStatus(422);
    }
}
