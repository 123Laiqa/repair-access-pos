<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Google Drive and Sheets connector: each shop's own Google account, checked price edits, stock edits held for approval. */
class RaGoogleDriveTest extends TestCase
{
    use RefreshDatabase;

    /** Fake Google: files by id, each with sheet cells and a modified counter. */
    private array $files = [];
    private int $next = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['ra_google_drive.enabled' => true, 'ra_google_drive.client_id' => 'client-id.apps.example', 'ra_google_drive.client_secret' => 'client-secret']);
        Http::fake(fn (HttpRequest $r) => $this->google($r));
    }

    private function google(HttpRequest $r)
    {
        $url = urldecode($r->url());
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return $r['grant_type'] === 'authorization_code'
                ? Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600, 'scope' => 'https://www.googleapis.com/auth/drive.file'])
                : Http::response(['access_token' => 'at2', 'expires_in' => 3600]);
        }
        if (str_contains($url, 'oauth2.googleapis.com/revoke')) return Http::response([]);
        if (!$r->hasHeader('Authorization')) return Http::response(['error' => ['message' => 'no token']], 401);
        if (str_contains($url, '/drive/v3/about')) return Http::response(['user' => ['emailAddress' => 'shop@example.test']]);
        if ($r->method() === 'POST' && str_contains($url, '/drive/v3/files')) {
            $id = 'f'.$this->next++;
            $this->files[$id] = ['name' => $r['name'], 'cells' => [], 'mod' => 1];
            return Http::response(['id' => $id]);
        }
        if (preg_match('#/drive/v3/files/(f\d+)#', $url, $m)) return Http::response(['modifiedTime' => 't'.$this->files[$m[1]]['mod']]);
        if (preg_match('#/spreadsheets/(f\d+)/values/([A-Z]+)(\d+)(?::([A-Z]+)(\d+))?(:clear)?#', $url, $m)) {
            $id = $m[1];
            if (!empty($m[6])) { $this->files[$id]['cells'] = []; $this->files[$id]['mod']++; return Http::response([]); }
            if ($r->method() === 'PUT') {
                foreach ($r['values'] as $i => $row) foreach ($row as $j => $v) $this->files[$id]['cells'][(int) $m[3] + $i][ord($m[2]) - 65 + $j] = (string) $v;
                $this->files[$id]['mod']++;
                return Http::response([]);
            }
            $out = [];
            // Like Google, empty rows inside the range come back as empty arrays so row positions are kept.
            $last = $this->files[$id]['cells'] ? max(array_keys($this->files[$id]['cells'])) : 0;
            for ($row = (int) $m[3]; $row <= $last; $row++) {
                $cols = $this->files[$id]['cells'][$row] ?? [];
                $out[] = $cols ? array_values(array_replace(array_fill(0, max(array_keys($cols)) + 1, ''), $cols)) : [];
            }
            return Http::response(['values' => $out]);
        }
        return Http::response(['error' => ['message' => 'unexpected '.$url]], 500);
    }

    /** The shop edits a cell in a sheet, as a person would in Google Sheets. */
    private function edit(string $name, int $row, string $col, string $value): void
    {
        foreach ($this->files as $id => $f) if ($f['name'] === $name) { $this->files[$id]['cells'][$row][ord($col) - 65] = $value; $this->files[$id]['mod']++; return; }
        $this->fail("no sheet $name");
    }

    private function cell(string $name, int $row, string $col): string
    {
        foreach ($this->files as $f) if ($f['name'] === $name) return $f['cells'][$row][ord($col) - 65] ?? '';
        return '';
    }

    private function rowOf(string $name, string $ref): int
    {
        foreach ($this->files as $f) if ($f['name'] === $name) foreach ($f['cells'] as $row => $cols) if (($cols[0] ?? '') === $ref) return $row;
        $this->fail("no row $ref in $name");
    }

    private function shop(string $slug): array
    {
        $shop = RaShop::create(['slug' => $slug, 'name' => 'Shop '.$slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $mk = fn ($role) => User::create(['name' => "$role $slug", 'email' => "$role.$slug@gd.example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Main '.$slug, 'created_at' => now(), 'updated_at' => now()]);
        $device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop->id, 'brand' => 'Apple', 'model' => 'iPhone 13', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $service = DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $shop->id, 'device_id' => $device, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13',
            'repair_name' => 'Screen', 'model_key' => 'iphone 13', 'repair_key' => 'screen', 'price_pence' => 4999, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop->id, 'sku' => 'CASE-1', 'name' => 'Clear case', 'price_pence' => 999, 'created_at' => now(), 'updated_at' => now()]);
        $stock = DB::table('ra_stocks')->insertGetId(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        return ['shop' => $shop->id, 'owner' => $mk('owner'), 'manager' => $mk('manager'), 'staff' => $mk('technician'), 'service' => $service, 'product' => $product, 'stock' => $stock, 'branch' => $branch];
    }

    private function connect(User $owner): void
    {
        $go = $this->actingAs($owner)->post('/pos/google-drive/connect', ['folder' => 'My Shop POS'])->assertRedirect();
        parse_str(parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame(['https://www.googleapis.com/auth/drive.file', 'offline'], [$q['scope'], $q['access_type']]);
        $this->actingAs($owner)->get('/pos/google-drive/callback?code=c&state='.$q['state'])->assertRedirect('/pos/google-drive');
    }

    public function test_off_by_default_and_roles(): void
    {
        $s = $this->shop('gd-a');
        config(['ra_google_drive.enabled' => false]);
        $this->actingAs($s['owner'])->get('/pos/google-drive')->assertNotFound();
        config(['ra_google_drive.enabled' => true]);
        $this->actingAs($s['staff'])->get('/pos/google-drive')->assertForbidden();
        $this->actingAs($s['manager'])->get('/pos/google-drive')->assertOk()->assertSee('Ask the shop owner to connect');
        $this->actingAs($s['manager'])->post('/pos/google-drive/connect', ['folder' => 'x'])->assertForbidden();
        $this->actingAs($s['owner'])->get('/pos/google-drive/callback?code=c&state=forged')->assertForbidden();
        config(['ra_google_drive.client_id' => null]);
        $this->actingAs($s['owner'])->get('/pos/google-drive')->assertOk()->assertSee('not set up on the server yet');
    }

    public function test_connect_creates_the_folder_and_four_sheets_with_pos_data(): void
    {
        $s = $this->shop('gd-b');
        $this->connect($s['owner']);
        $c = DB::table('ra_google_drive_connections')->where('ra_shop_id', $s['shop'])->first();
        $this->assertSame(['shop@example.test', 'My Shop POS'], [$c->account_email, $c->folder_name]);
        $this->assertSame(['My Shop POS', 'Prices', 'Products', 'Stock', 'Reports'], array_column($this->files, 'name'));
        $this->assertNotSame('rt', $c->refresh_token_encrypted);
        $row = $this->rowOf('Prices', 'r'.$s['service']);
        $this->assertSame(['Apple', 'iPhone 13', 'Screen', '49.99', 'no'], [$this->cell('Prices', $row, 'B'), $this->cell('Prices', $row, 'C'), $this->cell('Prices', $row, 'D'), $this->cell('Prices', $row, 'E'), $this->cell('Prices', $row, 'F')]);
        $this->assertSame('5', $this->cell('Stock', $this->rowOf('Stock', 's'.$s['stock']), 'E'));
        $this->assertSame('Date', $this->cell('Reports', 1, 'A'));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), '/drive/v3/files') && $r['name'] === 'Prices' && $r['parents'] === [$c->folder_id]);
    }

    public function test_price_edits_are_checked_applied_held_or_rejected_and_logged(): void
    {
        $s = $this->shop('gd-c');
        $this->connect($s['owner']);
        $pr = $this->rowOf('Prices', 'r'.$s['service']);
        $this->edit('Prices', $pr, 'E', '£59.99');
        $this->edit('Prices', $pr, 'F', 'yes');
        $this->edit('Products', $this->rowOf('Products', 'p'.$s['product']), 'E', 'abc');
        $this->edit('Stock', $this->rowOf('Stock', 's'.$s['stock']), 'E', '9');
        $this->actingAs($s['manager'])->post('/pos/google-drive/sync')->assertSessionHas('status', 'Synced: 2 updated, 1 waiting for approval, 1 rejected.');
        $svc = DB::table('ra_repair_services')->find($s['service']);
        $this->assertSame([5999, 1], [(int) $svc->price_pence, (int) $svc->ask_quote]);
        $this->assertSame(999, (int) DB::table('ra_products')->where('id', $s['product'])->value('price_pence'));
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('id', $s['stock'])->value('quantity'));
        $this->assertStringStartsWith('Updated in the POS', $this->cell('Prices', $pr, 'G'));
        $this->assertStringStartsWith('Rejected: Not a price', $this->cell('Products', $this->rowOf('Products', 'p'.$s['product']), 'F'));
        $this->assertStringStartsWith('Waiting for approval in the POS', $this->cell('Stock', $this->rowOf('Stock', 's'.$s['stock']), 'F'));

        // A jump of more than three times is held, not applied; reading again does not log it twice.
        $this->edit('Prices', $pr, 'E', '299');
        $this->actingAs($s['manager'])->post('/pos/google-drive/sync');
        $this->actingAs($s['manager'])->post('/pos/google-drive/sync');
        $this->assertSame(5999, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence'));
        $this->assertSame(1, DB::table('ra_google_drive_changes')->where('new_value', '29900')->count());
        $this->assertSame(['applied', 'applied', 'rejected', 'held', 'held'], DB::table('ra_google_drive_changes')->orderBy('id')->pluck('status')->all());
        $this->actingAs($s['owner'])->get('/pos/google-drive')->assertOk()->assertSee('Changed more than 3 times')->assertSee('£299.00');
    }

    public function test_held_changes_are_approved_in_the_pos_and_stale_ones_refused(): void
    {
        $s = $this->shop('gd-d');
        $this->connect($s['owner']);
        $pr = $this->rowOf('Prices', 'r'.$s['service']);
        $this->edit('Prices', $pr, 'E', '0');
        $this->edit('Stock', $this->rowOf('Stock', 's'.$s['stock']), 'E', '8');
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync');
        [$price, $stock] = DB::table('ra_google_drive_changes')->where('status', 'held')->orderBy('id')->pluck('id')->all();

        $this->actingAs($s['manager'])->post("/pos/google-drive/changes/$stock", ['decision' => 'approve'])->assertSessionHas('status', 'Change approved and saved.');
        $this->assertSame(8, (int) DB::table('ra_stocks')->where('id', $s['stock'])->value('quantity'));
        $this->assertSame(3, (int) DB::table('ra_stock_movements')->where('ra_product_id', $s['product'])->value('quantity_change'));

        // The POS price changed after the sheet edit: approving the old edit is refused.
        DB::table('ra_repair_services')->where('id', $s['service'])->update(['price_pence' => 5500]);
        $this->actingAs($s['owner'])->post("/pos/google-drive/changes/$price", ['decision' => 'approve'])->assertSessionHas('status', 'Not applied: the POS value changed since the sheet was edited.');
        $this->assertSame(5500, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence'));
        $this->assertSame('stale', DB::table('ra_google_drive_changes')->where('id', $price)->value('status'));
        $this->actingAs($s['owner'])->post("/pos/google-drive/changes/$price", ['decision' => 'approve'])->assertNotFound();
    }

    public function test_a_shop_cannot_change_or_approve_another_shops_rows(): void
    {
        $a = $this->shop('gd-e');
        $b = $this->shop('gd-f');
        $this->connect($a['owner']);
        // Shop A pastes shop B's refs into its sheet.
        $this->edit('Prices', 50, 'A', 'r'.$b['service']);
        $this->edit('Prices', 50, 'E', '1.00');
        $this->edit('Stock', 50, 'A', 's'.$b['stock']);
        $this->edit('Stock', 50, 'E', '0');
        $this->edit('Prices', 51, 'B', 'Samsung');
        $this->actingAs($a['owner'])->post('/pos/google-drive/sync');
        $this->assertSame(4999, (int) DB::table('ra_repair_services')->where('id', $b['service'])->value('price_pence'));
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('id', $b['stock'])->value('quantity'));
        $this->assertStringStartsWith('Rejected: This POS ref is not one of your repairs', $this->cell('Prices', 50, 'G'));
        $this->assertStringStartsWith('Not added', $this->cell('Prices', 51, 'G'));

        $this->edit('Stock', $this->rowOf('Stock', 's'.$a['stock']), 'E', '1');
        $this->actingAs($a['owner'])->post('/pos/google-drive/sync');
        $held = DB::table('ra_google_drive_changes')->where('ra_shop_id', $a['shop'])->where('status', 'held')->value('id');
        $this->actingAs($b['owner'])->post("/pos/google-drive/changes/$held", ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($b['owner'])->get('/pos/google-drive')->assertOk()->assertDontSee('Clear case')->assertSee('Connect Google Drive');
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('id', $a['stock'])->value('quantity'));
    }

    public function test_scheduled_sync_reads_only_changed_sheets_and_disconnect_keeps_files(): void
    {
        $s = $this->shop('gd-g');
        $this->connect($s['owner']);
        Http::fake(fn (HttpRequest $r) => $this->google($r));
        $this->artisan('ra:google-drive-sync')->assertSuccessful();
        $reads = collect(Http::recorded())->filter(fn ($p) => $p[0]->method() === 'GET' && str_contains($p[0]->url(), '/values/'))->count();
        $this->assertSame(0, $reads);
        $this->edit('Prices', $this->rowOf('Prices', 'r'.$s['service']), 'E', '45');
        $this->artisan('ra:google-drive-sync')->assertSuccessful();
        $this->assertSame(4500, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence'));
        $this->actingAs($s['manager'])->post('/pos/google-drive/disconnect')->assertForbidden();
        $this->actingAs($s['owner'])->post('/pos/google-drive/disconnect')->assertRedirect();
        $this->assertSame(0, DB::table('ra_google_drive_connections')->count());
        $this->assertCount(5, $this->files);
    }
}
