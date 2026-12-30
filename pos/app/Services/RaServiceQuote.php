<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * S4: per-workflow service methods, named charges, distance bands and postcode tariffs.
 * Resolution for collection / on-site: most specific postcode tariff (sector > district > area), else the distance
 * band containing the miles, else not serviceable. The fee is snapshotted onto the booking so later price changes
 * never alter an existing booking.
 */
class RaServiceQuote
{
    public const WORKFLOWS = ['sell' => 'Sell to us', 'buy' => 'Buy', 'repair' => 'Repair', 'accessories' => 'Accessories', 'gift' => 'Gift cards'];
    public const METHODS = ['in_store' => 'In store', 'postal' => 'By post', 'collection' => 'Collection', 'on_site' => 'At your address'];
    /** Which methods make sense for each workflow. */
    public const ALLOWED = [
        'sell' => ['in_store', 'postal', 'collection'], 'buy' => ['in_store', 'postal', 'collection'],
        'repair' => ['in_store', 'postal', 'collection', 'on_site'], 'accessories' => ['in_store', 'postal'], 'gift' => ['in_store', 'postal'],
    ];
    public const CHARGES = [
        'in_store_repair' => 'In-store repair', 'postal_repair' => 'Postal repair', 'collection_repair' => 'Collection repair',
        'on_site_repair' => 'Repair at your address', 'sell_by_post' => 'Sell by post', 'sell_collection' => 'Sell by collection',
        'buy_by_post' => 'Buy by post', 'buy_collection' => 'Buy by collection', 'accessory_postage' => 'Accessory postage',
        'postal_return' => 'Return postage (postal repairs)',
    ];
    /** Q19: flat fees a branch may price differently from the shop. */
    public const BRANCH_CHARGES = ['collection_repair', 'on_site_repair', 'postal_repair', 'postal_return'];
    public const RETURN_PAYERS = ['customer' => 'Customer pays return postage', 'shop' => 'Shop pays return postage'];
    public const BOOKING_TYPES = ['collect_my_device' => 'Collect my device', 'fix_at_my_address' => 'Fix at my address'];
    public const MAX_BAND_MILES = 500;

    public static function chargeKey(string $workflow, string $method): ?string
    {
        return [
            'repair' => ['in_store' => 'in_store_repair', 'postal' => 'postal_repair', 'collection' => 'collection_repair', 'on_site' => 'on_site_repair'],
            'sell' => ['postal' => 'sell_by_post', 'collection' => 'sell_collection'],
            'buy' => ['postal' => 'buy_by_post', 'collection' => 'buy_collection'],
            'accessories' => ['postal' => 'accessory_postage'],
        ][$workflow][$method] ?? null;
    }

    public static function bookingType(string $method): ?string
    {
        return ['collection' => 'collect_my_device', 'on_site' => 'fix_at_my_address'][$method] ?? null;
    }

    public static function pence($value, string $field): int
    {
        $v = trim((string) $value);
        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $v)) throw ValidationException::withMessages([$field => 'Enter an amount in pounds, e.g. 12.50.']);
        return (int) round(((float) $v) * 100);
    }

    // ---------- settings ----------

    public function methods(int $shopId): array
    {
        $rows = DB::table('ra_workflow_service_methods')->where('ra_shop_id', $shopId)->get()->keyBy(fn ($r) => $r->workflow.'.'.$r->method);
        $out = [];
        foreach (self::ALLOWED as $w => $ms) foreach ($ms as $m) {
            $r = $rows["$w.$m"] ?? null;
            // Never saved: customers can already come to the shop, so In store starts ticked and is not lost by the first save.
            $out[$w][$m] = ['enabled' => (bool) ($r->enabled ?? ($rows->isEmpty() && $m === 'in_store')), 'charge_enabled' => (bool) ($r->charge_enabled ?? true)];
        }
        return $out;
    }

    public function saveMethods(int $shopId, array $in, ?int $actor = null): void
    {
        DB::transaction(function () use ($shopId, $in, $actor) {
            foreach (self::ALLOWED as $w => $ms) foreach ($ms as $m) {
                DB::table('ra_workflow_service_methods')->updateOrInsert(['ra_shop_id' => $shopId, 'workflow' => $w, 'method' => $m], [
                    'enabled' => !empty($in[$w][$m]['enabled']),
                    'charge_enabled' => !array_key_exists('charge_enabled', $in[$w][$m] ?? []) || !empty($in[$w][$m]['charge_enabled']),
                    'updated_at' => now(), 'created_at' => now()]);
            }
            $this->audit($actor, $shopId, 'website.service_methods_saved', []);
        });
    }

    public function charges(int $shopId): array
    {
        $rows = DB::table('ra_service_charges')->where('ra_shop_id', $shopId)->get()->keyBy('charge_key');
        return collect(self::CHARGES)->map(fn ($label, $k) => [
            'key' => $k, 'label' => $rows[$k]->label ?? $label, 'price_pence' => (int) ($rows[$k]->price_pence ?? 0), 'active' => (bool) ($rows[$k]->active ?? false),
        ])->values()->all();
    }

    public function saveCharges(int $shopId, array $in, ?int $actor = null): void
    {
        $rows = [];
        foreach (self::CHARGES as $k => $default) {
            if (!isset($in[$k])) continue;
            $label = trim((string) ($in[$k]['label'] ?? '')) ?: $default;
            if (mb_strlen($label) > 120) throw ValidationException::withMessages(["charges.$k.label" => 'Label is too long.']);
            $rows[$k] = ['label' => $label, 'price_pence' => self::pence($in[$k]['price'] ?? '0', "charges.$k.price"), 'active' => !empty($in[$k]['active'])];
        }
        DB::transaction(function () use ($shopId, $rows, $actor) {
            foreach ($rows as $k => $r) DB::table('ra_service_charges')->updateOrInsert(['ra_shop_id' => $shopId, 'charge_key' => $k], $r + ['updated_at' => now(), 'created_at' => now()]);
            $this->audit($actor, $shopId, 'website.service_charges_saved', ['keys' => array_keys($rows)]);
        });
    }

    // ---------- Q19 branch fees and postal return ----------

    private static function branchTable(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('ra_branch_service_charges');
    }

    /** [branch_id => [charge_key => price_pence]] for the shop's branches. */
    public function branchCharges(int $shopId): array
    {
        if (!self::branchTable()) return [];
        $out = [];
        foreach (DB::table('ra_branch_service_charges')->where('ra_shop_id', $shopId)->get() as $r) $out[(int) $r->ra_branch_id][$r->charge_key] = (int) $r->price_pence;
        return $out;
    }

    /** $in: [branch_id => [charge_key => price string]]; a blank price means "use the shop price". */
    public function saveBranchCharges(int $shopId, array $in, ?int $actor = null): void
    {
        if (!self::branchTable()) return;
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shopId)->whereNull('deleted_at')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $rows = [];
        foreach ($in as $branchId => $charges) {
            if (!is_array($charges)) continue;
            if (!in_array((int) $branchId, $branches, true)) throw ValidationException::withMessages(['branch_charges' => 'Unknown branch.']);
            foreach ($charges as $key => $price) {
                if (!in_array($key, self::BRANCH_CHARGES, true)) throw ValidationException::withMessages(['branch_charges' => 'Unknown charge.']);
                if (trim((string) $price) === '') continue;
                $rows[] = ['ra_branch_id' => (int) $branchId, 'charge_key' => $key, 'price_pence' => self::pence($price, "branch_charges.$branchId.$key")];
            }
        }
        DB::transaction(function () use ($shopId, $in, $rows, $actor, $branches) {
            $touched = array_values(array_intersect(array_map('intval', array_keys($in)), $branches));
            DB::table('ra_branch_service_charges')->where('ra_shop_id', $shopId)->whereIn('ra_branch_id', $touched)->delete();
            foreach ($rows as $r) DB::table('ra_branch_service_charges')->insert($r + ['ra_shop_id' => $shopId, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, $shopId, 'website.branch_service_charges_saved', ['branches' => $touched, 'count' => count($rows)]);
        });
    }

    public function returnPayer(int $shopId): string
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'postal_return_payer')) return 'customer';
        $v = DB::table('ra_shops')->where('id', $shopId)->value('postal_return_payer');
        return isset(self::RETURN_PAYERS[$v]) ? $v : 'customer';
    }

    public function setReturnPayer(int $shopId, string $payer): void
    {
        if (!isset(self::RETURN_PAYERS[$payer])) throw ValidationException::withMessages(['postal_return_payer' => 'Choose who pays return postage.']);
        if (\Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'postal_return_payer')) DB::table('ra_shops')->where('id', $shopId)->update(['postal_return_payer' => $payer]);
    }

    /** Shop charge row with the branch price applied when the branch has its own. Null when the charge is not active. */
    private function namedCharge(int $shopId, string $key, ?int $branchId): ?array
    {
        $named = DB::table('ra_service_charges')->where(['ra_shop_id' => $shopId, 'charge_key' => $key, 'active' => 1])->first();
        if (!$named) return null;
        $price = (int) $named->price_pence; $source = 'shop';
        if ($branchId && in_array($key, self::BRANCH_CHARGES, true) && self::branchTable()) {
            $b = DB::table('ra_branch_service_charges')->where(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'charge_key' => $key])->value('price_pence');
            if ($b !== null) { $price = (int) $b; $source = 'branch'; }
        }
        return ['label' => $named->label, 'price_pence' => $price, 'source' => $source];
    }

    public function bands(int $shopId, string $type): array
    {
        return DB::table('ra_distance_bands')->where('ra_shop_id', $shopId)->where('booking_type', $type)->orderBy('min_miles')
            ->get(['min_miles', 'max_miles', 'price_pence'])->map(fn ($b) => ['min' => (float) $b->min_miles, 'max' => (float) $b->max_miles, 'price_pence' => (int) $b->price_pence])->all();
    }

    /** Replaces all bands for a booking type. Bands must not overlap; gaps are allowed and mean "not covered". */
    public function saveBands(int $shopId, string $type, array $bands, ?int $actor = null): void
    {
        if (!isset(self::BOOKING_TYPES[$type])) throw ValidationException::withMessages(['booking_type' => 'Unknown booking type.']);
        $clean = [];
        // "Up to X miles" levels (the admin screen): each level starts where the previous one ends, from 0.
        if (collect($bands)->contains(fn ($b) => is_array($b) && array_key_exists('up_to', $b))) {
            $levels = [];
            foreach ($bands as $i => $b) {
                if (trim((string) ($b['up_to'] ?? '')) === '' && trim((string) ($b['price'] ?? '')) === '') continue;
                $up = $b['up_to'] ?? null;
                if (!is_numeric($up) || $up <= 0 || $up > self::MAX_BAND_MILES) throw ValidationException::withMessages(["bands.$i.up_to" => 'Enter a distance between 0 and '.self::MAX_BAND_MILES.' miles.']);
                $levels[] = ['up_to' => round((float) $up, 2), 'price' => $b['price'] ?? '', 'i' => $i];
            }
            usort($levels, fn ($a, $b) => $a['up_to'] <=> $b['up_to']);
            $bands = []; $prev = 0.0;
            foreach ($levels as $l) {
                if ($l['up_to'] <= $prev) throw ValidationException::withMessages(['bands' => "Each distance level must be different ({$l['up_to']} miles is listed twice)."]);
                $bands[$l['i']] = ['min' => $prev, 'max' => $l['up_to'], 'price' => $l['price']];
                $prev = $l['up_to'];
            }
        }
        foreach ($bands as $i => $b) {
            if (($b['min'] ?? '') === '' && ($b['max'] ?? '') === '' && ($b['price'] ?? '') === '') continue;
            $min = $b['min'] ?? null; $max = $b['max'] ?? null;
            if (!is_numeric($min) || !is_numeric($max) || $min < 0 || $max > self::MAX_BAND_MILES || $max <= $min) {
                throw ValidationException::withMessages(["bands.$i" => 'Each band needs a start below its end (0–'.self::MAX_BAND_MILES.' miles).']);
            }
            $clean[] = ['min' => round((float) $min, 2), 'max' => round((float) $max, 2), 'price_pence' => self::pence($b['price'] ?? '', "bands.$i.price")];
        }
        usort($clean, fn ($a, $b) => $a['min'] <=> $b['min']);
        for ($i = 1; $i < count($clean); $i++) {
            if ($clean[$i]['min'] < $clean[$i - 1]['max']) {
                throw ValidationException::withMessages(['bands' => sprintf('Bands %s–%s and %s–%s overlap.', $clean[$i - 1]['min'], $clean[$i - 1]['max'], $clean[$i]['min'], $clean[$i]['max'])]);
            }
        }
        DB::transaction(function () use ($shopId, $type, $clean, $actor) {
            DB::table('ra_distance_bands')->where('ra_shop_id', $shopId)->where('booking_type', $type)->delete();
            foreach ($clean as $b) DB::table('ra_distance_bands')->insert(['ra_shop_id' => $shopId, 'booking_type' => $type, 'min_miles' => $b['min'], 'max_miles' => $b['max'], 'price_pence' => $b['price_pence'], 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, $shopId, 'website.distance_bands_saved', ['booking_type' => $type, 'count' => count($clean)]);
        });
    }

    public function tariffs(int $shopId, string $type): array
    {
        return DB::table('ra_postcode_tariffs')->where('ra_shop_id', $shopId)->where('booking_type', $type)->orderBy('postcode_prefix')
            ->get(['postcode_prefix', 'price_pence'])->map(fn ($t) => ['prefix' => $t->postcode_prefix, 'price_pence' => (int) $t->price_pence])->all();
    }

    public function saveTariffs(int $shopId, string $type, array $rows, ?int $actor = null): void
    {
        if (!isset(self::BOOKING_TYPES[$type])) throw ValidationException::withMessages(['booking_type' => 'Unknown booking type.']);
        $clean = [];
        foreach ($rows as $i => $r) {
            if (trim((string) ($r['prefix'] ?? '')) === '' && trim((string) ($r['price'] ?? '')) === '') continue;
            $p = RaPostcode::prefix($r['prefix'] ?? '');
            if (!$p) throw ValidationException::withMessages(["tariffs.$i.prefix" => 'Use an area (BB), district (BB11) or sector (BB11 1).']);
            if (isset($clean[$p])) throw ValidationException::withMessages(["tariffs.$i.prefix" => "$p is listed twice."]);
            $clean[$p] = self::pence($r['price'] ?? '', "tariffs.$i.price");
        }
        DB::transaction(function () use ($shopId, $type, $clean, $actor) {
            DB::table('ra_postcode_tariffs')->where('ra_shop_id', $shopId)->where('booking_type', $type)->delete();
            foreach ($clean as $p => $price) DB::table('ra_postcode_tariffs')->insert(['ra_shop_id' => $shopId, 'booking_type' => $type, 'postcode_prefix' => $p, 'price_pence' => $price, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, $shopId, 'website.postcode_tariffs_saved', ['booking_type' => $type, 'count' => count($clean)]);
        });
    }

    public function towns(int $shopId, string $type): array
    {
        return DB::table('ra_town_tariffs')->where('ra_shop_id', $shopId)->where('booking_type', $type)->orderBy('town')
            ->get(['town', 'price_pence'])->map(fn ($t) => ['town' => $t->town, 'price_pence' => (int) $t->price_pence])->all();
    }

    public function saveTowns(int $shopId, string $type, array $rows, ?int $actor = null): void
    {
        if (!isset(self::BOOKING_TYPES[$type])) throw ValidationException::withMessages(['booking_type' => 'Unknown booking type.']);
        $clean = [];
        foreach ($rows as $i => $r) {
            $town = trim(preg_replace('/\s+/', ' ', (string) ($r['town'] ?? '')));
            if ($town === '' && trim((string) ($r['price'] ?? '')) === '') continue;
            $key = RaPostcodeLookup::townKey($town);
            if ($key === '' || mb_strlen($town) > 80) throw ValidationException::withMessages(["towns.$i.town" => 'Enter a town name.']);
            if (isset($clean[$key])) throw ValidationException::withMessages(["towns.$i.town" => "$town is listed twice."]);
            $clean[$key] = ['town' => $town, 'price_pence' => self::pence($r['price'] ?? '', "towns.$i.price")];
        }
        DB::transaction(function () use ($shopId, $type, $clean, $actor) {
            DB::table('ra_town_tariffs')->where('ra_shop_id', $shopId)->where('booking_type', $type)->delete();
            foreach ($clean as $key => $t) DB::table('ra_town_tariffs')->insert(['ra_shop_id' => $shopId, 'booking_type' => $type, 'town' => $t['town'], 'town_key' => $key, 'price_pence' => $t['price_pence'], 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, $shopId, 'website.town_tariffs_saved', ['booking_type' => $type, 'count' => count($clean)]);
        });
    }

    /** First configured town matching any candidate name (customer-entered town first, then postcode data). */
    public function townFor(int $shopId, string $type, array $candidates): ?array
    {
        $keys = array_values(array_unique(array_filter(array_map([RaPostcodeLookup::class, 'townKey'], $candidates))));
        if (!$keys) return null;
        $rows = DB::table('ra_town_tariffs')->where('ra_shop_id', $shopId)->where('booking_type', $type)->whereIn('town_key', $keys)->get()->keyBy('town_key');
        foreach ($keys as $k) if (isset($rows[$k])) return ['town' => $rows[$k]->town, 'price_pence' => (int) $rows[$k]->price_pence];
        return null;
    }

    /** Branch pin: saved coordinates, else the branch postcode via postcodes.io. */
    public function branchPin(int $shopId, ?int $branchId): ?array
    {
        $branchId ??= app(RaWebsiteSettings::class)->mainBranchId($shopId);
        if (!$branchId) return null;
        $b = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)->whereNull('deleted_at')->first();
        if (!$b) return null;
        if ($b->latitude !== null && $b->longitude !== null) return [(float) $b->latitude, (float) $b->longitude];
        $loc = $b->postcode ? app(RaPostcodeLookup::class)->lookup($b->postcode, $shopId) : null;
        return is_array($loc) ? [$loc['latitude'], $loc['longitude']] : null;
    }

    public function setFeeMode(int $shopId, string $mode): void
    {
        if (!in_array($mode, ['replace', 'add'], true)) throw ValidationException::withMessages(['distance_fee_mode' => 'Choose replace or add.']);
        DB::table('ra_shops')->where('id', $shopId)->update(['distance_fee_mode' => $mode]);
    }

    // ---------- resolution ----------

    public static function haversineMiles(float $lat1, float $lng1, float $lat2, float $lng2, bool $legacyRound = true): float
    {
        $r = 3958.8;
        $dLat = deg2rad($lat2 - $lat1); $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        $miles = 2 * $r * asin(min(1, sqrt($a)));
        return $legacyRound ? round($miles, 2) : $miles;
    }

    /** Band containing $miles: min inclusive, max exclusive. Legacy callers keep inclusive final max. */
    public function bandFor(int $shopId, string $type, float $miles, bool $maxExclusive = false): ?array
    {
        $bands = $this->bands($shopId, $type);
        $last = count($bands) - 1;
        foreach ($bands as $i => $b) {
            // Normalize only floating-point noise at a boundary (less than one
            // nanomile), not the distance itself. Real near-boundary values remain
            // unrounded for signed service eligibility and price selection.
            $lower = $maxExclusive && abs($miles-$b['min']) < 1e-9 ? $b['min'] : $miles;
            $upper = $maxExclusive && abs($miles-$b['max']) < 1e-9 ? $b['max'] : $miles;
            if ($lower >= $b['min'] && ($upper < $b['max'] || (!$maxExclusive && $i === $last && $upper <= $b['max']))) return $b;
        }
        return null;
    }

    public function tariffFor(int $shopId, string $type, string $postcode): ?array
    {
        foreach (RaPostcode::prefixes($postcode) as $prefix) {
            $p = DB::table('ra_postcode_tariffs')->where('ra_shop_id', $shopId)->where('booking_type', $type)->where('postcode_prefix', $prefix)->value('price_pence');
            if ($p !== null) return ['prefix' => $prefix, 'price_pence' => (int) $p];
        }
        return null;
    }

    /**
     * Quote for a workflow + method. $ctx: postcode, miles, or customer latitude/longitude with branch_id.
     * Returns ['available'=>bool,'fee_pence'=>int,'snapshot'=>array,'reason'=>?string].
     */
    public function quote(int $shopId, string $workflow, string $method, array $ctx = []): array
    {
        $no = fn ($reason) => ['available' => false, 'fee_pence' => 0, 'snapshot' => null, 'reason' => $reason];
        if (!in_array($method, self::ALLOWED[$workflow] ?? [], true)) return $no('This service option is not offered.');
        $cfg = DB::table('ra_workflow_service_methods')->where(['ra_shop_id' => $shopId, 'workflow' => $workflow, 'method' => $method])->first();
        if (!$cfg || !$cfg->enabled) return $no('This service option is switched off.');

        $parts = [];
        $key = self::chargeKey($workflow, $method);
        $branchId = isset($ctx['branch_id']) && (int) $ctx['branch_id'] > 0 ? (int) $ctx['branch_id'] : null;
        if ($branchId && !DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)->exists()) $branchId = null;
        $named = $key ? $this->namedCharge($shopId, $key, $branchId) : null;
        if ($cfg->charge_enabled && $named) $parts[] = ['type' => 'named_charge', 'key' => $key, 'label' => $named['label'], 'price_pence' => $named['price_pence'], 'source' => $named['source']];

        $type = self::bookingType($method);
        $signedRepair = $workflow === 'repair' && RaQuickModels::eligible($shopId);
        $strictLocal = $workflow === 'repair' && RaLocalPostcodeLookup::enabledFor($shopId);
        if ($signedRepair && $type && !$strictLocal) return $no('Please contact the shop to confirm coverage and the service fee.');
        $distance = null;
        if ($type) {
            $postcode = isset($ctx['postcode']) && $ctx['postcode'] !== '' ? RaPostcode::format($ctx['postcode']) : null;
            if (isset($ctx['postcode']) && $ctx['postcode'] !== '' && !$postcode) return $no('Enter a valid UK postcode.');
            $has = fn ($table) => DB::table($table)->where(['ra_shop_id' => $shopId, 'booking_type' => $type])->exists();
            $hasTariffs = $has('ra_postcode_tariffs'); $hasTowns = $has('ra_town_tariffs'); $hasBands = $has('ra_distance_bands');
            // A switched pilot cannot promise unconfigured collection/call-out or trust a submitted town/mileage.
            if ($strictLocal && (!$postcode || (!$hasTariffs && !$hasTowns && !$hasBands))) {
                return $no('Please contact the shop to confirm coverage and the service fee.');
            }
            if ($strictLocal) {
                $address = app(RaLocalPostcodeLookup::class)->address($postcode, $shopId);
                if ($address['kind']==='unavailable') return $no('We could not check your postcode just now. Please try again in a moment or call the shop.');
                if (!$address['postcode_verified']) return $no('We could not verify your postcode. Please contact the shop to confirm coverage.');
                $loc = $address['geo'] ?: [];
                $providerDown = false;
            } else { $loc = null; $providerDown = false; }
            $locate = function () use (&$loc, &$providerDown, $postcode, $shopId) {
                if ($loc === null && $postcode && !$providerDown) {
                    $r = app(RaPostcodeLookup::class)->lookup($postcode, $shopId);
                    if ($r === false) $providerDown = true; else $loc = $r ?: [];
                }
                return $loc ?: null;
            };
            // 1. Postcode area / district / sector (most specific wins).
            if ($postcode && $hasTariffs && ($t = $this->tariffFor($shopId, $type, $postcode))) {
                $distance = ['type' => 'postcode_tariff', 'prefix' => $t['prefix'], 'label' => 'Area charge ('.$t['prefix'].')', 'price_pence' => $t['price_pence']];
            }
            // 2. Town names the shop entered manually: the customer's own town first, then the postcode's area names.
            if (!$distance && $hasTowns && !$strictLocal) { // Local mapped towns are suggestions, not authoritative town tariffs.
                $l = $locate();
                $cands = [$ctx['town'] ?? null];
                if ($l) array_push($cands, $l['town'], $l['parish'], $l['district'], $l['ward']);
                if ($t = $this->townFor($shopId, $type, $cands)) $distance = ['type' => 'town_tariff', 'town' => $t['town'], 'label' => 'Area charge ('.$t['town'].')', 'price_pence' => $t['price_pence']];
            }
            // 3. Distance from the branch pin.
            if (!$distance && $hasBands) {
                $miles = !$strictLocal && isset($ctx['miles']) && is_numeric($ctx['miles']) ? (float) $ctx['miles'] : null;
                if ($miles === null) {
                    $to = !$strictLocal && isset($ctx['latitude'], $ctx['longitude']) ? [(float) $ctx['latitude'], (float) $ctx['longitude']] : (($l = $locate()) ? [$l['latitude'], $l['longitude']] : null);
                    $pin = $to ? $this->branchPin($shopId, isset($ctx['branch_id']) ? (int) $ctx['branch_id'] : null) : null;
                    if ($to && $pin) $miles = self::haversineMiles($pin[0], $pin[1], $to[0], $to[1], !($signedRepair && $strictLocal));
                }
                if ($miles !== null && ($band = $this->bandFor($shopId, $type, $miles, $signedRepair && $strictLocal))) {
                    $shown = $miles;
                    if ($signedRepair && $strictLocal) {
                        // This approximation is for display only; it must never imply
                        // the customer crossed a price/coverage boundary they did not.
                        $shown = round($miles, 2);
                        if ($shown >= $band['max']) $shown = round($miles, 3);
                        if ($shown >= $band['max']) $shown = floor($miles*1000)/1000;
                        $shown = max($band['min'], $shown);
                    }
                    $distance = ['type' => 'distance_band', 'miles' => $shown, 'band' => [$band['min'], $band['max']],
                        'label' => $strictLocal ? "Distance charge ({$shown} approximate straight-line miles)" : "Distance charge ({$shown} miles)", 'price_pence' => $band['price_pence']];
                    if ($signedRepair && $strictLocal) $distance['computed_miles'] = $miles;
                } elseif ($miles !== null) {
                    return $no('Sorry, this address is outside our service area.');
                }
            }
            if (!$distance && ($hasTariffs || $hasTowns || $hasBands)) {
                if ($strictLocal && (!$loc || ($hasTowns && !$hasTariffs && !$hasBands))) return $no('Please contact the shop to confirm coverage and the service fee.');
                if ($providerDown) return $no('We could not check your postcode just now. Please try again in a moment or call the shop.');
                if (!$postcode && empty($ctx['town']) && !isset($ctx['miles']) && !isset($ctx['latitude'])) return $no('Enter your postcode to check coverage.');
                return $no('Sorry, this address is outside our service area.');
            }
        }
        $feeMode = DB::table('ra_shops')->where('id', $shopId)->value('distance_fee_mode') ?: 'replace';
        if ($distance && $cfg->charge_enabled) {
            if ($feeMode === 'replace') $parts = array_values(array_filter($parts, fn ($p) => $p['type'] !== 'named_charge'));
            $parts[] = $distance;
        }
        // The active standard postal charge must be configured independently of
        // optional return postage. A deliberately configured £0 is valid.
        if ($signedRepair && $method === 'postal' && $cfg->charge_enabled && !$named) {
            return $no('Please contact the shop to confirm the service fee.');
        }
        // Q19: postal repairs list return postage as its own line. The customer pays by default; when the shop
        // pays, the line is shown at £0 so the customer can see return postage is included.
        $returnPayer = null;
        if ($workflow === 'repair' && $method === 'postal' && $cfg->charge_enabled && ($ret = $this->namedCharge($shopId, 'postal_return', $branchId))) {
            $returnPayer = $this->returnPayer($shopId);
            $parts[] = ['type' => 'postal_return', 'key' => 'postal_return', 'label' => $ret['label'], 'source' => $ret['source'],
                'payer' => $returnPayer, 'price_pence' => $returnPayer === 'customer' ? $ret['price_pence'] : 0, 'list_price_pence' => $ret['price_pence']];
        }
        if (($signedRepair || $strictLocal) && in_array($method, ['postal', 'collection', 'on_site'], true) && $cfg->charge_enabled && !$parts) {
            return $no('Please contact the shop to confirm the service fee.');
        }
        $fee = array_sum(array_column($parts, 'price_pence'));
        return ['available' => true, 'fee_pence' => $fee, 'reason' => null, 'snapshot' => [
            'workflow' => $workflow, 'method' => $method, 'branch_id' => $branchId, 'fee_mode' => $feeMode, 'parts' => $parts, 'total_pence' => $fee,
            'postal_return_payer' => $returnPayer,
            // For sell-to-us any service fee is deducted from the offer; the customer is never charged.
            'direction' => $workflow === 'sell' ? 'deduct_from_offer' : 'charge', 'quoted_at' => now()->toIso8601String(),
        ]];
    }

    private function audit(?int $actor, int $shopId, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shopId, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
