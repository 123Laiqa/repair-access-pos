<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Applies an approved catalogue-copy preview (from ra:catalogue-copy-preview). It COPIES: the source shop is never
 * changed. Only rows marked "ready" in the exact approved file (checked by sha256) are created, as new records owned
 * by the target shop. Customers, orders, payments and other records are never read or copied.
 * Safe to repeat: a SKU already in the target is skipped. A row whose source quantity changed since the preview is skipped.
 */
class RaCatalogueCopyApply extends Command
{
    protected $signature = 'ra:catalogue-copy-apply {preview : The preview CSV} {from} {to} {branch}
        {--approved-sha= : sha256 of the preview file the owner approved} {--from-branch= : Same source branch as the preview, if one was used}
        {--actor= : User id recorded in the audit log}';

    protected $description = 'Copy the ready rows of an owner-approved catalogue preview into the target shop';

    private const PRODUCT = ['sku', 'name', 'category', 'barcode', 'price_pence', 'cost_pence', 'vat_bps', 'serialized', 'is_active', 'publish_website',
        'website_price_pence', 'trade_price_pence', 'app_price_pence', 'publish_app', 'product_line'];
    private const DETAILS = ['channel', 'brand', 'grade', 'condition', 'colour', 'storage_gb', 'memory_gb', 'compatibility', 'connector', 'wattage',
        'accessory_type', 'extra_specs'];

    public function handle(): int
    {
        $file = (string) $this->argument('preview');
        $from = (int) $this->argument('from'); $to = (int) $this->argument('to'); $branch = (int) $this->argument('branch');
        if (!is_file($file)) { $this->error('Preview file not found.'); return self::FAILURE; }
        $sha = hash_file('sha256', $file);
        if (!$this->option('approved-sha') || !hash_equals(strtolower((string) $this->option('approved-sha')), $sha)) {
            $this->error('This file is not the approved preview (sha256 '.$sha.'). Nothing was changed.'); return self::FAILURE;
        }
        if ($from === $to || !DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $to)->where('is_active', 1)->whereNull('deleted_at')->exists()) {
            $this->error('The target branch must be an active branch of the target shop, in a different shop from the source.'); return self::FAILURE;
        }
        $fh = fopen($file, 'r');
        $head = fgetcsv($fh);
        if ($head === false || !in_array('proposed_opening_quantity', $head, true) || !in_array('status', $head, true)) { $this->error('Not a catalogue-copy preview.'); return self::FAILURE; }
        $rows = [];
        while (($l = fgetcsv($fh)) !== false) if (count($l) === count($head)) $rows[] = array_combine($head, $l);
        fclose($fh);
        $ready = array_values(array_filter($rows, fn ($r) => $r['status'] === 'ready'));
        $fromBranch = $this->option('from-branch') !== null ? (int) $this->option('from-branch') : null;

        $made = 0; $units = 0; $skipped = [];
        DB::transaction(function () use ($ready, $from, $to, $branch, $fromBranch, $sha, &$made, &$units, &$skipped) {
            $catMap = [];
            foreach ($ready as $r) {
                $src = DB::table('ra_products')->where('ra_shop_id', $from)->where('sku', $r['sku'])->first();
                if (!$src) { $skipped[$r['sku']] = 'not_in_source'; continue; }
                if (DB::table('ra_products')->where('ra_shop_id', $to)->whereRaw('lower(sku) = ?', [strtolower((string) $src->sku)])->exists()) { $skipped[$r['sku']] = 'already_in_target'; continue; }
                $q = (int) DB::table('ra_stocks')->where('ra_shop_id', $from)->where('ra_product_id', $src->id)->when($fromBranch !== null, fn ($x) => $x->where('ra_branch_id', $fromBranch))->sum('quantity');
                if ($q !== (int) $r['source_quantity']) { $skipped[$r['sku']] = 'source_quantity_changed'; continue; }
                $d = DB::table('ra_catalog_product_details')->where('ra_shop_id', $from)->where('product_id', $src->id)->first();
                // Device models belong to each shop's own device types and brands: map them separately, never copy ids.
                if ($d && $d->device_id) { $skipped[$r['sku']] = 'device_mapping_needed'; continue; }
                $row = ['ra_shop_id' => $to, 'created_at' => now(), 'updated_at' => now()];
                foreach (self::PRODUCT as $c) if (property_exists($src, $c)) $row[$c] = $src->$c;
                $pid = DB::table('ra_products')->insertGetId($row);
                if ($d) {
                    $det = ['ra_shop_id' => $to, 'product_id' => $pid, 'category_id' => $this->category($d->category_id, $from, $to, $catMap),
                        'device_id' => null, 'created_at' => now(), 'updated_at' => now()];
                    foreach (self::DETAILS as $c) if (property_exists($d, $c)) $det[$c] = $d->$c;
                    DB::table('ra_catalog_product_details')->insert($det);
                }
                $open = max(0, (int) $r['proposed_opening_quantity']);
                DB::table('ra_stocks')->insert(['ra_shop_id' => $to, 'ra_branch_id' => $branch, 'ra_product_id' => $pid, 'quantity' => $open, 'created_at' => now(), 'updated_at' => now()]);
                if ($open > 0) DB::table('ra_stock_movements')->insert(['ra_shop_id' => $to, 'ra_branch_id' => $branch, 'ra_product_id' => $pid, 'user_id' => null,
                    'quantity_change' => $open, 'reason' => 'catalogue_copy_opening', 'created_at' => now(), 'updated_at' => now()]);
                $made++; $units += $open;
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $this->option('actor') ? (int) $this->option('actor') : null, 'ra_shop_id' => $to, 'action' => 'catalogue.copy_applied',
                'details' => json_encode(['from_shop' => $from, 'branch' => $branch, 'preview_sha256' => $sha, 'products' => $made, 'units' => $units, 'skipped' => $skipped]),
                'created_at' => now(), 'updated_at' => now()]);
        });
        $this->line('Copied '.$made.' products and '.$units.' opening units into shop #'.$to.' branch #'.$branch.'. The source shop was not changed.');
        foreach ($skipped as $sku => $why) $this->line('  skipped '.$sku.': '.$why);
        return self::SUCCESS;
    }

    /** Same-named category in the target shop, created once if missing. Never reuses another shop's row. */
    private function category(?int $id, int $from, int $to, array &$map): ?int
    {
        if (!$id) return null;
        if (isset($map[$id])) return $map[$id];
        $c = DB::table('ra_catalog_categories')->where('id', $id)->where('ra_shop_id', $from)->first();
        if (!$c) return null;
        $parent = $c->parent_id ? $this->category((int) $c->parent_id, $from, $to, $map) : null;
        $existing = DB::table('ra_catalog_categories')->where('ra_shop_id', $to)->where('name', $c->name)->where('channel', $c->channel)
            ->when($parent, fn ($q) => $q->where('parent_id', $parent), fn ($q) => $q->whereNull('parent_id'))->value('id');
        return $map[$id] = $existing ?: DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $to, 'parent_id' => $parent, 'name' => $c->name,
            'channel' => $c->channel, 'active' => $c->active, 'created_at' => now(), 'updated_at' => now()]);
    }

}
