<?php

namespace App\Services\Connector;

use App\Models\User;
use App\Services\AgentChat\RaAgentJobs;
use App\Services\Staff\RaStaffRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Names for cards, and the one save that is not a page's own button: repair prices, which go through the POS's own price code (as Eva's typed jobs do). */
final class Jobs
{
    private const NAMES = ['customer' => 'ra_customers', 'customers' => 'ra_customers', 'product' => 'ra_products', 'products' => 'ra_products', 'branch' => 'ra_branches', 'branches' => 'ra_branches', 'staff' => 'users', 'user' => 'users', 'assigned_to' => 'users',
        'service' => 'ra_repair_services', 'repair' => 'ra_repairs', 'repairs' => 'ra_repairs', 'device' => 'ra_catalog_devices',
        'sale' => 'ra_sales', 'sales' => 'ra_sales', 'sale_line' => 'ra_sale_lines'];

    /** Plain words for the saves people meet most. The first that fits. */
    private const TITLES = ['POST /pos/checkout' => 'Finish a sale and record the payment', 'POST /pos/returns' => 'Record a return', 'POST /pos/returns/\d+/approve' => 'Approve a return', 'POST /pos/returns/\d+/reject' => 'Reject a return',
        'POST /pos/returns/\d+/refund-request' => 'Ask for a refund', 'POST /pos/refunds/\d+/complete' => 'Record a refund as paid', 'POST /pos/refunds/\d+/cancel' => 'Cancel a refund', 'POST /pos/expenses' => 'Record an expense',
        'POST /pos/repairs/fast/new' => 'Book a repair', 'DELETE /pos/customers/\d+' => 'Delete a customer', 'PATCH /pos/customers/\d+' => 'Change a customer', 'POST /pos/customers' => 'Add a customer', 'DELETE /pos/products/\d+' => 'Delete a product'];

    /** "Delete: customers no. 12", made from the address, so it can't be dressed up. */
    public static function title(string $method, string $address): string
    {
        foreach (self::TITLES as $p => $say) if (preg_match('~^'.$p.'$~D', $method.' '.explode('?', $address)[0])) return $say;
        $say = [];
        foreach (array_slice(explode('/', trim(explode('?', $address)[0], '/')), 1) as $s) $say[] = preg_match('/^\d+$/', $s) ? 'no. '.$s : str_replace(['-', '_'], ' ', $s);
        return match ($method) { 'DELETE' => 'Delete', 'PATCH', 'PUT' => 'Change', default => 'Save' }.': '.mb_substr(implode(', ', $say), 0, 160);
    }

    /** What the numbers in an address and in the boxes stand for, for the person's own card. Only this shop's. */
    public static function about(User $u, string $address): string
    {
        $parts = explode('/', trim(explode('?', $address)[0], '/')); $out = [];
        foreach ($parts as $i => $s) if ($i && preg_match('/^\d{1,18}$/', $s) && $n = self::named($u, $parts[$i - 1], (int) $s)) $out[] = $n;
        return implode(', ', $out);
    }

    public static function named(User $u, string $what, int $id): ?string
    {
        $t = self::NAMES[preg_replace('/^(ra_)?(.*?)(_id)?$/', '$2', $what)] ?? self::NAMES[$what] ?? null;
        if (!$t || $id < 1) return null;
        try {
            $r = $t === 'ra_sale_lines' ? DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->where('l.id', $id)->where('s.ra_shop_id', $u->ra_shop_id)->whereIn('s.ra_branch_id', \App\Support\RaActiveBranch::allowed($u)->pluck('id'))->first(['l.*'])
                : DB::table($t)->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)
                    ->when($t === 'ra_sales', fn ($q) => $q->whereIn('ra_branch_id', \App\Support\RaActiveBranch::allowed($u)->pluck('id')))->first();
            return !$r ? null : (trim(match ($t) {
                'ra_repair_services' => "$r->device_brand $r->device_model, $r->repair_name",
                'ra_repairs' => "#$r->id $r->device_brand $r->device_model",
                'ra_sales' => 'the sale of '.\Illuminate\Support\Carbon::parse($r->created_at)->format('j M Y').', '.self::pounds((int) $r->total_pence),
                'ra_sale_lines' => $r->product_name.', '.self::pounds((int) $r->line_pence),
                'ra_products' => $r->name.', '.self::pounds((int) $r->price_pence),
                'ra_catalog_devices' => (string) ($r->model ?? $r->name ?? ''),
                default => (string) $r->name,
            }) ?: null);
        } catch (\Throwable) {
            return null; // a name is only a help: without one the card shows the number
        }
    }

    /** One line for each box a direct job sends. $rules: the save's own checks, which say what is a tick box. */
    public static function lines(User $u, array $fields, array $rules = [], string $in = ''): array
    {
        $out = [];
        foreach ($fields as $k => $v) {
            $n = $in === '' ? (string) $k : "$in, $k";
            if (is_array($v)) { array_push($out, ...self::lines($u, $v, $rules, $n)); continue; }
            if (is_string($k) && Requests::once($k) && \Illuminate\Support\Str::isUuid((string) $v)) continue;
            $name = is_string($k) && preg_match('/^\d{1,18}$/', (string) $v) ? self::named($u, $k, (int) $v) : null;
            $tick = is_bool($v) || (in_array((string) $v, ['0', '1'], true) && preg_match('/\b(boolean|accepted)\b/', $rules[preg_replace(['/, /', '/\b\d+\b/'], ['.', '*'], $n)] ?? ''));
            $out[] = ['label' => preg_replace('/ id$/', '', str_replace('_', ' ', preg_replace_callback('/\b\d+\b/', fn ($m) => (string) ($m[0] + 1), $n))), 'was' => '', 'now' => $tick ? ($v ? 'yes' : 'no') : (string) $v] + ($name ? ['name' => $name] : []);
        }
        return $out;
    }

    // ---- repair prices ----------------------------------------------------------------------------------------

    /** The shop's own rules for who may change prices, and the owner's named roles. */
    public static function prices(User $u): bool
    {
        return RaAgentJobs::manages($u) && !RaStaffRoles::blocks($u, '/pos/repair-prices') && !RaStaffRoles::blocks($u, '/pos/prices/repairs');
    }

    public static function pence(mixed $raw): ?int
    {
        $s = trim(str_replace(['£', ',', ' '], '', (string) $raw));
        return preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $s) && ($p = (int) round((float) $s * 100)) <= RaAgentJobs::MOST ? $p : null;
    }

    /** @param list<array> $rows model, brand, repair, price, add_model */
    public static function repairPrices(User $u, array $rows): array
    {
        if (!self::prices($u)) return ['refused' => 'Only the shop owner or a manager can change repair prices.'];
        $shop = (int) $u->ra_shop_id; $models = RaAgentJobs::shopModels($shop); $items = $lines = $wrong = [];
        foreach (array_slice($rows, 0, 30) as $r) {
            $m = RaAgentJobs::find($models, trim((string) ($r['model'] ?? '')), trim((string) ($r['brand'] ?? '')));
            $p = self::pence($r['price'] ?? null);
            if (trim((string) ($r['model'] ?? '')) === '' || trim((string) ($r['repair'] ?? '')) === '') { $wrong[] = 'Each price needs a model and a repair.'; continue; }
            if ($p === null) { $wrong[] = 'The price of '.$r['model'].' must be a plain amount, such as 89.99.'; continue; }
            if ($m['new'] && empty($r['add_model'])) { $wrong[] = $r['model'].' is not in this shop\'s list.'.($m['like'] ? ' Like it: '.implode(', ', $m['like']).'.' : '').' If the person wants it added, send add_model true'.($m['brand'] === '' ? ' and its brand.' : '.'); continue; }
            if ($m['new'] && $m['brand'] === '') { $wrong[] = 'Which brand is '.$r['model'].'?'; continue; }
            if (!$m['new'] && !$m['id']) { $wrong[] = $m['model'].' was typed in by name and is not in the device list yet. Add it with add_model true.'; if (empty($r['add_model'])) continue; array_pop($wrong); $m['new'] = true; $m['kind'] = 'phone'; $m['year'] = null; }
            $repair = RaAgentJobs::repairName($shop, (string) $r['repair'], $m);
            $was = $m['new'] ? null : (collect(RaAgentJobs::repairs($shop, $m))->firstWhere('repair', $repair)['pence'] ?? null);
            $items[] = ['id' => $m['id'], 'brand' => $m['brand'], 'model' => $m['model'], 'kind' => $m['kind'], 'year' => $m['year'], 'new' => $m['new'], 'repair' => $repair, 'pence' => $p, 'was' => $was];
            $lines[] = ['label' => trim($m['brand'].' '.$m['model']).', '.$repair.($m['new'] ? ' (adds this model to the shop)' : ''), 'was' => $was ? self::pounds($was) : 'no price', 'now' => self::pounds($p), 'open' => true];
        }
        if ($wrong) return ['refused' => implode(' ', array_unique($wrong))];
        if (!$items) return ['refused' => 'Say which model, which repair and what price.'];
        $one = count($items) === 1 && !$items[0]['new'];
        return ['method' => 'POST', 'address' => $one ? '/pos/grids/repairs/cell' : '/pos/grids/repairs/fill', 'fields' => ['prices' => $items], 'title' => count($items) === 1 ? 'Change a repair price' : 'Change '.count($items).' repair prices', 'lines' => $lines, 'do' => 'repair_prices'];
    }

    public static function pounds(int $pence): string
    {
        return '£'.number_format($pence / 100, 2);
    }

    /** Saves them, all or none, only while the old prices are still what the person was told. Same answer as Runner::run(). */
    public static function run(User $u, array $d): array
    {
        $say = fn (int $s, array $says, array $wrong = []) => ['status' => $s, 'html' => null, 'json' => null, 'file' => false, 'away' => false, 'to' => null, 'says' => $says, 'wrong' => $wrong];
        if ($d['do'] !== 'repair_prices' || !self::prices($u)) return $say(403, [], ['Only the shop owner or a manager can change repair prices.']);
        try {
            DB::transaction(function () use ($u, $d) {
                $shop = (int) $u->ra_shop_id; $models = RaAgentJobs::shopModels($shop); $added = [];
                foreach ($d['fields']['prices'] as $i) {
                    $key = $i['brand'].'|'.$i['model'];
                    if ($i['new']) {
                        $there = RaAgentJobs::find($models, $i['model'], $i['brand']);
                        $i['id'] = $added[$key] ??= $there['new'] || !$there['id'] ? RaAgentJobs::addModel($shop, (int) $u->id, $i) : $there['id'];
                    } else {
                        if (!DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $i['id'])->exists()) throw ValidationException::withMessages(['model' => $i['model'].' is no longer in this shop.']);
                        $now = collect(RaAgentJobs::repairs($shop, $i))->firstWhere('repair', $i['repair'])['pence'] ?? null;
                        if ($now !== $i['was']) throw ValidationException::withMessages(['price' => 'That price was changed by someone else in the meantime. Nothing was saved. Prepare it again.']);
                    }
                    RaAgentJobs::savePrice($shop, (int) $u->id, $i);
                }
            });
        } catch (ValidationException $e) {
            return $say(422, [], $e->validator->errors()->all());
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $say($e->getStatusCode(), [], [$e->getMessage() ?: 'The POS did not accept it.']);
        } catch (\Throwable $e) {
            report($e);
            return $say(500, [], ['The POS had a problem with that. Nothing was saved.']);
        }
        return $say(200, ['Saved.']);
    }
}
