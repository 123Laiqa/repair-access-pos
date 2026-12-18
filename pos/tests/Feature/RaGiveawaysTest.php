<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaGiveaways;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Giveaways (switch off by default). Synthetic shop and entrants only. */
class RaGiveawaysTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner; private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Prize Phones', 'slug' => 'prize-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'postcode' => 'BB11 2AB', 'is_active' => 1] + $now);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "give-$role@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $make('owner'); $this->manager = $make('manager');
    }

    private function form(array $over = []): array
    {
        return array_merge(['title' => 'Christmas giveaway', 'prizes' => "Refurbished phone\n£50 voucher", 'local_winners' => 3, 'uk_winners' => 2,
            'local_areas' => 'bb11, BB12', 'min_age' => 18, 'starts_at' => now()->subHour()->format('Y-m-d H:i'), 'ends_at' => now()->addDay()->format('Y-m-d H:i')], $over);
    }

    public function test_switched_off_by_default_and_owner_only(): void
    {
        $this->actingAs($this->owner)->get('/pos/discounts/giveaways')->assertNotFound();
        config(['ra_giveaways.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/discounts/giveaways')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/discounts/giveaways')->assertOk()->assertSee('New giveaway')->assertSee('BB11');
    }

    public function test_terms_are_shown_up_front_and_fixed_when_opened(): void
    {
        config(['ra_giveaways.enabled' => true]);
        $this->actingAs($this->owner)->post('/pos/discounts/giveaways', $this->form())->assertRedirect();
        $g = DB::table('ra_giveaways')->first();
        $this->assertSame('BB11 BB12', $g->local_areas);
        $this->get('/giveaway/'.$g->public_token)->assertNotFound(); // draft isn't public
        $this->actingAs($this->owner)->post("/pos/discounts/giveaways/{$g->id}/open")->assertRedirect();
        $g = DB::table('ra_giveaways')->first();
        $this->assertSame('open', $g->status);
        $this->assertStringContainsString('Free to enter', $g->terms_snapshot);
        $this->assertStringContainsString('3 winners will be picked from entrants whose postcode is in BB11 BB12', $g->terms_snapshot);
        $this->assertStringContainsString('including local entrants who were not picked', $g->terms_snapshot);
        $this->assertStringContainsString('do not need to follow, like, tag or share', $g->terms_snapshot);
        // An open giveaway can't be edited.
        $this->actingAs($this->owner)->post("/pos/discounts/giveaways/{$g->id}", $this->form(['title' => 'Changed']))->assertStatus(409);
        auth()->logout();
        $this->get('/giveaway/'.$g->public_token)->assertOk()->assertSee('Terms')->assertSee('Prize Phones')->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_private_entry_once_per_email_with_separate_filming_choice(): void
    {
        config(['ra_giveaways.enabled' => true]);
        $id = RaGiveaways::save($this->shop, null, $this->form(), $this->owner->id);
        RaGiveaways::open($this->shop, $id, 'Prize Phones');
        $token = DB::table('ra_giveaways')->value('public_token');
        $entry = ['name' => 'Sam Test', 'email' => 'Sam@Example.test', 'postcode' => 'bb112ab', 'agree_terms' => '1', 'age_ok' => '1'];
        $this->post("/giveaway/$token", $entry)->assertRedirect("/giveaway/$token");
        $this->post("/giveaway/$token", ['email' => 'sam@example.test'] + $entry)->assertRedirect("/giveaway/$token"); // same answer, no second entry
        $this->assertSame(1, DB::table('ra_giveaway_entries')->count());
        $e = DB::table('ra_giveaway_entries')->first();
        $this->assertSame(['sam@example.test', 'BB11 2AB', 'BB11', 0], [$e->email, $e->postcode, $e->outward_code, (int) $e->filming_ok]);
        $this->post("/giveaway/$token", ['email' => 'x@example.test', 'postcode' => 'not a postcode'] + $entry)->assertSessionHasErrors('postcode');
        $this->post("/giveaway/$token", ['email' => 'y@example.test', 'age_ok' => null] + $entry)->assertSessionHasErrors('age_ok');
        $this->flushSession();
        $this->get("/giveaway/$token")->assertDontSee('Sam Test'); // entries never shown publicly
    }

    public function test_draw_once_after_close_local_first_then_uk_wide_with_audit(): void
    {
        config(['ra_giveaways.enabled' => true]);
        $id = RaGiveaways::save($this->shop, null, $this->form(), $this->owner->id);
        RaGiveaways::open($this->shop, $id, 'Prize Phones');
        $now = ['ra_giveaway_id' => $id, 'created_at' => now(), 'updated_at' => now()];
        // Two local entrants (fewer than the 3 local prizes) and four elsewhere.
        foreach ([['BB11 1AA', 'BB11'], ['BB12 3CD', 'BB12'], ['M1 1AE', 'M1'], ['LS1 4AP', 'LS1'], ['BB1 1AA', 'BB1'], ['SW1A 1AA', 'SW1A']] as $i => [$pc, $out])
            DB::table('ra_giveaway_entries')->insert($now + ['name' => "Entrant $i", 'email' => "e$i@example.test", 'postcode' => $pc, 'outward_code' => $out]);
        $this->actingAs($this->owner)->post("/pos/discounts/giveaways/$id/draw", ['confirm' => '1'])->assertStatus(409); // still open
        DB::table('ra_giveaways')->where('id', $id)->update(['ends_at' => now()->subMinute()]);
        $this->actingAs($this->owner)->post("/pos/discounts/giveaways/$id/draw", ['confirm' => '1'])->assertRedirect();
        $win = DB::table('ra_giveaway_winners as w')->join('ra_giveaway_entries as e', 'e.id', '=', 'w.ra_giveaway_entry_id')->get(['w.pool', 'e.outward_code']);
        $local = $win->where('pool', 'local');
        $this->assertCount(2, $local);
        $this->assertEqualsCanonicalizing(['BB11', 'BB12'], $local->pluck('outward_code')->all()); // BB1 isn't BB11
        $this->assertCount(2, $win->where('pool', 'uk'));
        $this->assertCount(4, $win->pluck('outward_code')->unique());
        $draw = DB::table('ra_giveaway_draws')->first();
        $this->assertSame([6, 2, 4, 1], [(int) $draw->entries_total, (int) $draw->local_pool, (int) $draw->uk_pool, (int) $draw->unfilled]);
        $this->assertSame('drawn', DB::table('ra_giveaways')->value('status'));
        $this->actingAs($this->owner)->post("/pos/discounts/giveaways/$id/draw", ['confirm' => '1'])->assertStatus(409); // once only
        $this->actingAs($this->owner)->get("/pos/discounts/giveaways/$id")->assertOk()->assertSee('Nobody has been contacted');
        $this->actingAs($this->owner)->post("/pos/discounts/giveaways/$id/clear-entries", ['confirm' => '1'])->assertRedirect();
        $this->assertSame(4, DB::table('ra_giveaway_entries')->count());
        $this->assertTrue(RaGiveaways::isLocal('BB11', 'BB') && !RaGiveaways::isLocal('BBX1', 'BB'));
    }

    public function test_website_banner_only_for_a_running_open_giveaway_while_switched_on(): void
    {
        $profile = fn () => \App\Http\Controllers\RaDedicatedStorefrontController::withWebsiteHome($this->shop, []);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $row = ['ra_shop_id' => $this->shop, 'title' => 'Win a phone', 'prizes' => "Refurbished phone\n£50 voucher", 'local_winners' => 1, 'uk_winners' => 1,
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDay()] + $now;
        $draft = DB::table('ra_giveaways')->insertGetId($row + ['public_token' => str_repeat('a', 32), 'status' => 'draft']);
        $this->assertArrayNotHasKey('giveaway', $profile());
        config(['ra_giveaways.enabled' => true]);
        $this->assertArrayNotHasKey('giveaway', $profile()); // a draft is not shown
        DB::table('ra_giveaways')->insert(['ra_shop_id' => $this->shop, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)] + $row
            + ['public_token' => str_repeat('b', 32), 'status' => 'open']);
        $this->assertArrayNotHasKey('giveaway', $profile()); // not started yet
        DB::table('ra_giveaways')->where('id', $draft)->update(['status' => 'open']);
        $banner = $profile()['giveaway'];
        $this->assertSame(['title' => 'Win a phone', 'prizes' => 'Refurbished phone £50 voucher', 'url' => '/giveaway/'.str_repeat('a', 32)],
            array_intersect_key($banner, array_flip(['title', 'prizes', 'url'])));
        // Another shop's giveaway never appears.
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-give', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $this->assertArrayNotHasKey('giveaway', \App\Http\Controllers\RaDedicatedStorefrontController::withWebsiteHome($other, []));
        config(['ra_giveaways.enabled' => false]);
        $this->assertArrayNotHasKey('giveaway', $profile());
    }
}
