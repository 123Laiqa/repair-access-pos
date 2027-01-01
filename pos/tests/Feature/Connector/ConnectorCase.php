<?php

namespace Tests\Feature\Connector;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Prices\RaPriceModels;
use App\Services\{RaRetailRateSheet, RaTotp};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Two made-up shops, their people, and a small MCP client that signs in the way Claude does. */
abstract class ConnectorCase extends TestCase
{
    use RefreshDatabase;

    protected const BACK = 'https://claude.ai/api/mcp/auth_callback';
    protected RaShop $shop; protected RaShop $two; protected RaBranch $a; protected RaBranch $b; protected RaBranch $c;
    protected User $owner; protected User $manager; protected User $till; protected User $bench; protected User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->shop = RaShop::forceCreate(['id' => 24, 'name' => 'Sample Phones', 'slug' => 'sample-phones', 'contact_email' => 's@example.test', 'status' => 'approved']);
        $this->two = RaShop::create(['name' => 'Next Door Sample', 'slug' => 'next-door-sample', 'contact_email' => 'n@example.test', 'status' => 'approved']);
        $branch = fn ($s, $n) => RaBranch::create(['ra_shop_id' => $s->id, 'name' => $n, 'is_active' => true]);
        [$this->a, $this->b, $this->c] = [$branch($this->shop, 'Main branch'), $branch($this->shop, 'Leeds'), $branch($this->two, 'Their branch')];
        $user = fn ($role, $s, $n) => User::create(['name' => ucfirst($n).' Sample', 'email' => "$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => $role, 'ra_status' => 'active']);
        [$this->owner, $this->manager, $this->till, $this->bench, $this->other] = [$user('owner', $this->shop, 'owner'), $user('manager', $this->shop, 'manager'), $user('cashier', $this->shop, 'till'), $user('technician', $this->shop, 'bench'), $user('owner', $this->two, 'other')];
        foreach ([$this->manager, $this->till, $this->bench] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        config(['ra_connector.assistants.claude.shops' => $this->shop->id.','.$this->two->id, 'ra_connector.url' => 'http://localhost', 'ra_connector.per_minute' => 1000]);
        foreach ([$this->shop, $this->two] as $s) $this->switches($s, true, false);
    }

    protected function switches(RaShop $s, bool $on, bool $see): void
    {
        DB::table('ra_connector_shops')->updateOrInsert(['ra_shop_id' => $s->id, 'assistant' => 'claude'], ['enabled' => $on, 'see_data' => $see, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Two-step sign-in set up, as an owner or manager has. */
    protected function withCode(User $u): User
    {
        $u->forceFill(['mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now(), 'mfa_last_step' => 0, 'mfa_recovery_codes' => []])->save();
        return $u;
    }

    protected function register(string $back = self::BACK): string
    {
        return $this->postJson('/mcp/register', ['client_name' => 'Claude', 'redirect_uris' => [$back], 'token_endpoint_auth_method' => 'none'])->assertCreated()->json('client_id');
    }

    /** @return array{0: string, 1: string} the address of the sign-in, and the secret that goes with it */
    protected function door(string $client, array $more = [], string $back = self::BACK): array
    {
        $v = Str::random(64);
        return ['/pos/connected-apps/authorize?'.http_build_query($more + ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $back, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $v, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'state' => 'st-1', 'scope' => 'pos', 'resource' => 'http://localhost/mcp']), $v];
    }

    /** Signs in as this person and says yes. Returns what the token address answers. */
    protected function connect(User $u, ?string $client = null): array
    {
        $client ??= $this->register(); [$door, $v] = $this->door($client);
        $s = $u->hasMfa() ? ['ra_mfa_passed' => $u->id] : [];
        $page = $this->actingAs($u)->withSession($s)->get($door)->assertOk()->assertSee('Yes, connect');
        preg_match('/name="ask" value="([^"]+)"/', $page->getContent(), $m);
        $to = $this->actingAs($u)->withSession($s)->post('/pos/connected-apps/allow', ['ask' => $m[1], 'yes' => '1'])->assertRedirect()->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertStringStartsWith(self::BACK.'?', $to); $this->assertSame('st-1', $q['state']);
        $this->app['auth']->forgetGuards(); $this->flushSession();
        return $this->post('/mcp/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::BACK, 'code_verifier' => $v, 'resource' => 'http://localhost/mcp'])->assertOk()->json() + ['client' => $client, 'code' => $q['code'], 'verifier' => $v];
    }

    /** A ready connection without the sign-in pages, for tests about what comes after. */
    protected function key(User $u): string
    {
        $c = \App\Services\Connector\Links::register('Claude', [self::BACK]); $v = Str::random(64);
        $code = \App\Services\Connector\Links::code($u, $c, self::BACK, rtrim(strtr(base64_encode(hash('sha256', $v, true)), '+/', '-_'), '='));
        return \App\Services\Connector\Links::swap($code, $c->client_id, self::BACK, $v)['access_token'];
    }

    protected function rpc(string $key, string $method, array $params = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer '.$key)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => (object) $params]);
    }

    protected function tool(string $key, string $name, array $a = []): array
    {
        $r = $this->rpc($key, 'tools/call', ['name' => $name, 'arguments' => (object) $a])->assertOk()->json('result');
        return json_decode($r['content'][0]['text'], true) + ['_wrong' => $r['isError']];
    }

    /** The person taps Yes or No on the card in the POS. */
    protected function tap(User $u, string $ref, bool $yes = true, array $session = [])
    {
        $this->app['auth']->forgetGuards(); $this->withoutHeader('Authorization');
        return $this->actingAs($u)->withSession($session + ($u->hasMfa() ? ['ra_mfa_passed' => $u->id] : []))->post('/pos/connected-apps/yes/'.$ref, ['yes' => $yes ? '1' : '0']);
    }

    protected function model(string $brand, string $name, array $prices = [], ?RaShop $in = null): int
    {
        $shop = ($in ?? $this->shop)->id; $by = $in ? $this->other->id : $this->owner->id;
        $t = DB::table('ra_device_types')->where('ra_shop_id', $shop)->value('id') ?? RaPriceModels::add($shop, $by, 'types', 'Mobile Phones');
        $b = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('name', $brand)->value('id') ?? RaPriceModels::add($shop, $by, 'brands', $brand, $t);
        $id = RaPriceModels::addModel($shop, $by, $b, $name, null); $s = app(RaRetailRateSheet::class);
        foreach ($prices as $r => $p) { $row = ['model_id' => (string) $id, 'service' => $r, 'price' => $p, 'active' => '1', 'publish_website' => '1']; $s->write('repair', $shop, $row, $s->preview('repair', $shop, $row)['fingerprint']); }
        return $id;
    }

    protected function price(string $model, string $repair): ?int
    {
        return DB::table('ra_repair_services')->where('ra_shop_id', $this->shop->id)->where('device_model', $model)->where('repair_name', $repair)->where('is_active', true)->value('price_pence');
    }

    protected function customer(string $name, ?RaShop $in = null, array $more = []): int
    {
        return DB::table('ra_customers')->insertGetId($more + ['ra_shop_id' => ($in ?? $this->shop)->id, 'name' => $name, 'phone' => '07000 000000', 'email' => Str::slug($name).'@example.test', 'created_at' => now(), 'updated_at' => now()]);
    }
}
