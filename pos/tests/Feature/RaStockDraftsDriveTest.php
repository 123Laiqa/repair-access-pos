<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaDriveStockInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** 0733 / 0753: read-only Drive inbox → Stock drafts. Google is faked; synthetic files only. */
class RaStockDraftsDriveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private array $files = [];
    private array $listed = [];
    private int $tokenCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_stock_drafts.enabled' => true, 'ra_stock_drafts.drive_folder_id' => 'folder-1', 'ra_stock_drafts.drive_pickup_enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $this->admin = User::query()->forceCreate(['name' => 'Super', 'email' => 'super@example.test', 'password' => bcrypt('x'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $valid = "sku,quantity,branch\nPLACEHOLDER-CASE,6,Test Branch A\nPLACEHOLDER-CABLE,3,Test Branch A\n";
        $this->file('f-valid', 'valid.csv', $valid);
        $this->file('f-copy', 'valid (copy).csv', $valid);
        $this->file('f-bad', 'invalid.csv', "sku,quantity\nPLACEHOLDER-CASE,abc\n");
        $this->file('f-sheet', 'prices', 'x', 'application/vnd.google-apps.spreadsheet');
        $this->file('f-elsewhere', 'moved.csv', "sku,quantity\nX,1\n", 'text/csv', ['other-folder']);
        Http::fake(function (Request $r) {
            $u = $r->url();
            if (str_starts_with($u, 'https://oauth2.googleapis.com/token')) { $this->tokenCalls++; return Http::response(['access_token' => 'sample-access', 'expires_in' => 600]); }
            $this->assertSame('Bearer sample-access', $r->header('Authorization')[0] ?? null);
            $path = parse_url($u, PHP_URL_PATH); parse_str((string) parse_url($u, PHP_URL_QUERY), $q);
            if ($path === '/drive/v3/files') return Http::response(['files' => array_values(array_map(fn ($f) => array_diff_key($f, ['body' => 1]), array_intersect_key($this->files, array_flip($this->listed))))]);
            $id = rawurldecode(substr($path, strlen('/drive/v3/files/')));
            if ($id === 'folder-1') return Http::response(['id' => 'folder-1', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root']]);
            if (!isset($this->files[$id])) return Http::response(['error' => 'not found'], 404);
            return ($q['alt'] ?? '') === 'media' ? Http::response($this->files[$id]['body']) : Http::response(array_diff_key($this->files[$id], ['body' => 1]));
        });
    }

    private function file(string $id, string $name, string $body, string $mime = 'text/csv', array $parents = ['folder-1']): void
    {
        $this->files[$id] = ['id' => $id, 'name' => $name, 'mimeType' => $mime, 'parents' => $parents, 'md5Checksum' => md5($body), 'size' => (string) strlen($body), 'modifiedTime' => '2026-12-11T08:00:00Z', 'body' => $body];
        $this->listed[] = $id;
    }

    private function key(): string
    {
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($k, $pem);
        return json_encode(['type' => 'service_account', 'project_id' => 'sample', 'private_key' => $pem, 'client_email' => 'stock-inbox@sample.iam.gserviceaccount.com', 'token_uri' => 'https://oauth2.googleapis.com/token']);
    }

    public function test_key_is_super_admin_only_encrypted_and_never_shown(): void
    {
        $owner = User::query()->forceCreate(['name' => 'O', 'email' => 'o@example.test', 'password' => bcrypt('x'), 'ra_role' => 'owner', 'ra_status' => 'active']);
        $key = $this->key();
        $this->actingAs($owner)->post('/admin/master-catalogue/stock-drafts/drive/key', ['key_json' => $key])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/master-catalogue/stock-drafts/drive/key', ['key_json' => '{"type":"user"}'])->assertSessionHas('draft_error');
        $this->assertFalse(RaDriveStockInbox::connected());
        $this->actingAs($this->admin)->post('/admin/master-catalogue/stock-drafts/drive/key', ['key_json' => $key])
            ->assertSessionHas('message', 'Drive key saved. Share only the stock folder with stock-inbox@sample.iam.gserviceaccount.com as Viewer.');
        $row = DB::table('ra_stock_draft_drive')->first();
        $this->assertStringNotContainsString('PRIVATE KEY', $row->credentials_encrypted);
        $page = $this->actingAs($this->admin)->get('/admin/master-catalogue/stock-drafts')->assertOk()->assertSee('on, every 10 minutes')->getContent();
        $this->assertStringNotContainsString('PRIVATE KEY', $page);
        $this->assertStringNotContainsString(substr(json_decode($key, true)['private_key'], 40, 40), $page);
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'catalogue.stock_drive_key_saved')->exists());
        $this->assertStringNotContainsString('PRIVATE', (string) DB::table('ra_audit_logs')->where('action', 'catalogue.stock_drive_key_saved')->value('details'));
        $this->actingAs($this->admin)->post('/admin/master-catalogue/stock-drafts/drive/key/remove')->assertRedirect();
        $this->assertFalse(RaDriveStockInbox::active());
    }

    public function test_pickup_saves_each_file_once_as_a_draft_and_reports_the_rest(): void
    {
        app(RaDriveStockInbox::class)->saveKey($this->key(), $this->admin->id);
        $stock = DB::table('ra_stocks')->count();
        $this->artisan('ra:stock-drafts:drive-pickup')->expectsOutputToContain('Checked 5 files: 1 saved as drafts, 1 duplicates, 2 rejected, 1 not CSV, 0 errors.')->assertSuccessful();
        $draft = DB::table('ra_stock_drafts')->first();
        $this->assertSame(['drive', 'valid.csv', 'f-valid', 2, null], [$draft->source, $draft->source_name, $draft->source_ref, (int) $draft->row_count, $draft->created_by]);
        $by = DB::table('ra_stock_draft_intake')->pluck('status', 'file_id')->all();
        $this->assertSame(['f-valid' => 'saved', 'f-copy' => 'duplicate', 'f-bad' => 'rejected', 'f-sheet' => 'skipped', 'f-elsewhere' => 'rejected'], $by);
        $this->assertSame((int) $draft->id, (int) DB::table('ra_stock_draft_intake')->where('file_id', 'f-copy')->value('draft_id'));
        $this->assertSame('Quantity must be a whole number of 0 or more.', json_decode(DB::table('ra_stock_draft_intake')->where('file_id', 'f-bad')->value('issues'), true)[0]['reason']);
        $this->assertStringContainsString('not directly in the approved folder', DB::table('ra_stock_draft_intake')->where('file_id', 'f-elsewhere')->value('message'));
        // Second pass: nothing new, nothing repeated.
        $this->artisan('ra:stock-drafts:drive-pickup')->expectsOutputToContain('0 saved as drafts')->assertSuccessful();
        $this->assertSame(1, DB::table('ra_stock_drafts')->count());
        $this->assertSame(5, DB::table('ra_stock_draft_intake')->count());
        // A new revision of the invalid file, now fixed, is read again.
        $this->file('f-bad', 'invalid.csv', "sku,quantity\nPLACEHOLDER-CASE,4\n");
        $this->listed = array_values(array_unique($this->listed));
        $this->artisan('ra:stock-drafts:drive-pickup')->expectsOutputToContain('1 saved as drafts')->assertSuccessful();
        $this->assertSame(2, DB::table('ra_stock_drafts')->count());
        // No stock, no applications, nothing written to Drive (only GET requests plus the token).
        $this->assertSame($stock, DB::table('ra_stocks')->count());
        $this->assertSame(0, DB::table('ra_stock_draft_applications')->count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'googleapis.com/drive') && $r->method() !== 'GET');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2') && str_contains((string) $r->body(), 'jwt-bearer'));
        // Results are listed for the Super Admin.
        $this->actingAs($this->admin)->get('/admin/master-catalogue/stock-drafts')->assertSee('Saved as draft')->assertSee('Duplicate')->assertSee('Rejected')->assertSee('Row 2 (PLACEHOLDER-CASE)', false);
    }

    public function test_pickup_is_off_unless_switched_on_and_connected(): void
    {
        $this->artisan('ra:stock-drafts:drive-pickup')->expectsOutput('Drive pickup is off or not connected.')->assertSuccessful();
        app(RaDriveStockInbox::class)->saveKey($this->key(), $this->admin->id);
        config(['ra_stock_drafts.drive_pickup_enabled' => false]);
        $this->artisan('ra:stock-drafts:drive-pickup')->expectsOutput('Drive pickup is off or not connected.')->assertSuccessful();
        Http::assertNothingSent();
        // A folder id that is not a folder fails safely.
        config(['ra_stock_drafts.drive_pickup_enabled' => true, 'ra_stock_drafts.drive_folder_id' => 'f-valid']);
        $this->artisan('ra:stock-drafts:drive-pickup')->expectsOutputToContain('not a folder this key can read')->assertFailed();
        $this->assertSame(0, DB::table('ra_stock_drafts')->count());
    }
}
