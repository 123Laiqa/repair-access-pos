<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Owner, 31 Dec 2026: the search for menus, buttons and features must be in AI view as well as Classic view. */
class RaAiViewFindTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_box_shows_under_the_shop_name_only_for_a_listed_shop_and_uses_the_same_list(): void
    {
        Http::preventStrayRequests();
        $t = ['created_at' => now(), 'updated_at' => now()]; $u = [];
        foreach (['a', 'b'] as $s) {
            $shop = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved'] + $t);
            $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => "Branch $s", 'is_active' => 1] + $t);
            foreach (['owner', 'cashier'] as $role) {
                $u[$s][$role] = User::query()->forceCreate(['name' => $role, 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
                if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $u[$s][$role]->id] + $t);
            }
        }
        $this->assertSame('0', (require config_path('ra_agent_chat.php'))['find_shops']);
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => 'all', 'ra_agent_pro.enabled' => true]);
        $box = 'id="ap-find"';
        $this->actingAs($u['a']['owner'])->get('/pos/agent')->assertOk()->assertDontSee($box, false);
        config(['ra_agent_chat.find_shops' => '999, '.$u['a']['owner']->ra_shop_id]);
        foreach (['owner', 'cashier'] as $role) $this->actingAs($u['a'][$role])->get('/pos/agent')->assertOk()->assertSeeInOrder(['class="ap-shop"', 'Sample a', $box, 'data-src="/account/find-pages"', 'New chat'], false);
        // The settings page of the chat has it too, and opens a result in AI view.
        $this->actingAs($u['a']['owner'])->get(route('ra.agent.usage'))->assertOk()->assertSee($box, false)->assertSee('data-in="/pos/agent"', false);
        $this->actingAs($u['b']['owner'])->get('/pos/agent')->assertOk()->assertDontSee($box, false);
        $has = fn ($who) => collect($this->actingAs($who)->getJson('/account/find-pages')->assertOk()->json('items'))->pluck('url')->contains(fn ($x) => str_ends_with($x, '/pos/staff'));
        $this->assertTrue($has($u['a']['owner'])); $this->assertFalse($has($u['a']['cashier']));
    }
}
