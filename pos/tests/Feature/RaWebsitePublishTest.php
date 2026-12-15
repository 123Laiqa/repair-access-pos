<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Follow-up to the 15 Dec Mobile Whiz note: a customer website address refused as "the POS address", and in-stock products
 * shown as "POS only". Synthetic shops only.
 */
class RaWebsitePublishTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private int $branch; private int $branch2; private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        RaFrontendSites::forgetInstalled();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample Web Shop', 'slug' => 'sample-web', 'contact_email' => 'w@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Sample Other', 'slug' => 'sample-other', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Main', 'is_active' => 1] + $now);
        $this->branch2 = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Second', 'is_active' => 1] + $now);
        $acc = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Accessories', 'channel' => 'accessories', 'active' => 1] + $now);
        $parts = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Parts', 'channel' => 'parts', 'active' => 1] + $now);
        $add = function (int $shop, string $sku, string $name, int $q, array $o = []) use ($acc, $parts, $now) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'price_pence' => $o['price'] ?? 999,
                'is_active' => 1, 'publish_website' => $o['web'] ?? 0] + $now);
            if ($shop === $this->shop && !($o['nocat'] ?? false)) DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id,
                'category_id' => ($o['parts'] ?? false) ? $parts : $acc, 'channel' => ($o['parts'] ?? false) ? 'parts' : 'accessories'] + $now);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $o['branch'] ?? $this->branch, 'ra_product_id' => $id, 'quantity' => $q] + $now);
            return $id;
        };
        $add($this->shop, 'CASE-1', 'Sample case one', 4);
        $add($this->shop, 'CASE-2', 'Sample case two', 2);
        $add($this->shop, 'CASE-3', 'Sample case three', 3, ['web' => 1]);
        $add($this->shop, 'CASE-0', 'Sample case sold out', 0);
        $add($this->shop, 'CASE-B2', 'Sample case at second branch', 5, ['branch' => $this->branch2]);
        $add($this->shop, 'QA-WEB-CASE-01', 'Web case', 9);
        $add($this->shop, 'LCD-1', 'Sample screen part', 6, ['parts' => true]);
        $add($this->shop, 'NOPRICE-1', 'Sample free case', 1, ['price' => 0]);
        $add($this->shop, 'NOCAT-1', 'Sample glass', 2, ['nocat' => true]);
        $add($this->other, 'OTHER-1', 'Other shop case', 8);
        $this->out = sys_get_temp_dir().'/ra-web-publish-'.bin2hex(random_bytes(4)).'.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->out);
        parent::tearDown();
    }

    private function preview()
    {
        return $this->artisan('ra:website-publish', ['shop' => $this->shop, 'branch' => $this->branch, '--out' => $this->out]);
    }

    private function web(string $sku): int
    {
        return (int) DB::table('ra_products')->where('sku', $sku)->value('publish_website');
    }

    public function test_preview_reports_readiness_and_sorts_products_without_writing(): void
    {
        DB::table('ra_frontend_sites')->insert(['host' => 'pos.sampleweb.example', 'slug' => 'pos-sampleweb-example', 'ra_shop_id' => $this->shop, 'default_branch_id' => $this->branch,
            'secret' => Crypt::encryptString('s'), 'status' => 'active', 'storefront_enabled' => false, 'assets_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $before = DB::table('ra_products')->orderBy('id')->pluck('publish_website')->all();
        $this->preview()
            ->expectsOutputToContain('POS address pos.sampleweb.example · active · POS only · main branch #'.$this->branch)
            ->expectsOutputToContain('Website domains: none')
            ->expectsOutputToContain('Repair services: 0 · active and for website 0')
            ->expectsOutputToContain('Active products: 9 · ready 2 · held 6 · already for website 1 · already for website but not shown 0')
            ->expectsOutputToContain('qa_or_test_row: 1')
            ->expectsOutputToContain('channel_not_sold_online: 1')
            ->expectsOutputToContain('no_stock_at_branch: 2')
            ->assertSuccessful();
        $this->assertSame($before, DB::table('ra_products')->orderBy('id')->pluck('publish_website')->all(), 'preview writes nothing');
        $rows = [];
        foreach (array_slice(array_map('str_getcsv', file($this->out, FILE_IGNORE_NEW_LINES)), 1) as $r) $rows[$r[1]] = [$r[7], $r[8]];
        $this->assertSame(['ready', ''], $rows['CASE-1']);
        $this->assertSame(['held', 'no_stock_at_branch'], $rows['CASE-B2']);
        $this->assertSame(['held', 'missing_price'], $rows['NOPRICE-1']);
        $this->assertSame(['held', 'missing_category;missing_channel'], $rows['NOCAT-1']);
        $this->assertArrayNotHasKey('OTHER-1', $rows, 'other shops never appear');
    }

    public function test_apply_needs_the_exact_preview_and_only_marks_still_ready_rows(): void
    {
        $this->preview()->assertSuccessful();
        $sha = hash_file('sha256', $this->out);
        $args = ['shop' => $this->shop, 'branch' => $this->branch, '--preview' => $this->out];
        $this->artisan('ra:website-publish', $args + ['--approved-sha' => str_repeat('0', 64)])->expectsOutputToContain('does not match')->assertFailed();
        $this->assertSame(0, $this->web('CASE-1'));

        // CASE-2 sells out after the preview: it is skipped, not shown.
        DB::table('ra_stocks')->where('ra_product_id', DB::table('ra_products')->where('sku', 'CASE-2')->value('id'))->update(['quantity' => 0]);
        $stock = DB::table('ra_stocks')->orderBy('id')->pluck('quantity')->all();
        $this->artisan('ra:website-publish', $args + ['--approved-sha' => $sha, '--actor' => 1])
            ->expectsOutputToContain('Marked for website: 1 · skipped (no longer ready) 1')->assertSuccessful();
        $this->assertSame([1, 0, 0, 0, 0], [$this->web('CASE-1'), $this->web('CASE-2'), $this->web('QA-WEB-CASE-01'), $this->web('LCD-1'), $this->web('OTHER-1')]);
        $this->assertSame($stock, DB::table('ra_stocks')->orderBy('id')->pluck('quantity')->all(), 'stock unchanged');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'website.products_published')->where('ra_shop_id', $this->shop)->count());

        // Running it again changes nothing.
        $this->artisan('ra:website-publish', $args + ['--approved-sha' => $sha])->expectsOutputToContain('Marked for website: 0')->assertSuccessful();

        // A tampered file is refused.
        file_put_contents($this->out, str_replace('held', 'ready', (string) file_get_contents($this->out)));
        $this->artisan('ra:website-publish', $args + ['--approved-sha' => $sha])->expectsOutputToContain('does not match')->assertFailed();
        $this->assertSame(0, $this->web('QA-WEB-CASE-01'));
    }

    public function test_super_admin_releases_a_switched_off_pos_address_so_the_shop_can_add_it_as_its_website(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $site = DB::table('ra_frontend_sites')->insertGetId(['host' => 'testweb.sampleweb.example', 'slug' => 'testweb-sampleweb-example', 'ra_shop_id' => $this->shop,
            'secret' => Crypt::encryptString('s'), 'status' => 'active', 'storefront_enabled' => false, 'assets_version' => 1] + $now);
        $admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'sa@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'ow@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner',
            'ra_status' => 'active', 'ra_shop_id' => $this->shop]);

        // An active address can't be released; it must be switched off first.
        $this->actingAs($admin)->post('/admin/frontend-sites/'.$site, ['action' => 'release'])->assertSessionHasErrors('action');
        $this->actingAs($admin)->post('/admin/frontend-sites/'.$site, ['action' => 'disable'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/admin/frontend-sites')->assertSee('Release for website');
        $this->actingAs($owner)->post('/admin/frontend-sites/'.$site, ['action' => 'release'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/frontend-sites/'.$site, ['action' => 'release'])->assertSessionHasNoErrors();
        $this->assertSame('released', DB::table('ra_frontend_sites')->where('id', $site)->value('status'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'frontend_site.release')->count());
        $this->actingAs($admin)->get('/admin/frontend-sites')->assertSee('Released for website');

        $this->actingAs($owner)->post('/pos/settings/website-domains', ['domain' => 'testweb.sampleweb.example', 'default_branch_id' => $this->branch])->assertSessionHasNoErrors();
        $this->assertSame([$this->shop, $this->branch], array_values(array_map('intval', (array) DB::table('ra_storefront_domains')->where('domain', 'testweb.sampleweb.example')
            ->first(['ra_shop_id', 'default_branch_id']))));
        // A released address never serves the POS, and can't be switched back on while it is a website domain.
        $this->assertNull(RaFrontendSites::activeByHost('testweb.sampleweb.example'));
        $this->actingAs($admin)->post('/admin/frontend-sites/'.$site, ['action' => 'enable'])->assertSessionHasErrors('action');
        $this->assertSame('released', DB::table('ra_frontend_sites')->where('id', $site)->value('status'));
    }
}
