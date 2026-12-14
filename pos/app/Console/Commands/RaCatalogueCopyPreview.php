<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only preview of copying one shop's catalogue and opening stock into another shop's branch.
 * It never writes to the database. Applying a copy needs the owner's approval of the exact preview file (its sha256),
 * and is not part of this command.
 *
 * Rows are sorted into: ready, review (needs a person), excluded (QA/test) and conflict (SKU already in the target).
 * Only "ready" rows get a proposed opening quantity; everything else proposes 0.
 */
class RaCatalogueCopyPreview extends Command
{
    protected $signature = 'ra:catalogue-copy-preview {from : Source shop id} {to : Target shop id} {branch : Target branch id}
        {--from-branch= : Only count stock held at this source branch} {--out= : Write the CSV here (default storage/app/private/catalogue-copy)}
        {--accept-reason=* : Treat rows held back only for these reasons as ready (e.g. unverified_default_quantity_10 once the owner confirms the counts)}';

    protected $description = 'Preview (never apply) a catalogue and opening-stock copy between shops';

    private const TEST_SKU = '/^(QA|TEST|RA-QA)[-_]/i';
    private const TEST_NAME = '/\b(QA|TEST|DUMMY|SAMPLE ONLY)\b/i';
    private const BRANDS = ['apple', 'samsung', 'google', 'huawei', 'xiaomi', 'oppo', 'oneplus', 'motorola', 'nokia', 'sony', 'honor', 'realme', 'vivo'];

    public function handle(): int
    {
        $from = (int) $this->argument('from'); $to = (int) $this->argument('to'); $branch = (int) $this->argument('branch');
        if ($from === $to) { $this->error('Source and target shop must differ.'); return self::FAILURE; }
        foreach ([$from, $to] as $s) if (!DB::table('ra_shops')->where('id', $s)->exists()) { $this->error("Shop #$s not found."); return self::FAILURE; }
        if (!DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $to)->where('is_active', 1)->whereNull('deleted_at')->exists()) {
            $this->error("Branch #$branch is not an active branch of shop #$to."); return self::FAILURE;
        }
        $fromBranch = $this->option('from-branch') !== null ? (int) $this->option('from-branch') : null;
        if ($fromBranch !== null && !DB::table('ra_branches')->where('id', $fromBranch)->where('ra_shop_id', $from)->exists()) {
            $this->error("Branch #$fromBranch is not a branch of shop #$from."); return self::FAILURE;
        }

        $products = DB::table('ra_products as p')->leftJoin('ra_catalog_product_details as d', fn ($j) => $j->on('d.product_id', '=', 'p.id')->where('d.ra_shop_id', $from))
            ->leftJoin('ra_catalog_categories as c', fn ($j) => $j->on('c.id', '=', 'd.category_id')->where('c.ra_shop_id', $from))
            ->leftJoin('ra_catalog_devices as m', fn ($j) => $j->on('m.id', '=', 'd.device_id')->where('m.ra_shop_id', $from))
            ->where('p.ra_shop_id', $from)->where('p.is_active', 1)->orderBy('p.sku')
            ->get(['p.id', 'p.sku', 'p.name', 'p.price_pence', 'p.website_price_pence', 'p.serialized', 'p.publish_website', 'd.channel', 'd.brand',
                'c.name as category', 'm.brand as device_brand', 'm.model as device_model', 'd.category_id', 'd.device_id']);
        $qty = DB::table('ra_stocks')->where('ra_shop_id', $from)->when($fromBranch !== null, fn ($q) => $q->where('ra_branch_id', $fromBranch))
            ->groupBy('ra_product_id')->selectRaw('ra_product_id, sum(quantity) as q')->pluck('q', 'ra_product_id');
        $targetSkus = DB::table('ra_products')->where('ra_shop_id', $to)->pluck('sku')->map(fn ($s) => strtolower((string) $s))->flip();

        // A quantity shared by most rows looks like a default, not a count.
        $counts = array_count_values(array_map(fn ($p) => (int) ($qty[$p->id] ?? 0), $products->all()));
        arsort($counts);
        $common = $counts ? array_key_first($counts) : null;
        $defaultLooking = $common !== null && $common > 1 && $counts[$common] > max(10, (int) floor(count($products) / 2)) ? $common : null;

        $rows = []; $tally = ['ready' => 0, 'review' => 0, 'excluded' => 0, 'conflict' => 0]; $reasonsTally = [];
        foreach ($products as $p) {
            $q = (int) ($qty[$p->id] ?? 0);
            $why = [];
            $status = 'ready';
            $name = trim((string) $p->name);
            if (preg_match(self::TEST_SKU, (string) $p->sku) || preg_match(self::TEST_NAME, $name)) { $status = 'excluded'; $why[] = 'qa_or_test_row'; }
            if ($status !== 'excluded') {
                if (isset($targetSkus[strtolower((string) $p->sku)])) { $status = 'conflict'; $why[] = 'sku_already_in_target'; }
                if (mb_strlen($name) < 4 || in_array(strtolower($name), self::BRANDS, true)) $why[] = 'generic_name';
                if (!$p->category_id) $why[] = 'missing_category';
                if (!$p->channel) $why[] = 'missing_channel';
                if ((int) $p->price_pence <= 0) $why[] = 'missing_price';
                if ($p->serialized && !$p->device_id) $why[] = 'device_without_model';
                if ($p->serialized && $q > 0) $why[] = 'serialized_needs_one_imei_per_unit';
                if ($q < 0) $why[] = 'negative_quantity';
                if ($defaultLooking !== null && $q === $defaultLooking) $why[] = 'unverified_default_quantity_'.$defaultLooking;
                $accepted = (array) $this->option('accept-reason');
                if ($status === 'ready' && $why && array_diff($why, $accepted)) $status = 'review';
            }
            $tally[$status]++;
            foreach ($why as $w) $reasonsTally[$w] = ($reasonsTally[$w] ?? 0) + 1;
            $rows[] = [$p->sku, $name, $p->category, $p->channel, $p->brand ?: $p->device_brand, $p->device_model, $p->price_pence, $p->website_price_pence,
                $p->serialized ? 1 : 0, $p->publish_website ? 1 : 0, $q, $status === 'ready' ? $q : 0, $status, implode(';', $why)];
        }

        $dir = $this->option('out') ? dirname((string) $this->option('out')) : storage_path('app/private/catalogue-copy');
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) { $this->error('Cannot create '.$dir); return self::FAILURE; }
        $file = $this->option('out') ?: $dir.'/preview-shop'.$from.'-to-shop'.$to.'-branch'.$branch.'-'.now()->format('Ymd-His').'.csv';
        $fh = fopen($file, 'w');
        fputcsv($fh, ['sku', 'name', 'category', 'channel', 'brand', 'device_model', 'price_pence', 'website_price_pence', 'serialized', 'publish_website',
            'source_quantity', 'proposed_opening_quantity', 'status', 'reasons']);
        foreach ($rows as $r) fputcsv($fh, $r);
        fclose($fh);
        $sha = hash_file('sha256', $file);

        $this->line('Preview only. Nothing was written to the database.');
        if ((array) $this->option('accept-reason')) $this->line('Accepted by the owner: '.implode(', ', (array) $this->option('accept-reason')));
        $this->line('Source shop #'.$from.($fromBranch ? ' branch #'.$fromBranch : ' (all branches)').' → target shop #'.$to.' branch #'.$branch);
        $this->line('Products: '.count($rows).' · ready '.$tally['ready'].' · review '.$tally['review'].' · excluded '.$tally['excluded'].' · conflict '.$tally['conflict']);
        ksort($reasonsTally);
        foreach ($reasonsTally as $w => $n) $this->line('  '.$w.': '.$n);
        $this->line('Proposed opening units (ready rows only): '.array_sum(array_column($rows, 11)));
        $this->line('File: '.$file);
        $this->line('sha256: '.$sha);
        return self::SUCCESS;
    }
}
