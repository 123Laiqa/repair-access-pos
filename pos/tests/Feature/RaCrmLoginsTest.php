<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\RaCrmLogins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Who has a login at each shop, sent to the office CRM (owner, 31 Dec 2026). The CRM is faked; sample data only. */
class RaCrmLoginsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $a;
    private RaShop $b;
    private int $answer = 200;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.crm' => ['url' => 'https://crm.example.test', 'installation' => 'sample-pos', 'secret' => 'sample-secret', 'timeout' => 6], 'ra_crm_logins.shops' => 'all']);
        [$this->a, $this->b] = [$this->shop('a'), $this->shop('b')];
        Http::fake(fn () => Http::response(['result' => 'saved'], $this->answer));
    }

    private function shop(string $s): RaShop { return RaShop::create(['name' => 'Shop '.$s, 'slug' => 'crm-'.$s, 'contact_email' => "$s@example.test", 'status' => 'approved']); }

    private function user(RaShop $s, string $name, string $role): User
    {
        return User::create(['name' => $name, 'email' => ucfirst($name).'@example.test', 'password' => 'SECRET-password-123', 'ra_shop_id' => $s->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** What the CRM was sent since the last look, by shop id. */
    private function sent(): array
    {
        $out = []; foreach (Http::recorded() as [$q]) $out[$q['shop']['id']] = collect($q['logins'])->keyBy('name')->all();
        Http::fake(); // forgets what was recorded; the answer above stays
        return $out;
    }

    public function test_it_is_off_by_default_and_sends_nothing(): void
    {
        $this->user($this->a, 'olive', 'owner');
        foreach (['0', ''] as $off) { config(['ra_crm_logins.shops' => $off]); $this->assertSame(['sent' => 0, 'failed' => 0], RaCrmLogins::run()); }
        config(['ra_crm_logins.shops' => 'all', 'services.crm.secret' => null]); RaCrmLogins::run(); Http::assertNothingSent();
        $this->assertSame('0', (require base_path('config/ra_crm_logins.php'))['shops']);
    }

    public function test_the_list_holds_names_emails_branches_and_level_and_nothing_secret(): void
    {
        $o = $this->user($this->a, 'olive', 'owner'); $m = $this->user($this->a, 'max', 'manager'); $c = $this->user($this->a, 'cara', 'cashier'); $this->user($this->a, 'theo', 'technician');
        $br = RaBranch::create(['ra_shop_id' => $this->a->id, 'name' => 'High Street', 'is_active' => true]); $c->raBranches()->syncWithPivotValues([$br->id], ['ra_shop_id' => $this->a->id]);
        $o->forceFill(['mfa_secret' => 'SECRET-app', 'mfa_enabled_at' => now(), 'mfa_recovery_codes' => ['SECRET-code'], 'remember_token' => 'SECRET-token'])->save();
        DB::table('ra_login_emails')->insert([['user_id' => $o->id, 'email' => 'olive.two@example.test', 'verified_at' => now(), 'verify_token_hash' => null], ['user_id' => $m->id, 'email' => 'max.two@example.test', 'verified_at' => null, 'verify_token_hash' => 'SECRET-hash']]);
        // Our own people and Super Admin are not the shop's logins.
        $this->user($this->a, 'helper', 'manager')->forceFill(['ra_support_grant_id' => 9])->save(); $this->user($this->a, 'admin', 'super_admin');
        RaCrmLogins::run();
        Http::assertSent(function ($q) use ($o, $c) {
            if ($q['shop']['id'] !== $this->a->id) return false;
            $this->assertStringNotContainsString('SECRET', $q->body());
            $ts = $q->header('X-RA-Timestamp')[0]; $this->assertSame(hash_hmac('sha256', "$ts\nPOST\n/api/v1/pos-logins\n".hash('sha256', $q->body()), 'sample-secret'), $q->header('X-RA-Signature')[0]);
            $l = collect($q['logins'])->keyBy('name'); $this->assertSame(['olive', 'max', 'cara', 'theo'], $l->keys()->all());
            $this->assertSame(['id' => $o->id, 'name' => 'olive', 'email' => 'olive@example.test', 'other_emails' => ['olive.two@example.test'], 'level' => 'owner', 'active' => true, 'all_branches' => true, 'branches' => []], $l['olive']);
            $this->assertSame(['id' => $c->id, 'name' => 'cara', 'email' => 'cara@example.test', 'other_emails' => [], 'level' => 'staff', 'active' => true, 'all_branches' => false, 'branches' => ['High Street']], $l['cara']);
            $this->assertSame(['manager', 'staff', []], [$l['max']['level'], $l['theo']['level'], $l['max']['other_emails']]);
            return true;
        });
    }

    public function test_only_changed_shops_are_sent_again_and_removed_logins_drop_out(): void
    {
        $this->user($this->a, 'olive', 'owner'); $s = $this->user($this->a, 'sam', 'cashier'); $this->user($this->b, 'ben', 'owner');
        $this->assertSame(2, RaCrmLogins::run()['sent']); $this->assertSame(0, RaCrmLogins::run()['sent']); $this->sent();
        DB::table('users')->where('id', $s->id)->update(['ra_role' => 'manager']); // changed without a model event, as some pages do
        RaCrmLogins::run(); $x = $this->sent(); $this->assertSame([$this->a->id], array_keys($x)); $this->assertSame('manager', $x[$this->a->id]['sam']['level']);
        $s->update(['ra_status' => 'disabled']); RaCrmLogins::run(); $this->assertFalse($this->sent()[$this->a->id]['sam']['active']);
        $s->delete(); RaCrmLogins::run(); $this->assertSame(['olive'], array_keys($this->sent()[$this->a->id]));
        $this->travel(25)->hours(); $this->assertSame(2, RaCrmLogins::run()['sent'], 'once a day in any case');
    }

    public function test_only_the_chosen_shops_go(): void
    {
        $this->user($this->a, 'olive', 'owner'); $this->user($this->b, 'ben', 'owner');
        config(['ra_crm_logins.shops' => (string) $this->b->id]); RaCrmLogins::run(); $this->assertSame([$this->b->id], array_keys($this->sent()));
    }

    public function test_when_the_crm_does_not_take_it_the_shop_is_tried_again(): void
    {
        $this->user($this->a, 'olive', 'owner');
        $this->answer = 404;
        $this->assertSame(['sent' => 0, 'failed' => 1], RaCrmLogins::run(), 'it stops at the first refusal');
        $this->assertDatabaseHas('ra_crm_login_sends', ['ra_shop_id' => $this->a->id, 'last_error' => 'refused 404', 'sent_at' => null]);
        $this->answer = 200; $this->assertSame(['sent' => 2, 'failed' => 0], RaCrmLogins::run()); $this->assertDatabaseHas('ra_crm_login_sends', ['ra_shop_id' => $this->a->id, 'last_error' => null]);
    }
}
