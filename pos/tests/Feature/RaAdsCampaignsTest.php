<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Marketing\{FakeGoogleAdsClient, RaAdsCampaigns};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Tests\TestCase;

/** Google Ads campaign maker (RA_GOOGLE_ADS_CAMPAIGNS). Google is faked; no real account is touched. */
class RaAdsCampaignsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private User $owner; private User $manager; private User $rival;
    private array $sent = [];
    private ?array $existing = null;
    private string $currency = 'GBP';
    private string $fail = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        FakeGoogleAdsClient::$changes = FakeGoogleAdsClient::$words = [];
        config(['ra_marketing.enabled' => true, 'ra_marketing.google_ads.enabled' => true, 'ra_marketing.google_ads.campaigns' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $ids = [];
        foreach (['a', 'b'] as $s) {
            $ids[$s] = DB::table('ra_shops')->insertGetId(['name' => 'Ads '.$s, 'slug' => 'ads-'.$s, 'contact_email' => $s.'@ads.example.test', 'status' => 'approved'] + $now);
            $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $ids[$s], 'name' => 'Market Street', 'address' => '1 Market Street', 'city' => 'Bolton', 'postcode' => 'bl1 1aa', 'phone' => '01204 000 000', 'is_active' => 1] + $now);
            $this->branch = $s === 'a' ? $b : $this->branch;
            DB::table('ra_marketing_connections')->insert(['ra_shop_id' => $ids[$s], 'platform' => 'google_ads', 'provider' => 'fake', 'account_id' => '1234567890', 'account_name' => 'Google Ads 123-456-7890',
                'token_encrypted' => Crypt::encryptString('t'), 'token_expires_at' => now()->addDay(), 'status' => 'active'] + $now);
        }
        $this->shop = $ids['a'];
        $mk = fn ($role, $shop, $n) => User::create(['name' => $n, 'email' => $n.'@ads.example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->owner = $mk('owner', $this->shop, 'owner'); $this->manager = $mk('manager', $this->shop, 'manager'); $this->rival = $mk('owner', $ids['b'], 'rival');
    }

    private function input(array $o = []): array
    {
        return $o + ['kind' => 'phones', 'branch_id' => $this->branch, 'miles' => 5, 'budget' => '5', 'url' => 'https://shop.example.test/', 'phone' => '01204 000 000',
            'headlines' => "Phone and Tablet Repairs\nLaptop Repairs\nCall or Visit Our Shop", 'descriptions' => "Independent repair shop.\nCall us for a price.", 'keywords' => "phone repair\nPhone Repair\nlaptop repair"];
    }

    private function draft(array $o = []): object
    {
        $this->actingAs($this->owner)->post('/pos/marketing/campaigns', $this->input($o))->assertSessionHasNoErrors()->assertRedirect();
        return DB::table('ra_google_ads_campaigns')->orderByDesc('id')->first();
    }

    private function press(object $c, string $a, array $d = []) { return $this->post("/pos/marketing/campaigns/{$c->id}/$a", $d); }

    private function row(object $c): object { return DB::table('ra_google_ads_campaigns')->find($c->id); }

    private function real(): void
    {
        config(['ra_marketing.google_ads.provider' => 'google', 'ra_marketing.google_ads.client_id' => 'i', 'ra_marketing.google_ads.client_secret' => 's']);
        DB::table('ra_marketing_connections')->update(['provider' => 'google']);
        Http::preventStrayRequests();
        Http::fake(function ($r) {
            $this->sent[] = $r;
            if (str_contains($r->url(), 'searchStream')) {
                if (str_contains($r['query'], 'FROM customer')) return Http::response([['results' => [['customer' => ['currencyCode' => $this->currency]]]]]);
                return Http::response([['results' => $this->existing && str_contains($r['query'], 'FROM campaign ') ? [$this->existing] : []]]);
            }
            if ($this->fail === 'timeout' && empty($r['validateOnly'])) throw new \Illuminate\Http\Client\ConnectionException('timed out');
            if ($this->fail === '503' && empty($r['validateOnly'])) return Http::response([], 503);
            if ($this->fail === 'refused') return Http::response(['error' => ['message' => 'Request contains an invalid argument.', 'details' => [['errors' => [['message' => 'The ad text is not allowed.']]]]]], 400);
            return Http::response(['mutateOperationResponses' => empty($r['validateOnly']) ? array_map(fn ($o, $i) => [str_replace('Operation', 'Result', array_key_first($o)) => ['resourceName' => "customers/1234567890/x/$i"]], $r['mutateOperations'], array_keys($r['mutateOperations'])) : []]);
        });
    }

    private function mutates(): array { return array_values(array_filter($this->sent, fn ($r) => str_contains($r->url(), ':mutate'))); }

    public function test_off_by_default_and_owner_only(): void
    {
        $c = $this->draft();
        $this->actingAs($this->manager)->get('/pos/marketing/campaigns')->assertForbidden();
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1])->assertForbidden();
        $this->actingAs($this->rival)->get("/pos/marketing/campaigns/{$c->id}")->assertNotFound();
        foreach (['approve', 'start', 'pause', 'budget', 'words', 'discard', 'delete'] as $a) $this->press($c, $a, ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1, 'daily' => 500, 'from' => 500, 'budget' => 9])->assertNotFound();
        $this->post('/pos/marketing/campaigns', $this->input())->assertNotFound(); // another shop's branch
        config(['ra_marketing.google_ads.campaigns' => false]);
        $this->actingAs($this->owner)->get('/pos/marketing/campaigns')->assertNotFound();
        $this->get('/pos/marketing')->assertOk()->assertDontSee('Google Ads campaigns');
        $this->assertSame([], FakeGoogleAdsClient::$changes);
        $this->assertFalse((bool) (require config_path('ra_marketing.php'))['google_ads']['campaigns']);
    }

    public function test_the_suggested_campaigns_pass_their_own_checks(): void
    {
        $b = DB::table('ra_branches')->find($this->branch);
        foreach (['Bolton', 'Ashton-under-Lyne and Stalybridge', null] as $town) foreach (RaAdsCampaigns::KINDS as $kind => $k) {
            $b->city = $town;
            $d = RaAdsCampaigns::defaults($kind, $b);
            foreach (['headlines', 'descriptions', 'keywords'] as $f) $d[$f] = implode("\n", $d[$f]);
            $s = RaAdsCampaigns::spec($kind, $b, ['url' => 'https://shop.example.test/', 'miles' => $d['miles'] ?? 4] + $d);
            $this->assertGreaterThanOrEqual(3, count($s['headlines']));
            $this->assertDoesNotMatchRegularExpression('/apple|samsung|official|guarantee|warranty|cheapest|best|free/i', implode(' ', array_merge($s['headlines'], $s['descriptions'])));
        }
        foreach (array_keys(RaAdsCampaigns::KINDS) as $kind) $this->actingAs($this->owner)->get('/pos/marketing/campaigns/new?does[]=sell&kind='.$kind)->assertOk();
    }

    public function test_bad_input_is_refused(): void
    {
        $this->actingAs($this->owner);
        foreach ([['miles' => 8], ['miles' => 2], ['budget' => '0'], ['budget' => '101'], ['url' => 'http://shop.example.test'], ['url' => 'https://a@shop.example.test/'], ['phone' => '123'], ['headlines' => "One\nTwo"],
            ['headlines' => "Fix It Now!\nTwo\nThree"], ['descriptions' => "Call 01204 000 000 now\nTwo"], ['keywords' => "phone <b>"], ['kind' => 'other']] as $bad) {
            $this->post('/pos/marketing/campaigns', $this->input($bad))->assertSessionHasErrors();
        }
        DB::table('ra_branches')->where('id', $this->branch)->update(['postcode' => null]);
        $this->post('/pos/marketing/campaigns', $this->input())->assertSessionHasErrors('branch_id');
        $this->assertSame(0, DB::table('ra_google_ads_campaigns')->count());
    }

    public function test_nothing_reaches_google_before_approval_and_it_is_created_paused(): void
    {
        $this->real();
        $c = $this->draft();
        $this->get("/pos/marketing/campaigns/{$c->id}")->assertOk()->assertSee('£5.00')->assertSee('£152.00')->assertSee('5 miles around BL1 1AA');
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c)])->assertSessionHasErrors('agree');
        $this->press($c, 'start', ['daily' => 500])->assertSessionHasErrors('google');
        $old = RaAdsCampaigns::fingerprint($c);
        $this->post('/pos/marketing/campaigns', $this->input(['id' => $c->id, 'budget' => '20']))->assertSessionHasNoErrors();
        $this->press($c, 'approve', ['print' => $old, 'agree' => 1])->assertSessionHasErrors('agree');
        $this->assertSame([], $this->sent, 'no call to Google before the owner approves what is on screen');
        $this->post('/pos/marketing/campaigns', $this->input(['id' => $c->id]))->assertSessionHasNoErrors();
        $c = $this->row($c);
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1])->assertSessionHasNoErrors();
        $m = $this->mutates();
        $this->assertCount(2, $m);
        $this->assertSame([true, null], [$m[0]['validateOnly'] ?? null, $m[1]['validateOnly'] ?? null]);
        $ops = collect($m[1]['mutateOperations']);
        $this->assertSame('5000000', $ops[0]['campaignBudgetOperation']['create']['amountMicros']);
        $this->assertSame('PAUSED', $ops[1]['campaignOperation']['create']['status']);
        $this->assertSame(['targetGoogleSearch' => true, 'targetSearchNetwork' => false, 'targetContentNetwork' => false, 'targetPartnerSearchNetwork' => false], $ops[1]['campaignOperation']['create']['networkSettings']);
        $this->assertSame([5, 'MILES', 'BL1 1AA'], [$ops[2]['campaignCriterionOperation']['create']['proximity']['radius'], $ops[2]['campaignCriterionOperation']['create']['proximity']['radiusUnits'], $ops[2]['campaignCriterionOperation']['create']['proximity']['address']['postalCode']]);
        $this->assertSame(2, $ops->filter(fn ($o) => isset($o['adGroupCriterionOperation']))->count(), 'repeated searches are merged');
        $this->assertSame(['paused', '1234567890', $this->owner->id], [$this->row($c)->status, $this->row($c)->customer_id, (int) $this->row($c)->approved_by]);
        // A second press, an edit and a delete cannot touch what is at Google.
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1])->assertSessionHasErrors('google');
        $this->post('/pos/marketing/campaigns', $this->input(['id' => $c->id, 'budget' => '50', 'miles' => 3, 'headlines' => "New one\nTwo\nThree"]))->assertRedirect();
        $this->assertSame([500, $c->spec], [(int) $this->row($c)->daily_pence, $this->row($c)->spec], 'an edit only waits for approval');
        $this->assertSame([5, 'New one'], [json_decode($this->row($c)->next_spec, true)['miles'], json_decode($this->row($c)->next_spec, true)['headlines'][0]]);
        $this->press($c, 'delete')->assertStatus(409);
        $this->assertCount(2, $this->mutates());
    }

    public function test_start_pause_and_budget_each_need_a_press_on_the_current_figure(): void
    {
        $c = $this->draft();
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1])->assertSessionHasNoErrors();
        FakeGoogleAdsClient::$changes = [];
        $this->press($c, 'start', ['daily' => 400])->assertSessionHasErrors('agree');
        $this->press($c, 'budget', ['from' => 400, 'budget' => '10'])->assertSessionHasErrors('budget');
        $this->press($c, 'budget', ['from' => 500, 'budget' => '500'])->assertSessionHasErrors('budget');
        $this->press($c, 'budget', ['from' => 500, 'budget' => '0'])->assertSessionHasErrors('budget');
        $this->assertSame([], FakeGoogleAdsClient::$changes);
        $this->press($c, 'start', ['daily' => 500])->assertSessionHasNoErrors();
        $this->assertSame('on', $this->row($c)->status);
        $this->press($c, 'budget', ['from' => 500, 'budget' => '10'])->assertSessionHasNoErrors();
        $this->press($c, 'pause')->assertSessionHasNoErrors();
        $this->assertSame(['paused', 1000], [$this->row($c)->status, (int) $this->row($c)->daily_pence]);
        $ops = array_map(fn ($x) => $x[1][0], FakeGoogleAdsClient::$changes);
        $this->assertSame(['ENABLED', '10000000', 'PAUSED'], [$ops[0]['campaignOperation']['update']['status'], $ops[1]['campaignBudgetOperation']['update']['amountMicros'], $ops[2]['campaignOperation']['update']['status']]);
        $this->assertSame(['status', 'amountMicros'], [$ops[0]['campaignOperation']['updateMask'], $ops[1]['campaignBudgetOperation']['updateMask']]); // Google's JSON wants camelCase here
        $this->assertSame(4, DB::table('ra_audit_logs')->where('action', 'like', 'marketing.ads_campaign%')->count());
        // After choosing another Ads account, this campaign can no longer be changed from here.
        DB::table('ra_marketing_connections')->where('ra_shop_id', $this->shop)->update(['account_id' => '9999999999']);
        $this->press($c, 'start', ['daily' => 1000])->assertSessionHasErrors('google');
    }

    public function test_an_unclear_answer_never_makes_a_second_campaign(): void
    {
        $this->real(); // once: every registered fake sees every request
        foreach (['timeout', '503'] as $how) {
            $this->sent = []; $this->existing = null; $this->fail = $how;
            $c = $this->draft();
            $ok = ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1];
            $this->press($c, 'approve', $ok)->assertSessionHasErrors('google');
            $this->assertSame('creating', $this->row($c)->status);
            $this->press($c, 'approve', $ok)->assertSessionHasErrors('google'); // too soon
            $this->assertCount(2, $this->mutates());
            $this->travel(4)->minutes();
            $this->existing = ['campaign' => ['resourceName' => 'customers/1234567890/campaigns/77', 'status' => 'PAUSED', 'campaignBudget' => 'customers/1234567890/campaignBudgets/88'], 'campaignBudget' => ['amountMicros' => '5000000']];
            $this->press($c, 'approve', $ok)->assertSessionHasNoErrors();
            $this->assertCount(2, $this->mutates(), 'the first one was found, not made again');
            $this->assertSame(['paused', 'customers/1234567890/campaigns/77'], [$this->row($c)->status, $this->row($c)->google_campaign]);
        }
    }

    public function test_googles_refusal_and_wrong_currency_leave_a_draft_with_the_reason(): void
    {
        $this->real();
        $this->fail = 'refused';
        $c = $this->draft();
        $ok = ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1];
        $this->press($c, 'approve', $ok)->assertSessionHasErrors(['google' => 'Google Ads said: The ad text is not allowed.']);
        $this->assertSame('draft', $this->row($c)->status);
        $this->fail = ''; $this->currency = 'USD'; $n = count($this->mutates());
        $this->press($c, 'approve', $ok)->assertSessionHasErrors('google');
        $this->assertCount($n, $this->mutates());
        $this->press($c, 'delete')->assertRedirect('/pos/marketing/campaigns');
        $this->assertNull($this->row_or_null($c));
    }

    private function row_or_null(object $c): ?object { return DB::table('ra_google_ads_campaigns')->find($c->id); }

    public function test_the_page_shows_what_google_says_now(): void
    {
        $c = $this->draft();
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1]);
        $this->real();
        $this->existing = ['campaign' => ['resourceName' => 'c', 'status' => 'ENABLED', 'campaignBudget' => 'b'], 'campaignBudget' => ['amountMicros' => '7000000']];
        $this->get("/pos/marketing/campaigns/{$c->id}")->assertOk()->assertSee('Pause')->assertSee('£7.00');
        $this->assertSame(['on', 700], [$this->row($c)->status, (int) $this->row($c)->daily_pence]);
        $this->existing = null;
        $this->get("/pos/marketing/campaigns/{$c->id}")->assertOk()->assertSee('removed in Google Ads');
    }

    public function test_the_first_campaign_only_claims_what_the_shop_does_and_opens_its_contact_page(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('ra_frontend_sites')->insert(['ra_shop_id' => $this->shop, 'slug' => 'ads-shop', 'secret' => Crypt::encryptString('x'), 'host' => 'shop.example.test', 'status' => 'active', 'storefront_enabled' => 1] + $now);
        Http::fake(['https://shop.example.test/contact-us' => Http::response('', 404), 'https://shop.example.test/contact' => Http::response('ok')]);
        $this->actingAs($this->owner)->get('/pos/marketing/campaigns/new')->assertOk()->assertSee('How your ads will work')->assertSee('What does this shop do?');
        $this->get('/pos/marketing/campaigns/new?does[]=buy')->assertOk()->assertSee('https://shop.example.test/contact', false)->assertSee('phone shops in bolton')->assertSee('sell my phone bolton')
            ->assertDontSee('phone cases near me')->assertDontSee('phone repair near me')->assertDontSee('We sell phones');
    }

    public function test_later_steps_wait_for_approval_and_change_only_our_own_searches(): void
    {
        $c = $this->draft(['does' => ['sell', 'accessories', 'repairs'], 'keywords' => "phone shop bolton\nphone cases near me\nused phones\nused phone repair"]);
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1])->assertSessionHasNoErrors();
        FakeGoogleAdsClient::$changes = [];
        FakeGoogleAdsClient::$words = ['keywords' => array_map(fn ($w) => ['resource' => 'r/'.$w, 'text' => $w, 'status' => 'APPROVED', 'reasons' => []], ['phone shop bolton', 'phone cases near me', 'used phones', 'used phone repair', 'added by hand'])];
        $this->get("/pos/marketing/campaigns/new?edit={$c->id}&step=repairs")->assertOk()->assertSee('iphone 14 screen repair')->assertSee('phone cases near me');
        $trim = RaAdsCampaigns::step('trim', json_decode($c->spec, true));
        $this->assertSame(['phone shop bolton', 'used phone repair'], $trim['keywords']);
        $this->post('/pos/marketing/campaigns', ['id' => $c->id, 'url' => 'https://shop.example.test/contact', 'headlines' => implode("\n", $trim['headlines']), 'descriptions' => implode("\n", $trim['descriptions']), 'keywords' => "phone shop bolton\nused phone repair\niphone repair"])->assertSessionHasNoErrors();
        $this->get("/pos/marketing/campaigns/{$c->id}")->assertOk()->assertSee('Changes waiting for your approval');
        $this->assertSame([], FakeGoogleAdsClient::$changes);
        $this->press($c, 'words', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1])->assertSessionHasErrors('agree'); // the older page
        $this->press($c, 'words', ['print' => RaAdsCampaigns::fingerprint($this->row($c)), 'agree' => 1])->assertSessionHasNoErrors();
        $ops = FakeGoogleAdsClient::$changes[0][1];
        $this->assertSame('finalUrls,responsiveSearchAd.headlines,responsiveSearchAd.descriptions', $ops[0]['adOperation']['updateMask']);
        $this->assertSame(['r/phone cases near me', 'r/used phones'], array_values(array_filter(array_map(fn ($o) => $o['adGroupCriterionOperation']['remove'] ?? null, $ops))));
        $this->assertSame(['iphone repair'], array_values(array_filter(array_map(fn ($o) => $o['adGroupCriterionOperation']['create']['keyword']['text'] ?? null, $ops))));
        $this->assertNull($this->row($c)->next_spec);
        $this->press($c, 'words', ['print' => RaAdsCampaigns::fingerprint($this->row($c)), 'agree' => 1])->assertSessionHasErrors('google');
        $this->assertCount(1, FakeGoogleAdsClient::$changes);
    }

    public function test_google_refusals_are_explained_and_the_fix_only_removes_them(): void
    {
        $this->real();
        $c = $this->draft();
        $this->press($c, 'approve', ['print' => RaAdsCampaigns::fingerprint($c), 'agree' => 1])->assertSessionHasNoErrors();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn ($r) => Http::response([['results' => match (true) {
            str_contains($r['query'], 'FROM ad_group_criterion') => [['adGroupCriterion' => ['resourceName' => 'k', 'keyword' => ['text' => 'phone repair'], 'approvalStatus' => 'DISAPPROVED', 'disapprovalReasons' => ['THIRD_PARTY_CONSUMER_TECHNICAL_SUPPORT']]]],
            str_contains($r['query'], 'FROM ad_group_ad ') => [['adGroupAd' => ['ad' => ['resourceName' => 'a'], 'policySummary' => ['approvalStatus' => 'APPROVED']], 'adGroup' => ['resourceName' => 'g']]],
            str_contains($r['query'], 'FROM campaign ') => [['campaign' => ['resourceName' => 'c', 'status' => 'PAUSED', 'campaignBudget' => 'b'], 'campaignBudget' => ['amountMicros' => '5000000']]],
            default => [],
        }]]));
        $this->get("/pos/marketing/campaigns/{$c->id}")->assertOk()->assertSee('Refused')->assertSee('restricts ads for consumer tech repair');
        $html = $this->get("/pos/marketing/campaigns/new?edit={$c->id}&step=fix")->assertOk()->getContent();
        $this->assertSame('laptop repair', trim(preg_match('~<textarea id="c-words"[^>]*>(.*?)</textarea>~s', $html, $m) ? $m[1] : ''));
    }

    public function test_keyword_planner_ideas_skip_ones_already_there(): void
    {
        $this->actingAs($this->owner)->postJson('/pos/marketing/campaigns/ideas', ['keywords' => 'phone shop'])->assertOk()->assertJsonPath('ideas.0.text', 'phone shop open now');
        $this->postJson('/pos/marketing/campaigns/ideas', ['keywords' => 'phone shop open now'])->assertOk()->assertJsonCount(0, 'ideas');
        $this->actingAs($this->manager)->postJson('/pos/marketing/campaigns/ideas', ['keywords' => 'a'])->assertForbidden();
    }
}
