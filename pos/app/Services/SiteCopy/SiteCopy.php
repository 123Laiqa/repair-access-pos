<?php

namespace App\Services\SiteCopy;

use App\Services\{RaPostcode, RaWebsiteLive, RaWebsiteSettings};
use App\Support\{RaBrandOrder, RaRepairServiceIdentity};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Old website against the POS. Same price: nothing to ask. Different price: the shopkeeper keeps the old website's or the POS's, for all
 * or one by one. A price that looks wrong is pointed out and never chosen for them. Repairs have one price, used on the website and at the
 * till; for products only the website price is changed. Stock counts, payment accounts and passwords are never read or written.
 */
final class SiteCopy
{
    /** Words that say nothing about which item it is. */
    private const NOISE = ['repair', 'repairs', 'replacement', 'replacements', 'replacment', 'replace', 'or', 'service', 'fix', 'fixing', 'for', 'the', 'and', 'with', 'your', 'our', 'mobile', 'phone', 'a', 'of', 'my', 'cost', 'price',
        'apple', 'samsung', 'galaxy', 'google', 'huawei', 'oneplus', 'honor', 'sony', 'lenovo', 'motorola', 'oppo', 'xiaomi', 'nokia'];
    private const SAME = ['display' => 'screen', 'lcd' => 'screen', 'batt' => 'battery', 'charging' => 'charge', 'charger' => 'charger', 'cam' => 'camera', 'doc' => 'port', 'dock' => 'port', 'mic' => 'microphone', 'generation' => 'gen', 'screens' => 'screen', 'batteries' => 'battery'];
    public const REPAIR = '/\b(repair|replacement|fix)\b/i';
    public const SELL = '/\b(sell (your|my|us)|we buy|trade[ -]?in|buy ?back|cash for)\b/i';

    public static function on(int $shop): bool
    {
        $v = trim((string) config('ra_site_copy.shops'));
        return ($v === 'all' || in_array((string) $shop, array_map('trim', explode(',', $v)), true) && $v !== '0') && Schema::hasTable('ra_site_copies');
    }

    /** The old website: the shop's own main domain, as set up by support, while it does not show a POS theme yet. Never typed in. */
    public static function host(int $shop): ?string
    {
        return RaWebsiteLive::mainHost($shop) === null ? RaWebsiteLive::domain($shop) : null;
    }

    public static function latest(int $shop): ?object
    {
        return DB::table('ra_site_copies')->where('ra_shop_id', $shop)->orderByDesc('id')->first();
    }

    /** True while this shop still has to answer the price question before its new website goes live. */
    public static function asks(int $shop): bool
    {
        return self::on($shop) && ($h = self::host($shop)) !== null && !DB::table('ra_site_copies')->where('ra_shop_id', $shop)->where('host', $h)->whereIn('status', ['done', 'skipped'])->exists();
    }

    /** The words that name an item, in any order: "iPhone 14 Screen Replacement" and "Screen - Apple iPhone 14" are the same. */
    public static function key(string $s): string
    {
        $s = str_replace('+', ' plus ', mb_strtolower($s)); // One spelling for: Galaxy A 55, Galaxy A50 S, iPhone13, 10 TH Gen, Z Flip 4
        $s = preg_replace(['/\bgalaxy a (?=\d\d\b)/', '/\b(a\d\d) (?=[es]\b)/', '/\biphone(?=\d)/', '/(\d) (?=(st|nd|rd|th)\b)/', '/\bz (?=(flip|fold)\b)/'], ['galaxy a', '$1', 'iphone ', '$1', ''], $s);
        $s = preg_replace('/(\d+)\s*(gb|tb)\b/', '$1$2', $s); $s = preg_replace('/\b5g\b|["\'’`]/u', '', $s);
        $w = array_map(fn ($x) => self::SAME[$x] ?? $x, array_filter(preg_split('/[^\pL\pN]+/u', $s), fn ($x) => $x !== ''));
        $w = array_unique(array_diff($w, self::NOISE)); sort($w, SORT_STRING);
        return implode(' ', $w);
    }

    /** @return array{same:int, diff:list<object>, both:list<object>, only:list<object>, sell:int, unsure:int, doubt:list<string>, pos:int} */
    public static function compare(int $shop, array $items): array
    {
        $pos = self::posPrices($shop); $by = ['repair' => [], 'product' => [], 'sell' => [], 'sku' => []];
        foreach ($pos as $p) { $by[$p->kind][$p->key][] = $p; if ($p->kind === 'product' && $p->sku !== '') $by['sku'][mb_strtolower($p->sku)][] = $p; }
        $found = []; $only = []; $doubt = []; $unsure = 0; $sell = 0;
        foreach ($items as $i) {
            $all = $i['name'].' '.$i['group']; $kind = preg_match(self::SELL, $all) ? 'sell' : null; $k = self::key($kind ? preg_replace(self::SELL, ' ', $i['name']) : $i['name']);
            if ($kind === 'sell') $hit = $by['sell'][$k] ?? [];
            else { $hit = $i['sku'] !== '' ? $by['sku'][mb_strtolower($i['sku'])] ?? [] : []; if (!$hit) $hit = preg_match(self::REPAIR, $all) || isset($by['repair'][$k]) ? $by['repair'][$k] ?? [] : $by['product'][$k] ?? []; }
            if (count($hit) > 1 || $k === '') { $unsure++; $doubt[] = $i['name'].' (more than one in the POS)'; continue; }
            if ($hit) $found[$hit[0]->id][$i['price']] = $i;
            elseif ($kind) $sell++;
            else $only[$k][$i['price']] = $i;
        }
        $same = 0; $diff = []; $both = []; $rows = [];
        foreach ($pos as $p) $rows[$p->id] = $p;
        foreach ($found as $id => $prices) {
            if (count($prices) > 1) { $unsure++; $doubt[] = $rows[$id]->name.' (two prices on the old website)'; continue; }
            $i = reset($prices); $p = $rows[$id]; $web = (int) $i['price']; $row = (object) ['id' => $id, 'kind' => $p->kind, 'name' => $p->name, 'brand' => $p->brand, 'web' => $web, 'pos' => $p->price, 'usual' => $p->usual, 'odd' => self::odd($web, $p->price, $p->usual)];
            if ($web === $p->price) { $same++; if ($row->odd) $both[] = $row; } else $diff[] = $row;
        }
        $models = self::models($shop); $new = [];
        foreach ($only as $k => $prices) {
            if (count($prices) > 1) { $unsure++; $doubt[] = reset($prices)['name'].' (two prices on the old website)'; continue; }
            $i = reset($prices); $m = self::modelIn($k, $models); $isRepair = $m && $m[1] !== '' && (preg_match(self::REPAIR, $i['name'].' '.$i['group']) || preg_match('/\b(screen|battery|charge|camera|glass|speaker|microphone|button|housing)\b/', $m[1]) && !preg_match('/\b(case|cover|protector|cable|adapter|part)\b/', $k));
            if (preg_match(self::REPAIR, $i['name'].' '.$i['group']) && !$isRepair) { $unsure++; $doubt[] = $i['name'].' (model not found in the POS)'; continue; }
            $new[] = (object) ['id' => 'new:'.md5($k."\0".$i['price']), 'kind' => $isRepair ? 'repair' : 'product', 'name' => $i['name'], 'web' => (int) $i['price'], 'sku' => $i['sku'], 'group' => $i['group'], 'device' => $isRepair ? $m[0]->id : null, 'repair' => $isRepair ? ucfirst(trim($m[1])) : null, 'odd' => null];
        }
        // A repair only the old website has: compared with that website's own price for the same repair on the brand's other models.
        $like = []; $at = [];
        foreach ($items as $i) if ($m = self::modelIn(self::key($i['name']), $models)) { $g = $m[0]->brand."\0".$m[1]; $like[$g][$m[0]->id] = (int) $i['price']; $at[$i['name']] = $g; }
        foreach ($new as $r) if ($r->kind === 'repair' && count($g = $like[$at[$r->name] ?? ''] ?? []) >= 4) { sort($g); $u = $g[intdiv(count($g), 2)]; if (max($r->web, $u) / min($r->web, $u) >= (float) config('ra_site_copy.odd_times')) $r->odd = 'This looks odd. Your old website usually charges about '.self::gbp($u).' for this.'; }
        $order = fn ($a, $b) => [$a->odd ? 0 : 1, $a->kind !== 'repair', RaBrandOrder::rank($a->brand)] <=> [$b->odd ? 0 : 1, $b->kind !== 'repair', RaBrandOrder::rank($b->brand)] ?: strnatcasecmp($a->name, $b->name);
        usort($diff, $order); usort($both, $order); usort($new, fn ($a, $b) => [$a->kind !== 'repair', mb_strtolower($a->name)] <=> [$b->kind !== 'repair', mb_strtolower($b->name)]);
        return ['same' => $same, 'diff' => $diff, 'both' => $both, 'only' => $new, 'sell' => $sell, 'unsure' => $unsure, 'doubt' => $doubt, 'pos' => count($pos)];
    }

    /** Why a price looks wrong, or null. Compared with the shop's usual price for the same repair, or with the other price. */
    public static function odd(int $web, int $pos, ?int $usual): ?string
    {
        $far = fn ($a, $b) => $b > 0 && $a > 0 && max($a, $b) / min($a, $b) >= (float) config('ra_site_copy.odd_times'); $gbp = self::gbp(...);
        if ($usual) {
            $w = $far($web, $usual); $p = $far($pos, $usual);
            if ($w && $p) return 'Both look odd. You usually charge about '.$gbp($usual).' for this.';
            if ($w) return 'The old website price looks odd. You usually charge about '.$gbp($usual).' for this.';
            if ($p) return 'The POS price looks odd. You usually charge about '.$gbp($usual).' for this.';
        }
        return $far($web, $pos) ? 'These two are far apart. Please check which is right.' : null;
    }

    public static function gbp(int $p): string
    {
        return '£'.number_format($p / 100, $p % 100 ? 2 : 0);
    }

    /** Every price the new website would show. */
    private static function posPrices(int $shop): array
    {
        $out = [];
        foreach (DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->where('ask_quote', 0)->where('price_pence', '>', 0)->get(['id', 'device_brand', 'device_model', 'repair_name', 'repair_key', 'price_pence']) as $r)
            $out[] = (object) ['id' => 'repair:'.$r->id, 'kind' => 'repair', 'key' => self::key("$r->device_model $r->repair_name"), 'name' => "$r->device_model, $r->repair_name", 'brand' => $r->device_brand, 'price' => (int) $r->price_pence, 'sku' => '', 'peers' => mb_strtolower($r->device_brand)."\0".$r->repair_key, 'usual' => null];
        $groups = []; foreach ($out as $r) $groups[$r->peers][] = $r->price;
        foreach ($out as $r) if (count($g = $groups[$r->peers]) >= 4) { sort($g); $r->usual = $g[intdiv(count($g), 2)]; }
        foreach (DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->get(['id', 'name', 'sku', 'price_pence', 'website_price_pence']) as $r)
            $out[] = (object) ['id' => 'product:'.$r->id, 'kind' => 'product', 'key' => self::key($r->name), 'name' => $r->name, 'brand' => '', 'price' => (int) ($r->website_price_pence ?? $r->price_pence), 'sku' => trim((string) $r->sku), 'usual' => null];
        foreach (DB::table('ra_sell_valuations as v')->join('ra_catalog_devices as d', fn ($j) => $j->on('d.id', '=', 'v.device_id')->on('d.ra_shop_id', '=', 'v.ra_shop_id'))->where('v.ra_shop_id', $shop)->where('v.active', 1)->whereNull('v.junked_at')->where('v.offer_pence', '>', 0)->get(['v.id', 'd.brand', 'd.model', 'v.storage_gb', 'v.memory_gb', 'v.grade', 'v.condition', 'v.colour', 'v.offer_pence']) as $r) {
            $n = trim($r->model.($r->storage_gb ? " {$r->storage_gb}GB" : '').($r->memory_gb ? " {$r->memory_gb}GB RAM" : '')." $r->grade $r->condition $r->colour");
            $out[] = (object) ['id' => 'sell:'.$r->id, 'kind' => 'sell', 'key' => self::key($n), 'name' => 'You pay for '.preg_replace('/\s+/', ' ', $n), 'brand' => $r->brand, 'price' => (int) $r->offer_pence, 'sku' => '', 'usual' => null];
        }
        return $out;
    }

    public static function models(int $shop): array
    {
        return DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->get(['id', 'brand', 'model'])->map(fn ($m) => (object) ['id' => (int) $m->id, 'brand' => mb_strtolower((string) $m->brand), 'words' => explode(' ', self::key($m->model))])->filter(fn ($m) => $m->words[0] !== '')->values()->all();
    }

    /** The one model named here and the words left over, or null. "14 Pro" is never read as "14": a leftover number or model word means no match. */
    public static function modelIn(string $key, array $models): ?array
    {
        $w = explode(' ', $key); $best = []; $n = 0;
        foreach ($models as $m) if (!array_diff($m->words, $w)) { $c = count($m->words); if ($c > $n) { $best = [$m]; $n = $c; } elseif ($c === $n) $best[] = $m; }
        if (count($best) !== 1) return null;
        $left = array_diff($w, $best[0]->words);
        foreach ($left as $x) if (preg_match('/\d/', $x) || in_array($x, ['pro', 'max', 'plus', 'mini', 'ultra', 'air', 'se', 'fe', 'lite', 'note', 'fold', 'flip', 'xl', 'gen'], true)) return null;
        return [$best[0], implode(' ', $left)];
    }

    /** Details of the main branch and the website that differ: key => [label, old website, POS]. */
    public static function details(int $shop, array $d): array
    {
        $b = self::branch($shop); $out = []; if (!$b) return [];
        $n = fn ($v) => preg_replace('/[^\pL\pN@]/u', '', mb_strtolower((string) $v)); $tel = fn ($v) => preg_replace('/^(44|0044)/', '0', preg_replace('/\D/', '', str_replace('(0)', '', (string) $v)));
        $place = fn ($a, $c, $p) => implode(', ', array_filter([$a, $c, $p]));
        $pc = RaPostcode::format((string) ($d['postcode'] ?? '')) ?? '';
        if (!empty($d['address']) && $n($d['address']) !== $n($b->address)) $out['address'] = ['Address', $place($d['address'], $d['city'] ?? '', $pc), $place($b->address, $b->city, $b->postcode)];
        if (!empty($d['phone']) && strlen($tel($d['phone'])) >= 10 && preg_match('/^[0-9 +()\-]{6,40}$/', $d['phone']) && !in_array($tel($d['phone']), [$tel($b->landline), $tel($b->mobile)], true)) $out['phone'] = ['Phone', $d['phone'], $b->landline ?: $b->mobile];
        if (!empty($d['email']) && $n($d['email']) !== $n($b->email)) $out['email'] = ['Email', $d['email'], $b->email];
        if (!empty($d['hours'])) {
            $now = app(RaWebsiteSettings::class)->hours((int) $b->id); $set = DB::table('ra_branch_hours')->where('ra_branch_id', $b->id)->exists();
            $say = fn ($h) => implode(', ', array_map(fn ($k) => ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$k].' '.($h[$k]['closed'] ? 'closed' : substr($h[$k]['opens'], 0, 5).' to '.substr($h[$k]['closes'], 0, 5)), range(1, 7)));
            if (!$set || $say($d['hours']) !== $say($now)) $out['hours'] = ['Opening hours', $say($d['hours']), $set ? $say($now) : ''];
        }
        $links = DB::table('ra_shop_social_links')->where('ra_shop_id', $shop)->pluck('url', 'channel');
        foreach (array_keys(PageReader::SOCIALS) as $c) if (!empty($d["social_$c"]) && rtrim((string) ($links[$c] ?? ''), '/') !== rtrim($d["social_$c"], '/')) $out["social_$c"] = [['tiktok' => 'TikTok', 'youtube' => 'YouTube'][$c] ?? ucfirst($c), $d["social_$c"], $links[$c] ?? ''];
        return $out;
    }

    private static function branch(int $shop): ?object
    {
        $id = app(RaWebsiteSettings::class)->mainBranchId($shop);
        return DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->where('is_active', 1)->when($id, fn ($q) => $q->where('id', $id))->orderBy('id')->first();
    }

    public static function mark(array $c): string
    {
        return hash('sha256', json_encode([array_map(fn ($r) => [$r->id, $r->web, $r->pos], $c['diff']), array_column($c['only'], 'id')]));
    }

    /**
     * Saves the shopkeeper's answers in one go, or nothing at all.
     * @param array{all:string, rows:array<string,string>, add:list<string>, details:list<string>} $a
     */
    public static function save(object $copy, int $actor, array $a, string $mark): array
    {
        $shop = (int) $copy->ra_shop_id;
        return DB::transaction(function () use ($copy, $actor, $a, $mark, $shop) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            if (DB::table('ra_site_copies')->where('id', $copy->id)->lockForUpdate()->value('status') !== 'read') self::stop('This was already answered. Read your old website again to change it.');
            $s = json_decode($copy->state, true); $c = self::compare($shop, $s['items']);
            if (!hash_equals(self::mark($c), $mark)) self::stop('A price changed while this page was open. Please look at the new list and answer again.');
            $undo = ['prices' => [], 'added' => [], 'details' => null]; $n = 0;
            foreach ($c['diff'] as $r) {
                $pick = $a['rows'][$r->id] ?? ($r->odd ? null : $a['all']);
                if ($pick === null) self::stop('Please choose a price for '.$r->name.'. It looks odd, so we don\'t choose it for you.');
                if ($pick !== 'web') continue;
                [$kind, $id] = explode(':', $r->id); [$table, $col] = ['repair' => ['ra_repair_services', 'price_pence'], 'product' => ['ra_products', 'website_price_pence'], 'sell' => ['ra_sell_valuations', 'offer_pence']][$kind];
                $old = DB::table($table)->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->value($col);
                DB::table($table)->where('ra_shop_id', $shop)->where('id', $id)->update([$col => $r->web, 'updated_at' => now()]);
                $undo['prices'][] = [$table, (int) $id, $col, $old === null ? null : (int) $old, $r->web]; $n++;
            }
            $add = array_flip($a['add']);
            foreach ($c['only'] as $r) if (isset($add[$r->id])) $undo['added'][] = self::add($shop, $r);
            if ($a['details'] && ($wanted = array_intersect(array_keys(self::details($shop, $s['details'])), $a['details']))) $undo['details'] = self::saveDetails($shop, $actor, $s['details'], $wanted);
            DB::table('ra_site_copies')->where('id', $copy->id)->update(['status' => 'done', 'changes' => json_encode($undo), 'answered_at' => now(), 'updated_at' => now()]);
            $sum = ['prices' => $n, 'added' => count($undo['added']), 'details' => $undo['details'] ? count($undo['details']['keys']) : 0];
            self::audit($shop, $actor, 'website.old_site_copied', $sum + ['copy' => (int) $copy->id, 'choice' => $a['all']]);
            return $sum;
        });
    }

    /** A repair is ready to book. A product comes in with no stock and hidden from the website until somebody counts it. */
    private static function add(int $shop, object $r): array
    {
        if ($r->kind === 'repair') {
            $d = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $r->device)->first();
            if (RaRepairServiceIdentity::query($shop, $d, $r->repair)->exists()) self::stop('A repair changed while this page was open. Please look at the new list and answer again.');
            return ['ra_repair_services', RaRepairServiceIdentity::save($shop, $d, $r->repair, ['price_pence' => $r->web, 'is_active' => 1, 'publish_website' => 1])];
        }
        $sku = $r->sku !== '' ? $r->sku : 'OLD-'.strtoupper(substr(sha1($r->id), 0, 8)); if (DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists()) $sku = mb_substr($sku, 0, 88).'-'.strtoupper(bin2hex(random_bytes(3)));
        return ['ra_products', DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => mb_substr($r->name, 0, 180), 'category' => mb_substr($r->group, 0, 80) ?: 'Accessories', 'price_pence' => $r->web, 'cost_pence' => 0, 'vat_bps' => 2000,
            'serialized' => 0, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()])];
    }

    private static function saveDetails(int $shop, int $actor, array $d, array $keys): array
    {
        $b = self::branch($shop); $w = app(RaWebsiteSettings::class); $in = (array) $b;
        $hours = DB::table('ra_branch_hours')->where('ra_branch_id', $b->id)->get(['weekday', 'closed', 'opens', 'closes'])->map(fn ($h) => (array) $h)->all();
        $undo = ['keys' => array_values($keys), 'branch' => (int) $b->id, 'old' => [], 'new' => [], 'hours' => in_array('hours', $keys, true) ? $hours : null, 'social' => []];
        if (in_array('address', $keys, true)) { $in['address'] = $d['address']; $in['address_line2'] = null; if (!empty($d['city'])) $in['city'] = $d['city']; if ($p = RaPostcode::format((string) ($d['postcode'] ?? ''))) $in['postcode'] = $p; if ($in['postcode'] !== $b->postcode) $in['latitude'] = $in['longitude'] = null; }
        if (in_array('phone', $keys, true)) { $t = preg_replace('/\D/', '', $d['phone']); $in[preg_match('/^(07|447|00447)/', $t) ? 'mobile' : 'landline'] = $d['phone']; }
        if (in_array('email', $keys, true)) $in['email'] = $d['email'];
        if (in_array('hours', $keys, true)) $in['hours'] = $d['hours']; else unset($in['hours']);
        unset($in['is_main']);
        if (array_intersect($keys, ['address', 'phone', 'email', 'hours'])) $w->updateBranch($shop, (int) $b->id, $in, $actor);
        $now = (array) DB::table('ra_branches')->where('id', $b->id)->first();
        foreach ($now as $k => $v) if ($k !== 'updated_at' && $v != ((array) $b)[$k]) { $undo['old'][$k] = ((array) $b)[$k]; $undo['new'][$k] = $v; }
        foreach (array_keys(PageReader::SOCIALS) as $c) if (in_array("social_$c", $keys, true)) {
            $url = RaWebsiteSettings::httpsUrl($d["social_$c"], "social.$c.url"); $was = DB::table('ra_shop_social_links')->where('ra_shop_id', $shop)->where('channel', $c)->first(['url', 'visible']);
            DB::table('ra_shop_social_links')->updateOrInsert(['ra_shop_id' => $shop, 'channel' => $c], ['url' => $url, 'visible' => true, 'checked_at' => now(), 'updated_at' => now()] + ($was ? [] : ['created_at' => now()])); $undo['social'][$c] = [$was ? (array) $was : null, $url];
        }
        return $undo;
    }

    /** Puts back what was saved. Anything somebody changed since then is left as it is. Added items are switched off, not deleted. */
    public static function undo(object $copy, int $actor): int
    {
        $shop = (int) $copy->ra_shop_id;
        return DB::transaction(function () use ($copy, $actor, $shop) {
            if (DB::table('ra_site_copies')->where('id', $copy->id)->lockForUpdate()->value('status') !== 'done') self::stop('There is nothing to undo.');
            $u = json_decode($copy->changes, true); $kept = 0;
            foreach ($u['prices'] as [$t, $id, $col, $old, $new]) $kept += 1 - DB::table($t)->where('ra_shop_id', $shop)->where('id', $id)->where($col, $new)->update([$col => $old, 'updated_at' => now()]);
            foreach ($u['added'] as [$t, $id]) DB::table($t)->where('ra_shop_id', $shop)->where('id', $id)->update(['is_active' => 0, 'publish_website' => 0, 'updated_at' => now()]);
            if ($d = $u['details']) {
                foreach ($d['old'] as $k => $v) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $d['branch'])->where(fn ($q) => $d['new'][$k] === null ? $q->whereNull($k) : $q->where($k, $d['new'][$k]))->update([$k => $v, 'updated_at' => now()]);
                if ($d['hours'] !== null) { DB::table('ra_branch_hours')->where('ra_branch_id', $d['branch'])->delete(); foreach ($d['hours'] as $h) DB::table('ra_branch_hours')->insert($h + ['ra_branch_id' => $d['branch'], 'created_at' => now(), 'updated_at' => now()]); }
                foreach ($d['social'] as $c => [$was, $url]) { $q = DB::table('ra_shop_social_links')->where('ra_shop_id', $shop)->where('channel', $c)->where('url', $url); $was ? $q->update($was + ['updated_at' => now()]) : $q->delete(); }
            }
            DB::table('ra_site_copies')->where('id', $copy->id)->update(['status' => 'undone', 'updated_at' => now()]);
            self::audit($shop, $actor, 'website.old_site_copy_undone', ['copy' => (int) $copy->id, 'left_alone' => $kept]);
            return $kept;
        });
    }

    public static function audit(int $shop, int $actor, string $action, array $d): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function stop(string $m): never
    {
        throw ValidationException::withMessages(['answers' => $m]);
    }
}
