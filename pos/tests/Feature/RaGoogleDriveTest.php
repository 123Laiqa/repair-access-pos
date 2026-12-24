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
    private array $permissions = [];
    private array $photos = [];
    private array $uploads = [];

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
        if (preg_match('#/drive/v3/files/(f\d+)/permissions(?:/([^?]+))?#', $url, $m)) {
            $this->permissions[] = [$r->method(), $m[1], $r->method() === 'POST' ? $r['role'].':'.$r['emailAddress'] : $m[2]];
            return Http::response(['id' => 'perm'.count($this->permissions)]);
        }
        if ($r->method() === 'POST' && str_contains($url, '/drive/v3/files')) {
            $id = 'f'.$this->next++;
            $this->files[$id] = ['name' => $r['name'], 'type' => $r['mimeType'], 'parent' => $r['parents'][0] ?? null, 'cells' => [], 'mod' => 1];
            return Http::response(['id' => $id]);
        }
        if (preg_match('#/drive/v3/files/(img\d+)#', $url, $m)) {
            $f = $this->photos[$m[1]];
            return str_contains($url, 'alt=media') ? Http::response($f['bytes']) : Http::response(['id' => $m[1], 'name' => $f['name'], 'mimeType' => $f['mime'], 'size' => (string) strlen($f['bytes'])]);
        }
        if (preg_match('#/drive/v3/files/(f\d+)#', $url, $m)) return Http::response(['modifiedTime' => 't'.$this->files[$m[1]]['mod']]);
        if (str_contains($url, 'upload.imagekit.io')) { $this->uploads[] = $r; return Http::response(['fileId' => 'ik'.count($this->uploads), 'url' => 'https://ik.imagekit.io/ra/shop/p'.count($this->uploads).'.png', 'size' => 70]); }
        if (str_contains($url, 'api.imagekit.io')) return Http::response([], 204);
        if (preg_match('#/spreadsheets/(f\d+)/values(?::batchUpdate|/A1:append)#', $url, $m)) {
            $id = $m[1];
            $next = max(array_keys($this->files[$id]['cells']) ?: [0]) + 1;
            foreach ($r['data'] ?? [['range' => 'A'.$next, 'values' => $r['values'] ?? []]] as $d) {
                preg_match('/^([A-Z])(\d+)/', $d['range'], $at);
                foreach ($d['values'] as $i => $row) foreach ($row as $j => $v) $this->files[$id]['cells'][(int) $at[2] + $i][ord($at[1]) - 65 + $j] = (string) $v;
            }
            $this->files[$id]['mod']++;
            return Http::response([]);
        }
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

    public function test_keys_pasted_in_super_admin_accounts_switch_drive_on_without_env_keys(): void
    {
        config(['ra_google_drive.client_id' => null, 'ra_google_drive.client_secret' => null, 'ra_image_storage.picker_api_key' => null, 'ra_image_storage.picker_app_id' => null]);
        $this->assertFalse(\App\Services\RaGoogleDrive::configured());
        $admin = User::create(['name' => 'SA', 'email' => 'keys@gd.example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        \App\Services\RaPlatformAccounts::save('google_signin', ['client_id' => 'slot-client.apps.example', 'client_secret' => 'slot-secret',
            'picker_api_key' => 'slot-picker', 'project_number' => '987654'], $admin->id);
        $this->assertTrue(\App\Services\RaGoogleDrive::configured());
        $this->assertSame('slot-picker', \App\Services\RaGoogleDrive::pickerKey());
        $this->assertSame('987654', \App\Services\RaGoogleDrive::pickerAppId());
        $s = $this->shop('gd-keys');
        $this->actingAs($s['owner'])->get('/pos/google-drive')->assertOk()->assertDontSee('not set up on the server yet');
        $go = $this->actingAs($admin)->post('/admin/google-drive/connect')->assertRedirect();
        $this->assertStringContainsString('client_id=slot-client.apps.example', $go->headers->get('Location'));
        $this->assertStringNotContainsString('slot-secret', $go->headers->get('Location'));
    }

    private function parentName(string $name): ?string
    {
        foreach ($this->files as $f) if ($f['name'] === $name) return $this->files[$f['parent']]['name'] ?? null;
        return null;
    }

    private function connectPlatform(): User
    {
        $admin = User::create(['name' => 'SA', 'email' => 'platform@gd.example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->get('/admin/google-drive')->assertOk()->assertSee('Connect the Repair Access Google account');
        $go = $this->actingAs($admin)->post('/admin/google-drive/connect')->assertRedirect();
        parse_str(parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->actingAs($admin)->get('/admin/google-drive/callback?code=c&state='.$q['state'])->assertRedirect('/admin/google-drive');
        return $admin;
    }

    public function test_connect_creates_the_folder_plan_and_view_only_reports_in_the_repair_access_account(): void
    {
        $s = $this->shop('gd-b');
        $this->connect($s['owner']);
        $c = DB::table('ra_google_drive_connections')->where('ra_shop_id', $s['shop'])->first();
        $this->assertSame(['shop@example.test', 'My Shop POS'], [$c->account_email, $c->folder_name]);
        $this->assertNotSame('rt', $c->refresh_token_encrypted);
        foreach (['Repair Prices', 'Stock', 'Stock Images'] as $f) $this->assertSame('My Shop POS', $this->parentName($f));
        $this->assertSame(['Repair Prices', 'Stock'], [$this->parentName('Repair prices'), $this->parentName('Stock list')]);
        // No reports in the shop's own Drive, and none at all until the Repair Access account is connected.
        $this->assertNull($this->parentName('Sales'));
        $row = $this->rowOf('Repair prices', 'r'.$s['service']);
        $this->assertSame(['Apple', 'iPhone 13', 'Screen', '49.99', 'no'], array_map(fn ($col) => $this->cell('Repair prices', $row, $col), ['B', 'C', 'D', 'E', 'F']));
        $st = $this->rowOf('Stock list', 's'.$s['stock']);
        $this->assertSame(['CASE-1', 'Clear case', '9.99', '5'], array_map(fn ($col) => $this->cell('Stock list', $st, $col), ['C', 'E', 'G', 'H']));

        $this->connectPlatform();
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync');
        $folder = 'Shop gd-b reports (shop '.$s['shop'].')';
        $this->assertSame('Repair Access shop reports', $this->parentName($folder));
        foreach (['Sales', 'Repairs', 'Stock value', 'Staff commissions'] as $n) $this->assertSame($folder, $this->parentName($n));
        $this->assertSame(now()->format('Y-m-01'), $this->cell('Sales', 2, 'A'));
        $this->assertSame([['POST', $this->idOf($folder), 'reader:shop@example.test']], $this->permissions);
        $this->assertSame('My Shop POS', $this->parentName('Reports'));
        $this->assertSame('application/vnd.google-apps.shortcut', collect($this->files)->firstWhere('name', 'Reports')['type']);
        $this->actingAs(User::where('ra_role', 'super_admin')->first())->get('/admin/google-drive')->assertSee('Yes, view only');

        // Disconnecting the shop stops sharing its reports.
        $this->actingAs($s['owner'])->post('/pos/google-drive/disconnect');
        $this->assertSame('DELETE', end($this->permissions)[0]);
        $this->assertSame(1, DB::table('ra_google_drive_connections')->count());
    }

    private function idOf(string $name): string
    {
        foreach ($this->files as $id => $f) if ($f['name'] === $name) return $id;
        return '';
    }

    public function test_edits_and_new_rows_go_in_after_checks_and_are_logged(): void
    {
        $s = $this->shop('gd-c');
        $this->connect($s['owner']);
        $pr = $this->rowOf('Repair prices', 'r'.$s['service']);
        $st = $this->rowOf('Stock list', 's'.$s['stock']);
        $this->edit('Repair prices', $pr, 'E', '£59.99');
        $this->edit('Repair prices', $pr, 'F', 'yes');
        $this->edit('Stock list', $st, 'G', 'abc');
        $this->edit('Stock list', $st, 'H', '9');
        // New rows: a repair for a model already in the POS, one for an unknown model, and a new stock item.
        foreach (['B' => 'Apple', 'C' => 'iPhone 13', 'D' => 'Battery', 'E' => '39'] as $col => $v) $this->edit('Repair prices', 10, $col, $v);
        foreach (['B' => 'Nokia', 'C' => '3310', 'D' => 'Screen', 'E' => '20'] as $col => $v) $this->edit('Repair prices', 11, $col, $v);
        foreach (['B' => 'Main gd-c', 'C' => 'CHG-20', 'E' => 'USB-C charger', 'G' => '14.50', 'H' => '12'] as $col => $v) $this->edit('Stock list', 10, $col, $v);
        $this->actingAs($s['manager'])->post('/pos/google-drive/sync')->assertSessionHas('status', 'Synced: 5 updated, 0 waiting for approval, 2 rejected.');
        $svc = DB::table('ra_repair_services')->find($s['service']);
        $this->assertSame([5999, 1], [(int) $svc->price_pence, (int) $svc->ask_quote]);
        $this->assertSame([999, 9], [(int) DB::table('ra_products')->where('id', $s['product'])->value('price_pence'), (int) DB::table('ra_stocks')->where('id', $s['stock'])->value('quantity')]);
        $battery = DB::table('ra_repair_services')->where('ra_shop_id', $s['shop'])->where('repair_name', 'Battery')->first();
        $this->assertSame(3900, (int) $battery->price_pence);
        $this->assertSame('r'.$battery->id, $this->cell('Repair prices', 10, 'A'));
        $this->assertStringStartsWith('Rejected: Add the model Nokia 3310 in the POS first', $this->cell('Repair prices', 11, 'G'));
        $charger = DB::table('ra_products')->where('ra_shop_id', $s['shop'])->where('sku', 'CHG-20')->first();
        $this->assertSame([1450, 12], [(int) $charger->price_pence, (int) DB::table('ra_stocks')->where('ra_product_id', $charger->id)->value('quantity')]);
        $this->assertSame('s'.DB::table('ra_stocks')->where('ra_product_id', $charger->id)->value('id'), $this->cell('Stock list', 10, 'A'));
        $this->assertStringStartsWith('Updated in the POS', $this->cell('Repair prices', $pr, 'G'));
        $this->assertStringStartsWith('Rejected: Not a price', $this->cell('Stock list', $st, 'J'));

        // A price jump of more than three times, and a big jump in stock, are held; reading again does not log them twice.
        $this->edit('Repair prices', $pr, 'E', '299');
        $this->edit('Stock list', $st, 'H', '900');
        $this->actingAs($s['manager'])->post('/pos/google-drive/sync');
        $this->actingAs($s['manager'])->post('/pos/google-drive/sync');
        $this->assertSame(5999, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence'));
        $this->assertSame(9, (int) DB::table('ra_stocks')->where('id', $s['stock'])->value('quantity'));
        $this->assertSame(2, DB::table('ra_google_drive_changes')->where('status', 'held')->count());
        $this->assertStringContainsString('Waiting for approval in the POS: Stock goes from 9 to 900', $this->cell('Stock list', $st, 'J'));
        $this->actingAs($s['owner'])->get('/pos/google-drive')->assertOk()->assertSee('Changed more than 3 times')->assertSee('£299.00');
    }

    public function test_deleted_rows_are_flagged_and_removed_only_after_approval(): void
    {
        $s = $this->shop('gd-d');
        $this->connect($s['owner']);
        $pr = $this->rowOf('Repair prices', 'r'.$s['service']);
        $st = $this->rowOf('Stock list', 's'.$s['stock']);
        foreach (range('A', 'F') as $col) $this->edit('Repair prices', $pr, $col, '');
        foreach (range('A', 'I') as $col) $this->edit('Stock list', $st, $col, '');
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync')->assertSessionHas('status', 'Synced: 0 updated, 2 waiting for approval, 0 rejected.');
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync');
        $this->assertSame(1, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('is_active'));
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('id', $s['stock'])->value('quantity'));
        [$repair, $stock] = DB::table('ra_google_drive_changes')->where('status', 'held')->where('field', 'delete')->orderBy('id')->pluck('id')->all();

        $this->actingAs($s['owner'])->get('/pos/google-drive')->assertSee('Approve delete')->assertSee('Row deleted');
        $this->actingAs($s['manager'])->post("/pos/google-drive/changes/$repair", ['decision' => 'dismiss'])->assertSessionHas('status');
        $this->assertSame(1, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('is_active'));
        $this->actingAs($s['owner'])->post("/pos/google-drive/changes/$stock", ['decision' => 'approve'])->assertSessionHas('status', 'Removed from the POS.');
        $this->assertSame(0, (int) DB::table('ra_stocks')->where('id', $s['stock'])->value('quantity'));
        $this->assertSame(0, (int) DB::table('ra_products')->where('id', $s['product'])->value('is_active'));
        $this->assertSame(-5, (int) DB::table('ra_stock_movements')->where('ra_product_id', $s['product'])->value('quantity_change'));
        // A dismissed delete is not flagged again on the next read.
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync');
        $this->assertSame(0, DB::table('ra_google_drive_changes')->where('status', 'held')->count());
    }

    public function test_held_changes_refuse_stale_values_and_a_wiped_sheet_deletes_nothing(): void
    {
        $s = $this->shop('gd-h');
        for ($i = 0; $i < 30; $i++) {
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $s['shop'], 'device_id' => DB::table('ra_catalog_devices')->where('ra_shop_id', $s['shop'])->value('id'),
                'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'repair_name' => "Part $i", 'model_key' => 'iphone 13', 'repair_key' => "part $i", 'price_pence' => 1000, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->connect($s['owner']);
        $pr = $this->rowOf('Repair prices', 'r'.$s['service']);
        $this->edit('Repair prices', $pr, 'E', '0');
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync');
        $held = DB::table('ra_google_drive_changes')->where('status', 'held')->value('id');
        DB::table('ra_repair_services')->where('id', $s['service'])->update(['price_pence' => 5500]);
        $this->actingAs($s['owner'])->post("/pos/google-drive/changes/$held", ['decision' => 'approve'])->assertSessionHas('status', 'Not applied: the POS value changed since the sheet was edited.');
        $this->assertSame(5500, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence'));

        foreach ($this->files as $id => $f) if ($f['name'] === 'Repair prices') { $this->files[$id]['cells'] = [1 => $f['cells'][1]]; $this->files[$id]['mod']++; }
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync');
        $this->assertSame(31, DB::table('ra_repair_services')->where('ra_shop_id', $s['shop'])->where('is_active', 1)->count());
        $this->assertSame(0, DB::table('ra_google_drive_changes')->where('field', 'delete')->count());
        $this->assertStringContainsString('31 rows are missing', DB::table('ra_google_drive_changes')->where('field', 'bulk')->value('reason'));
    }

    public function test_a_shop_cannot_change_or_approve_another_shops_rows(): void
    {
        $a = $this->shop('gd-e');
        $b = $this->shop('gd-f');
        $this->connect($a['owner']);
        $this->edit('Repair prices', 50, 'A', 'r'.$b['service']);
        $this->edit('Repair prices', 50, 'E', '1.00');
        $this->edit('Stock list', 50, 'A', 's'.$b['stock']);
        $this->edit('Stock list', 50, 'H', '0');
        foreach (['B' => 'Main gd-f', 'C' => 'X-1', 'E' => 'Thing', 'G' => '1', 'H' => '1'] as $col => $v) $this->edit('Stock list', 51, $col, $v);
        $this->actingAs($a['owner'])->post('/pos/google-drive/sync');
        $this->assertSame(4999, (int) DB::table('ra_repair_services')->where('id', $b['service'])->value('price_pence'));
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('id', $b['stock'])->value('quantity'));
        $this->assertStringStartsWith('Rejected: This POS ref is not one of your repairs', $this->cell('Repair prices', 50, 'G'));
        $this->assertStringStartsWith('Rejected: There is no branch called Main gd-f', $this->cell('Stock list', 51, 'J'));
        $this->assertSame(0, DB::table('ra_products')->where('sku', 'X-1')->count());

        $this->edit('Stock list', $this->rowOf('Stock list', 's'.$a['stock']), 'H', '900');
        $this->actingAs($a['owner'])->post('/pos/google-drive/sync');
        $held = DB::table('ra_google_drive_changes')->where('ra_shop_id', $a['shop'])->where('status', 'held')->value('id');
        $this->actingAs($b['owner'])->post("/pos/google-drive/changes/$held", ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($b['owner'])->get('/pos/google-drive')->assertOk()->assertDontSee('Clear case')->assertSee('Connect Google Drive');
    }

    public function test_reports_keep_last_month_in_a_subfolder(): void
    {
        $s = $this->shop('gd-r');
        $this->connectPlatform();
        $this->connect($s['owner']);
        $c = DB::table('ra_google_drive_connections')->where('ra_shop_id', $s['shop'])->first();
        $seen = json_decode($c->seen, true);
        $seen['report_month'] = now()->subMonth()->format('Y-m');
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['seen' => json_encode($seen)]);
        $this->actingAs($s['owner'])->post('/pos/google-drive/sync');
        $month = now()->subMonth();
        $this->assertSame('Shop gd-r reports (shop '.$s['shop'].')', $this->parentName($month->format('Y-m')));
        $this->assertSame($month->format('Y-m'), $this->parentName('Sales '.$month->format('M Y')));
        $this->assertSame($month->copy()->startOfMonth()->format('Y-m-d'), $this->cell('Sales '.$month->format('M Y'), 2, 'A'));
    }

    public function test_photos_picked_from_drive_are_matched_by_sku_and_stored_on_imagekit(): void
    {
        $s = $this->shop('gd-p');
        DB::table('ra_products')->where('id', $s['product'])->update(['barcode' => '5012345678900']);
        config(['ra_image_storage.enabled' => true, 'ra_image_storage.picker_api_key' => 'picker-key', 'ra_image_storage.picker_app_id' => '123456']);
        DB::table('ra_image_storage_settings')->insert(['public_key' => 'public_abcdefgh', 'private_key_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('private_'.str_repeat('x', 10)),
            'url_endpoint' => 'https://ik.imagekit.io/ra', 'created_at' => now(), 'updated_at' => now()]);
        $this->connect($s['owner']);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $this->photos = ['img1' => ['name' => 'CASE-1.png', 'mime' => 'image/png', 'bytes' => $png], 'img2' => ['name' => '5012345678900-2.png', 'mime' => 'image/png', 'bytes' => $png],
            'img3' => ['name' => 'unknown.png', 'mime' => 'image/png', 'bytes' => $png], 'img4' => ['name' => 'CASE-1.pdf', 'mime' => 'application/pdf', 'bytes' => '%PDF']];
        $this->actingAs($s['owner'])->get('/pos/google-drive')->assertSee('Import photos from Drive');
        $this->actingAs($s['owner'])->getJson('/pos/google-drive/picker-token')->assertOk()->assertJson(['key' => 'picker-key', 'app' => '123456']);
        $this->actingAs($s['manager'])->post('/pos/google-drive/photos', ['files' => ['img1', 'img2', 'img3', 'img4']])->assertSessionHas('status', '2 photos added.');
        $this->assertSame(2, DB::table('ra_product_images')->where('ra_product_id', $s['product'])->count());
        $this->assertSame('/repair-access/shop-'.$s['shop'].'/products', collect($this->uploads[0]->data())->firstWhere('name', 'folder')['contents']);
        // The same Drive photo is not imported twice.
        $this->actingAs($s['manager'])->post('/pos/google-drive/photos', ['files' => ['img1']])->assertSessionHas('status', '0 photos added.');

        // Phone camera upload and Super Admin usage; another shop cannot open this item's photos.
        $other = $this->shop('gd-q');
        $this->actingAs($other['owner'])->get('/pos/product-photos/'.$s['product'])->assertNotFound();
        $this->actingAs($s['manager'])->post('/pos/product-photos/'.$s['product'], ['camera' => 1, 'photo' => \Illuminate\Http\UploadedFile::fake()->image('shot.jpg', 40, 40)])->assertSessionHas('status', 'Photo added.');
        $this->assertSame('phone', DB::table('ra_product_images')->orderByDesc('id')->value('source'));
        $admin = User::create(['name' => 'SA', 'email' => 'sa@gd.example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->get('/admin/image-storage')->assertOk()->assertSee('Shop gd-p')->assertSee('£2.00');
        $this->actingAs($s['owner'])->get('/admin/image-storage')->assertForbidden();
    }

    public function test_scheduled_sync_reads_only_changed_sheets_and_disconnect_keeps_files(): void
    {
        $s = $this->shop('gd-g');
        $this->connect($s['owner']);
        Http::fake(fn (HttpRequest $r) => $this->google($r));
        $this->artisan('ra:google-drive-sync')->assertSuccessful();
        $reads = collect(Http::recorded())->filter(fn ($p) => $p[0]->method() === 'GET' && str_contains($p[0]->url(), '/values/'))->count();
        $this->assertSame(0, $reads);
        $this->edit('Repair prices', $this->rowOf('Repair prices', 'r'.$s['service']), 'E', '45');
        $this->artisan('ra:google-drive-sync')->assertSuccessful();
        $this->assertSame(4500, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence'));
        $n = count($this->files);
        $this->actingAs($s['manager'])->post('/pos/google-drive/disconnect')->assertForbidden();
        $this->actingAs($s['owner'])->post('/pos/google-drive/disconnect')->assertRedirect();
        $this->assertSame(0, DB::table('ra_google_drive_connections')->where('ra_shop_id', '>', 0)->count());
        $this->assertCount($n, $this->files);
    }

    public function test_prices_and_stock_changed_in_the_pos_reach_the_sheet_and_an_old_sheet_value_never_wins(): void
    {
        $s = $this->shop('gd-p');
        $this->connect($s['owner']);
        [$pr, $st] = [$this->rowOf('Repair prices', 'r'.$s['service']), $this->rowOf('Stock list', 's'.$s['stock'])];
        $price = fn () => (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence');
        $pos = fn (int $p) => DB::table('ra_repair_services')->where('id', $s['service'])->update(['price_pence' => $p, 'updated_at' => now()]);
        $sync = fn () => $this->artisan('ra:google-drive-sync')->assertSuccessful();

        // Changed in the POS only: the sheet follows, and a repair added in the POS gets its own row once.
        $pos(6500);
        DB::table('ra_stocks')->where('id', $s['stock'])->update(['quantity' => 3]);
        $device = DB::table('ra_repair_services')->where('id', $s['service'])->value('device_id');
        $new = DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $s['shop'], 'device_id' => $device, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'repair_name' => 'Camera', 'model_key' => 'iphone 13', 'repair_key' => 'camera', 'price_pence' => 8900, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $sync(); $sync();
        $this->assertSame(['65.00', '3', 6500, 3], [$this->cell('Repair prices', $pr, 'E'), $this->cell('Stock list', $st, 'H'), $price(), (int) DB::table('ra_stocks')->where('id', $s['stock'])->value('quantity')]);
        $this->assertStringStartsWith('Updated from the POS', $this->cell('Repair prices', $pr, 'G'));
        $this->assertSame('89.00', $this->cell('Repair prices', $row = $this->rowOf('Repair prices', "r$new"), 'E'));
        $this->assertSame(0, DB::table('ra_google_drive_changes')->count());
        Http::fake(fn (HttpRequest $r) => $this->google($r));
        $sync();
        $this->assertSame(0, collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), '/values'))->filter(fn ($p) => str_contains($p[0]->url(), $this->idOf('Repair prices')))->count()); // nothing changed, nothing read

        // The old bug: the POS price moved, then the shop edits a different row. The old price in the sheet must not come back.
        $pos(7200);
        $this->edit('Repair prices', $row, 'E', '95');
        $sync();
        $this->assertSame([7200, 9500], [$price(), (int) DB::table('ra_repair_services')->where('id', $new)->value('price_pence')]);
        $this->assertSame('72.00', $this->cell('Repair prices', $pr, 'E'));

        // Both changed the same price: a person decides, and the sheet keeps what was typed until then.
        $pos(7500);
        $this->edit('Repair prices', $pr, 'E', '80');
        $sync(); $sync();
        $this->assertSame([7500, '80', 1], [$price(), $this->cell('Repair prices', $pr, 'E'), DB::table('ra_google_drive_changes')->where('status', 'held')->count()]);
        $this->actingAs($s['owner'])->post('/pos/google-drive/changes/'.DB::table('ra_google_drive_changes')->where('status', 'held')->value('id'), ['decision' => 'approve']);
        $sync();
        $this->assertSame(8000, $price());
        $pos(8100); $sync();
        $this->assertSame('81.00', $this->cell('Repair prices', $pr, 'E'));
    }

    public function test_a_shop_connected_before_this_keeps_its_newer_pos_price(): void
    {
        $s = $this->shop('gd-q');
        $this->connect($s['owner']);
        $c = DB::table('ra_google_drive_connections')->where('ra_shop_id', $s['shop'])->first();
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['exported' => json_encode(array_diff_key(json_decode($c->exported, true), ['base' => 1]))]);
        $this->travel(1)->hours();
        DB::table('ra_repair_services')->where('id', $s['service'])->update(['price_pence' => 6000, 'updated_at' => now()]);
        $this->artisan('ra:google-drive-sync')->assertSuccessful();
        $this->assertSame(6000, (int) DB::table('ra_repair_services')->where('id', $s['service'])->value('price_pence'));
        $this->assertSame(['held'], DB::table('ra_google_drive_changes')->pluck('status')->all());
    }
}
