<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, Invoices, PhonePdf, PhoneStock, Words};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The phone pages and customer papers in Spanish. Made-up people and numbers. */
class RaPhoneWordsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $manager; private User $other; private RaBranch $branch; private int $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other] = $this->shop('two');
        $this->shop = (int) $this->owner->ra_shop_id;
        $this->manager = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        config(['ra_phone_trade.shops' => (string) $this->shop, 'ra_financial.actions_enabled' => true]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "words-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "words-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(int $from, int $n, string $model = 'iPhone 13', string $sale = '150'): object
    {
        return PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'model' => $model, 'capacity' => '128', 'grade' => 'A', 'colour' => $i % 2 ? 'Blue' : 'Black', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => $sale], range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => 'D1', 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    private function add(string $name, string $kind = 'customer'): object
    {
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => $name, 'kind' => $kind])->assertSessionHasNoErrors();
        return Accounts::find($this->shop, (int) DB::table('ra_trade_accounts')->max('id'));
    }

    private function sell(array $imeis, ?int $customer, array $d): int
    {
        $url = $this->actingAs($this->owner)->postJson('/pos/phones/sale', $d + ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $customer, 'lines' => array_map(fn ($n) => ['s' => $this->imei($n), 'p' => '150'], $imeis), 'expect' => 15000 * count($imeis)])->assertOk()->json('url');
        return (int) preg_replace('/\D+/', '', parse_url($url, PHP_URL_PATH));
    }

    private function agree(object $a): int
    {
        $x = Accounts::find($this->shop, (int) $a->id); $l = Accounts::lines($this->shop, $x); $b = Accounts::balance($this->shop, $x);
        $this->assertSame($b, $l ? end($l)[7] : 0, 'the statement ends on the balance');
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)), 'the trial balance balances');
        return $b;
    }


    public function test_words_are_looked_up_and_anything_unknown_stays_english(): void
    {
        foreach (['Bulk sale' => 'Venta en lote', ' 3 phones ' => ' 3 teléfonos ', 'Correct sale #12' => 'Corregir venta #12', '28 Dec 2026' => '28 dic 2026', 'Repair RA-R16 was already handed over.' => 'La reparación RA-R16 ya se entregó.', '£1,250.00 to pay' => '£1,250.00 por pagar', 'Harbour Mobiles · 28 Dec 2026, 12:20 · Pending' => 'Harbour Mobiles · 28 dic 2026, 12:20 · Pendiente', 'Apple iPhone 13 128GB' => 'Apple iPhone 13 128GB', 'Harbour Mobiles' => 'Harbour Mobiles', '350000000000017' => '350000000000017'] as $en => $es) $this->assertSame($es, Words::say('es', $en));
        $this->assertSame('Bulk sale', Words::say(null, 'Bulk sale'));
        foreach (Words::words('es') as $en => $es) {
            $this->assertSame([substr_count($en, '#'), substr_count($en, '{}')], [substr_count($es, '#'), substr_count($es, '{}')], $en);
            $this->assertNotSame('', trim($es), $en);
        }
    }

    public function test_each_person_chooses_their_own_screen_language(): void
    {
        $this->actingAs($this->owner)->get('/pos/phones')->assertOk()->assertDontSee('ra-words.js')->assertSee('Español');
        $this->from('/pos/phones')->post('/pos/phones/language', ['language' => 'es'])->assertRedirect('/pos/phones');
        $this->get('/pos/phones')->assertOk()->assertSee('ra-words.js')->assertSee('"where":"body"', false);
        $this->get('/pos')->assertOk()->assertSee('.pt-quick', false);
        $this->actingAs($this->manager)->get('/pos/phones')->assertOk()->assertDontSee('ra-words.js');
        $this->actingAs($this->owner)->post('/pos/phones/language', ['language' => 'fr'])->assertSessionHasErrors('language');
        $this->post('/pos/phones/language', ['language' => 'en']);
        $this->get('/pos/phones')->assertDontSee('ra-words.js');
        $this->actingAs($this->other)->post('/pos/phones/language', ['language' => 'es'])->assertNotFound();
        $this->assertSame(0, DB::table('ra_screen_languages')->count());
    }

    public function test_a_customers_papers_follow_their_account(): void
    {
        $x = $this->add('Casa Movil');
        $this->stock(1, 1);
        $id = $this->sell([1], (int) $x->ra_customer_id, ["pay" => "account"]);
        $en = Invoices::pdf($this->shop, $id);
        $this->actingAs($this->owner)->get("/pos/sales/$id")->assertOk()->assertDontSee('ra-words.js');
        Accounts::save((int) $this->owner->id, $this->shop, (int) $x->id, ['name' => 'Casa Movil', 'language' => 'es']);
        $this->assertSame('es', Words::paper($this->shop, $x->ra_customer_id));
        $this->assertNull(Words::paper((int) $this->other->ra_shop_id, $x->ra_customer_id));
        $es = Invoices::pdf($this->shop, $id);
        $read = function (string $pdf) { preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m); return mb_convert_encoding(implode("\n", array_map('gzuncompress', $m[1])), 'UTF-8', 'Windows-1252'); };
        $this->assertStringContainsString('(Invoice to)', $read($en));
        foreach (['Factura', 'Factura para', 'Falta por pagar', 'Casa Movil'] as $w) $this->assertStringContainsString("($w)", $read($es));
        $this->assertStringNotContainsString('(Invoice to)', $read($es));
        $this->get("/pos/sales/$id")->assertOk()->assertSee('"where":".ra-sale-receipt"', false);
        $this->get('/pos/accounts/'.$x->id)->assertOk()->assertSee('Print in Spanish')->assertDontSee('ra-words.js');
        $this->get('/pos/accounts/'.$x->id.'?in=es')->assertOk()->assertSee('ra-words.js');
        $this->get('/pos/accounts/sales')->assertOk()->assertSee('data-l="es"', false);
        // Nothing saved changes.
        $this->assertSame('Casa Movil', DB::table('ra_customers')->where('id', $x->ra_customer_id)->value('name'));
    }
}
