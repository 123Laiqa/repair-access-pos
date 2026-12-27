<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaKeepFree;
use App\Services\RaPlatformAccounts;
use App\Services\ShopJobs\JobWords;
use App\Services\ShopJobs\ShopJobs as J;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The five set jobs in the Repair Agent plans. */
class RaShopJobsTest extends TestCase
{
    use RefreshDatabase;

    private User $a;
    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-20 11:00:00'); // a Wednesday
        config(['ra_shop_jobs.shops' => 'all', 'mail.default' => 'array', 'ra_agent_pro.enabled' => true]);
        $this->a = $this->shop('a'); $this->b = $this->shop('b');
        RaKeepFree::set(true, (int) $this->a->id);
    }

    private function shop(string $k): User
    {
        $s = RaShop::create(['name' => "Shop $k", 'slug' => "shop-$k", 'contact_email' => "$k@example.test", 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'High Street', 'is_active' => true, 'email' => "branch-$k@example.test", 'address' => '1 Test Street']);
        return $this->person("owner-$k", 'owner', $s->id);
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function repair(User $o, array $with = [], ?string $email = 'sam@example.test'): int
    {
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $o->ra_shop_id, 'name' => 'Sam Smith', 'phone' => '07700900123', 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_repairs')->insertGetId($with + ['ra_shop_id' => $o->ra_shop_id, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $o->ra_shop_id)->value('id'), 'ra_customer_id' => $c, 'created_by' => $o->id,
            'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Screen', 'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function move(int $id, string $to): void
    {
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $id, 'old_status' => 'in_progress', 'new_status' => $to, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repairs')->where('id', $id)->update(['status' => $to]);
    }

    private function on(User $u, string $job, array $d = []): void
    {
        $this->actingAs($u)->post("/pos/shop-jobs/$job", $d + ['enabled' => 1])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function mails(): \Illuminate\Support\Collection
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage());
    }

    private function to(string $e): \Illuminate\Support\Collection
    {
        return $this->mails()->filter(fn ($m) => $m->getTo()[0]->getAddress() === $e)->values();
    }

    public function test_off_by_default_and_owners_and_managers_only(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_shop_jobs.php'))['shops']);
        $this->actingAs($this->person('till', 'cashier', $this->a->ra_shop_id))->get('/pos/shop-jobs')->assertNotFound();
        $page = $this->actingAs($this->a)->get('/pos/shop-jobs')->assertOk();
        foreach (J::JOBS as [$name]) $page->assertSee($name);
        config(['ra_marketing.enabled' => true, 'ra_marketing.plans' => true]);
        $this->get('/pos/marketing/plans')->assertOk()->assertSee('<li>Late repair messages</li>', false);
        $page->assertDontSee('Suggest new wording')->assertDontSee('Text message');
        config(['ra_shop_jobs.shops' => '0']);
        $this->get('/pos/shop-jobs')->assertNotFound(); $this->post('/pos/shop-jobs/stock', ['enabled' => 1])->assertNotFound(); $this->get('/pos/shop-jobs/late')->assertNotFound();
        $id = $this->repair($this->a, ['due_date' => '2027-01-10']); DB::table('ra_shop_jobs')->insert(['ra_shop_id' => $this->a->ra_shop_id, 'job' => 'late', 'enabled' => true, 'enabled_at' => now()]);
        $this->artisan('ra:shop-jobs')->assertSuccessful(); $this->assertDatabaseCount('ra_shop_job_runs', 0); $this->assertCount(0, $this->mails());
    }

    public function test_super_admin_chooses_the_jobs_in_each_plan(): void
    {
        $boss = $this->person('boss', 'super_admin', $this->a->ra_shop_id); $boss->forceFill(['ra_shop_id' => null])->save(); $shop = (int) $this->a->ra_shop_id;
        $this->actingAs($this->a)->get('/admin/shop-jobs')->assertForbidden();
        $this->actingAs($boss)->get('/admin/shop-jobs')->assertOk()->assertSee('Daily summary');
        $in = []; foreach (J::PLANS as $p => $_) foreach (J::JOBS as $j => $_2) $in[$p][$j] = 1;
        unset($in['agent-lite']['summary']); $this->post('/admin/shop-jobs', ['in' => $in])->assertRedirect();
        $this->assertTrue(J::allows($shop, 'summary')); // Keep it free: every job in any plan
        $plan = fn (string $k) => DB::table('ra_marketing_plans')->where('key', $k)->value('id');
        DB::table('ra_marketing_plan_requests')->insert(['ra_shop_id' => $shop, 'plan_id' => $plan('agent-lite'), 'requested_by' => $this->a->id, 'status' => 'subscribed', 'price_pence' => 900, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['collect', 'stock', 'late', 'reviews'], J::allowed($shop));
        $this->actingAs($this->a)->get('/pos/shop-jobs')->assertSee('Your plan does not include this job.'); $this->post('/pos/shop-jobs/summary', ['enabled' => 1])->assertForbidden();
        RaKeepFree::set(false, (int) $boss->id);
        $this->assertCount(4, J::allowed($shop)); $this->assertSame([], J::allowed((int) $this->b->ra_shop_id)); // no plan, no jobs
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $this->b->ra_shop_id, 'tier' => 'premium', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('agent-plus', J::plan((int) $this->b->ra_shop_id)); $this->assertCount(5, J::allowed((int) $this->b->ra_shop_id));
    }

    public function test_collection_reminders_go_once_on_each_day_in_the_shops_name(): void
    {
        $old = $this->repair($this->a, [], 'old@example.test'); $this->move($old, 'ready'); $this->travel(2)->days();
        $this->on($this->a, 'collect', ['days' => [1, 7, 30]]);
        $r = $this->repair($this->a); $this->move($r, 'ready'); $gone = $this->repair($this->a, [], 'gone@example.test'); $this->move($gone, 'ready');
        $none = $this->repair($this->a, [], null); $this->move($none, 'ready'); $other = $this->repair($this->b, [], 'other@example.test'); $this->move($other, 'ready');
        J::run(); $this->assertCount(0, $this->mails());
        $this->travel(1)->days(); $this->move($gone, 'collected');
        J::run(); J::run();
        $this->assertCount(1, $this->mails()); $m = $this->to('sam@example.test')[0];
        $this->assertSame('Your Apple iPhone 13 is still here, ready to collect', $m->getSubject()); $this->assertSame('Shop a', $m->getFrom()[0]->getName()); $this->assertSame('branch-a@example.test', $m->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('Hi Sam,', $m->getTextBody()); $this->assertStringContainsString('1 Test Street', $m->getTextBody()); $this->assertStringNotContainsString('{{', $m->getHtmlBody());
        $this->assertDatabaseHas('ra_shop_job_runs', ['ra_repair_id' => $none, 'status' => 'skipped', 'reason' => 'no_email']);
        $this->travel(6)->days(); $this->travel(12)->hours(); J::run(); $this->assertCount(1, $this->to('sam@example.test')); // 11pm: nothing at night
        $this->travel(11)->hours(); J::run(); $this->assertCount(2, $this->to('sam@example.test'));
        $this->assertCount(1, $this->to('old@example.test')); // its first day was before the job was on
        $this->move($r, 'collected'); $this->travel(24)->days(); J::run(); $this->assertCount(2, $this->to('sam@example.test'));
        $this->actingAs($this->a)->post('/pos/shop-jobs/collect', ['enabled' => 1, 'days' => []])->assertSessionHasErrors('days');
    }

    public function test_low_stock_tells_the_owner_once_and_never_orders(): void
    {
        $shop = (int) $this->a->ra_shop_id; $branch = DB::table('ra_branches')->where('ra_shop_id', $shop)->value('id');
        $item = function (string $n, int $q, int $min = 0, ?User $o = null) use ($shop, $branch) {
            $s = $o ? $o->ra_shop_id : $shop; $b = $o ? DB::table('ra_branches')->where('ra_shop_id', $s)->value('id') : $branch;
            $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $s, 'name' => $n, 'sku' => 'S-'.$n, 'category' => 'Cases', 'price_pence' => 100, 'vat_bps' => 2000, 'serialized' => 0, 'cost_pence' => 10, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $s, 'ra_branch_id' => $b, 'ra_product_id' => $p, 'quantity' => $q, 'created_at' => now(), 'updated_at' => now()]);
            if ($min) DB::table('ra_stock_thresholds')->insert(['ra_shop_id' => $s, 'ra_branch_id' => $b, 'ra_product_id' => $p, 'minimum_quantity' => $min, 'created_at' => now(), 'updated_at' => now()]);
            return $p;
        };
        $item('Cable', 1, 5); $item('Case', 2); $full = $item('Glass', 20, 5); $item('Secret', 0, 5, $this->b);
        $this->on($this->a, 'stock', ['level' => 3]); J::run(); J::run();
        $run = DB::table('ra_shop_job_runs')->where('job', 'stock')->get(); $this->assertCount(1, $run);
        $this->assertSame('2 items are running low', $run[0]->subject); $this->assertStringContainsString('Cable (S-Cable). 1 left, your level is 5. Order 9.', $run[0]->body); $this->assertStringContainsString('Case (S-Case). 2 left, your level is 3. Order 4.', $run[0]->body);
        $this->assertStringNotContainsString('Glass', $run[0]->body); $this->assertStringNotContainsString('Secret', $run[0]->body);
        $this->assertCount(1, $this->to('owner-a@example.test')); $this->assertCount(1, $this->mails()); $this->assertDatabaseHas('ra_user_notifications', ['user_id' => $this->a->id, 'kind' => 'shop-job', 'path' => '/pos/shop-jobs/'.$run[0]->id]);
        $this->actingAs($this->a)->get('/pos/shop-jobs/'.$run[0]->id)->assertOk()->assertSee('Nothing has been ordered'); $this->actingAs($this->b)->get('/pos/shop-jobs/'.$run[0]->id)->assertNotFound();
        DB::table('ra_stocks')->where('ra_product_id', $full)->update(['quantity' => 1]); J::run(); $this->assertCount(1, $this->mails()); // one a day
        $this->travel(1)->days(); J::run(); J::run(); $this->assertCount(2, $this->mails()); $this->travel(1)->days(); J::run(); $this->assertCount(2, $this->mails());
        $this->assertDatabaseCount('ra_purchase_orders', 0);
    }

    public function test_the_summary_goes_at_closing_time_with_the_pos_figures(): void
    {
        $shop = (int) $this->a->ra_shop_id; $branch = DB::table('ra_branches')->where('ra_shop_id', $shop)->value('id');
        for ($d = 1; $d <= 7; $d++) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $branch, 'weekday' => $d, 'closed' => $d === 7, 'opens' => $d === 7 ? null : '09:00', 'closes' => $d === 7 ? null : '17:30', 'created_at' => now(), 'updated_at' => now()]);
        $this->on($this->a, 'summary');
        foreach ([[$this->a, 'cash', 5000], [$this->a, 'card', 3000], [$this->b, 'cash', 99900]] as [$o, $how, $p]) {
            $b = DB::table('ra_branches')->where('ra_shop_id', $o->ra_shop_id)->value('id');
            $s = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $o->ra_shop_id, 'ra_branch_id' => $b, 'user_id' => $o->id, 'subtotal_pence' => $p, 'vat_pence' => 0, 'total_pence' => $p, 'paid_pence' => $p, 'tendered_pence' => $p, 'change_pence' => 0, 'payment_method' => $how, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_payments')->insert(['ra_sale_id' => $s, 'method' => $how, 'amount_pence' => $p, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->repair($this->a, ['due_date' => '2027-01-18']); $this->move($this->repair($this->a, ['due_date' => '2027-01-21']), 'ready');
        J::run(); $this->assertCount(0, $this->mails());
        $this->travelTo(Carbon::parse('2027-01-20 17:35')); J::run(); J::run();
        $this->assertCount(1, $this->mails()); $m = $this->to('owner-a@example.test')[0]; $this->assertSame('Your day: Wednesday 20 January', $m->getSubject());
        foreach (['Sales: £80.00', 'Repairs booked in: 2', 'Repairs finished: 1', 'Repairs running late: 1', 'Cash taken: £50.00'] as $l) $this->assertStringContainsString($l, $m->getTextBody());
        $this->travelTo(Carbon::parse('2027-01-24 17:35')); $this->assertNull(J::closing($shop)); J::run(); $this->assertCount(1, $this->mails()); // Sunday, shut
        $this->on($this->a, 'summary', ['time' => '18:15']); $this->travelTo(Carbon::parse('2027-01-24 18:20')); J::run(); $this->assertCount(2, $this->mails()); // the shop's own time wins
    }

    public function test_late_repairs_wait_for_a_person_to_send(): void
    {
        $id = $this->repair($this->a, ['due_date' => '2027-01-18']); $phone = $this->repair($this->a, ['due_date' => '2027-01-19'], null); $this->repair($this->a, ['due_date' => '2027-01-20']); $theirs = $this->repair($this->b, ['due_date' => '2027-01-18']);
        $this->on($this->a, 'late'); J::run(); J::run();
        $this->assertCount(0, $this->mails()); $this->assertSame(2, DB::table('ra_shop_job_runs')->where('status', 'draft')->count()); $this->assertDatabaseHas('ra_user_notifications', ['user_id' => $this->a->id, 'title' => '2 repairs are late']);
        $this->actingAs($this->a)->get('/pos/shop-jobs/late')->assertOk()->assertSee('taking longer than we told you')->assertSee('Call them on');
        $run = DB::table('ra_shop_job_runs')->where('ra_repair_id', $id)->value('id');
        $this->on($this->b, 'late'); $this->actingAs($this->b)->post("/pos/shop-jobs/late/$run", ['do' => 'send', 'text' => 'x'])->assertNotFound();
        $this->actingAs($this->a)->post("/pos/shop-jobs/late/$run", ['do' => 'send', 'text' => 'Hi Sam, sorry.', 'date' => '2027-01-26'])->assertRedirect();
        $m = $this->to('sam@example.test')[0]; $this->assertSame("Hi Sam, sorry.\n\nWe now expect it to be ready on Tuesday 26 January.", $m->getTextBody()); $this->assertSame('2027-01-26', substr(DB::table('ra_repairs')->where('id', $id)->value('due_date'), 0, 10));
        $this->post("/pos/shop-jobs/late/$run", ['do' => 'send', 'text' => 'Again'])->assertSessionHasErrors('text'); $this->assertCount(1, $this->mails());
        $this->move($phone, 'ready'); J::run(); $this->assertSame(0, DB::table('ra_shop_job_runs')->where('ra_shop_id', $this->a->ra_shop_id)->where('status', 'draft')->count());
        $this->travelTo(Carbon::parse('2027-01-27 11:00')); J::run(); $this->assertDatabaseHas('ra_shop_job_runs', ['ra_repair_id' => $id, 'ref' => "$id:2027-01-26", 'status' => 'draft']); // late again: a new message
        J::erase((int) DB::table('ra_repairs')->where('id', $id)->value('ra_customer_id')); $this->assertSame(0, DB::table('ra_shop_job_runs')->where('ra_repair_id', $id)->whereNotNull('body')->count());
        $this->assertNotEmpty(array_filter(config('ra_eva_hands.person_only'), fn ($x) => preg_match('#^'.$x.'$#', "/pos/shop-jobs/late/$run")));
    }

    public function test_review_requests_need_a_link_and_use_the_shops_words(): void
    {
        $this->actingAs($this->a)->post('/pos/shop-jobs/reviews', ['enabled' => 1])->assertSessionHasErrors('link'); $this->assertFalse(J::on((int) $this->a->ra_shop_id, 'reviews'));
        $this->on($this->a, 'reviews', ['link' => 'https://g.page/r/shop-a/review', 'hours' => 2, 'subject' => 'Thanks {{customer_name}}', 'text' => "Hi {{customer_name}},\n\nCheers from {{shop_name}}."]);
        $this->assertDatabaseHas('ra_email_templates', ['ra_shop_id' => $this->a->ra_shop_id, 'base_key' => 'review_request']);
        $this->post('/pos/shop-jobs/reviews', ['enabled' => 1, 'link' => 'https://g.page/r/shop-a/review', 'subject' => 'x', 'text' => 'Hi {{password}}'])->assertSessionHasErrors();
        $this->move($this->repair($this->a), 'collected'); $this->move($this->repair($this->b, [], 'other@example.test'), 'collected');
        J::run(); $this->assertCount(0, $this->mails()); $this->travel(3)->hours(); J::run(); J::run();
        $this->assertCount(1, $this->mails()); $m = $this->to('sam@example.test')[0]; $this->assertSame('Thanks Sam', $m->getSubject());
        $this->assertStringContainsString('Cheers from Shop a.', $m->getTextBody()); $this->assertStringContainsString('https://g.page/r/shop-a/review', $m->getTextBody()); $this->assertStringContainsString('/pos/c/reviews/stop/', $m->getTextBody());
    }

    public function test_the_ai_only_suggests_words_and_never_sees_a_customer(): void
    {
        config(['ra_platform_accounts.enabled' => true, 'ra_agent_pro.paid_ai' => true]); $shop = (int) $this->a->ra_shop_id; $this->repair($this->a);
        DB::table('ra_agent_pro_settings')->insert(collect(['anthropic_on' => 1, 'openai_on' => 1, 'openai_model' => 'cheap-one', 'openai_in' => '1', 'openai_out' => '2'])->map(fn ($v, $k) => ['key' => $k, 'value' => (string) $v, 'created_at' => now(), 'updated_at' => now()])->values()->all());
        foreach (['anthropic', 'openai'] as $p) RaPlatformAccounts::save($p, ['api_key' => 'sk-test-synthetic-0000000000'], (int) $this->a->id);
        $say = 'Hi {{customer_name}}, your {{device}} is ready when you are. {{signature}}';
        Http::fake(['api.openai.com/*' => function () use (&$say) { return Http::response(['choices' => [['message' => ['content' => $say]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50]]); }]);
        $this->assertSame($say, JobWords::suggest($shop, 'collect'));
        Http::assertSent(function ($r) { $x = $r->body(); return str_contains($r->url(), 'openai') && !isset($r['tools']) && !preg_match('/Sam|0770|sam@|iPhone|Shop a/', $x); }); Http::assertNotSent(fn ($r) => str_contains($r->url(), 'anthropic')); // cheapest first
        $this->assertDatabaseHas('ra_agent_pro_use', ['ra_shop_id' => $shop, 'ai_calls' => 1, 'cost_micropence' => 200]);
        foreach (['Hi {{customer_name}}, 20% off! {{device}} {{signature}}', 'Hi there', 'Hi {{customer_name}} {{device}} {{phone}} {{signature}}', 'Hi {{customer_name}} {{device}} see https://x.test {{signature}}'] as $say) $this->assertNull(JobWords::suggest($shop, 'collect'), $say);
        $say = 'A lovely busy day.'; $this->assertSame($say, JobWords::summary($shop, ['Sales: £80.00'])); $say = 'You took £81 today.'; $this->assertNull(JobWords::summary($shop, ['Sales: £80.00']));
        $say = 'Hi {{customer_name}}, about {{device}}. {{signature}}'; $this->actingAs($this->a)->post('/pos/shop-jobs/words/late')->assertRedirect(); $this->get('/pos/shop-jobs')->assertSee($say, false); $this->assertDatabaseCount('ra_email_templates', 0);
    }

    public function test_a_shop_that_is_trying_them_out_never_writes_to_a_customer(): void
    {
        $this->assertSame('24', (require config_path('ra_shop_jobs.php'))['own_address_shops']);
        config(['ra_shop_jobs.own_address_shops' => (string) $this->a->ra_shop_id]);
        $this->on($this->a, 'collect', ['days' => [1]]); $this->on($this->a, 'late'); $this->on($this->a, 'stock', ['level' => 2]); $this->on($this->a, 'reviews', ['link' => 'https://www.google.com/maps', 'hours' => 0]);
        $this->on($this->b, 'collect', ['days' => [1]]);
        foreach ([$this->a, $this->b] as $o) $this->move($this->repair($o), 'ready');
        $this->move($this->repair($this->a, [], null), 'collected'); $this->repair($this->a, ['due_date' => '2027-01-18']);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->a->ra_shop_id, 'name' => 'Case', 'sku' => 'C1', 'is_active' => 1, 'price_pence' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->a->ra_shop_id, 'ra_product_id' => $p, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $this->a->ra_shop_id)->value('id'), 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Carbon::setTestNow(now()->addDay()->addMinute()); $this->artisan('ra:shop-jobs')->assertSuccessful();
        $this->actingAs($this->a)->get('/pos/shop-jobs/late')->assertOk()->assertSee('Message to a@example.test')->assertSee('never to a customer')->assertDontSee('sam@example.test');
        $this->post('/pos/shop-jobs/late/'.DB::table('ra_shop_job_runs')->where('job', 'late')->value('id'), ['do' => 'send', 'text' => 'Sorry it is late.'])->assertRedirect();
        $mine = $this->to('a@example.test'); $this->assertCount(4, $mine); $this->assertCount(3, $mine->filter(fn ($m) => str_starts_with($m->getSubject(), 'Test: ')));
        $this->assertCount(1, $this->to('sam@example.test')); $this->assertCount(5, $this->mails()); // the other shop's customer only
        $this->actingAs($this->b)->get('/pos/shop-jobs')->assertOk()->assertDontSee('never to a customer');
        // No address of its own: nothing goes out at all.
        DB::table('ra_shops')->where('id', $this->a->ra_shop_id)->update(['contact_email' => 'none']); $this->move($this->repair($this->a), 'collected'); $this->artisan('ra:shop-jobs'); $this->assertCount(5, $this->mails());
    }
}
