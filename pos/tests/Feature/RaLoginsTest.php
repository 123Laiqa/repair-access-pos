<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\Logins\Logins;
use App\Services\RaSearchIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Logins: locked in the browser, handed out only after the device check. The device here is a key pair made in the test. */
class RaLoginsTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'test-password-123456';
    private User $owner; private User $other; private $key; private string $cred;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_logins.shops' => 'all', 'mail.default' => 'array', 'ra_identity.mfa_enforce' => false]);
        $this->owner = $this->person('owner', 'One'); $this->other = $this->person('owner', 'Two');
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->cred = $this->b(random_bytes(20));
    }

    private function person(string $role, string $shop, array $extra = []): User
    {
        $s = RaShop::firstOrCreate(['slug' => strtolower($shop)], ['name' => $shop, 'contact_email' => "$shop@example.test", 'status' => 'approved']);

        return User::forceCreate($extra + ['name' => $role, 'email' => uniqid($role).'@example.test', 'password' => self::PW, 'ra_shop_id' => $s->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function b(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

    private function ask(): string { return $this->postJson(route('ra.logins.question'))->assertOk()->json('challenge'); }

    private function client(string $type, string $challenge, string $origin = 'http://localhost'): string
    {
        return $this->b(json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false]));
    }

    private function auth(int $flags = 5, int $count = 0, string $host = 'localhost'): string { return $this->b(hash('sha256', $host, true).chr($flags).pack('N', $count)); }

    private function device(array $with = []): array
    {
        $pem = openssl_pkey_get_details($this->key)['key'];

        return $with + ['client' => $this->client('webauthn.create', $this->ask()), 'auth' => $this->auth(0x45), 'public_key' => $this->b(base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem))),
            'alg' => -7, 'credential_id' => $this->cred, 'mode' => 'prf', 'salt' => $this->b('salt'), 'wrap' => 'locked-for-device', 'name' => 'Test phone', 'recovery_check' => str_repeat('r', 43)];
    }

    private function answer(array $with = [], ?string $client = null, ?string $auth = null): array
    {
        $client ??= $this->client('webauthn.get', $this->ask()); $auth ??= $this->auth();
        $raw = fn ($s) => base64_decode(strtr($s, '-_', '+/'));
        openssl_sign($raw($auth).hash('sha256', $raw($client), true), $sig, $this->key, OPENSSL_ALGO_SHA256);

        return $with + ['client' => $client, 'auth' => $auth, 'signature' => $this->b($sig), 'credential_id' => $this->cred];
    }

    private function ready(): string
    {
        $this->actingAs($this->owner)->postJson(route('ra.logins.set-up'), $this->device(['recovery_wrap' => 'locked-for-recovery']))->assertOk();
        $this->postJson(route('ra.logins.save'), ['uid' => $uid = (string) \Str::uuid(), 'name' => 'Spotify', 'url' => 'https://spotify.example', 'username' => 'dj', 'email' => 'dj@example.test', 'secret' => 'locked-password'])->assertOk();

        return $uid;
    }

    public function test_only_the_owner_of_a_chosen_shop_has_it(): void
    {
        foreach ([$this->person('manager', 'One'), $this->person('cashier', 'One'), $this->person('owner', 'One', ['ra_support_grant_id' => 4])] as $u) $this->assertFalse(Logins::for($u));
        $boss = User::forceCreate(['name' => 'Boss', 'email' => 'boss@example.test', 'password' => self::PW, 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($boss)->get(route('ra.logins'))->assertForbidden();
        $this->actingAs($this->person('manager', 'One'))->get(route('ra.logins'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('ra.logins'))->assertOk()->assertSee('Set up Logins')->assertSee('Nobody at our company can open them');
        $this->assertContains('Logins', RaSearchIndex::pages($this->owner)->flatten(1)->pluck('label')->all());
        config(['ra_logins.shops' => '0']);
        $this->get(route('ra.logins'))->assertForbidden();
        $this->assertNotContains('Logins', RaSearchIndex::pages($this->owner)->flatten(1)->pluck('label')->all());
        $this->assertNotContains('Shut down my POS', RaSearchIndex::pages($this->owner)->flatten(1)->pluck('label')->all());
    }

    public function test_a_password_is_never_on_the_page_and_needs_the_device_check_each_time(): void
    {
        $uid = $this->ready();
        $page = $this->get(route('ra.logins'))->assertOk()->assertSee('Spotify')->assertSee('dj@example.test')->assertSee('View password')->getContent();
        foreach (['locked-password', 'locked-for-device', 'locked-for-recovery'] as $x) $this->assertStringNotContainsString($x, $page);
        $a = $this->answer(['uid' => $uid]);
        $this->postJson(route('ra.logins.open'), $a)->assertOk()->assertJson(['secret' => 'locked-password', 'wrap' => 'locked-for-device']);
        $this->postJson(route('ra.logins.open'), $a)->assertStatus(422); // the same answer never works twice
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'logins.password_viewed')->count());
        // Website and username are not readable straight from the database either.
        $this->assertStringNotContainsString('spotify', strtolower((string) DB::table('ra_logins')->value('details')));
        $this->assertStringNotContainsString('Spotify', json_encode(DB::table('ra_audit_logs')->pluck('details')));
    }

    public function test_a_bad_device_answer_gets_nothing(): void
    {
        $uid = $this->ready();
        $try = fn (array $a) => $this->postJson(route('ra.logins.open'), $a + ['uid' => $uid])->assertStatus(422)->assertJsonMissing(['secret' => 'locked-password']);
        $try($this->answer([], null, $this->auth(1)));                                                        // touched, but no fingerprint, face or screen lock
        $try($this->answer([], null, $this->auth(5, 0, 'evil.example')));                                      // made for another address
        $try($this->answer([], $this->client('webauthn.get', $this->ask(), 'https://evil.example')));
        $try($this->answer([], $this->client('webauthn.get', $this->b('made up question'))));
        $try($this->answer([], $this->client('webauthn.create', $this->ask())));
        $try(['signature' => $this->b('nonsense')] + $this->answer());
        $try($this->answer(['credential_id' => $this->b('another device')]));
        $old = $this->answer(); $this->travel(3)->minutes(); $try($old);
        DB::table('ra_login_devices')->update(['sign_count' => 9]);
        $try($this->answer([], null, $this->auth(5, 9)));                                                      // a copied key
        $this->postJson(route('ra.logins.open'), $this->answer(['uid' => $uid], null, $this->auth(5, 10)))->assertOk();
    }

    public function test_someone_else_cannot_reach_it(): void
    {
        $uid = $this->ready();
        $this->actingAs($this->other)->postJson(route('ra.logins.open'), $this->answer(['uid' => $uid]))->assertStatus(409);
        $mine = [$this->key, $this->cred]; $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]); $this->cred = $this->b(random_bytes(20));
        $this->postJson(route('ra.logins.set-up'), $this->device(['alg' => -257, 'recovery_wrap' => 'x']))->assertOk();
        $this->postJson(route('ra.logins.open'), $this->answer(['uid' => $uid]))->assertNotFound();
        $this->postJson(route('ra.logins.save'), ['uid' => $uid, 'name' => 'Mine now'])->assertNotFound();
        $this->postJson(route('ra.logins.delete', $uid))->assertNotFound();
        $this->get(route('ra.logins'))->assertDontSee('dj@example.test');
        [$this->key, $this->cred] = $mine;
        $this->postJson(route('ra.logins.open'), $this->answer())->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('ra.logins.set-up'), $this->device(['recovery_wrap' => 'x']))->assertStatus(409);
    }

    public function test_not_while_someone_can_see_the_screen(): void
    {
        $uid = $this->ready();
        DB::table('ra_live_support_sessions')->insert(['ra_shop_id' => $this->owner->ra_shop_id, 'user_id' => $this->owner->id, 'code_hash' => 'x', 'status' => 'live', 'consented_at' => now(), 'join_by' => now()->addHour(), 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson(route('ra.logins.open'), $this->answer(['uid' => $uid]))->assertStatus(422)->assertJsonMissing(['secret' => 'locked-password']);
        DB::table('ra_live_support_sessions')->update(['status' => 'ended']);
        $this->postJson(route('ra.logins.open'), $this->answer(['uid' => $uid]))->assertOk();
    }

    public function test_the_recovery_code_adds_a_new_device_and_wrong_tries_are_limited(): void
    {
        $this->ready();
        for ($i = 0; $i < 3; $i++) $this->postJson(route('ra.logins.recover'), ['recovery_check' => str_repeat('x', 43)])->assertStatus(422);
        $this->postJson(route('ra.logins.recover'), ['recovery_check' => str_repeat('r', 43)])->assertOk()->assertJson(['wrap' => 'locked-for-recovery']);
        $this->cred = $this->b(random_bytes(20));
        $this->postJson(route('ra.logins.devices'), $this->device(['recovery_check' => str_repeat('x', 43)]))->assertStatus(422);
        $this->postJson(route('ra.logins.devices'), $this->device())->assertOk();
        $this->assertSame(2, DB::table('ra_login_devices')->count());
        $this->postJson(route('ra.logins.recovery-code'), $this->answer(['recovery_check' => str_repeat('n', 43), 'recovery_wrap' => 'new-wrap']))->assertOk();
        $this->postJson(route('ra.logins.recover'), ['recovery_check' => str_repeat('n', 43)])->assertOk()->assertJson(['wrap' => 'new-wrap']);
        for ($i = 0; $i < 6; $i++) $this->postJson(route('ra.logins.recover'), ['recovery_check' => str_repeat('r', 43)]);
        $this->postJson(route('ra.logins.recover'), ['recovery_check' => str_repeat('n', 43)])->assertStatus(422);
        $this->assertFalse(DB::table('ra_login_vaults')->where('recovery_check', str_repeat('n', 43))->exists());
    }

    public function test_changing_removing_and_starting_again(): void
    {
        $uid = $this->ready();
        $this->postJson(route('ra.logins.save'), ['uid' => $uid, 'name' => 'Spotify Family', 'url' => 'https://spotify.example'])->assertOk();
        $this->assertSame('locked-password', DB::table('ra_logins')->value('secret')); // an empty password box keeps the old one
        $this->postJson(route('ra.logins.save'), ['uid' => $uid, 'name' => 'X', 'url' => 'javascript:alert(1)'])->assertStatus(422);
        $id = DB::table('ra_login_devices')->value('id');
        $this->post(route('ra.logins.devices.remove', $id), ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        $this->post(route('ra.logins.devices.remove', $id), ['password' => self::PW])->assertRedirect();
        $this->postJson(route('ra.logins.open'), $this->answer(['uid' => $uid]))->assertStatus(422);
        $this->post(route('ra.logins.start-again'), ['password' => self::PW])->assertSessionHasErrors('sure');
        $this->post(route('ra.logins.start-again'), ['password' => self::PW, 'sure' => '1'])->assertRedirect();
        $this->assertSame([0, 0, 0], [DB::table('ra_logins')->count(), DB::table('ra_login_devices')->count(), DB::table('ra_login_vaults')->count()]);
    }

    public function test_eva_may_open_the_page_and_nothing_else(): void
    {
        $hit = fn (string $p) => collect(config('ra_eva_hands.person_only'))->contains(fn ($x) => preg_match('~^'.$x.'$~', $p) === 1);
        foreach (['open', 'save', 'set-up', 'recover', 'devices', 'recovery-code', 'start-again'] as $p) $this->assertTrue($hit("/pos/logins/$p"), $p);
        $this->assertFalse($hit('/pos/logins'));
        $say = fn () => (string) (new \ReflectionMethod(\App\Services\AgentPro\EvaVoice::class, 'shopGuide'))->invoke(null, $this->owner);
        $this->assertStringContainsString('You never see a password', $say());
        config(['ra_logins.shops' => '0']);
        $this->assertStringNotContainsString('Saved logins', $say());
    }
}
