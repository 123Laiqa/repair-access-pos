<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Computers\Computers;
use App\Support\RaWindowsTill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Eva and screen help on a shop's own computer, step 1: the rules, Stop, the record and the app updating itself. Made-up shops only. */
class RaComputersTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $pc; private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_desktop_devices.enabled' => true, 'ra_computer.shops' => 'all']);
        [$this->shop, $this->branch, $this->owner] = $this->shop('one');
        [$this->pc, $this->token] = $this->till($this->shop, $this->branch);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Shop $n", 'slug' => "shop-$n", 'contact_email' => "$n@example.test", 'phone' => '0', 'status' => 'approved']);
        $b = RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'High Street', 'address' => 'x', 'phone' => '0', 'is_active' => true]);
        return [$s, $b, $this->person($s, 'owner', $n)];
    }

    private function person(RaShop $s, string $role, string $n, ?RaBranch $b = null): User
    {
        $u = User::forceCreate(['name' => ucfirst($role).' '.$n, 'email' => "$role-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $s->id, 'ra_role' => $role, 'ra_status' => 'active', 'email_verified_at' => now()]);
        if ($b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $s->id, 'ra_branch_id' => $b->id, 'user_id' => $u->id]);
        return $u;
    }

    private function till(RaShop $s, RaBranch $b): array
    {
        $t = 'radev_'.substr(str_repeat(md5('t'.$s->id), 2), 0, 48);
        return [DB::table('ra_devices')->insertGetId(['ra_shop_id' => $s->id, 'ra_branch_id' => $b->id, 'name' => 'Counter 1', 'platform' => 'Windows', 'status' => 'active', 'token_hash' => hash('sha256', $t), 'token_issued' => true, 'created_at' => now(), 'updated_at' => now()]), $t];
    }

    private function app_(string $method, string $path, array $d = []) { return $this->json($method, '/api/v1/desktop/'.$path, $d, ['Authorization' => 'Bearer '.$this->token]); }

    public function test_both_parts_stay_off_whatever_the_rows_say(): void
    {
        $this->assertSame(['eva' => false, 'help' => true], config('ra_computer.ready')); // screen help is built (step 2); Eva is not
        config(['ra_computer.ready.help' => false]);
        $this->actingAs($this->owner)->get("/pos/this-computer/$this->pc")->assertOk()->assertSee('Not ready yet')->assertSee('aria-checked="false"', false)->assertSee('Nobody connected')->assertSee('Pays, or opens a bank website');
        $this->app_('GET', 'computer')->assertOk()->assertJsonPath('eva.may', false)->assertJsonPath('eva.why', 'not_ready')->assertJsonPath('help.may', false);
        Computers::write((object) ['id' => $this->pc, 'ra_shop_id' => $this->shop->id], ['eva_on' => true, 'help_on' => true, 'sites' => json_encode(['parts.example'])]);
        $this->app_('GET', 'computer')->assertJsonPath('eva.may', false)->assertJsonPath('help.may', false);
    }

    public function test_the_rules_once_a_part_is_built(): void
    {
        config(['ra_computer.ready' => ['eva' => true, 'help' => true]]);
        $d = DB::table('ra_devices')->find($this->pc);
        $this->travelTo(now('Europe/London')->setDate(2026, 7, 6)->setTime(9, 0));
        $why = fn (string $p) => Computers::whyNot($d, $p);
        $this->assertSame('switched_off', $why('eva')); $this->assertSame('switched_off', $why('help'));
        Computers::write($d, ['eva_on' => true]);
        $this->assertSame('no_sites', $why('eva')); $this->assertSame('switched_off', $why('help')); // one never switches on the other
        Computers::write($d, ['sites' => json_encode(['parts.example'])]);
        $this->assertNull($why('eva'));
        $this->travelTo(now('Europe/London')->setTime(18, 0)); $this->assertSame('outside_hours', $why('eva')); // 18:00 in British summer time
        $this->travelTo(now('Europe/London')->setTime(17, 59)); $this->assertNull($why('eva'));
        Computers::master_set($this->person($this->shop, 'super_admin', 'x'), true); $this->assertSame('stopped_for_all', $why('eva'));
        config(['ra_computer.shops' => '0']); $this->assertSame('shop_off', $why('eva'));
    }

    public function test_only_the_owner_changes_the_limits_and_nobody_sees_another_shop(): void
    {
        $url = "/pos/this-computer/$this->pc"; $good = ['from_hour' => 10, 'to_hour' => 16, 'job_minutes' => 5, 'day_minutes' => 30];
        $this->actingAs($this->owner)->post($url, $good)->assertRedirect($url);
        $this->assertDatabaseHas('ra_computer_rules', ['ra_device_id' => $this->pc, 'from_hour' => 10, 'job_minutes' => 5, 'eva_on' => 0]);
        $this->post($url, ['to_hour' => 9] + $good)->assertSessionHasErrors('to_hour');
        $this->post($url, ['job_minutes' => 600] + $good)->assertSessionHasErrors('job_minutes');
        $this->post($url, ['eva_on' => 1, 'help_on' => 1] + $good); $this->assertDatabaseHas('ra_computer_rules', ['ra_device_id' => $this->pc, 'eva_on' => 0, 'help_on' => 0]);
        $manager = $this->person($this->shop, 'manager', 'm', $this->branch); $till = $this->person($this->shop, 'cashier', 'c', $this->branch); $away = $this->person($this->shop, 'manager', 'away');
        $this->actingAs($manager)->get($url)->assertOk()->assertDontSee('Add a site'); $this->post($url, $good)->assertForbidden(); $this->post("$url/sites", ['site' => 'a.example'])->assertForbidden(); $this->get("$url/record")->assertOk();
        $this->actingAs($till)->get($url)->assertOk()->assertDontSee('See what she did'); $this->get("$url/record")->assertForbidden(); $this->post("$url/stop")->assertRedirect($url); // stopping is safe for anybody at the branch
        $this->actingAs($away)->get($url)->assertForbidden();
        [, , $other] = $this->shop('two');
        $this->actingAs($other)->get($url)->assertNotFound(); $this->post("$url/stop")->assertNotFound(); $this->get("$url/record")->assertNotFound();
        config(['ra_computer.shops' => (string) $other->ra_shop_id]);
        $this->actingAs($this->owner)->get($url)->assertNotFound(); $this->get('/pos/devices')->assertOk()->assertDontSee('This computer</a>', false);
    }

    public function test_the_list_takes_real_websites_and_never_banks_or_old_pos_systems(): void
    {
        $url = "/pos/this-computer/$this->pc"; $this->actingAs($this->owner);
        $this->post("$url/sites", ['site' => 'https://www.Parts-Shop.example.com/screens?x=1'])->assertSessionHasNoErrors();
        $this->assertSame(['parts-shop.example.com'], Computers::rules((object) ['id' => $this->pc])->sites);
        $this->post("$url/sites", ['site' => 'parts-shop.example.com'])->assertSessionHasErrors('site');
        foreach (['http://shop.example.com', 'https://127.0.0.1', 'localhost', 'https://a:b@shop.example.com', 'https://shop.example.com:8443', 'javascript:alert(1)', 'nonsense', 'https://till.local',
            'https://www.barclays.co.uk', 'https://my-bank.example.com', 'https://app.repairdesk.co', 'https://my.shopify.com', 'https://dashboard.stripe.com', 'https://www.gov.uk'] as $bad)
            $this->post("$url/sites", ['site' => $bad])->assertSessionHasErrors('site');
        $this->delete("$url/sites", ['site' => 'parts-shop.example.com']); $this->assertSame([], Computers::rules((object) ['id' => $this->pc])->sites);
        $this->assertSame(2, DB::table('ra_computer_log')->where('site', 'parts-shop.example.com')->where('who', $this->owner->name)->count());
    }

    public function test_stop_reaches_the_app_and_super_admin_has_one_stop_for_all(): void
    {
        $this->app_('GET', 'computer')->assertJsonPath('stops', 0);
        $this->actingAs($this->owner)->post("/pos/this-computer/$this->pc/stop"); $this->app_('GET', 'computer')->assertJsonPath('stops', 1);
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'a@example.test', 'password' => bcrypt('x'), 'ra_role' => 'super_admin', 'ra_status' => 'active', 'email_verified_at' => now()]);
        $this->actingAs($this->owner)->post('/admin/computers', ['do' => 'stop'])->assertForbidden();
        $this->actingAs($admin)->withSession(['ra_mfa_passed' => true, 'mfa_passed' => true])->get('/admin/computers')->assertOk()->assertSee('Counter 1');
        $this->post('/admin/computers', ['do' => 'stop'])->assertRedirect(); $this->app_('GET', 'computer')->assertJsonPath('stops', 2);
        $this->actingAs($this->owner)->get("/pos/this-computer/$this->pc")->assertSee('Repair Access has stopped both parts');
        $this->actingAs($admin)->withSession(['ra_mfa_passed' => true, 'mfa_passed' => true])->post('/admin/computers', ['do' => 'allow']); $this->app_('GET', 'computer')->assertJsonPath('stops', 2);
        $this->assertSame(2, DB::table('ra_audit_logs')->whereIn('action', ['computers.stopped_for_all', 'computers.allowed_again'])->count());
    }

    public function test_the_record_is_kept_once_read_saved_and_tidied(): void
    {
        $id = 'c3b1f9b2-6f0e-4b52-9d0a-1f2f3a4b5c6d'; $line = ['id' => $id, 'part' => 'app', 'words' => '=1+1 updated', 'at' => now()->subHour()->toIso8601String()];
        foreach ([1, 2] as $_) $this->app_('POST', 'computer/log', ['lines' => [$line]])->assertOk()->assertJsonPath('kept', [$id]);
        $this->assertSame(1, DB::table('ra_computer_log')->count());
        $this->app_('POST', 'computer/log', ['lines' => [['part' => 'owner'] + $line]])->assertStatus(422);
        $this->actingAs($this->owner)->get("/pos/this-computer/$this->pc/record")->assertOk()->assertSee('=1+1 updated')->assertSee('The app');
        $this->get("/pos/this-computer/$this->pc/record?part=help")->assertOk()->assertSee('Nothing here.');
        $this->assertStringContainsString("'=1+1 updated", $this->get("/pos/this-computer/$this->pc/record?save=1")->streamedContent());
        DB::table('ra_computer_log')->insert(['ra_shop_id' => $this->shop->id, 'ra_device_id' => $this->pc, 'part' => 'eva', 'words' => 'old', 'happened_at' => now()->subDays(91)]);
        $this->artisan('ra:computer-record-tidy')->assertSuccessful(); $this->assertSame(1, DB::table('ra_computer_log')->count());
    }

    public function test_the_app_hears_of_a_newer_version_only_where_it_is_being_tried(): void
    {
        $file = 'zz-next-'.getmypid().'.exe'; $sum = hash('sha256', 'next file');
        config(['ra_desktop_till' => ['file' => 'zz-now.exe', 'version' => '0.1.0', 'bytes' => 5, 'sha256' => str_repeat('a', 64), 'next' => ['file' => $file, 'version' => '0.2.1', 'bytes' => 9, 'sha256' => $sum]]]);
        $path = storage_path('app/private/desktop/'.$file); @mkdir(dirname($path), 0755, true);
        $ask = fn (string $v, string $os = 'win32') => $this->app_('GET', "update?platform=$os&version=$v");
        $ask('0.2.0')->assertOk()->assertExactJson(['newer' => false]); // the file is not there yet
        file_put_contents($path, 'next file');
        try {
            $r = $ask('0.2.0')->assertJsonPath('newer', true)->assertJsonPath('version', '0.2.1')->assertJsonPath('sha256', $sum)->json();
            $this->assertSame('next file', file_get_contents($this->get($r['url'])->assertOk()->baseResponse->getFile()->getPathname()));
            $this->get(str_replace('s='.$this->shop->id, 's=999', $r['url']))->assertForbidden();
            $ask('0.2.1')->assertExactJson(['newer' => false]); $ask('0.3.0')->assertExactJson(['newer' => false]); $ask('0.2.0', 'darwin')->assertExactJson(['newer' => false]); $ask('1;x')->assertStatus(422);
            $this->assertDatabaseHas('ra_computer_rules', ['ra_device_id' => $this->pc, 'app_version' => '0.2.0']);
            $this->assertSame('0.1.0', RaWindowsTill::named(0)['version']);
            config(['ra_computer.shops' => '999']);
            $ask('0.2.0')->assertExactJson(['newer' => false]); $this->assertSame('0.1.0', RaWindowsTill::named($this->shop->id)['version']);
            $this->app_('GET', 'computer')->assertNotFound(); $this->app_('GET', 'session')->assertOk()->assertJsonPath('computer', null);
        } finally { @unlink($path); }
        DB::table('ra_devices')->where('id', $this->pc)->update(['status' => 'revoked']); $this->app_('GET', 'computer')->assertUnauthorized(); $ask('0.2.0')->assertUnauthorized();
    }
}
