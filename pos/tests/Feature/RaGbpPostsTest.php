<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaGbpPosts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaGbpPostsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private User $owner;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Europe/London'));
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Offer Phones', 'slug' => 'offer-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'city' => 'Burnley', 'is_active' => 1] + $now);
        foreach (range(1, 7) as $d) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->branch, 'weekday' => $d, 'closed' => $d === 7, 'opens' => '09:00', 'closes' => '17:00'] + $now);
        $mk = fn ($role, $email) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $mk('owner', 'owner@offers.test');
        $this->manager = $mk('manager', 'manager@offers.test');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id] + $now);
    }

    private function sale(string $at): void
    {
        DB::table('ra_sales')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'subtotal_pence' => 1000, 'vat_pence' => 200, 'total_pence' => 1200,
            'paid_pence' => 1200, 'payment_method' => 'cash', 'status' => 'completed', 'created_at' => $at, 'updated_at' => $at]);
    }

    public function test_suggestions_find_the_quiet_day_slow_stock_and_christmas(): void
    {
        // Eight weeks: 4 sales on Mon, Wed-Sat, 1 on Tuesdays.
        for ($w = 1; $w <= 8; $w++) {
            foreach ([1, 3, 4, 5, 6] as $d) for ($i = 0; $i < 4; $i++) $this->sale(CarbonImmutable::parse('2026-12-01')->subWeeks($w)->startOfWeek()->addDays($d - 1)->setTime(11, $i)->toDateTimeString());
            $this->sale(CarbonImmutable::parse('2026-12-01')->subWeeks($w)->startOfWeek()->addDay()->setTime(11, 0)->toDateTimeString());
        }
        $old = ['created_at' => '2026-08-01 10:00:00', 'updated_at' => '2026-08-01 10:00:00'];
        foreach ([['Old Case', 1500, 6], ['Old Charger', 2000, 4], ['Selling Cable', 900, 5]] as $i => [$name, $price, $qty]) {
            $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'S'.$i, 'name' => $name, 'price_pence' => $price] + $old);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $p, 'quantity' => $qty] + $old);
            if ($name === 'Selling Cable') {
                $sale = DB::table('ra_sales')->orderByDesc('id')->value('id');
                DB::table('ra_sale_lines')->insert(['ra_sale_id' => $sale, 'ra_product_id' => $p, 'product_name' => $name, 'sku' => 'S'.$i, 'quantity' => 1,
                    'unit_pence' => $price, 'line_pence' => $price, 'vat_bps' => 2000, 'vat_pence' => 150, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $s = collect(RaGbpPosts::suggestions($this->shop, DB::table('ra_branches')->find($this->branch)))->keyBy('key');
        $this->assertSame(['quiet-2', 'slow-stock', 'christmas-2026'], $s->keys()->all());
        $this->assertSame('Tuesday repair offer: 10% off', $s['quiet-2']['title']);
        $this->assertSame('2026-12-08', $s['quiet-2']['starts_on']);
        $this->assertSame('Old Case, Old Charger', $s['slow-stock']['applies_to']);
        $this->assertSame(['2026-12-03', '2026-12-24'], [$s['christmas-2026']['starts_on'], $s['christmas-2026']['ends_on']]);
    }

    public function test_manager_promotion_waits_then_owner_approval_creates_the_offer_post(): void
    {
        $this->actingAs($this->manager)->get('/pos/seo/posts?use=christmas-2026')->assertOk()->assertSee('free screen protector', false)->assertSee('Send to owner for approval');
        $form = ['branch_id' => $this->branch, 'rec_key' => 'christmas-2026', 'title' => 'Christmas: free screen protector', 'offer_kind' => 'extra',
            'applies_to' => 'Free screen protector with any screen repair', 'starts_on' => '2026-12-03', 'ends_on' => '2026-12-24', 'terms' => 'One per repair.'];
        $this->post('/pos/seo/posts/promotion', $form)->assertSessionHas('message', 'Sent to the shop owner for approval.');
        $this->assertSame(0, DB::table('ra_gbp_posts')->count());
        $id = DB::table('ra_seo_promotions')->value('id');
        $this->post("/pos/seo/posts/promotion/$id/decide", ['decision' => 'approve'])->assertForbidden();
        $this->get('/pos/seo/posts')->assertSee('Already proposed');
        $this->actingAs($this->owner)->post("/pos/seo/posts/promotion/$id/decide", ['decision' => 'approve'])->assertRedirect();
        $post = DB::table('ra_gbp_posts')->first();
        $this->assertSame(['offer', 'approved', 'not_connected', (int) $id], [$post->type, $post->status, $post->google_state, (int) $post->ra_seo_promotion_id]);
        $this->assertSame('Christmas: free screen protector. Free screen protector with any screen repair at Offer Phones High Street, 3 Dec to 24 Dec 2026.', $post->body);
        $this->post("/pos/seo/posts/promotion/$id/decide", ['decision' => 'reject'])->assertStatus(409);
        $this->get('/pos/seo/posts')->assertSee('copy by hand (not connected)')->assertSee('Staff apply it by hand at the till');
    }

    public function test_validation_blocks_phone_numbers_big_discounts_and_bad_links(): void
    {
        $this->actingAs($this->owner);
        $base = ['branch_id' => $this->branch, 'title' => 'Ten off', 'offer_kind' => 'percent', 'value' => 10, 'applies_to' => 'Repairs', 'starts_on' => '2026-12-02', 'ends_on' => '2026-12-20'];
        $this->post('/pos/seo/posts/promotion', ['value' => 80] + $base)->assertSessionHasErrors('value');
        $this->post('/pos/seo/posts/promotion', ['applies_to' => 'Call 01282 123456 to book'] + $base)->assertSessionHasErrors('applies_to');
        $this->post('/pos/seo/posts/promotion', ['starts_on' => '2026-11-01'] + $base)->assertSessionHasErrors('starts_on');
        $this->post('/pos/seo/posts/promotion', ['offer_kind' => 'amount', 'value' => 5] + $base)->assertSessionHas('message');
        $this->assertSame(500, (int) DB::table('ra_seo_promotions')->value('value'));
        $this->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'update', 'body' => 'Ring us on +44 7700 900123'])->assertSessionHasErrors('body');
        $this->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'update', 'body' => 'New tools', 'cta_type' => 'BOOK', 'cta_url' => 'javascript:alert(1)'])->assertSessionHasErrors('cta_url');
        $this->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'offer', 'body' => 'Offer'])->assertSessionHasErrors(['title', 'starts_on']);
        $this->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'update', 'body' => 'We now fix games consoles.', 'cta_type' => 'LEARN_MORE', 'cta_url' => 'https://shop.example/'])
            ->assertSessionHas('message', 'Post approved.');
        $this->assertSame('approved', DB::table('ra_gbp_posts')->value('status'));
    }

    public function test_other_shops_and_cashiers_are_kept_out(): void
    {
        $this->actingAs($this->manager)->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'update', 'body' => 'Hello'])->assertRedirect();
        $id = DB::table('ra_gbp_posts')->value('id');
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Rival', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $other, 'name' => 'R', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $rival = User::query()->forceCreate(['name' => 'R', 'email' => 'r@offers.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($rival)->post("/pos/seo/posts/post/$id/decide", ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($rival)->get('/pos/seo/posts?branch='.$this->branch)->assertForbidden();
        $cashier = User::query()->forceCreate(['name' => 'C', 'email' => 'c@offers.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($cashier)->get('/pos/seo/posts')->assertForbidden();
        $this->assertSame('pending', DB::table('ra_gbp_posts')->value('status'));
    }
}
