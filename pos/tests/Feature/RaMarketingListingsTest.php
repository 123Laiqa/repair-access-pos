<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Marketing\Screens\Listings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RaMarketingListingsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); // the POS never opens these sites itself
        config(['ra_marketing.screens' => 'all']);
        [$this->shop, $this->branch, $this->owner] = $this->shop('Fix Corner', 'Halifax');
    }

    private function shop(string $name, string $town): array
    {
        $n = ['created_at' => now(), 'updated_at' => now()]; $slug = \Str::slug($name);
        $s = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved'] + $n);
        $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => 'Main', 'city' => $town, 'address' => '12 Sample Street', 'postcode' => 'HX1 1AA', 'landline' => '01632 960180', 'is_active' => 1] + $n);
        return [$s, $b, $this->user('owner', $s, $b)];
    }

    private function user(string $role, int $shop, int $branch): User
    {
        $u = User::query()->forceCreate(['name' => ucfirst($role), 'email' => uniqid($role).'@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function say(string $site, array $d, string $tab = 'national')
    {
        return $this->actingAs($this->owner)->post("/pos/marketing/listing/$tab/$site", $d + ['branch' => $this->branch]);
    }

    private function row(string $site, string $tab = 'national'): object
    {
        return Listings::rows($this->shop, DB::table('ra_branches')->find($this->branch), $tab)->firstWhere('key', $site);
    }

    public function test_the_table_has_both_lists_and_never_claims_a_shop_is_not_listed(): void
    {
        $this->actingAs($this->owner)->get('/pos/marketing/channel/listings')->assertOk()->assertSee('National 32')->assertSee('Local, Halifax 8')->assertSee('PhoneRepair.co.uk')
            ->assertSee('Not checked yet')->assertDontSee('Not listed')->assertDontSee('Not found')->assertDontSee('Scoot');
        $this->get('/pos/marketing/channel/listings?tab=local')->assertOk()->assertSee('The Halifax Directory')->assertDontSee('Kompass');
        DB::table('ra_branches')->where('id', $this->branch)->update(['city' => 'Burnley']);
        $this->get('/pos/marketing/channel/listings?tab=local')->assertOk()->assertSee('have a list for Burnley yet', false)->assertDontSee('The Halifax Directory');
        $this->get('/pos/marketing/listing/local/halifaxdirectory')->assertNotFound();
        $this->get('/pos/marketing/listing/national/scoot')->assertNotFound();
        $this->get('/pos/marketing/summary')->assertOk()->assertSee('0 of 32 live');
    }

    public function test_one_directory_at_a_time_and_each_answer_opens_the_next(): void
    {
        $this->actingAs($this->owner)->get('/pos/marketing/listing/national/google')->assertOk()->assertSee('1 of 32')->assertSee('Then the next one opens: Apple Maps')->assertSee('12 Sample Street, Halifax, HX1 1AA')->assertSee('01632 960180')->assertSee('google.com/intl/en_uk/business', false);
        $this->say('google', ['say' => 'there'])->assertRedirect('/pos/marketing/listing/national/apple');
        $this->say('apple', ['say' => 'done'])->assertRedirect('/pos/marketing/listing/national/bing');
        $this->get('/pos/marketing/listing/national/bing')->assertSee('3 of 32');
        $this->say('bing', ['say' => 'skip']);
        $this->say('kompass', ['say' => 'skip'])->assertRedirect('/pos/marketing/listing/national/facebook');
        $this->say('yell', ['say' => 'wrong'])->assertSessionHasErrors('phone');
        $this->say('yell', ['say' => 'wrong', 'phone' => '01632 960114']);
        $this->say('nextdoor', ['say' => 'nothing'])->assertSessionHasErrors('say');
        $this->assertSame(['Yes', 'You marked it done', 'Skipped', 'Yes, with an old phone number'], array_map(fn ($k) => $this->row($k)->text, ['google', 'apple', 'bing', 'yell']));
        $keys = Listings::rows($this->shop, DB::table('ra_branches')->find($this->branch), 'national')->pluck('key');
        $this->assertSame(['yell', 'facebook'], $keys->take(2)->all()); $this->assertSame(['apple', 'bing', 'google'], $keys->slice(-4)->reject(fn ($k) => $k === 'kompass')->values()->all());
        $this->get('/pos/marketing/listing/national/yell')->assertOk()->assertSee('01632 960114')->assertSee('Correct your details');
        $this->say('yell', ['say' => 'done']); $this->assertSame([], $this->row('yell')->wrong);
        $this->assertSame(5, DB::table('ra_seo_listings')->count());
        $this->assertSame([1, 32], Listings::count($this->shop));
        // The older Listings page and this one are the same entries.
        $this->get('/pos/seo/listings')->assertOk();
        $this->assertDatabaseHas('ra_seo_listings', ['name' => 'Google Business Profile', 'status' => 'live']);
        // The last one goes back to the table.
        foreach (Listings::sites('local', (object) ['city' => 'Halifax']) as $k => $s) $last = $this->say($k, ['say' => 'skip'], 'local');
        $last->assertRedirect('/pos/marketing/channel/listings?tab=local');
    }

    public function test_hours_read_as_people_say_them(): void
    {
        foreach (range(1, 7) as $d) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->branch, 'weekday' => $d, 'closed' => $d === 7, 'opens' => $d === 7 ? null : '09:00', 'closes' => $d === 7 ? null : '17:30', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('Mon to Sat, 9 AM to 5:30 PM. Sun closed', Listings::hours($this->branch));
        DB::table('ra_branch_hours')->where('weekday', 3)->delete(); $this->assertSame('', Listings::hours($this->branch));
    }

    public function test_roles_shops_and_branches_stay_apart(): void
    {
        [$s2, $b2, $o2] = $this->shop('Other Phones', 'Leeds');
        $this->say('google', ['say' => 'there']);
        $this->actingAs($o2)->get('/pos/marketing/listing/national/google')->assertOk()->assertSee('Not checked yet');
        $this->post('/pos/marketing/listing/national/yelp', ['say' => 'done', 'branch' => $this->branch])->assertForbidden();
        $this->get('/pos/marketing/channel/listings?branch='.$this->branch)->assertForbidden();
        $this->actingAs($this->user('cashier', $this->shop, $this->branch))->get('/pos/marketing/channel/listings')->assertForbidden();
        $b3 = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'North', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $m = $this->user('manager', $this->shop, $b3);
        $this->actingAs($m)->post('/pos/marketing/listing/national/yelp', ['say' => 'done', 'branch' => $this->branch])->assertForbidden();
        $this->post('/pos/marketing/listing/national/yelp', ['say' => 'done', 'branch' => $b3])->assertRedirect(); $this->assertSame('new', $this->row('yelp')->tone);
        config(['ra_marketing.screens' => '0']); $this->actingAs($this->owner)->get('/pos/marketing/channel/listings')->assertNotFound(); $this->say('yelp', ['say' => 'done'])->assertNotFound();
    }
}
