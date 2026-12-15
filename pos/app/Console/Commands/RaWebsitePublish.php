<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Website readiness for one shop and branch, and a preview of which in-stock products can be shown on its customer website.
 *
 * Without --approved-sha it only reads: it prints the shop's POS addresses, website domains and repair services, and writes a CSV
 * (with its sha256) sorting every active product into published / ready / held. With --preview and the matching --approved-sha it
 * marks only the still-ready rows of that exact file "for website". Stock quantities, prices and other shops are never changed.
 */
class RaWebsitePublish extends Command
{
    protected $signature = 'ra:website-publish {shop} {branch}
        {--out= : Write the preview CSV here} {--preview= : Approved preview CSV to apply} {--approved-sha= : sha256 of that preview} {--actor= : User id for the audit log}';

    protected $description = 'Website readiness and an in-stock product publish preview (apply only with the approved preview sha)';

    private const TEST_SKU = '/^(QA|TEST|RA-QA)[-_]/i';
    private const TEST_NAME = '/\b(QA|TEST|DUMMY|SAMPLE ONLY)\b/i';
    private const BRANDS = ['apple', 'samsung', 'google', 'huawei', 'xiaomi', 'oppo', 'oneplus', 'motorola', 'nokia', 'sony', 'honor', 'realme', 'vivo'];
    private const HEADER = ['product_id', 'sku', 'name', 'category', 'channel', 'price_pence', 'branch_quantity', 'status', 'reasons'];

    public function handle(): int
    {
        $shop = (int) $this->argument('shop'); $branch = (int) $this->argument('branch');
        if (!DB::table('ra_shops')->where('id', $shop)->exists()) { $this->error("Shop #$shop not found."); return self::FAILURE; }
        if (!DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->exists()) {
            $this->error("Branch #$branch is not an active branch of shop #$shop."); return self::FAILURE;
        }
        return $this->option('approved-sha') !== null || $this->option('preview') !== null ? $this->apply($shop, $branch) : $this->preview($shop, $branch);
    }

    /** @return array<int, array<int, mixed>> */
    private function rows(int $shop, int $branch): array
    {
        $postage = Schema::hasTable('ra_website_fulfilment') ? DB::table('ra_website_fulfilment')->where('ra_shop_id', $shop)->whereNotNull('postage_product_id')->pluck('postage_product_id')->map(fn ($i) => (int) $i)->all() : [];
        $products = DB::table('ra_products as p')
            ->leftJoin('ra_catalog_product_details as d', fn ($j) => $j->on('d.product_id', '=', 'p.id')->where('d.ra_shop_id', $shop))
            ->leftJoin('ra_catalog_categories as c', fn ($j) => $j->on('c.id', '=', 'd.category_id')->where('c.ra_shop_id', $shop))
            ->where('p.ra_shop_id', $shop)->where('p.is_active', 1)->orderBy('p.id')
            ->get(['p.id', 'p.sku', 'p.name', 'p.price_pence', 'p.publish_website', 'd.channel', 'd.category_id', 'c.name as category', 'c.active as category_active']);
        $qty = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->pluck('quantity', 'ra_product_id');
        $rows = [];
        foreach ($products as $p) {
            $q = (int) ($qty[$p->id] ?? 0);
            $name = trim((string) $p->name);
            $why = [];
            if (preg_match(self::TEST_SKU, (string) $p->sku) || preg_match(self::TEST_NAME, $name)) $why[] = 'qa_or_test_row';
            if (in_array((int) $p->id, $postage, true)) $why[] = 'postage_charge_product';
            if (!$p->category_id) $why[] = 'missing_category';
            elseif (!$p->category_active) $why[] = 'category_inactive';
            if ($p->channel && !in_array($p->channel, ['buy', 'accessories'], true)) $why[] = 'channel_not_sold_online';
            if (!$p->channel) $why[] = 'missing_channel';
            if ((int) $p->price_pence <= 0) $why[] = 'missing_price';
            if ($q <= 0) $why[] = 'no_stock_at_branch';
            if (mb_strlen($name) < 4 || in_array(strtolower($name), self::BRANDS, true)) $why[] = 'generic_name';
            $status = $p->publish_website ? ($why ? 'published_check' : 'published') : ($why ? 'held' : 'ready');
            $rows[] = [(int) $p->id, $p->sku, $name, $p->category, $p->channel, (int) $p->price_pence, $q, $status, implode(';', $why)];
        }
        return $rows;
    }

    private function preview(int $shop, int $branch): int
    {
        $this->readiness($shop, $branch);
        $rows = $this->rows($shop, $branch);
        $dir = $this->option('out') ? dirname((string) $this->option('out')) : storage_path('app/private/website-publish');
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) { $this->error('Cannot create '.$dir); return self::FAILURE; }
        $file = $this->option('out') ?: $dir.'/preview-shop'.$shop.'-branch'.$branch.'-'.now()->format('Ymd-His').'.csv';
        $fh = fopen($file, 'w');
        fputcsv($fh, self::HEADER);
        foreach ($rows as $r) fputcsv($fh, $r);
        fclose($fh);

        $tally = array_count_values(array_column($rows, 7));
        $reasons = [];
        foreach ($rows as $r) foreach (array_filter(explode(';', (string) $r[8])) as $w) $reasons[$w] = ($reasons[$w] ?? 0) + 1;
        ksort($reasons);
        $this->line('Preview only. Nothing was written to the database.');
        $this->line('Active products: '.count($rows).' · ready '.($tally['ready'] ?? 0).' · held '.($tally['held'] ?? 0)
            .' · already for website '.($tally['published'] ?? 0).' · already for website but not shown '.($tally['published_check'] ?? 0));
        foreach ($reasons as $w => $n) $this->line('  '.$w.': '.$n);
        $this->line('File: '.$file);
        $this->line('sha256: '.hash_file('sha256', $file));
        return self::SUCCESS;
    }

    private function apply(int $shop, int $branch): int
    {
        $file = (string) $this->option('preview'); $sha = strtolower(trim((string) $this->option('approved-sha')));
        if ($file === '' || !is_file($file)) { $this->error('Give --preview=<the approved CSV>.'); return self::FAILURE; }
        if ($sha === '' || !hash_equals($sha, hash_file('sha256', $file))) { $this->error('The file does not match --approved-sha. Nothing was changed.'); return self::FAILURE; }
        $fh = fopen($file, 'r');
        if (fgetcsv($fh) !== self::HEADER) { fclose($fh); $this->error('That is not a website publish preview. Nothing was changed.'); return self::FAILURE; }
        $wanted = [];
        while (($r = fgetcsv($fh)) !== false) if (($r[7] ?? '') === 'ready') $wanted[(int) $r[0]] = true;
        fclose($fh);

        // Re-check against the database now: a row that is no longer ready (stock sold, product changed) is skipped.
        $now = []; foreach ($this->rows($shop, $branch) as $r) $now[$r[0]] = $r[7];
        $ids = []; $skipped = [];
        foreach (array_keys($wanted) as $id) {
            if (($now[$id] ?? null) === 'ready') $ids[] = $id; else $skipped[$id] = $now[$id] ?? 'not_in_shop';
        }
        $changed = $ids ? DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->where('publish_website', 0)
            ->update(['publish_website' => 1, 'updated_at' => now()]) : 0;
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['actor_id' => $this->option('actor') && DB::table('users')->where('id', (int) $this->option('actor'))->exists() ? (int) $this->option('actor') : null, 'ra_shop_id' => $shop,
                'action' => 'website.products_published', 'details' => json_encode(['branch' => $branch, 'sha256' => $sha, 'published' => $changed,
                'product_ids' => $ids, 'skipped' => $skipped]), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->line('Marked for website: '.$changed.' · skipped (no longer ready) '.count($skipped).'. Stock quantities were not changed.');
        $this->line('Undo: set publish_website = 0 for the product ids in the audit entry website.products_published.');
        return self::SUCCESS;
    }

    private function readiness(int $shop, int $branch): void
    {
        $this->line('Shop #'.$shop.' branch #'.$branch);
        if (Schema::hasTable('ra_frontend_sites')) {
            foreach (DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->orderBy('host')->get() as $s) {
                $this->line('  POS address '.$s->host.' · '.$s->status.' · '.($s->storefront_enabled ? 'POS + customer website' : 'POS only')
                    .' · main branch '.($s->default_branch_id ? '#'.$s->default_branch_id : 'none').(($s->preview_only ?? false) ? ' · preview only' : ''));
            }
        }
        if (Schema::hasTable('ra_storefront_domains')) {
            $domains = DB::table('ra_storefront_domains')->where('ra_shop_id', $shop)->orderBy('domain')->get();
            if ($domains->isEmpty()) $this->line('  Website domains: none');
            foreach ($domains as $d) $this->line('  Website domain '.$d->domain.' · branch '.($d->default_branch_id ? '#'.$d->default_branch_id : 'shop default'));
        }
        if (Schema::hasTable('ra_repair_services')) {
            $all = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->count();
            $web = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->where('publish_website', true)->count();
            $this->line('  Repair services: '.$all.' · active and for website '.$web);
        }
    }
}
