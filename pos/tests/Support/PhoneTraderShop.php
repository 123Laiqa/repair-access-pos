<?php

namespace Tests\Support;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\PhoneStock;
use App\Services\Prices\RaPricePage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A made-up phone trader: two branches, phones by IMEI, the phone trader menu and the Prices page. Nobody here is real. */
trait PhoneTraderShop
{
    protected User $owner; protected User $manager; protected User $cashier; protected User $other; protected RaBranch $branch; protected RaBranch $second; protected int $shop; protected int $model;

    protected function trader(): void
    {
        [$this->owner, $this->branch] = $this->makeShop('one');
        [$this->other] = $this->makeShop('two');
        $this->shop = (int) $this->owner->ra_shop_id;
        $this->second = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Second', 'address' => '2 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST']);
        $this->manager = $this->person('mia', 'manager', $this->shop);
        $this->cashier = $this->person('cal', 'cashier', $this->shop);
        foreach ([$this->manager, $this->cashier] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->model = $this->model('iPhone 13');
        config(['ra_phone_trade.shops' => (string) $this->shop, 'ra_price_page.shops' => (string) $this->shop, 'ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false, 'ra_financial.actions_enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/prices/buy')->assertOk(); // the grades are made the first time the page is opened
    }

    protected function makeShop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "grid-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    protected function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "grid-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function model(string $name): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $type = DB::table('ra_device_types')->where('ra_shop_id', $this->shop)->value('id') ?? DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->where('ra_shop_id', $this->shop)->value('id') ?? DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $this->shop, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
        return (int) DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->shop, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $name, 'active' => 1] + $now);
    }

    protected function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    /** @param array $x model, grade, colour, sale, purchase, capacity, branch */
    protected function stock(int $from, int $n, array $x = []): void
    {
        $x += ['model' => 'iPhone 13', 'grade' => 'A', 'colour' => 'Black', 'sale' => '300', 'purchase' => '200', 'capacity' => '128', 'branch' => $this->branch];
        PhoneStock::save($this->shop, (int) $x['branch']->id, (int) $this->owner->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'imei' => $this->imei($i), 'purchase' => $x['purchase'], 'sale' => $x['sale']] + array_intersect_key($x, ['model' => 1, 'grade' => 1, 'colour' => 1, 'capacity' => 1]), range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => "D$from", 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    protected function own(int $n): ?int
    {
        $v = DB::table('ra_unit_details as d')->join('ra_serial_units as u', 'u.id', '=', 'd.ra_serial_unit_id')->where('u.serial', $this->imei($n))->value('d.sale_pence');
        return $v === null ? null : (int) $v;
    }

    protected function product(int $n): int
    {
        return (int) DB::table('ra_serial_units')->where('serial', $this->imei($n))->value('ra_product_id');
    }

    protected function grade(string $label): string
    {
        foreach (RaPricePage::columns($this->shop, 'buy') as $k => $c) if ($c['label'] === $label) return $k;
        $this->fail("No grade $label");
    }

    /** Types a price on the Buy prices page and puts it live. @return list<array> the grid cells that changed */
    protected function grid(string $price, array $at = [], ?User $as = null): array
    {
        $at += ['d' => $this->model, 'g' => 128, 'key' => $this->grade('Grade A')];
        $this->actingAs($as ?? $this->owner)->postJson('/pos/prices/buy/cell', $at + ['price' => $price])->assertOk();
        $j = $this->postJson('/pos/prices/buy/live', ['after' => 0, 'start' => true])->assertOk()->json();
        $this->assertSame([], $j['failed']);
        return $j['cells'];
    }
}
