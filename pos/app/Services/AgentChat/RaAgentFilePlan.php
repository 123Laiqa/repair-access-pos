<?php

namespace App\Services\AgentChat;

use App\Models\User;
use App\Services\AgentChat\RaAgentFileClean as Clean;
use App\Services\{RaLiveChatEva as Words, RaRetailRateSheet, RaStockCount, RaTradeConditions};
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use App\Services\Switching\RaSwitchImport;
use App\Support\{RaRepairServiceIdentity as Identity, RaUploadTemplate as T};
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * What a file would change in this shop, worked out row by row by ordinary code: tidied to match the POS, compared with what is there now, and with
 * every row only the person can answer set aside. make() only reads. load() does what the last make() said, with the POS's own price and stock code.
 */
final class RaAgentFilePlan
{
    /** @var list<array> each: k, line, sheet, s, label, act (new, change, same, ask, out), facts, fixed, odd, asks, do, conv */
    private array $rows = [];
    private array $asks = [];
    private array $needs = [];
    private array $notes = [];
    private array $records = [];
    private array $kept = [];
    private array $models;
    private array $found = [];
    private int $shop;
    private RaSwitchImport $switch;

    /** @param list<string> $may the kinds this person may load @param list<string> $done rows loaded already */
    private function __construct(private User $u, private array $s, private array $may, private array $done, private array $branches)
    {
        $this->shop = (int) $u->ra_shop_id;
        $this->switch = app(RaSwitchImport::class);
    }

    /**
     * @param array $s the held file: sheets, maps, branch, price_is, answers
     * @param array<int, string> $branches this person's branches
     * @return array{rows: list<array>, asks: list<array>, needs: list<array>, notes: list<string>, records: list<array>, kinds: array, ready: int, hash: string}
     */
    public static function make(User $u, array $s, array $may, array $branches, array $done = []): array
    {
        $me = new self($u, $s, $may, $done, $branches);
        return $me->all();
    }

    private function all(): array
    {
        $kinds = [];
        foreach ($this->s['maps'] as $k => $m) {
            if ($m['holds'] === '') continue;
            if (!in_array($m['holds'], $this->may, true)) { $this->note($this->refused($m['holds'])); continue; }
            $kinds[$m['holds']][] = $k;
        }
        $this->questions($kinds);
        foreach (['stock', 'repairs', 'trade'] as $kind) if (isset($kinds[$kind])) $this->$kind($kinds[$kind]);
        foreach (T::RECORDS as $kind) foreach ($kinds[$kind] ?? [] as $k) $this->record($kind, $k);
        // A question about a whole product or model stops every row it is about.
        foreach ($this->rows as &$r) if ($r['asks']) $r['act'] = 'ask';
        unset($r);
        $go = array_values(array_filter($this->rows, fn ($r) => in_array($r['act'], ['new', 'change'], true)));
        $asks = [];
        foreach ($this->rows as $r) foreach ($r['asks'] as $a) { $asks[$a] ??= $this->asks[$a] + ['a' => $a, 'rows' => [], 'keys' => []]; $asks[$a]['rows'][] = $r['line']; $asks[$a]['keys'][] = $r['k']; }
        $count = fn (string $act, string $s) => count(array_filter($this->rows, fn ($r) => $r['act'] === $act && $r['s'] === $s));
        $sum = [];
        foreach (['stock', 'repairs', 'trade'] as $kind) if (isset($kinds[$kind])) $sum[$kind] = ['new' => $count('new', $kind), 'change' => $count('change', $kind), 'same' => $count('same', $kind), 'ask' => $count('ask', $kind), 'out' => $count('out', $kind)];
        foreach ($this->records as $x) $sum[$x['kind']] = ['new' => $x['new'] + ($sum[$x['kind']]['new'] ?? 0), 'change' => 0, 'same' => $x['same'] + ($sum[$x['kind']]['same'] ?? 0), 'ask' => count($x['issues']) + ($sum[$x['kind']]['ask'] ?? 0), 'out' => 0];
        $ready = $this->needs ? 0 : count($go) + array_sum(array_column($this->records, 'new'));
        return ['rows' => $this->rows, 'asks' => array_values($asks), 'needs' => $this->needs, 'notes' => array_values(array_unique($this->notes)), 'records' => $this->records, 'kinds' => $sum, 'ready' => $ready,
            'branch' => $this->branch(), 'hash' => hash('sha256', json_encode([array_map(fn ($r) => [$r['k'], $r['do']], $go), array_column($this->records, 'hash'), $this->branch(), $this->shop], JSON_INVALID_UTF8_SUBSTITUTE))];
    }

    private function note(string $t): void
    {
        $this->notes[] = $t;
    }

    private function refused(string $kind): string
    {
        $what = T::titles()[$kind];
        if (in_array($kind, T::RECORDS, true)) return $this->u->ra_role === 'owner' ? "I left out $what. Bringing those in is not switched on for this POS yet." : "I left out $what. Only the shop owner can bring those in.";
        return "I left out $what. Your role can't change those.";
    }

    private function branch(): ?int
    {
        $b = (int) ($this->s['branch'] ?? 0);
        return isset($this->branches[$b]) ? $b : (count($this->branches) === 1 ? (int) array_key_first($this->branches) : null);
    }

    private function heads(int $k): array
    {
        foreach ($this->s['sheets'][$k]['lines'] as [$no, $cells]) if ($no === $this->s['maps'][$k]['heading']) return $cells;
        return [];
    }

    /** Things to settle for the whole file before any row can be worked out. */
    private function questions(array $kinds): void
    {
        $where = false;
        foreach ($kinds['stock'] ?? [] as $k) if (array_intersect(['quantity', 'imei'], $this->s['maps'][$k]['cols'])) $where = true;
        if (isset($kinds['tickets'])) $where = true;
        if ($where && !$this->branch()) $this->needs[] = $this->branches ? ['a' => 'branch', 'say' => 'Which branch is this for?', 'pick' => array_map(fn ($id, $n) => [(string) $id, $n], array_keys($this->branches), $this->branches)]
            : ['a' => 'branch', 'say' => 'You are not assigned to a branch yet, so there is nowhere to put stock. Ask the shop owner.', 'pick' => []];
        // "Price" on its own could be what the shop pays: a supplier's price must not go live as the shop's own.
        if (!in_array($this->s['price_is'] ?? '', ['sell', 'cost'], true)) foreach (['stock', 'repairs'] as $kind) foreach ($kinds[$kind] ?? [] as $k) {
            $cols = $this->s['maps'][$k]['cols']; $at = array_search('price', $cols, true);
            if ($at === false || array_intersect(['cost', 'price_ex_vat'], $cols) || count(array_keys($cols, 'price', true)) > 1) continue;
            $h = mb_strtolower($this->heads($k)[$at] ?? '');
            $clear = $kind === 'stock' ? preg_match('/sell|retail|r\.?r\.?p|srp|sale|our |shop|customer/', $h) : !preg_match('/cost|trade|wholesale|buy|supplier|net/', $h);
            if ($clear || $this->ours($k)) continue;
            $this->needs[] = ['a' => 'price_is', 'say' => $h === '' ? 'What are the prices in this file?' : 'What is the “'.mb_strimwidth($this->heads($k)[$at], 0, 30, '…').'” column?', 'pick' => [['sell', 'What my customers pay'], ['cost', 'What I pay for it']]];
            break 2;
        }
    }

    private function ours(int $k): bool
    {
        return $this->s['sheets'][$k]['name'] === T::titles()[$this->s['maps'][$k]['holds']];
    }

    /** The rows under the headings, with the person's answers put in. Yields [key, line number, field => cell, all cells]. */
    private function lines(int $k): \Generator
    {
        $m = $this->s['maps'][$k]; $heads = $this->heads($k); $answers = $this->s['answers'] ?? [];
        foreach ($this->s['sheets'][$k]['lines'] as [$no, $cells]) {
            if ($no <= $m['heading'] || $cells === $heads) continue; // some lists print their headings again on every page
            $key = "$k:$no"; $v = [];
            foreach ($m['cols'] as $i => $f) if (!isset($v[$f])) $v[$f] = $cells[$i] ?? '';
            foreach (array_keys(T::fields($m['holds'])) as $f) if (isset($answers["$key:$f"])) $v[$f] = $answers["$key:$f"];
            yield [$key, $no, $v, $cells];
        }
    }

    private function row(string $k, int $line, string $kind, string $label): array
    {
        return ['k' => $k, 'line' => $line, 'sheet' => (int) $k, 's' => $kind, 'label' => mb_strimwidth($label, 0, 120, '…'), 'act' => 'same', 'facts' => [], 'fixed' => [], 'odd' => '', 'asks' => [], 'do' => null, 'conv' => []];
    }

    /** @param ?list<array{0: string, 1: string}> $pick answers to tap; null: typed. $type: money, count, imei, text or none */
    private function ask(array &$r, string $a, string $say, string $type = 'text', ?array $pick = null): void
    {
        $r['asks'][] = $a;
        $this->asks[$a] ??= ['say' => $say, 'type' => $type, 'pick' => $pick, 'label' => $r['label'], 'line' => $r['line'], 'sheet' => $r['sheet']];
    }

    private function answer(string $a): string
    {
        return (string) ($this->s['answers'][$a] ?? '');
    }

    /** Set aside by the person, or in the POS already from this same file. */
    private function away(string $key): bool
    {
        return in_array($key, $this->done, true);
    }

    // ---------------------------------------------------------------- products and stock

    private function stock(array $sheets): void
    {
        $all = DB::table('ra_products')->where('ra_shop_id', $this->shop)->where('sku', 'not like', 'RA-TILL-%')->get(['id', 'sku', 'name', 'barcode', 'price_pence', 'cost_pence', 'serialized'])->keyBy('id');
        $by = ['sku' => [], 'barcode' => [], 'name' => []];
        foreach ($all as $p) {
            $by['sku'][mb_strtolower(trim((string) $p->sku))][] = $p->id;
            if (trim((string) $p->barcode) !== '') $by['barcode'][trim((string) $p->barcode)][] = $p->id;
            $by['name'][Words::norm($p->name)][] = $p->id;
        }
        $branch = $this->branch();
        $counts = $branch ? DB::table('ra_stocks')->where('ra_shop_id', $this->shop)->where('ra_branch_id', $branch)->pluck('quantity', 'ra_product_id')->all() : [];
        $usual = fn (?string $of) => (int) (DB::table('ra_products as p')->where('p.ra_shop_id', $this->shop)->when($of, fn ($q) => $q->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('d.channel', $of))->groupBy('p.vat_bps')->orderByRaw('COUNT(*) DESC')->value('p.vat_bps') ?? ($of ? 0 : 2000));
        $vat = ['' => $usual(null), 'buy' => $usual('buy')];
        $skus = array_fill_keys(array_keys($by['sku']), true);
        $groups = []; $units = []; $noCost = $noVat = $noQty = $kept = 0; $left = [];
        $entries = [];
        foreach ($sheets as $k) {
            $cols = $this->s['maps'][$k]['cols']; $counted = in_array('quantity', $cols, true);
            if (!$counted && !in_array('imei', $cols, true)) $noQty++;
            foreach ($this->lines($k) as [$key, $no, $v, $cells]) {
                if ($this->away($key)) continue;
                $id = array_filter(array_intersect_key($v, ['name' => 1, 'sku' => 1, 'barcode' => 1, 'imei' => 1]), fn ($x) => !Clean::blank($x));
                if (count(array_filter($cells, 'strlen')) < 2 && !isset($id['imei'], $id['sku'])) continue; // the name of a section
                if (!$id || preg_match('/^(sub ?|grand ?)?totals?\b/i', (string) reset($id))) { $left[] = $no; continue; }
                $entries[] = [$key, $no, $v, $counted];
            }
        }
        // The IMEIs in the file that the POS knows already.
        $known = [];
        foreach (array_chunk(array_values(array_unique(array_merge(...array_map(fn ($e) => $this->serials($e[2]['imei'] ?? '')[0], $entries ?: [[0, 0, [], 0]])))), 500) as $some)
            foreach (DB::table('ra_serial_units')->where('ra_shop_id', $this->shop)->whereIn('serial', $some)->get(['serial', 'ra_product_id', 'ra_branch_id', 'status']) as $x) $known[mb_strtoupper($x->serial)] = $x;

        foreach ($entries as [$key, $no, $v, $counted]) {
            if (($this->s['price_is'] ?? '') === 'cost' && !isset($v['cost']) && isset($v['price'])) { $v['cost'] = $v['price']; unset($v['price']); }
            $v = array_map(fn ($x) => Clean::blank($x) ? '' : trim(str_replace("\n", ' ', $x)), $v) + ['name' => '', 'sku' => '', 'barcode' => '', 'imei' => '', 'price' => '', 'cost' => '', 'quantity' => ''];
            $name = $this->fullName($v);
            $r = $this->row($key, $no, 'stock', $name ?: ($v['sku'] ?: ($v['barcode'] ?: $v['imei'])));
            if ($this->answer($key) === '-') { $r['act'] = 'out'; $this->rows[] = $r; continue; }

            [$imeis, $tidy, $bad] = $this->serials($v['imei']);
            if ($tidy) $r['fixed'][] = $tidy;
            if ($bad) $this->ask($r, "$key:imei", ucfirst($bad).'. What is the right one?', 'imei');

            // Which product of theirs is it?
            $p = null; $sku = mb_strtolower($v['sku']); $by_ = '';
            if ($v['sku'] !== '' && isset($by['sku'][$sku])) {
                $p = $all[$by['sku'][$sku][0]]; $by_ = "SKU {$p->sku}";
            } elseif ($v['barcode'] !== '' && count($by['barcode'][$v['barcode']] ?? []) === 1) {
                $p = $all[$by['barcode'][$v['barcode']][0]]; $by_ = "barcode {$v['barcode']}"; $r['fixed'][] = "Matched by barcode to your “{$p->name}”";
            } elseif ($imeis && isset($known[mb_strtoupper($imeis[0])]) && $known[mb_strtoupper($imeis[0])]->status === 'in_stock') {
                $p = $all[$known[mb_strtoupper($imeis[0])]->ra_product_id] ?? null; $by_ = "IMEI {$imeis[0]}";
            } elseif ($name !== '' && isset($by['name'][$n = Words::norm($name)])) {
                if (count($by['name'][$n]) === 1) { $p = $all[$by['name'][$n][0]]; if ($v['sku'] !== '') $r['fixed'][] = "Matched by name to your SKU {$p->sku}"; }
                else { $this->ask($r, "$key:sku", 'You have '.count($by['name'][$n]).' products with this name. Which SKU is it?', 'none', array_map(fn ($i) => [$all[$i]->sku, $all[$i]->sku], array_slice($by['name'][$n], 0, 6))); }
            }

            if ($p && $by_ !== '' && $name !== '' && $this->differs($name, $p->name) && $this->answer("$key:same") !== 'same') $this->ask($r, "$key:same", "Your POS has the $by_ as “{$p->name}”. Is that the same thing?", 'none', [['same', 'Yes, the same']]);

            $price = $cost = $rate = null;
            if (($v['vat'] ?? '') !== '') { $rate = $this->switch->vatBps($v['vat']); if ($rate === null && !$p) $this->ask($r, "$key:vat", '“'.mb_strimwidth($v['vat'], 0, 20, '…').'” is not a VAT rate I know. Which is it?', 'none', [['20%', '20%'], ['5%', '5%'], ['0%', '0%']]); }
            if ($v['price'] === '' && ($v['price_ex_vat'] ?? '') !== '') {
                [$net, , $why] = Clean::money($v['price_ex_vat']);
                if ($net === null) $this->ask($r, "$key:price", ucfirst($why).'. What do you sell it for, with VAT?', 'money');
                else { $price = intdiv($net * (10000 + ($rate ?? $vat[''])) + 5000, 10000); $r['fixed'][] = 'Price before VAT '.Clean::pounds($net).' becomes '.Clean::pounds($price).' with VAT'; }
            } elseif ($v['price'] !== '') {
                [$price, $tidy, $why] = Clean::money($v['price']);
                if ($why) $this->ask($r, "$key:price", ucfirst($why).'. What do you sell it for?', 'money');
                elseif ($price > RaAgentJobs::MOST) { $this->ask($r, "$key:price", Clean::pounds($price).' looks too high. What do you sell it for?', 'money'); $price = null; }
                elseif ($tidy) $r['fixed'][] = 'Price '.$tidy;
            } elseif (!$p) $this->ask($r, "$key:price", 'New product with no selling price. What do you sell it for?', 'money');
            if ($v['cost'] !== '') {
                [$cost, $tidy, $why] = Clean::money($v['cost']);
                if ($why === 'the price is £0') $noCost++; // many lists print 0 when the cost was never filled in
                elseif ($why) $this->ask($r, "$key:cost", 'Cost price: '.$why.'. What do you pay for it?', 'money');
                elseif ($cost > RaAgentJobs::MOST) { $this->ask($r, "$key:cost", Clean::pounds($cost).' looks too high. What do you pay for it?', 'money'); $cost = null; }
                elseif ($tidy) $r['fixed'][] = 'Cost '.$tidy;
            }

            // A thing with an IMEI is one device. Everything else is counted.
            $serial = $p ? (bool) $p->serialized : $v['imei'] !== '';
            $qty = null;
            if ($counted || $imeis) {
                if ($v['quantity'] !== '') { [$qty, $tidy, $why] = Clean::count($v['quantity']); if ($why) $this->ask($r, "$key:quantity", ucfirst($why).'. How many do you have?', 'count'); elseif ($tidy) $r['fixed'][] = 'Quantity '.$tidy; }
                elseif ($imeis) $qty = count($imeis);
                elseif (!$bad && ($all_ = $this->answer('blank_qty')) !== 'keep') { if ($all_ === '0') { $qty = 0; $r['fixed'][] = 'No quantity: set to 0, as you said'; } else $this->ask($r, 'blank_qty', 'These rows have no quantity. How many do you have?', 'none', [['0', 'They are all 0'], ['keep', 'Leave my counts as they are']]); }
            }
            if ($serial && !$imeis && !$bad && $qty) $this->ask($r, "$key:imei", ($p ? 'This is tracked by IMEI in your POS' : 'This needs an IMEI').'. What is the IMEI or serial number?', 'imei');
            if (!$serial && $imeis && $p) $this->ask($r, "$key:imei", "Your POS counts “{$p->name}” by number, not by IMEI. Leave this row out, or change that on the product first.", 'none', []);
            if ($serial && $imeis && $qty !== null && $qty > count($imeis)) $this->ask($r, "$key:quantity", "The quantity is $qty but there ".(count($imeis) === 1 ? 'is 1 IMEI' : 'are '.count($imeis).' IMEIs').'.', 'none', [[(string) count($imeis), 'Only '.(count($imeis) === 1 ? 'this one' : 'these '.count($imeis))]]);

            // Until they say it is the same thing, it must not hold up or change the rows that are.
            $group = in_array("$key:same", $r['asks'], true) ? "open$key" : ($p ? "p{$p->id}" : ($v['sku'] !== '' ? "s$sku" : 'n'.Words::norm($name)));
            $to = [];
            if ($serial) foreach ($imeis as $n) {
                $x = $known[$up = mb_strtoupper($n)] ?? null;
                if (isset($units[$up])) { $this->ask($r, "$key:again", "The IMEI $n is on row {$units[$up]} too.", 'none', []); continue; }
                $units[$up] = $no;
                if (!$branch || $qty === null) continue;
                if ($x && ($x->status !== 'in_stock' || (int) $x->ra_branch_id !== $branch || ($p && (int) $x->ra_product_id !== (int) $p->id))) { if ($qty > 0) $this->ask($r, "$key:where", "The IMEI $n is in your POS already, ".($x->status !== 'in_stock' ? 'marked '.str_replace('_', ' ', $x->status) : ((int) $x->ra_branch_id !== $branch ? 'at '.($this->branches[(int) $x->ra_branch_id] ?? 'another branch') : 'under another product')).'. Leave this row out, or sort it out on the Stock page first.', 'none', []); continue; }
                if ((bool) $x !== $qty > 0) $to[] = [$n, $qty > 0 ? 1 : -1];
            }
            $now = $p ? (int) ($counts[$p->id] ?? 0) : 0;
            if (!$serial && $qty !== null && $p && $branch && $qty < $now && ($held = RaStockCount::holds($this->shop, $branch, (int) $p->id)) > $qty) $this->ask($r, "$key:quantity", "$held of these are kept for orders, so the count can't be $qty. How many do you have?", 'count');
            if (!$serial && $qty !== null && abs($qty - $now) > 10000) $this->ask($r, "$key:quantity", 'One change can be 10,000 at most. How many do you have?', 'count');

            if ($p && $price !== null && $price !== (int) $p->price_pence) { $r['facts'][] = ['Price', $p->price_pence ? Clean::pounds((int) $p->price_pence) : '', Clean::pounds($price)]; if ($p->price_pence && ($price >= 3 * $p->price_pence || 3 * $price <= $p->price_pence)) $r['odd'] = 'A big change in price'; }
            // What was paid for one phone is kept with that phone, never as the cost of all of them.
            $paid = $serial && $imeis ? $cost : null; if ($p && $paid !== null) $cost = null;
            if ($p && $cost !== null && $cost !== (int) $p->cost_pence) $r['facts'][] = ['Cost', $p->cost_pence ? Clean::pounds((int) $p->cost_pence) : '', Clean::pounds($cost)];
            if (!$p) foreach ([['Price', $price], ['Cost', $cost]] as [$w, $x]) if ($x !== null) $r['facts'][] = [$w, '', Clean::pounds($x)];
            if ($price !== null && $cost !== null && $cost > $price) $r['odd'] = 'It costs more than it sells for';
            if ($serial) foreach ($to as [$n, $d]) $r['facts'][] = [$d > 0 ? 'Adds' : 'Takes off', '', $n.($d > 0 && $p && $paid !== null ? ', paid '.Clean::pounds($paid) : '')];
            elseif ($qty !== null && (!$p || $qty !== $now)) $r['facts'][] = ['Stock', $p ? (string) $now : '', (string) $qty];
            if (!$serial && $v['quantity'] === '' && $this->answer('blank_qty') === 'keep') $kept++;

            $new = null;
            if (!$p) {
                if ($name === '') $this->ask($r, "$key:name", ($v['sku'] !== '' ? "The SKU {$v['sku']}" : 'This').' is not in your POS and has no name. What is it called?');
                $code = mb_substr($v['sku'], 0, 100);
                if ($code === '' && isset($groups[$group])) $code = $groups[$group]['sku'];
                if ($code === '' && $name !== '') {
                    $base = mb_substr(($serial ? 'DEV-' : '').(strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name) ?? '', '-')) ?: 'ITEM'), 0, 60);
                    for ($code = $base, $n = 2; isset($skus[mb_strtolower($code)]);) $code = $base.'-'.$n++;
                    $r['fixed'][] = "No SKU, so it gets $code";
                }
                $skus[mb_strtolower($code)] = true;
                if ($rate === null) $noVat++;
                $new = ['name' => mb_substr($name, 0, 180), 'sku' => $code, 'barcode' => $v['barcode'] !== '' ? mb_substr($v['barcode'], 0, 120) : null, 'category' => ($c = trim((string) last(explode('>', $v['category'] ?? '')))) !== '' ? mb_substr($c, 0, 100) : ($serial ? 'Devices' : null), 'vat' => $rate ?? $vat[$serial ? 'buy' : ''], 'serial' => $serial,
                    'bare' => $v['name'], 'brand' => $v['brand'] ?? '', 'gb' => Clean::size($v['storage'] ?? ''), 'colour' => $v['colour'] ?? '', 'condition' => $v['condition'] ?? ''];
            }
            $r['do'] = ['id' => $p->id ?? null, 'group' => $group, 'new' => $new, 'price' => $price !== null && (!$p || $price !== (int) $p->price_pence) ? $price : null, 'was_price' => $p ? (int) $p->price_pence : null, 'cost' => $cost !== null && (!$p || $cost !== (int) $p->cost_pence) ? $cost : null, 'was_cost' => $p ? (int) $p->cost_pence : null,
                'units' => $to, 'count' => !$serial && $qty !== null && $qty !== $now ? [$now, $qty] : null, 'sku' => $p->sku ?? $new['sku'], 'paid' => $paid];
            $r['conv'] = ($p ? ['name' => $p->name] : ['name' => $v['name'], 'brand' => $v['brand'] ?? '', 'storage' => $v['storage'] ?? '', 'colour' => $v['colour'] ?? '', 'condition' => $v['condition'] ?? '']) + ['sku' => $p->sku ?? $new['sku'], 'barcode' => $v['barcode'], 'category' => $v['category'] ?? '', 'price' => $this->plain($price), 'cost' => $this->plain($cost ?? $paid), 'vat' => $rate !== null ? ($rate / 100).'%' : '', 'quantity' => $qty === null ? '' : (string) $qty, 'imei' => implode(' | ', $imeis)];
            $r['act'] = $p ? ($r['facts'] ? 'change' : 'same') : 'new';
            $i = count($this->rows); $this->rows[] = $r;
            $groups[$group] ??= ['sku' => $new['sku'] ?? '', 'rows' => []];
            $groups[$group]['rows'][] = ['i' => $i, 'line' => $no, 'price' => $price, 'cost' => $cost, 'qty' => $qty, 'serial' => $serial];
        }

        // The same product on more than one row.
        foreach ($groups as $g => $x) if (count($x['rows']) > 1) {
            $first = $x['rows'][0]; $prices = array_unique(array_filter(array_column($x['rows'], 'price'), fn ($p) => $p !== null));
            if ($first['serial']) {
                // Two prices for one name: the till sells by the product, so it would take the wrong one.
                if (count($prices) > 1) foreach ($x['rows'] as $y) $this->ask($this->rows[$y['i']], "$g:prices", 'The same device has '.count($prices).' prices: '.implode(', ', array_map([Clean::class, 'pounds'], array_slice($prices, 0, 5))).'. Put what makes them different in the Condition column, such as Grade A, or choose one price.', 'none', array_map(fn ($p) => [(string) $p, Clean::pounds($p)], array_slice(array_values($prices), 0, 5)));
                if (count($prices) > 1 && ($one = $this->answer("$g:prices")) !== '') foreach ($x['rows'] as $n => $y) { $q = &$this->rows[$y['i']]; $q['asks'] = array_values(array_diff($q['asks'], ["$g:prices"])); $q['do']['price'] = $q['do']['was_price'] === (int) $one ? null : (int) $one; $q['facts'] = array_map(fn ($f) => $f[0] === 'Price' ? ['Price', $f[1], Clean::pounds((int) $one)] : $f, $q['facts']); $q['conv']['price'] = $this->plain((int) $one); unset($q); }
                continue;
            }
            $use = $this->answer("$g:rows"); $lines = array_column($x['rows'], 'line'); $q = array_column($x['rows'], 'qty');
            $can = count($prices) < 2 && !in_array(null, $q, true);
            foreach ($x['rows'] as $n => $y) {
                $r = &$this->rows[$y['i']];
                if ($use === '') $this->ask($r, "$g:rows", 'This is on rows '.implode(' and ', $lines).'. Which one is right?', 'none', [...array_map(fn ($z) => [(string) $z['line'], 'Row '.$z['line'].': '.implode(', ', array_filter([$z['qty'] !== null ? $z['qty'].' in stock' : '', $z['price'] !== null ? Clean::pounds($z['price']) : '']))], array_slice($x['rows'], 0, 5)), ...($can ? [['sum', 'Add them up: '.array_sum($q)]] : [])]);
                elseif ($use === 'sum' && $can) {
                    if ($n) { $r['act'] = 'out'; $r['asks'] = []; } else {
                        $was = $r['do']['id'] ? (int) ($counts[$r['do']['id']] ?? 0) : 0; $sum = array_sum($q);
                        $r['do']['count'] = $sum === $was ? null : [$was, $sum]; $r['facts'] = array_values(array_filter($r['facts'], fn ($f) => $f[0] !== 'Stock')); if ($sum !== $was) $r['facts'][] = ['Stock', $r['do']['id'] ? (string) $was : '', (string) $sum];
                        $r['fixed'][] = 'Rows '.implode(' and ', $lines).' added up, as you said'; $r['conv']['quantity'] = (string) $sum; if ($r['act'] !== 'new') $r['act'] = $r['facts'] ? 'change' : 'same';
                    }
                } elseif ((string) $y['line'] !== $use) { $r['act'] = 'out'; $r['asks'] = []; }
                unset($r);
            }
        }
        if ($noQty) $this->note('There is no quantity in '.($noQty < count($sheets) ? 'part of ' : '').'the file, so your stock counts stay as they are. New products start at 0.');
        if ($noCost) $this->note(self::many($noCost, 'row').' with a cost of £0: I left the cost alone.');
        if ($kept) $this->note(self::many($kept, 'row').' without a quantity: those counts stay as they are.');
        if ($noVat) $this->note('New products with no VAT rate in the file get the one most of your products have ('.($vat[''] / 100).'%'.($vat['buy'] !== $vat[''] && array_filter($groups, fn ($g) => $g['rows'][0]['serial'] ?? false) ? ', and '.($vat['buy'] / 100).'% for devices' : '').').');
        if ($left) $this->note(self::many(count($left), 'row').' had no product name or code, so I left '.(count($left) === 1 ? 'it' : 'them').' out: '.self::some($left).'.');
        if ($sheets && ($this->s['price_is'] ?? '') === 'cost') $this->note('Your selling prices stay as they are.');
    }

    private static function many(int $n, string $one): string
    {
        return number_format($n).' '.$one.($n === 1 ? '' : 's');
    }

    private static function some(array $lines): string
    {
        return (count($lines) === 1 ? 'row ' : 'rows ').implode(', ', array_slice($lines, 0, 8)).(count($lines) > 8 ? ' and more' : '');
    }

    private function plain(?int $pence): string
    {
        return $pence === null ? '' : number_format($pence / 100, 2, '.', '');
    }

    /** One cell can hold several, as in the supplier files. @return array{0: list<string>, 1: string, 2: string} */
    private function serials(string $raw): array
    {
        $out = []; $tidy = $bad = '';
        if (!Clean::blank($raw)) foreach (preg_split('/\s*[|,;\n]\s*/', $raw) as $x) if ($x !== '') { [$n, $t, $why] = Clean::imei($x); if ($n !== null) $out[] = $n; $tidy = $tidy ?: $t; $bad = $bad ?: $why; }
        return [$out, $tidy, $bad];
    }

    /** The name with the size, colour and grade that stand in columns of their own. */
    private function fullName(array $v): string
    {
        $name = $v['name'];
        if ($name === '') return '';
        $has = fn (string $x) => str_contains(' '.Words::norm($name).' ', ' '.Words::norm($x).' ');
        $brand = $v['brand'] ?? '';
        if ($brand !== '' && !$has($brand) && !preg_match('/^(iphone|ipad|macbook|airpods|galaxy|pixel|apple)\b/i', $name)) $name = "$brand $name";
        foreach (['variant', 'storage', 'colour', 'condition'] as $f) if (($x = $v[$f] ?? '') !== '') {
            if ($f === 'storage' && preg_match('/^\d+$/', $x)) $x .= 'GB';
            if (!$has($x) && !in_array(mb_strtolower($x), ['default title', 'default'], true)) $name .= " $x";
        }
        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    /** Two names that can't be one thing: no word in common, or another model number, size, Pro or Max. */
    private function differs(string $a, string $b): bool
    {
        [$x, $y] = [explode(' ', Words::norm($a)), explode(' ', Words::norm($b))];
        if (!array_intersect($x, $y)) return true;
        $size = '/^\d+(gb|tb|m|cm|mm|w|mah)$/'; $kinds = ['pro', 'max', 'plus', 'mini', 'ultra', 'lite', 'fe'];
        foreach ([fn ($t) => preg_match('/\d/', $t) && !preg_match($size, $t), fn ($t) => preg_match($size, $t)] as $is) if (($p = array_filter($x, $is)) && ($q = array_filter($y, $is)) && !array_intersect($p, $q)) return true;
        return $a !== '' && preg_match('/\d/', $a.$b) && (bool) array_merge(array_diff($p = array_intersect($x, $kinds), $q = array_intersect($y, $kinds)), array_diff($q, $p));
    }

    // ---------------------------------------------------------------- models

    /** The shop's model, or one from our list of devices. A name nobody knows is asked about: a spelling mistake must not become a new model. */
    private function model(array &$r, string $brand, string $said): ?array
    {
        $said = trim(preg_replace('/\s+/u', ' ', $said) ?? ''); $n = Words::norm("$brand $said"); $a = "model:$n";
        $answer = $this->answer($a);
        if ($answer !== '' && $answer !== '=new') $said = $answer;
        $m = $this->found["$brand|$said"] ??= (function () use ($brand, $said) {
            $this->models ??= RaAgentJobs::shopModels($this->shop);
            $m = RaAgentJobs::find($this->models, $said, $brand);
            if ($m['new'] && !$m['known']) { [$b, $rest] = $this->switch->device($brand, $said, ''); if ($b !== 'Other') $m = RaAgentJobs::find($this->models, $rest, $b); }
            return $m;
        })();
        if (!$m['new'] || $m['known']) return $m;
        if ($answer !== '=new') {
            $names = [];
            foreach ([array_map(fn ($x) => [$x['n'], $x['model']], $this->models), array_map(fn ($x, $k) => [$k, $x[2]], RaAgentJobs::ours(), array_keys(RaAgentJobs::ours()))] as $list) foreach ($list as [$k, $name]) if (abs(strlen($k) - strlen($n)) < 5) { similar_text($k, preg_replace('/^(apple|samsung|google) /', '', $n) ?? $n, $like); if ($like > 82) $names[$name] = max($names[$name] ?? 0, $like); }
            arsort($names);
            $this->ask($r, $a, '“'.mb_strimwidth($said, 0, 40, '…').'” is not a model I know. Which is it?', 'text', [...array_map(fn ($x) => [(string) $x, (string) $x], array_slice(array_keys($names), 0, 4)), ['=new', 'Add it as a new model']]);
            return null;
        }
        if ($m['brand'] === '' && ($m['brand'] = $this->answer("brand:$n")) === '') { $this->ask($r, "brand:$n", "Which brand is {$m['model']}?"); return null; }
        return $m;
    }

    private function named(string $said, array $m, array &$r): void
    {
        if (Identity::key($said) !== Identity::key($m['model']) && Identity::key($said) !== Identity::key($m['brand'].' '.$m['model'])) $r['fixed'][] = '“'.mb_strimwidth($said, 0, 40, '…')."” is {$m['model']}";
    }

    // ---------------------------------------------------------------- repair prices

    private function repairs(array $sheets): void
    {
        if (($this->s['price_is'] ?? '') === 'cost') { $this->note('These are what you pay, not what you charge, so I set no repair prices from them.'); return; }
        $seen = []; $prices = [];
        foreach ($sheets as $k) {
            $m = $this->s['maps'][$k]; $heads = $this->heads($k); $each = array_keys($m['cols'], 'price', true); $grid = count($each) > 1 && !in_array('repair', $m['cols'], true);
            $one = !$grid && !array_intersect(['repair', 'model_repair'], $m['cols']);
            $brand = $model = ''; $skipped = 0;
            foreach ($this->lines($k) as [$key, $no, $v, $cells]) {
                $full = array_values(array_filter($cells, 'strlen'));
                if (count($full) === 1) { // "Samsung", or "iPhone 13" above its own repairs
                    $try = $this->probe($brand, $full[0]);
                    if ($try && (!$try['new'] || $try['known'])) $model = $full[0]; elseif (($b = $this->switch->device('', $full[0], '')) && $b[0] !== 'Other') { $brand = $b[0]; $model = ''; }
                    continue;
                }
                $filled = false;
                if (($v['brand'] ?? '') !== '') { if ($v['brand'] !== $brand && ($v['model'] ?? '') === '') $model = ''; $brand = $v['brand']; }
                if (!Clean::blank($v['model'] ?? '')) $model = $v['model']; elseif (isset($v['model']) || $model !== '') $filled = true;
                $jobs = [];
                if ($grid) { foreach ($each as $i) $jobs[] = ["$key:$i", $heads[$i] ?? '', $this->answer("$key:$i:price") ?: ($cells[$i] ?? '')]; }
                elseif (in_array('model_repair', $m['cols'], true)) $jobs[] = [$key, null, $v['price'] ?? ''];
                else $jobs[] = [$key, $one ? (Words::kinds(Words::norm($heads[$each[0] ?? -1] ?? ''), true) ? $heads[$each[0]] : $this->s['sheets'][$k]['name']) : ($v['repair'] ?? ''), $v['price'] ?? ''];
                foreach ($jobs as [$rk, $repair, $raw]) {
                    if ($this->away($rk) || ($grid && Clean::blank($raw))) continue;
                    $r = $this->row($rk, $no, 'repairs', trim("$model ".($repair ?? $v['model_repair'] ?? '')));
                    if ($this->answer($rk) === '-') { $r['act'] = 'out'; $this->rows[] = $r; continue; }
                    $said = $model; $b = $brand;
                    if ($repair === null) { [$said, $repair] = $this->split($brand, $v['model_repair'] ?? '', $v['model'] ?? ''); if ($said === '') { $this->ask($r, "$rk:model_repair", 'Which model and which repair is “'.mb_strimwidth($v['model_repair'] ?? '', 0, 50, '…').'”? For example: iPhone 13 screen.'); $this->rows[] = $r; continue; } }
                    if ($said === '' && Clean::blank($repair)) { $skipped++; continue; }
                    if ($said === '') { $this->ask($r, "$rk:model", 'Which model is this for?'); $this->rows[] = $r; continue; }
                    $x = $this->model($r, $b, $said);
                    if ($x) $this->named($said, $x, $r);
                    if ($filled && $x) $r['fixed'][] = "Model taken from the rows above: {$x['model']}";
                    if (Clean::blank((string) $repair)) $this->ask($r, "$rk:repair", 'Which repair is this price for?');
                    [$pence, $tidy, $why] = Clean::money($raw);
                    if ($why) $this->ask($r, "$rk:price", ucfirst($why).'. What do you charge?', 'money');
                    elseif ($pence > RaAgentJobs::MOST) $this->ask($r, "$rk:price", Clean::pounds($pence).' looks too high. What do you charge?', 'money');
                    if ($tidy) $r['fixed'][] = 'Price '.$tidy;
                    $name = $x ? $this->repair($r, $rk, $x, (string) $repair) : (string) $repair;
                    $was = null;
                    if ($x) {
                        $r['label'] = "{$x['model']} $name";
                        if (!$x['new']) foreach ($prices[$x['id'].'|'.$x['brand'].'|'.$x['model']] ??= RaAgentJobs::repairs($this->shop, $x) as $y) if (Identity::key($y['repair']) === Identity::key($name)) $was = $y['pence'];
                    }
                    if ($pence !== null && $pence !== $was) $r['facts'][] = ['Price', $was ? Clean::pounds($was) : '', Clean::pounds($pence)];
                    if ($pence !== null && $was && ($pence >= 3 * $was || 3 * $pence <= $was)) $r['odd'] = 'A big change in price';
                    elseif ($pence !== null && ($pence < 500 || $pence > 80000)) $r['odd'] = 'An unusual price for a repair';
                    if ($x && $x['new']) $r['new_model'] = $x['model'];
                    // Typed in at the counter once, by name only: it joins the device list now, as with price_job.
                    if ($x && !$x['id'] && !$x['new']) $x = ['new' => true, 'kind' => ''] + $x;
                    $r['do'] = $x ? ['m' => ['id' => $x['id'], 'brand' => $x['brand'], 'model' => $x['model'], 'kind' => $x['kind'] ?: Sheet::type('', $x['model']), 'year' => $x['year'], 'new' => $x['new']], 'repair' => $name, 'pence' => $pence, 'was' => $was] : null;
                    $r['conv'] = ['brand' => $x['brand'] ?? $b, 'model' => $x['model'] ?? $said, 'repair' => $name, 'price' => $this->plain($pence)];
                    $r['act'] = $was === null ? 'new' : ($r['facts'] ? 'change' : 'same');
                    $i = count($this->rows); $this->rows[] = $r;
                    if ($x && $name !== '') $seen["{$x['brand']}|{$x['model']}|".Identity::key($name)][] = ['i' => $i, 'line' => $no, 'pence' => $pence];
                }
            }
            if ($skipped) $this->note(self::many($skipped, 'row').' had no model and no repair, so I left '.($skipped === 1 ? 'it' : 'them').' out.');
        }
        $this->twice($seen);
    }

    /** The same price on more than one row: once is enough when they agree, and the person's choice when they don't. */
    private function twice(array $seen): void
    {
        foreach ($seen as $g => $all) if (count($all) > 1) {
            $some = array_values(array_unique(array_filter(array_column($all, 'pence')))); $use = $this->answer("$g:one");
            $first = array_search($use, array_map(fn ($y) => (string) $y['pence'], $all), true);
            foreach ($all as $n => $y) {
                $r = &$this->rows[$y['i']];
                if (count($some) < 2) { if ($n && !$r['asks']) $r['act'] = 'out'; }
                elseif ($use === '') $this->ask($r, "$g:one", 'It has '.count($some).' prices in this file, on rows '.implode(', ', array_unique(array_column($all, 'line'))).'. Which one is right?', 'none', array_map(fn ($p) => [(string) $p, Clean::pounds($p)], array_slice($some, 0, 6)));
                elseif ($n !== $first) { $r['act'] = 'out'; $r['asks'] = []; }
                unset($r);
            }
        }
    }

    private function probe(string $brand, string $text): ?array
    {
        $this->models ??= RaAgentJobs::shopModels($this->shop);
        return mb_strlen($text) < 60 ? $this->found["$brand|$text"] ??= RaAgentJobs::find($this->models, $text, $brand) : null;
    }

    /** "iPhone 13 Pro LCD" => iPhone 13 Pro and LCD: the longest start that is a model we know. @return array{0: string, 1: string} */
    private function split(string $brand, string $text, string $model): array
    {
        if ($model !== '') return [$model, $text];
        $w = preg_split('/\s+[-–:]\s+|\s+/u', trim($text)) ?: [];
        for ($n = min(count($w) - 1, 8); $n > 0; $n--) if (($m = $this->probe($brand, $start = implode(' ', array_slice($w, 0, $n)))) && (!$m['new'] || $m['known'])) return [$start, implode(' ', array_slice($w, $n))];
        return ['', ''];
    }

    /** The shop's own name for the repair. "Screen" when the model has two kinds of screen repair is asked about. */
    private function repair(array &$r, string $key, array $m, string $said): string
    {
        $name = RaAgentJobs::repairName($this->shop, $said, $m, $this->kept); $kind = Words::kinds(Words::norm($said), true);
        $has = $m['new'] ? [] : ($this->kept['of'][$m['id'].'|'.$m['brand'].'|'.$m['model']] ?? []);
        $same = array_filter($has, fn ($x) => Identity::key($x) === Identity::key($name));
        $of = array_values(array_filter($has, fn ($x) => $kind && Words::kinds(Words::norm($x), true) === $kind));
        if (!$same && count($of) > 1 && preg_match('/^(lcds?|screens?|displays?|batter(y|ies)|cameras?|back ?glass)( (repair|replacement|screen))?$/i', trim($said)) && $this->answer("$key:repair") === '') $this->ask($r, "$key:repair", 'You have '.count($of).' of these for this model. Which one is it?', 'none', array_map(fn ($x) => [$x, $x], array_slice($of, 0, 6)));
        if ($name !== '' && Identity::key($name) !== Identity::key($said)) $r['fixed'][] = '“'.mb_strimwidth(trim($said), 0, 40, '…')."” is your “{$name}”";
        return $name;
    }

    // ---------------------------------------------------------------- trade-in prices

    private function trade(array $sheets): void
    {
        $rate = app(RaRetailRateSheet::class); $grades = app(RaTradeConditions::class); $seen = [];
        foreach ($sheets as $k) {
            $m = $this->s['maps'][$k]; $heads = $this->heads($k); $each = array_keys($m['cols'], 'offer', true); $grid = count($each) > 1 && !in_array('condition', $m['cols'], true); $brand = $model = '';
            foreach ($this->lines($k) as [$key, $no, $v, $cells]) {
                if (count(array_filter($cells, 'strlen')) < 2) continue;
                if (($v['brand'] ?? '') !== '') $brand = $v['brand'];
                $filled = Clean::blank($v['model'] ?? ''); if (!$filled) $model = $v['model'];
                $jobs = $grid ? array_map(fn ($i) => ["$key:$i", $heads[$i] ?? '', $this->answer("$key:$i:offer") ?: ($cells[$i] ?? '')], $each) : [[$key, $v['condition'] ?? '', $v['offer'] ?? '']];
                foreach ($jobs as [$rk, $grade, $raw]) {
                    if ($this->away($rk) || $model === '' || ($grid && Clean::blank($raw))) continue;
                    $r = $this->row($rk, $no, 'trade', trim("$model ".($v['storage'] ?? '')." $grade"));
                    if ($this->answer($rk) === '-') { $r['act'] = 'out'; $this->rows[] = $r; continue; }
                    $x = $this->model($r, $brand, $model);
                    if ($x) { $this->named($model, $x, $r); if ($filled) $r['fixed'][] = "Model taken from the rows above: {$x['model']}"; }
                    if ($x && !$x['id']) { $this->ask($r, "add:{$x['brand']}|{$x['model']}", "{$x['model']} is not in your list of models yet. Add it first, for example with a repair price.", 'none', []); }
                    [$pence, $tidy, $why] = Clean::money($raw);
                    if ($why) $this->ask($r, "$rk:offer", ucfirst($why).'. What do you pay for it?', 'money');
                    if ($tidy) $r['fixed'][] = 'Price '.$tidy;
                    $gb = null;
                    if (!Clean::blank($v['storage'] ?? '') && ($gb = Clean::size($v['storage'])) === null) $this->ask($r, "$rk:storage", '“'.mb_strimwidth($v['storage'], 0, 20, '…').'” is not a size. How many GB?');
                    $row = $x ? array_filter(['model_id' => (string) $x['id'], 'condition' => trim($grade), 'offer' => $this->plain($pence), 'storage_gb' => $gb === null ? '' : (string) $gb, 'colour' => $v['colour'] ?? ''], 'strlen') : [];
                    if ($x && $x['id'] && !$r['asks']) {
                        $has = $this->kept['grades'][$x['id']] ??= array_column($grades->applicable($this->shop, (int) $x['id']), 'name');
                        if (!in_array(Identity::key($grade), array_map([Identity::class, 'key'], $has), true)) $this->ask($r, "$rk:condition", ($grade === '' ? 'There is no condition' : "“{$grade}” is not one of your conditions").'. Which one is it?', 'none', array_map(fn ($c) => [$c, $c], array_slice($has, 0, 8)));
                        else try {
                            $p = $rate->preview('trade', $this->shop, $row);
                            $old = $grades->existingOffer($this->shop, (int) $x['id'], (int) $grades->resolveName($this->shop, (int) $x['id'], trim($grade))['id'], ['storage_gb' => $gb, 'memory_gb' => null, 'colour' => ($v['colour'] ?? '') ?: null]);
                            $r['act'] = ['create' => 'new', 'update' => 'change'][$p['action']] ?? 'same';
                            if ($r['act'] !== 'same') $r['facts'][] = ['We pay', $old ? Clean::pounds((int) $old->offer_pence) : '', Clean::pounds($pence)];
                            if ($old && $old->offer_pence && ($pence >= 3 * $old->offer_pence || 3 * $pence <= $old->offer_pence)) $r['odd'] = 'A big change in price';
                            $r['do'] = ['row' => $row, 'print' => $p['fingerprint']];
                            $seen['trade|'.$p['key']][] = ['i' => count($this->rows), 'line' => $no, 'pence' => $pence];
                        } catch (ValidationException $e) {
                            $this->ask($r, "$rk:other", (string) collect($e->errors())->flatten()->first(), 'none', []);
                        }
                    }
                    $r['conv'] = ['brand' => $x['brand'] ?? $brand, 'model' => $x['model'] ?? $model, 'storage' => $gb ? $gb.'GB' : '', 'colour' => $v['colour'] ?? '', 'condition' => $grade, 'offer' => $this->plain($pence)];
                    $this->rows[] = $r;
                }
            }
        }
        $this->twice($seen);
    }

    // ---------------------------------------------------------------- customers, repair jobs and past invoices: the switch import's own code

    private function record(string $kind, int $k): void
    {
        $m = $this->s['maps'][$k]; $heads = $this->heads($k); $map = array_flip($m['cols']); $nos = $rows = []; $made = 0;
        $wide = max(count($heads), ...array_map(fn ($l) => count($l[1]), $this->s['sheets'][$k]['lines']));
        foreach ($this->lines($k) as [, $no, , $cells]) { $nos[] = $no; $rows[] = array_pad($cells, $wide + 1, ''); }
        // A plain list of customers seldom has numbers. The same person gets the same one next time, so nobody is added twice.
        if ($kind === 'customers') {
            $at = $map['source_id'] ??= $wide; $by = array_intersect_key($map, array_flip(['email', 'mobile', 'phone', 'name', 'first_name', 'last_name', 'company']));
            foreach ($rows as &$x) if (Clean::blank((string) $x[$at]) && ++$made) $x[$at] = 'file-'.substr(hash('sha256', mb_strtolower(implode('|', array_map(fn ($i) => preg_replace('/\s+/u', '', $x[$i]), $by)))), 0, 16);
            unset($x);
        }
        $import = (object) ['id' => 0, 'ra_shop_id' => $this->shop, 'ra_branch_id' => in_array($kind, RaSwitchImport::BRANCH_KINDS, true) ? $this->branch() : null, 'kind' => $kind, 'source_system' => 'other', 'headings' => json_encode($heads), 'rows' => json_encode($rows, JSON_INVALID_UTF8_SUBSTITUTE), 'mapping' => json_encode($map), 'status_map' => null, 'updated_at' => null];
        $plan = $this->switch->plan($import);
        $where = fn (array $i) => ['line' => $nos[$i['line'] - 2] ?? $i['line'], 'reason' => preg_replace_callback('/\brow (\d+)/', fn ($x) => 'row '.($nos[$x[1] - 2] ?? $x[1]), $i['reason'])];
        if ($made) $this->note('Customers with no ID in the file get one from us. Adding the same file again won\'t double them.');
        if ($kind === 'tickets') foreach (array_slice($this->switch->statusMap($import), 0, 8) as $was => $to) if ($was !== '' && mb_strtolower((string) $was) !== mb_strtolower(RaSwitchImport::STATES[$to])) $this->note("Status “{$was}” goes in as {$this->state($to)}.");
        $this->records[] = ['sheet' => $k, 'kind' => $kind, 'new' => $plan['counts']['new'] + $plan['counts']['matched'], 'same' => $plan['counts']['already'], 'issues' => array_map($where, $plan['issues']), 'fixed' => array_map($where, $plan['warnings']),
            'import' => $import, 'hash' => hash('sha256', json_encode($plan['rows'], JSON_INVALID_UTF8_SUBSTITUTE)), 'lines' => $nos, 'conv' => array_map(fn ($x) => array_map(fn ($i) => $x[$i] ?? '', $map), $rows)];
    }

    private function state(string $s): string
    {
        return RaSwitchImport::STATES[$s];
    }

    // ---------------------------------------------------------------- loading

    /** What the person sees of a row. A batch only saves rows that still read as they did at the tap. */
    public static function seen(array $r): string
    {
        return substr(hash('sha256', json_encode([$r['label'], $r['facts']], JSON_INVALID_UTF8_SUBSTITUTE)), 0, 12);
    }

    /** The next rows to save: about $most, with every row of one product together, because the first of them adds it. */
    public static function next(array $plan, array $seen, int $most): array
    {
        $all = array_filter($plan['rows'], fn ($r) => in_array($r['act'], ['new', 'change'], true) && ($seen[$r['k']] ?? '') === self::seen($r));
        $out = []; $by = [];
        foreach ($all as $r) $by[$r['s'] === 'stock' ? $r['do']['group'] : $r['k']][] = $r;
        foreach ($by as $some) { if ($out && count($out) + count($some) > $most) break; array_push($out, ...$some); }
        return $out;
    }

    /**
     * Saves these rows, from a plan that was made in this same transaction. Records go in with the last of them.
     * @return array{done: list<string>, n: array<string, int>, batch: ?string}
     */
    public static function load(User $u, array $plan, array $go, bool $records, ?string $batch): array
    {
        $shop = (int) $u->ra_shop_id; $me = (int) $u->id;
        $n = ['products' => 0, 'added' => 0, 'counts' => 0, 'devices' => 0, 'repairs' => 0, 'models' => 0, 'trade' => 0]; $made = $models = $was = $receipt = [];
        foreach ($go as $r) try {
            $d = $r['do'];
            if ($r['s'] === 'repairs') {
                $i = $d['m'];
                if ($i['new']) { $n['models'] += isset($models[$i['brand'].'|'.$i['model']]) ? 0 : 1; $i['id'] = $models[$i['brand'].'|'.$i['model']] ??= RaAgentJobs::addModel($shop, $me, $i); }
                RaAgentJobs::savePrice($shop, $me, ['repair' => $d['repair'], 'pence' => $d['pence']] + $i);
                $was[] = ['repair', $i['id'], $d['repair'], $d['was'], $d['pence']]; $n['repairs']++;
                continue;
            }
            if ($r['s'] === 'trade') { app(RaRetailRateSheet::class)->write('trade', $shop, $d['row'], $d['print']); $was[] = ['trade', $d['row'], $r['facts']]; $n['trade']++; continue; }
            $id = $d['id'] ?? $made[$d['group']] ?? null;
            if (!$id) { $id = $made[$d['group']] = self::addProduct($shop, $d); $n['added']++; }
            elseif ($d['id'] && ($set = array_filter(['price_pence' => $d['price'], 'cost_pence' => $d['cost']], fn ($x) => $x !== null))) {
                DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->update($set + ['updated_at' => now()]);
                $was[] = ['product', $id, $d['was_price'], $d['price'], $d['was_cost'], $d['cost']]; $n['products']++;
            }
            $line = ['sku' => $d['sku'], 'source_date' => '', 'line' => $r['line'], 'product_id' => $id];
            foreach ($d['units'] as [$imei, $change]) {
                RaStockCount::adjust($shop, $plan['branch'], $me, ['product_id' => $id, 'change' => $change, 'serial' => $imei, 'reason' => $change > 0 ? 'opening_stock' : 'correction']);
                if ($change > 0 && $d['paid'] !== null && Schema::hasTable('ra_unit_details')) DB::table('ra_unit_details')->updateOrInsert(['ra_serial_unit_id' => (int) DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $imei)->value('id')], ['ra_shop_id' => $shop, 'purchase_pence' => $d['paid'], 'created_at' => now(), 'updated_at' => now()]);
                $receipt[] = $line + ['quantity' => $change > 0 ? 1 : 0, 'serial' => $imei, 'current' => $change > 0 ? 0 : 1]; $n['devices']++;
            }
            if ($d['count']) {
                [$from, $to] = $d['count'];
                RaStockCount::adjust($shop, $plan['branch'], $me, ['product_id' => $id, 'change' => $to - $from, 'reason' => $d['id'] ? 'correction' : 'opening_stock', 'expected_quantity' => $from]);
                $receipt[] = $line + ['quantity' => $to, 'serial' => '', 'current' => $from]; $n['counts']++;
            }
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['file' => "Row {$r['line']} ({$r['label']}) could not go in: ".collect($e->errors())->flatten()->first().' Leave that row out or correct it in the file, then load again.']);
        }
        if ($receipt) {
            $old = $batch ? DB::table('ra_stock_file_batches')->where('id', $batch)->where('ra_shop_id', $shop)->lockForUpdate()->value('rows') : null;
            if ($old !== null) DB::table('ra_stock_file_batches')->where('id', $batch)->update(['rows' => json_encode([...json_decode($old, true), ...$receipt], JSON_THROW_ON_ERROR)]);
            else DB::table('ra_stock_file_batches')->insert(['id' => $batch = (string) \Illuminate\Support\Str::uuid(), 'ra_shop_id' => $shop, 'ra_branch_id' => $plan['branch'], 'actor_id' => $me, 'rows' => json_encode($receipt, JSON_THROW_ON_ERROR), 'created_at' => now()]);
        }
        // What each price was before, so it can be put back.
        if ($was) DB::table('ra_audit_logs')->insert(['actor_id' => $me, 'ra_shop_id' => $shop, 'action' => 'agent.file_prices', 'details' => json_encode(['was_and_now' => $was]), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($records ? $plan['records'] : [] as $x) if ($x['new']) {
            $id = DB::table('ra_switch_imports')->insertGetId(['ra_shop_id' => $shop, 'user_id' => $me, 'ra_branch_id' => $x['import']->ra_branch_id, 'kind' => $x['kind'], 'source_system' => 'other', 'file_name' => 'Repair Agent chat', 'headings' => $x['import']->headings, 'rows' => $x['import']->rows, 'dropped_columns' => '[]', 'mapping' => $x['import']->mapping, 'created_at' => now(), 'updated_at' => now()]);
            $svc = app(RaSwitchImport::class);
            foreach ($svc->apply($id, $shop, $me, $svc->version(DB::table('ra_switch_imports')->where('id', $id)->first())) as $k => $c) if (isset(self::SAID[$k]) && is_int($c)) $n[$k] = ($n[$k] ?? 0) + $c;
        }
        // Rows settled as "not this one" stay settled, or the next look would bring them back.
        return ['done' => array_values(array_column([...$go, ...array_filter($plan['rows'], fn ($r) => $r['act'] === 'out')], 'k')), 'n' => array_filter($n), 'batch' => $batch];
    }

    private const SAID = ['added' => ['product added', 'products added'], 'products' => ['product price changed', 'product prices changed'], 'counts' => ['stock count set', 'stock counts set'], 'devices' => ['device put in or taken off', 'devices put in or taken off'], 'repairs' => ['repair price set', 'repair prices set'], 'models' => ['new model', 'new models'],
        'trade' => ['trade-in price set', 'trade-in prices set'], 'customers' => ['customer brought in', 'customers brought in'], 'matched' => ['customer matched to one you had', 'customers matched to ones you had'], 'tickets' => ['repair job brought in', 'repair jobs brought in'], 'invoices' => ['past invoice brought in', 'past invoices brought in']];

    /** @return list<string> "12 repair prices set" and so on */
    public static function said(array $n): array
    {
        $out = [];
        foreach (self::SAID as $k => $words) if (!empty($n[$k])) $out[] = number_format($n[$k]).' '.$words[$n[$k] === 1 ? 0 : 1];
        return $out;
    }

    /** Not on the website until the shop puts it there, as with every other upload. */
    private static function addProduct(int $shop, array $d): int
    {
        $x = $d['new'];
        if (DB::table('ra_products')->where('ra_shop_id', $shop)->whereRaw('LOWER(sku) = ?', [mb_strtolower($x['sku'])])->exists()) throw ValidationException::withMessages(['file' => "The SKU {$x['sku']} was added to your POS a moment ago. Look at the list again."]);
        $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => $x['name'], 'sku' => $x['sku'], 'category' => $x['category'], 'barcode' => $x['barcode'], 'price_pence' => $d['price'], 'cost_pence' => $d['cost'] ?? 0, 'vat_bps' => $x['vat'], 'serialized' => $x['serial'] ? 1 : 0, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
        if ($x['serial']) {
            $m = $x['bare'] !== '' ? RaAgentJobs::find(RaAgentJobs::shopModels($shop), $x['bare'], $x['brand']) : null;
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'buy', 'category_id' => null, 'device_id' => ($m['id'] ?? 0) ?: null, 'brand' => mb_substr($m['brand'] ?? $x['brand'], 0, 100) ?: null, 'condition' => mb_substr($x['condition'], 0, 80) ?: null, 'colour' => mb_substr($x['colour'], 0, 80) ?: null, 'storage_gb' => $x['gb'] && $x['gb'] <= 65535 ? $x['gb'] : null, 'created_at' => now(), 'updated_at' => now()]);
        }
        return $id;
    }
}
