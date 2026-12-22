<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Marketing\FakeSocialPublisher;
use App\Services\{RaMarketing, RaPageHelp};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Page help: staff work on a shop's page only after the owner's Yes. Fake accounts only. */
class RaPageHelpTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private int $branch;
    private User $owner; private User $manager; private User $admin; private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        FakeSocialPublisher::$published = [];
        FakeSocialPublisher::$fail = null;
        config(['ra_page_help.enabled' => true, 'ra_marketing.enabled' => true, 'ra_marketing.social.enabled' => true, 'ra_mobile_staff.enabled' => true,
            'ra_gbp.api_enabled' => true, 'ra_gbp.client_id' => 'x', 'ra_gbp.client_secret' => 'y']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $mk = fn ($n) => DB::table('ra_shops')->insertGetId(['name' => $n, 'slug' => Str::slug($n), 'contact_email' => 'p@example.test', 'status' => 'approved'] + $now);
        $this->shop = $mk('Promo Phones');
        $this->other = $mk('Other Shop');
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market Street', 'is_active' => 1] + $now);
        $user = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $user('owner', 'o@promo.test', $this->shop);
        $this->manager = $user('manager', 'm@promo.test', $this->shop);
        $this->stranger = $user('owner', 'o@other.test', $this->other);
        $this->admin = $user('super_admin', 'a@ra.test', null);
        $this->connect('facebook');
    }

    private function connect(string $place, string $account = 'page-1'): void
    {
        DB::table('ra_marketing_connections')->updateOrInsert(['ra_shop_id' => $this->shop, 'platform' => $place], ['provider' => 'fake', 'account_id' => $account,
            'account_name' => 'Promo '.$place, 'token_encrypted' => Crypt::encryptString('t'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ask(array $d = [])
    {
        return $this->actingAs($this->admin)->post('/admin/page-help', $d + ['shop_id' => $this->shop, 'place' => 'facebook', 'job' => 'post', 'words' => 'Screens fixed today', 'request_key' => (string) Str::uuid()]);
    }

    private function row(): object { return DB::table('ra_page_help_requests')->orderByDesc('id')->first(); }

    private function answer(string $a, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->owner)->post('/pos/marketing/page-help/'.$this->row()->id.'/answer', ['answer' => $a]);
    }

    public function test_off_by_default_and_everything_404s(): void
    {
        config(['ra_page_help.enabled' => false]);
        $this->assertFalse((require config_path('ra_page_help.php'))['enabled']);
        $this->actingAs($this->owner)->get('/pos/marketing/page-help')->assertNotFound();
        $this->get('/pos/marketing')->assertOk()->assertDontSee('Help with your pages');
        $this->ask()->assertNotFound();
    }

    public function test_nothing_is_posted_until_the_owner_says_yes(): void
    {
        $this->ask()->assertSessionHasNoErrors();
        RaMarketing::publishDue();
        $this->assertSame([], FakeSocialPublisher::$published);
        $this->assertSame(1, DB::table('ra_user_notifications')->where('user_id', $this->owner->id)->where('kind', 'page-help')->count());
        $this->actingAs($this->owner)->get('/pos/marketing/page-help')->assertOk()->assertSee('Screens fixed today')->assertSee('Always allow');
        $this->answer('yes')->assertSessionHasNoErrors();
        $this->answer('yes')->assertStatus(409);
        RaMarketing::publishDue();
        RaMarketing::publishDue();
        $this->assertSame(['Screens fixed today'], array_column(FakeSocialPublisher::$published, 'caption'));
        $this->assertSame('posted', RaPageHelp::state($this->row()));
        $this->assertNotNull(DB::table('ra_user_notifications')->where('kind', 'page-help')->value('read_at'));
    }

    public function test_only_the_real_owner_of_that_shop_can_answer(): void
    {
        $this->ask();
        $this->answer('yes', $this->manager)->assertForbidden();
        $this->answer('yes', $this->stranger)->assertNotFound();
        $this->answer('yes', $this->admin)->assertForbidden();
        $support = User::query()->forceCreate(['name' => 'Support', 'email' => 's@ra.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop, 'ra_support_grant_id' => 1]);
        $this->assertFalse(RaPageHelp::isOwner($support));
        $this->assertSame('pending', $this->row()->status);
        $this->actingAs($this->owner)->get('/admin/page-help')->assertForbidden();
        $this->actingAs($this->manager)->get('/pos/marketing/page-help')->assertOk()->assertDontSee('name="answer"', false);
    }

    public function test_no_means_no_and_staff_can_take_a_request_back(): void
    {
        $this->ask();
        $this->answer('no');
        $this->ask(['words' => 'Second']);
        $this->actingAs($this->admin)->post('/admin/page-help/'.$this->row()->id.'/withdraw')->assertRedirect();
        $this->answer('yes')->assertStatus(409);
        RaMarketing::publishDue();
        $this->assertSame([], FakeSocialPublisher::$published);
        $this->assertSame(0, DB::table('ra_social_posts')->count());
    }

    public function test_always_allow_covers_routine_jobs_only_and_can_be_turned_off(): void
    {
        $this->ask();
        $this->answer('always');
        $this->ask(['words' => 'Next one']);
        $this->assertSame(['approved', 'always'], [$this->row()->status, $this->row()->decided_via]);
        $this->ask(['job' => 'details', 'words' => 'New opening hours']);
        $this->assertSame('pending', $this->row()->status);
        $this->answer('always')->assertStatus(422);
        $this->assertSame('pending', $this->row()->status);
        // Off again: the one it let through is stopped, the one with its own Yes still goes.
        $this->actingAs($this->owner)->post('/pos/marketing/page-help/always', ['place' => 'facebook', 'on' => 0]);
        RaMarketing::publishDue();
        $this->assertSame(['Screens fixed today'], array_column(FakeSocialPublisher::$published, 'caption'));
        $this->ask(['words' => 'After']);
        $this->assertSame('pending', $this->row()->status);
    }

    public function test_always_allow_is_per_page_and_ends_with_the_connection_or_the_owner(): void
    {
        $this->actingAs($this->owner)->post('/pos/marketing/page-help/always', ['place' => 'facebook', 'on' => 1])->assertSessionHasNoErrors();
        $this->connect('tiktok');
        $this->assertSame(['facebook'], array_keys(RaPageHelp::always($this->shop)));
        $this->owner->forceFill(['ra_status' => 'suspended'])->save();
        $this->assertSame([], RaPageHelp::always($this->shop));
        $this->owner->forceFill(['ra_status' => 'active'])->save();
        $this->travel(5)->minutes();
        RaMarketing::disconnect($this->shop, $this->owner->id, 'facebook');
        $this->connect('facebook');
        $this->assertSame([], RaPageHelp::always($this->shop));
        $this->actingAs($this->manager)->post('/pos/marketing/page-help/always', ['place' => 'facebook', 'on' => 1])->assertForbidden();
    }

    public function test_a_swapped_page_needs_a_new_yes_even_after_approval(): void
    {
        $this->ask();
        $this->answer('yes');
        $this->connect('facebook', 'page-2');
        RaMarketing::publishDue();
        $this->assertSame([], FakeSocialPublisher::$published);
        $this->assertSame('stopped', RaPageHelp::state($this->row()));
        $this->ask();
        $this->connect('facebook', 'page-3');
        $this->answer('yes')->assertStatus(409);
    }

    public function test_requests_and_hand_jobs_run_out_and_hand_jobs_record_what_changed(): void
    {
        $this->ask(['job' => 'comments', 'words' => 'Answer this week\'s questions']);
        $id = $this->row()->id;
        $this->actingAs($this->admin)->post("/admin/page-help/$id/done", ['note' => 'x'])->assertStatus(409);
        $this->answer('yes');
        $this->actingAs($this->admin)->post("/admin/page-help/$id/done", [])->assertSessionHasErrors('note');
        $this->post("/admin/page-help/$id/done", ['note' => 'Answered four comments'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get('/pos/marketing/page-help')->assertSee('Answered four comments');
        $this->ask(['job' => 'photos']);
        $this->travel(8)->days();
        $this->answer('yes')->assertStatus(409);
        $this->assertSame('expired', RaPageHelp::state($this->row()));
    }

    public function test_bad_requests_are_refused_and_a_double_press_asks_once(): void
    {
        $this->ask(['place' => 'instagram'])->assertSessionHasErrors('place');
        $this->connect('tiktok');
        $this->ask(['place' => 'tiktok', 'job' => 'comments'])->assertSessionHasErrors('job');
        $this->ask(['place' => 'tiktok'])->assertSessionHasErrors('design_id');
        $foreign = DB::table('ra_design_jobs')->insertGetId(['ra_shop_id' => $this->other, 'product_key' => 'b', 'kind' => 'banner', 'provider' => 'fake', 'prompt' => 'p', 'size' => '1x1', 'status' => 'done', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->ask(['design_id' => $foreign])->assertSessionHasErrors('design_id');
        $this->ask(['shop_id' => $this->other])->assertSessionHasErrors('place');
        $key = (string) Str::uuid();
        $this->ask(['request_key' => $key]);
        $this->ask(['request_key' => $key])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_page_help_requests')->count());
        $this->actingAs($this->admin)->get('/admin/page-help?shop='.$this->shop)->assertOk()->assertSee('Ask Promo Phones')->assertDontSee('Other Shop');
    }

    public function test_google_posts_join_the_google_queue(): void
    {
        DB::table('ra_gbp_connections')->insert(['ra_shop_id' => $this->shop, 'refresh_token' => 'x', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->ask(['place' => 'gbp'])->assertSessionHasErrors('branch_id');
        $this->ask(['place' => 'gbp', 'branch_id' => $this->branch, 'words' => 'Call 01282 555010 now'])->assertSessionHasErrors('words');
        $this->ask(['place' => 'gbp', 'branch_id' => $this->branch])->assertSessionHasNoErrors();
        $this->answer('yes');
        RaMarketing::publishDue();
        $this->assertSame([$this->branch, $this->owner->id], array_values((array) DB::table('ra_gbp_posts')->first(['ra_branch_id', 'decided_by'])));
    }

    public function test_the_owner_answers_from_the_phone_app(): void
    {
        $this->ask();
        $id = $this->row()->id;
        // One stand-in for the phone sign-in: a route keeps its controller, so swapping mocks would not reach it.
        $who = $this->manager;
        $m = \Mockery::mock(\App\Services\RaMobileStaff::class)->makePartial();
        $m->shouldReceive('enabled')->andReturn(true);
        $m->shouldReceive('authenticate')->andReturnUsing(function () use (&$who) { return [$who, (object) ['id' => 1]]; });
        $this->app->instance(\App\Services\RaMobileStaff::class, $m);
        $as = function (User $u) use (&$who) { $who = $u; };
        $as($this->manager);
        $this->postJson("/api/v1/staff/page-help/$id", ['answer' => 'yes'])->assertForbidden();
        $as($this->stranger);
        $this->getJson('/api/v1/staff/page-help')->assertOk()->assertJsonCount(0, 'waiting');
        $this->postJson("/api/v1/staff/page-help/$id", ['answer' => 'yes'])->assertNotFound();
        $as($this->owner);
        $this->getJson('/api/v1/staff/page-help')->assertOk()->assertJsonPath('waiting.0.words', 'Screens fixed today')->assertJsonPath('pages.0.always', false);
        $this->postJson("/api/v1/staff/page-help/$id", ['answer' => 'always'])->assertOk()->assertJsonCount(0, 'waiting')->assertJsonPath('pages.0.always', true);
        $this->assertSame('app', $this->row()->decided_via);
        $this->postJson('/api/v1/staff/page-help/always', ['place' => 'facebook', 'on' => false])->assertOk()->assertJsonPath('pages.0.always', false);
        config(['ra_page_help.enabled' => false]);
        $this->getJson('/api/v1/staff/page-help')->assertNotFound();
    }

    public function test_a_phone_alert_goes_to_owners_only(): void
    {
        $this->ask();
        $e = collect(\App\Services\RaMobilePush::pending())->firstWhere('kind', 'page_help');
        $this->assertSame([$this->shop, ['owner']], [$e['shop'], $e['roles']]);
    }
}
