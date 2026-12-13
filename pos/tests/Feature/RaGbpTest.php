<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaGbp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaGbpTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $other;
    private int $branch;
    private int $branch2;
    private User $owner;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Gbp Phones', 'slug' => 'gbp-phones', 'contact_email' => 'g@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Rival Phones', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'address' => '1 High Street', 'city' => 'Burnley',
            'postcode' => 'BB11 1AA', 'landline' => '01282 000000', 'is_active' => 1] + $now);
        $this->branch2 = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market', 'city' => 'Nelson', 'is_active' => 1] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Rival', 'is_active' => 1] + $now);
        foreach (range(1, 7) as $d) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->branch, 'weekday' => $d, 'closed' => $d === 7, 'opens' => $d === 7 ? null : '09:00', 'closes' => $d === 7 ? null : '17:30'] + $now);
        DB::table('ra_repair_services')->insert(['ra_shop_id' => $this->shop, 'device_brand' => 'Apple', 'device_model' => 'iPhone 15', 'repair_name' => 'Screen Repair',
            'model_key' => 'iphone 15', 'repair_key' => 'screen', 'price_pence' => 8900, 'is_active' => 1, 'publish_website' => 1] + $now);
        $mk = fn ($role, $email) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $mk('owner', 'owner@gbp.test');
        $this->manager = $mk('manager', 'manager@gbp.test');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id] + $now);
    }

    public function test_bank_holidays_for_england_and_wales(): void
    {
        $this->assertSame([
            '2026-01-01' => "New Year's Day", '2026-04-03' => 'Good Friday', '2026-04-06' => 'Easter Monday', '2026-05-04' => 'Early May bank holiday',
            '2026-05-25' => 'Spring bank holiday', '2026-08-31' => 'Summer bank holiday', '2026-12-25' => 'Christmas Day', '2026-12-28' => 'Boxing Day (substitute day)',
        ], RaGbp::bankHolidays(2026));
        $h27 = RaGbp::bankHolidays(2027);
        $this->assertSame('Good Friday', $h27['2027-03-26']);
        $this->assertSame('Christmas Day (substitute day)', $h27['2027-12-27']);
        $this->assertSame('Boxing Day (substitute day)', $h27['2027-12-28']);
        $this->assertSame("New Year's Day (substitute day)", RaGbp::bankHolidays(2028)['2028-01-03']);
        $this->assertSame('Boxing Day', RaGbp::bankHolidays(2022)['2022-12-26']);
        $this->assertSame('Christmas Day (substitute day)', RaGbp::bankHolidays(2022)['2022-12-27']);
        $this->assertArrayHasKey('2026-12-25', RaGbp::upcomingHolidays(CarbonImmutable::parse('2026-12-13'), 30));
        $this->assertArrayHasKey('2027-01-01', RaGbp::upcomingHolidays(CarbonImmutable::parse('2026-12-13'), 30));
    }

    public function test_score_rises_as_the_owner_fills_the_profile(): void
    {
        $page = fn () => $this->actingAs($this->owner)->get('/pos/seo/google?branch='.$this->branch)->assertOk();
        $start = $this->score();
        $page()->assertSee('Google Business Profile')->assertSee('Set your main category')->assertSee('Not connected to Google yet');
        $this->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'primary_category' => 'Mobile phone repair shop',
            'extra_categories' => ['Electronics repair shop'], 'description' => str_repeat('Phone and tablet repairs in Burnley. ', 8),
            'website_url' => 'https://www.gbp.example/', 'attributes' => ['card_payments', 'walk_ins', 'same_day']])->assertRedirect();
        $p = RaGbp::profile($this->shop, $this->branch);
        $this->assertSame('Mobile phone repair shop', $p->primary_category);
        $this->assertSame(['card_payments' => true, 'walk_ins' => true, 'same_day' => true], $p->attributes);
        $this->assertSame('approved', DB::table('ra_gbp_changes')->value('status'));
        $this->assertGreaterThanOrEqual($start + 37, $this->score());
        $this->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'website_url' => 'http://not-secure.example'])->assertSessionHasErrors('website_url');
        $this->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'attributes' => ['made_up']])->assertSessionHasErrors('attributes.0');
    }

    public function test_manager_changes_wait_for_the_owner(): void
    {
        $this->actingAs($this->manager)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'primary_category' => 'Electronics store'])
            ->assertSessionHas('message', 'Sent to the shop owner for approval.');
        $this->assertNull(RaGbp::profile($this->shop, $this->branch)->primary_category);
        $id = (int) DB::table('ra_gbp_changes')->value('id');
        // Managers cannot approve, and cannot reach a branch they are not assigned to.
        $this->post('/pos/seo/google/changes/'.$id, ['branch_id' => $this->branch, 'decision' => 'approve'])->assertForbidden();
        $this->get('/pos/seo/google?branch='.$this->branch2)->assertForbidden();
        $this->post('/pos/seo/google/profile', ['branch_id' => $this->branch2, 'primary_category' => 'X'])->assertForbidden();
        // Another shop's owner cannot decide it.
        $rival = User::query()->forceCreate(['name' => 'R', 'email' => 'r@gbp.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->other]);
        $this->actingAs($rival)->post('/pos/seo/google/changes/'.$id, ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/seo/google?branch='.$this->branch)->assertSee('Profile: primary category')->assertSee('Approve');
        $this->post('/pos/seo/google/changes/'.$id, ['branch_id' => $this->branch, 'decision' => 'approve', 'note' => 'ok'])->assertRedirect();
        $this->assertSame('Electronics store', RaGbp::profile($this->shop, $this->branch)->primary_category);
        $this->assertSame('approved', DB::table('ra_gbp_changes')->where('id', $id)->value('status'));
        $this->post('/pos/seo/google/changes/'.$id, ['branch_id' => $this->branch, 'decision' => 'reject'])->assertStatus(409);
    }

    public function test_recommendations_apply_rebuilt_values_and_do_not_duplicate(): void
    {
        $this->actingAs($this->manager)->post('/pos/seo/google/recommendation', ['branch_id' => $this->branch, 'key' => 'description'])->assertRedirect();
        $this->post('/pos/seo/google/recommendation', ['branch_id' => $this->branch, 'key' => 'description'])->assertSessionHas('message', 'Already waiting for approval.');
        $this->assertSame(1, DB::table('ra_gbp_changes')->count());
        $payload = json_decode(DB::table('ra_gbp_changes')->value('payload'), true);
        $this->assertStringContainsString('Burnley', $payload['description']);
        $this->assertStringContainsString('screen repair', $payload['description']);
        $this->assertLessThanOrEqual(RaGbp::DESCRIPTION_MAX, mb_strlen($payload['description']));
        $this->actingAs($this->owner)->get('/pos/seo/google?branch='.$this->branch)->assertSee('Waiting for approval');
        $this->post('/pos/seo/google/recommendation', ['branch_id' => $this->branch, 'key' => 'primary_category'])->assertSessionHas('message', 'Recommendation applied.');
        $this->assertSame('Mobile phone repair shop', RaGbp::profile($this->shop, $this->branch)->primary_category);
        $this->post('/pos/seo/google/recommendation', ['branch_id' => $this->branch, 'key' => 'primary_category'])->assertNotFound();
        $this->post('/pos/seo/google/recommendation', ['branch_id' => $this->branch, 'key' => 'made-up'])->assertNotFound();
    }

    public function test_holiday_hours_close_online_dispatch_and_can_be_removed(): void
    {
        $day = CarbonImmutable::now('Europe/London')->addDays(10)->toDateString();
        $this->actingAs($this->owner)->post('/pos/seo/google/hours', ['branch_id' => $this->branch, 'day' => $day, 'closed' => 1, 'label' => 'Staff training', 'close_dispatch' => 1])
            ->assertSessionHas('message', 'Holiday hours saved.');
        $this->assertTrue(DB::table('ra_branch_closures')->where('ra_branch_id', $this->branch)->where('closed_on', $day)->exists());
        $this->post('/pos/seo/google/hours', ['branch_id' => $this->branch, 'day' => CarbonImmutable::now()->addDays(11)->toDateString(), 'closed' => 0, 'opens' => '10:00', 'closes' => '09:00'])
            ->assertSessionHasErrors('closes');
        $this->post('/pos/seo/google/hours', ['branch_id' => $this->branch, 'day' => '2020-01-01', 'closed' => 1])->assertSessionHasErrors('day');
        $late = CarbonImmutable::now('Europe/London')->addDays(12)->toDateString();
        $this->post('/pos/seo/google/hours', ['branch_id' => $this->branch, 'day' => $late, 'closed' => 0, 'opens' => '10:00', 'closes' => '14:00'])->assertRedirect();
        $this->assertFalse(DB::table('ra_branch_closures')->where('closed_on', $late)->exists());
        $this->get('/pos/seo/google?branch='.$this->branch)->assertSee('Staff training')->assertSee('10:00–14:00');
        $this->post('/pos/seo/google/hours/remove', ['branch_id' => $this->branch, 'day' => $day, 'open_dispatch' => 1])->assertRedirect();
        $this->assertFalse(DB::table('ra_gbp_special_hours')->where('day', $day)->exists());
        $this->assertFalse(DB::table('ra_branch_closures')->where('closed_on', $day)->exists());
    }

    public function test_cashiers_and_other_shops_are_kept_out(): void
    {
        $cashier = User::query()->forceCreate(['name' => 'C', 'email' => 'c@gbp.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($cashier)->get('/pos/seo/google')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/seo/google?branch='.DB::table('ra_branches')->where('ra_shop_id', $this->other)->value('id'))->assertForbidden();
    }

    private function score(): int
    {
        $b = DB::table('ra_branches')->find($this->branch);
        $p = RaGbp::profile($this->shop, $this->branch);
        return RaGbp::completeness($b, $p, RaGbp::context($this->shop, $b, []))['score'];
    }
}
