<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * POS-controlled storefront landing pages and the public side of repair booking options.
 *
 * Sources of truth are the EXISTING settings: repair methods and their charge switch
 * (ra_workflow_service_methods), named / branch charges and postcode / town tariffs (RaServiceQuote),
 * and payment methods (RaPaymentMethods). This class only adds public wording, landing-page content,
 * labels and optional map points for areas the shop already priced, and payment terms text.
 * The public map and the booking eligibility check both read the same tariff rows.
 */
final class RaWebsiteHome
{
    public const CHANNELS = ['repair' => 'Repair', 'buy' => 'Buy', 'sell' => 'Sell', 'accessories' => 'Accessories'];

    /** Section ids the storefront knows for each channel, with their default titles. */
    public const SECTIONS = [
        'repair' => ['categories' => 'Choose your device type', 'how_it_works' => 'How it works', 'popular_services' => 'Popular repair services',
            'methods' => 'Repair options to suit you', 'coverage' => 'At-home repairs in your area', 'payment' => 'Payment options for repairs',
            'common_repairs' => 'Browse common repairs'],
        'buy' => ['categories' => 'Browse by category', 'how_it_works' => 'How it works', 'trending' => 'Popular devices',
            'more_than_phones' => 'More than just phones', 'fulfilment' => 'Collection and delivery', 'trade_in' => 'Trade in your old device'],
        'sell' => ['categories' => 'Browse by category', 'how_it_works' => 'How it works', 'current_offers' => 'Popular devices to sell',
            'fulfilment' => 'How to send or bring your device', 'trade_in_upgrade' => 'Buying as well?'],
        'accessories' => ['categories' => 'Shop accessories by category', 'how_it_works' => 'How it works', 'featured_accessories' => 'Popular accessories',
            'fulfilment' => 'Collection and delivery', 'compatibility' => 'Find accessories for your phone', 'universal_accessories' => 'Accessories for any setup'],
    ];

    /** Slide buttons may only open these places. */
    public const CTA_TARGETS = ['repair' => 'Repair page', 'buy' => 'Buy page', 'sell' => 'Sell page', 'accessories' => 'Accessories page', 'repair_method' => 'A repair option'];

    /** Storefront repair method key => ra_workflow_service_methods method. */
    public const REPAIR_METHODS = ['store' => 'in_store', 'postal' => 'postal', 'collect' => 'collection', 'home' => 'on_site'];
    public const METHOD_LABELS = ['in_store' => 'Visit our store', 'postal' => 'Postal repair', 'collection' => 'Collect & return', 'on_site' => 'Repair at your address'];
    public const PAYMENT_PLANS = ['pay_in_3' => 'Pay in 3 instalments', 'pay_later' => 'Pay later', 'financing' => 'Financing'];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_website_home_content') && Schema::hasTable('ra_repair_method_public');
    }

    public static function homeEnabled(): bool
    {
        return (bool) config('ra_website_home.enabled') && self::installed();
    }

    public static function repairModesEnabled(): bool
    {
        return (bool) config('ra_website_home.repair_modes_enabled') && self::installed() && Schema::hasTable('ra_workflow_service_methods');
    }

    // ---------------------------------------------------------------- landing pages

    public function state(int $shop): array
    {
        $rows = DB::table('ra_website_home_content')->where('ra_shop_id', $shop)->get()->keyBy('channel');
        $out = [];
        foreach (self::SECTIONS as $channel => $known) {
            $r = $rows->get($channel);
            $sections = $r ? (json_decode((string) $r->sections, true) ?: []) : [];
            $order = $r ? (json_decode((string) $r->section_order, true) ?: []) : [];
            $order = array_values(array_unique(array_merge(array_values(array_intersect($order, array_keys($known))), array_keys($known))));
            $list = [];
            foreach ($order as $i => $id) {
                $list[] = ['id' => $id, 'default_title' => $known[$id], 'title' => (string) ($sections[$id]['title'] ?? ''),
                    'enabled' => ($sections[$id]['enabled'] ?? true) !== false, 'position' => $i + 1];
            }
            $out[$channel] = ['slides' => $r ? (json_decode((string) $r->slides, true) ?: []) : [], 'sections' => $list,
                'revision' => (int) ($r->revision ?? 0), 'saved' => (bool) $r];
        }
        return $out;
    }

    /** Same rule as the storefront: https without quotes/spaces, or a managed path under assets/uploads/storage. */
    public static function imageOk(string $v): bool
    {
        if ($v === '') return true;
        if (preg_match('~^https://[^\s"\'<>]+$~i', $v)) return filter_var($v, FILTER_VALIDATE_URL) !== false;
        $managed = preg_match('~^assets/[A-Za-z0-9._/-]+$~', $v) || preg_match('~^/(?:assets|uploads|storage)/[A-Za-z0-9._/-]+$~', $v);
        return $managed && !in_array('..', explode('/', $v), true);
    }

    /** @param array{slides?:array,sections?:array,revision?:int} $in */
    public function save(int $shop, string $channel, array $in, ?int $actor = null): void
    {
        if (!isset(self::SECTIONS[$channel])) throw ValidationException::withMessages(['channel' => 'Unknown page.']);
        $max = (int) config('ra_website_home.max_slides', 6);
        $slides = [];
        foreach (array_values((array) ($in['slides'] ?? [])) as $i => $s) {
            $s = is_array($s) ? $s : [];
            $title = trim((string) ($s['title'] ?? '')); $copy = trim((string) ($s['copy'] ?? ''));
            $blank = $title === '' && $copy === '' && trim((string) ($s['image'] ?? '')) === '' && trim((string) ($s['button'] ?? '')) === '';
            if ($blank) continue;
            $f = "slides.$i";
            if ($title === '' || mb_strlen($title) > 140) throw ValidationException::withMessages(["$f.title" => 'Each slide needs a heading of up to 140 characters.']);
            if ($copy === '' || mb_strlen($copy) > 280) throw ValidationException::withMessages(["$f.copy" => 'Each slide needs text of up to 280 characters.']);
            $eyebrow = trim((string) ($s['eyebrow'] ?? '')); $button = trim((string) ($s['button'] ?? '')) ?: 'Explore';
            $alt = trim((string) ($s['alt'] ?? '')); $image = trim((string) ($s['image'] ?? ''));
            if (mb_strlen($eyebrow) > 100) throw ValidationException::withMessages(["$f.eyebrow" => 'The small heading can be up to 100 characters.']);
            if (mb_strlen($button) > 50) throw ValidationException::withMessages(["$f.button" => 'The button text can be up to 50 characters.']);
            if (mb_strlen($alt) > 180) throw ValidationException::withMessages(["$f.alt" => 'The image description can be up to 180 characters.']);
            if (!self::imageOk($image)) throw ValidationException::withMessages(["$f.image" => 'Use an https:// image address, or a path that starts with /uploads/, /storage/ or /assets/.']);
            $target = (string) ($s['cta_target'] ?? $channel);
            if (!isset(self::CTA_TARGETS[$target])) throw ValidationException::withMessages(["$f.cta_target" => 'Choose where the button goes from the list.']);
            $method = (string) ($s['method'] ?? '');
            if ($target === 'repair_method' && !isset(self::REPAIR_METHODS[$method])) throw ValidationException::withMessages(["$f.method" => 'Choose which repair option the button opens.']);
            $slides[] = ['id' => $channel.'-'.(count($slides) + 1), 'enabled' => !empty($s['enabled']), 'eyebrow' => $eyebrow, 'title' => $title, 'copy' => $copy,
                'button' => $button, 'ctaTarget' => $target, 'method' => $target === 'repair_method' ? $method : '', 'image' => $image, 'alt' => $alt];
        }
        if (count($slides) > $max) throw ValidationException::withMessages(['slides' => "Up to $max slides per page."]);

        $known = self::SECTIONS[$channel];
        $sections = []; $positions = [];
        foreach ((array) ($in['sections'] ?? []) as $id => $s) {
            if (!isset($known[$id]) || !is_array($s)) continue;
            $title = trim((string) ($s['title'] ?? ''));
            if (mb_strlen($title) > 80) throw ValidationException::withMessages(["sections.$id.title" => 'Section titles can be up to 80 characters.']);
            $sections[$id] = ['enabled' => !empty($s['enabled'])] + ($title !== '' ? ['title' => $title] : []);
            $positions[$id] = (int) ($s['position'] ?? 99);
        }
        foreach ($known as $id => $_) if (!isset($sections[$id])) { $sections[$id] = ['enabled' => true]; $positions[$id] = 99; }
        $ids = array_keys($known);
        usort($ids, fn ($a, $b) => [$positions[$a], array_search($a, array_keys($known))] <=> [$positions[$b], array_search($b, array_keys($known))]);

        DB::transaction(function () use ($shop, $channel, $slides, $sections, $ids, $in, $actor) {
            $row = DB::table('ra_website_home_content')->where('ra_shop_id', $shop)->where('channel', $channel)->lockForUpdate()->first();
            if ($row && isset($in['revision']) && (int) $in['revision'] !== (int) $row->revision) {
                throw ValidationException::withMessages(['revision' => 'Someone else saved this page. Reload to see their changes, then try again.']);
            }
            $data = ['slides' => json_encode($slides), 'sections' => json_encode($sections), 'section_order' => json_encode($ids),
                'updated_by' => $actor, 'updated_at' => now()];
            if ($row) DB::table('ra_website_home_content')->where('id', $row->id)->update($data + ['revision' => (int) $row->revision + 1]);
            else DB::table('ra_website_home_content')->insert($data + ['ra_shop_id' => $shop, 'channel' => $channel, 'revision' => 1, 'created_at' => now()]);
            $this->audit($actor, $shop, 'website.home_content_saved', ['channel' => $channel, 'slides' => count($slides)]);
        });
    }

    /** Public websiteHome: only what the shop saved; a channel never saved is left out (storefront defaults). */
    public function publicHome(int $shop): array
    {
        $out = [];
        foreach (DB::table('ra_website_home_content')->where('ra_shop_id', $shop)->get() as $r) {
            if (!isset(self::SECTIONS[$r->channel])) continue;
            $slides = array_values(array_filter(json_decode((string) $r->slides, true) ?: [], fn ($s) => ($s['enabled'] ?? false) === true));
            $slides = array_map(fn ($s) => array_intersect_key($s, array_flip(['id', 'enabled', 'eyebrow', 'title', 'copy', 'button', 'ctaTarget', 'method', 'image', 'alt'])), $slides);
            $out[$r->channel] = ['slides' => $slides, 'sections' => (object) (json_decode((string) $r->sections, true) ?: []),
                'sectionOrder' => json_decode((string) $r->section_order, true) ?: []];
        }
        return $out;
    }

    // ---------------------------------------------------------------- repair options

    public function methodText(int $shop): array
    {
        $rows = DB::table('ra_repair_method_public')->where('ra_shop_id', $shop)->get()->keyBy('method');
        $out = [];
        foreach (self::METHOD_LABELS as $m => $label) {
            $r = $rows->get($m);
            $out[$m] = ['label' => $label, 'title' => (string) ($r->public_title ?? ''), 'description' => (string) ($r->public_description ?? ''), 'eta' => (string) ($r->public_eta ?? '')];
        }
        return $out;
    }

    public function saveMethodText(int $shop, array $in, ?int $actor = null): void
    {
        $clean = [];
        foreach (self::METHOD_LABELS as $m => $_) {
            $r = (array) ($in[$m] ?? []);
            foreach (['title' => 80, 'description' => 240, 'eta' => 80] as $k => $len) {
                $v = trim((string) ($r[$k] ?? ''));
                if (mb_strlen($v) > $len) throw ValidationException::withMessages(["methods.$m.$k" => "Up to $len characters."]);
                $clean[$m][$k] = $v === '' ? null : $v;
            }
        }
        DB::transaction(function () use ($shop, $clean, $actor) {
            foreach ($clean as $m => $v) DB::table('ra_repair_method_public')->updateOrInsert(['ra_shop_id' => $shop, 'method' => $m],
                ['public_title' => $v['title'], 'public_description' => $v['description'], 'public_eta' => $v['eta'], 'updated_at' => now(), 'created_at' => now()]);
            $this->audit($actor, $shop, 'website.repair_method_text_saved', []);
        });
    }

    /** The shop's priced areas for a booking type, with their public labels and optional map points. */
    public function coverageRows(int $shop, string $type): array
    {
        $rows = [];
        foreach (DB::table('ra_postcode_tariffs')->where('ra_shop_id', $shop)->where('booking_type', $type)->orderBy('postcode_prefix')->get() as $r) {
            $rows[] = ['kind' => 'postcode', 'id' => (int) $r->id, 'key' => $r->postcode_prefix, 'price_pence' => (int) $r->price_pence,
                'area' => (string) ($r->area_name ?? ''), 'town' => (string) ($r->town_name ?? ''), 'lat' => $r->latitude, 'lng' => $r->longitude];
        }
        if (Schema::hasTable('ra_town_tariffs')) foreach (DB::table('ra_town_tariffs')->where('ra_shop_id', $shop)->where('booking_type', $type)->orderBy('town')->get() as $r) {
            $rows[] = ['kind' => 'town', 'id' => (int) $r->id, 'key' => $r->town, 'price_pence' => (int) $r->price_pence,
                'area' => (string) ($r->area_name ?? ''), 'town' => $r->town, 'lat' => $r->latitude, 'lng' => $r->longitude];
        }
        return $rows;
    }

    /** Labels only: prices and which areas are covered stay in the existing tariff settings. */
    public function saveCoverageLabels(int $shop, array $in, ?int $actor = null): void
    {
        $coord = function ($v, float $lim, string $field) {
            $v = trim((string) $v);
            if ($v === '') return null;
            if (!is_numeric($v) || abs((float) $v) > $lim) throw ValidationException::withMessages([$field => 'Enter a valid coordinate, or leave it blank.']);
            return round((float) $v, 6);
        };
        DB::transaction(function () use ($shop, $in, $coord, $actor) {
            $n = 0;
            foreach (['postcode' => 'ra_postcode_tariffs', 'town' => 'ra_town_tariffs'] as $kind => $table) {
                foreach ((array) ($in[$kind] ?? []) as $id => $r) {
                    $r = (array) $r; $f = "coverage.$kind.$id";
                    $area = trim((string) ($r['area'] ?? '')); $town = trim((string) ($r['town'] ?? ''));
                    if (mb_strlen($area) > 80 || mb_strlen($town) > 80) throw ValidationException::withMessages(["$f.area" => 'Names can be up to 80 characters.']);
                    $lat = $coord($r['lat'] ?? '', 90, "$f.lat"); $lng = $coord($r['lng'] ?? '', 180, "$f.lng");
                    if (($lat === null) !== ($lng === null)) throw ValidationException::withMessages(["$f.lat" => 'Enter both latitude and longitude, or neither.']);
                    $data = ['area_name' => $area ?: null, 'latitude' => $lat, 'longitude' => $lng, 'updated_at' => now()];
                    if ($kind === 'postcode') $data['town_name'] = $town ?: null;
                    $n += DB::table($table)->where('ra_shop_id', $shop)->where('id', (int) $id)->update($data); // other shops' rows never match
                }
            }
            $this->audit($actor, $shop, 'website.coverage_labels_saved', ['rows' => $n]);
        });
    }

    /** Areas grouped by name, exactly as the shop listed them. Map points only where the shop entered them. */
    public function publicCoverage(int $shop, string $type): array
    {
        $areas = [];
        foreach ($this->coverageRows($shop, $type) as $r) {
            $name = $r['area'] !== '' ? $r['area'] : ($r['town'] !== '' ? $r['town'] : $r['key']);
            $areas[$name] ??= ['name' => $name, 'towns' => []];
            $townName = $r['town'] !== '' ? $r['town'] : $name;
            $t = &$areas[$name]['towns'][$townName];
            $t ??= ['name' => $townName, 'postcodePrefixes' => []];
            if ($r['kind'] === 'postcode') $t['postcodePrefixes'][] = $r['key'];
            if ($r['lat'] !== null && $r['lng'] !== null) { $t['lat'] = (float) $r['lat']; $t['lng'] = (float) $r['lng']; }
            unset($t);
        }
        return array_values(array_map(fn ($a) => ['name' => $a['name'], 'towns' => array_values($a['towns'])], $areas));
    }

    /**
     * Public websiteFulfilment.repair, or null to keep the storefront Store-only.
     * Fees: integer pence; feePayer "customer" when the method's charge switch is on, otherwise "shop" (and no amount).
     */
    public function publicRepair(int $shop): ?array
    {
        if (!self::repairModesEnabled()) return null;
        $rows = DB::table('ra_workflow_service_methods')->where('ra_shop_id', $shop)->where('workflow', 'repair')->get()->keyBy('method');
        if ($rows->isEmpty()) {
            // Keep the native store-only default. A separately configured payment policy
            // still needs to reach the signed storefront before any remote service is saved.
            if (!RaTestwebPaymentReview::signed($shop)) return null;
            $rows->put('in_store',(object)['enabled'=>true,'charge_enabled'=>false]);
        }
        $text = $this->methodText($shop);
        $quote = app(RaServiceQuote::class);
        $signed = RaQuickModels::eligible($shop);
        $branch = app(RaWebsiteSettings::class)->mainBranchId($shop);
        if ($signed && !$branch) $branch = \App\Support\StorefrontTenant::branch();
        $base = function (string $m) use ($rows, $text) {
            $t = $text[$m];
            return array_filter(['enabled' => (bool) ($rows[$m]->enabled ?? false), 'publicTitle' => $t['title'] ?: null,
                'publicDescription' => $t['description'] ?: null, 'publicEta' => $t['eta'] ?: null], fn ($v) => $v !== null);
        };
        $fee = function (string $m) use ($rows, $quote, $shop, $branch) {
            $cfg = $rows[$m] ?? null;
            if (!$cfg || !$cfg->enabled || !$cfg->charge_enabled) return ['feePence' => 0, 'feePayer' => 'shop'];
            $q = $quote->quote($shop, 'repair', $m, ['branch_id' => $branch]);
            $named = DB::table('ra_service_charges')->where('ra_shop_id', $shop)->where('charge_key', RaServiceQuote::chargeKey('repair', $m))->where('active', true)->value('price_pence');
            return ['feePence' => (int) ($q['available'] ? $q['fee_pence'] : ($named ?? 0)), 'feePayer' => 'customer'];
        };
        $areaPriced = fn (string $type) => DB::table('ra_postcode_tariffs')->where('ra_shop_id', $shop)->where('booking_type', $type)->exists()
            || (Schema::hasTable('ra_town_tariffs') && DB::table('ra_town_tariffs')->where('ra_shop_id', $shop)->where('booking_type', $type)->exists())
            || DB::table('ra_distance_bands')->where('ra_shop_id', $shop)->where('booking_type', $type)->exists();

        $out = ['store' => $base('in_store')];
        $paymentOptions=app(RaCollectionOnlinePay::class)->normalOptions($shop);
        if ($paymentOptions!==null) {
            $out['paymentMode']=config('ra_stripe.mode');
            $out['paymentOptions']=$paymentOptions;
            $out['retailPayment']=app(RaCollectionOnlinePay::class)->retailOptions($shop);
            $checkout=app(RaInlineRepairCheckout::class);
            $out['inlineRepair']=$checkout->canOffer($shop);
            foreach (['repair','buy'] as $workflow) {
                if ($checkout->canOfferKlarna($shop,$workflow)) $out['hostedKlarna'][$workflow]=true;
            }
        }
        $postal = $base('postal');
        // Never advertise a missing charge as free; the server uses the same native quote as submission.
        if ($signed && $postal['enabled'] && !$quote->quote($shop,'repair','postal',['branch_id'=>$branch])['available']) {
            $postal['enabled'] = false;
            $postal['unavailableReason'] = 'Postal repair: contact the shop to confirm the postage charge.';
        }
        $postal['standard'] = ['enabled' => $postal['enabled']] + $fee('postal') + ($postal['publicEta'] ?? null ? ['eta' => $postal['publicEta']] : []);
        $postal['instant'] = ['enabled' => false]; // no courier provider approved
        $out['postal'] = $postal;
        foreach (['collectReturn' => ['collection', 'collect_my_device'], 'atHome' => ['on_site', 'fix_at_my_address']] as $key => [$m, $type]) {
            $o = $base($m) + $fee($m);
            // Area charges depend on the address: the customer amount comes from the repair_quote action.
            if ($o['feePayer'] === 'customer' && $areaPriced($type)) $o['feeVaries'] = true;
            if ($signed && $o['enabled']) {
                // Local town lookup is advisory only. Accept actual postcode tariffs or distance
                // bands from a real branch pin/postcode, never the customer's typed town/mileage.
                $postcodeCoverage = DB::table('ra_postcode_tariffs')->where('ra_shop_id',$shop)->where('booking_type',$type)->exists();
                $distanceCoverage = DB::table('ra_distance_bands')->where('ra_shop_id',$shop)->where('booking_type',$type)->exists()
                    && DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)
                        ->where('is_active',true)->whereNull('deleted_at')
                        ->where(fn($q)=>$q->where(fn($q)=>$q->whereNotNull('latitude')->whereNotNull('longitude'))->orWhere(fn($q)=>$q->whereNotNull('postcode')->where('postcode','<>','')))->exists();
                if (!RaLocalPostcodeLookup::enabledFor($shop) || (!$postcodeCoverage && !$distanceCoverage)) {
                    $o['enabled'] = false;
                    $o['unavailableReason'] = ($key==='collectReturn'?'Collect My Device':'Fix at My Address').': contact the shop to confirm coverage and charges.';
                }
            }
            $o['coverage'] = ['areas' => $this->publicCoverage($shop, $type)];
            if ($key === 'collectReturn' && ($signed || RaCollectionOnlinePay::required($shop))) {
                $o['paymentRequired'] = true;
                $o['onlinePaymentAvailable'] = app(RaCollectionOnlinePay::class)->available($shop);
                if ($paymentOptions!==null) $o['paymentMethods']=$o['onlinePaymentAvailable']?app(RaCollectionOnlinePay::class)->preferredMethods($shop):[];
                if (app(RaInlineRepairCheckout::class)->canOffer($shop)) $o['inlineElements'] = true;
            }
            $out[$key] = $o;
        }
        return $out;
    }

    // ---------------------------------------------------------------- payment terms (Klarna)

    public function paymentTerms(int $shop): array
    {
        $r = DB::table('ra_website_payment_terms')->where('ra_shop_id', $shop)->where('workflow', 'repair')->where('method', 'klarna')->first();
        return ['enabled' => (bool) ($r->enabled ?? false), 'plan' => (string) ($r->plan ?? 'pay_in_3'), 'installments' => $r->installments ?? null,
            'title' => (string) ($r->public_title ?? ''), 'description' => (string) ($r->public_description ?? ''),
            'eligibility' => (string) ($r->eligibility_text ?? ''), 'min_pence' => (int) ($r->min_pence ?? 0), 'max_pence' => $r->max_pence ?? null];
    }

    public function savePaymentTerms(int $shop, array $in, ?int $actor = null): void
    {
        $plan = (string) ($in['plan'] ?? 'pay_in_3');
        if (!isset(self::PAYMENT_PLANS[$plan])) throw ValidationException::withMessages(['klarna.plan' => 'Choose a plan from the list.']);
        $min = RaServiceQuote::pence($in['min'] ?? '0', 'klarna.min');
        $max = trim((string) ($in['max'] ?? '')) === '' ? null : RaServiceQuote::pence($in['max'], 'klarna.max');
        if ($max !== null && $max < $min) throw ValidationException::withMessages(['klarna.max' => 'The maximum must be more than the minimum.']);
        foreach (['title' => 80, 'description' => 240, 'eligibility' => 300] as $k => $len) {
            if (mb_strlen(trim((string) ($in[$k] ?? ''))) > $len) throw ValidationException::withMessages(["klarna.$k" => "Up to $len characters."]);
        }
        if (!empty($in['enabled']) && trim((string) ($in['eligibility'] ?? '')) === '') {
            throw ValidationException::withMessages(['klarna.eligibility' => 'Add the eligibility and disclosure text before switching this on.']);
        }
        DB::table('ra_website_payment_terms')->updateOrInsert(['ra_shop_id' => $shop, 'workflow' => 'repair', 'method' => 'klarna'], [
            'enabled' => !empty($in['enabled']), 'plan' => $plan, 'installments' => $plan === 'pay_in_3' ? 3 : null,
            'public_title' => trim((string) ($in['title'] ?? '')) ?: null, 'public_description' => trim((string) ($in['description'] ?? '')) ?: null,
            'eligibility_text' => trim((string) ($in['eligibility'] ?? '')) ?: null, 'min_pence' => $min, 'max_pence' => $max,
            'updated_at' => now(), 'created_at' => now()]);
        $this->audit($actor, $shop, 'website.repair_payment_terms_saved', ['plan' => $plan, 'enabled' => !empty($in['enabled'])]);
    }

    /** Why Klarna is not shown for repairs (null = it is shown). Shown to the shop owner. */
    public function klarnaBlocker(int $shop): ?string
    {
        $t = $this->paymentTerms($shop);
        if (!$t['enabled']) return 'Switched off in these settings.';
        if (!config('ra_website_home.repair_online_payment')) return 'Online payment for repair bookings is not available yet, so Klarna cannot be offered.';
        if (!in_array('klarna', app(RaPaymentMethods::class)->eligible($shop, 'repair'), true)) return 'Klarna is not switched on for repairs in Payment methods, or Stripe is not ready.';
        return null;
    }

    public function publicPayments(int $shop): array
    {
        if ($this->klarnaBlocker($shop) !== null) return ['repair' => ['klarna' => ['enabled' => false]]];
        $t = $this->paymentTerms($shop);
        $three = $t['plan'] === 'pay_in_3';
        return ['repair' => ['klarna' => ['enabled' => true, 'plan' => $t['plan'], 'installments' => $three ? 3 : null,
            'publicTitle' => $t['title'] ?: ($three ? 'Pay in 3 with Klarna' : 'Pay with Klarna'), 'publicDescription' => $t['description'] ?: null,
            'eligibilityText' => $t['eligibility'], 'minimumRepairPence' => $t['min_pence'], 'maximumRepairPence' => $t['max_pence']]]];
    }

    private function audit(?int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
