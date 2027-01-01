<?php

namespace App\Services;

use App\Support\{RaDedicatedStorefront, RaStaffPortalOrigin, StorefrontTenant};
use Illuminate\Support\Facades\DB;

final class RaQuickModels
{
    // Verified signed-site inventory. These constraints never enable a host.
    public const VERIFIED = [
        'testweb.phonelabs.co.uk' => [3, 4],
        'testweb.5gconnect.co.uk' => [19, 23],
        'testweb.hexhalifax.co.uk' => [20, 24],
        'testweb.ifixrepairs.co.uk' => [21, 25],
        'testweb.mobilewhiz.co.uk' => [22, 26],
        'testweb.topmobilerepair.co.uk' => [26, 30],
        'testweb.mobileboothsheffield.co.uk' => [27, 31],
        'testweb.fonehutoldham.com' => [31, 35],
        'testweb.icanfix.co.uk' => [39, 44],
        'testweb.ifixscreens.uk' => [42, 47],
        'testweb.werepairanyphone.co.uk' => [43, 48],
        // Existing separately signed previews for the same verified House branch.
        'testweb.houseofrepairs.co.uk' => [44, 49],
        'testweb.houseofrepairs.uk' => [44, 49],
        'testweb.westendrepairs.co.uk' => [45, 50],
    ];
    private const NULL_DEFAULTS = ['testweb.5gconnect.co.uk','testweb.ifixrepairs.co.uk'];

    // Independent of collection, wallet and payment enrollment. A typo closes the list.
    public static function targets(string $list): array
    {
        $out = [];
        if ($list === '') return [];
        foreach (explode(',', $list) as $entry) {
            if (!preg_match('/^([^=]+)=([1-9][0-9]{0,9}):([1-9][0-9]{0,9})$/D', $entry, $m)
                || !RaCollectionRollout::isTestweb($m[1]) || isset($out[$m[1]])
                || (self::VERIFIED[$m[1]] ?? null) !== [(int)$m[2],(int)$m[3]]) return [];
            $out[$m[1]] = [(int)$m[2], (int)$m[3]];
        }
        return $out;
    }

    /**
     * Test websites added by setting instead of by release: RA_TESTWEB_EXTRA_SITES=host=shop:branch,...
     * Same rules as targets(): one typo closes the whole list. A shop may have one site per branch. An audited host or shop can't be redefined here,
     * and every request is still checked against the saved, active, signed site row in catalogueEligible().
     */
    public static function extraSites(?string $list = null): array
    {
        $list ??= (string)config('ra_quick_models.extra_sites', '');
        $out = [];
        if ($list === '' || $list === 'off') return [];
        foreach (explode(',', $list) as $entry) {
            if (!preg_match('/^([^=]+)=([1-9][0-9]{0,8}):([1-9][0-9]{0,8})$/D', $entry, $m)
                || !RaCollectionRollout::isTestweb($m[1]) || isset($out[$m[1]]) || isset(self::VERIFIED[$m[1]])
                || in_array((int)$m[2], array_column(self::VERIFIED, 0), true)
                || in_array([(int)$m[2], (int)$m[3]], $out, true)) return [];
            $out[$m[1]] = [(int)$m[2], (int)$m[3]];
        }
        return $out;
    }

    /**
     * The branch that handles postal, collection and at-home repairs for this request. One shop can have a website per
     * branch, so a site added by setting uses its own branch. Every other site keeps the shop's main branch.
     */
    public static function repairBranch(int $shop): ?int
    {
        if (isset(self::extraSites()[(string) StorefrontTenant::domain()]) && self::eligible($shop)) return StorefrontTenant::branch();
        return app(RaWebsiteSettings::class)->mainBranchId($shop);
    }

    /** Every known test website: the audited list plus the ones added by setting. */
    public static function sites(): array
    {
        return self::VERIFIED + self::extraSites();
    }

    /** The test websites switched on now. */
    public static function enrolled(): array
    {
        return self::targets((string) config('ra_quick_models.targets', '')) + self::extraSites();
    }

    /**
     * For payments already taken: a site removed from the setting must still be able to settle and send its receipt.
     * The host, shop and branch come from the saved payment, never from a browser.
     */
    public static function recordedSite(string $host, int $shop, int $branch): bool
    {
        $known = self::sites()[$host] ?? null;
        if ($known !== null) return $known === [$shop, $branch];
        return !in_array($shop, array_column(self::VERIFIED, 0), true) && RaCollectionRollout::recordedHost($shop, $host)
            && DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $shop)->exists();
    }

    public static function checkoutShop(int $shop): bool
    {
        if ($shop === 3 || in_array($shop, array_column(self::extraSites(), 0), true)) return true;
        foreach (config('ra_quick_models.checkout_sites', []) as $host=>$tuple) {
            if ((self::VERIFIED[$host] ?? null) === $tuple && ($tuple[0] ?? null) === $shop) return true;
        }
        return false;
    }

    public static function eligible(int $shop): bool
    {
        $host = (string)StorefrontTenant::domain();
        $checkout = config('ra_quick_models.checkout_sites', []) + self::extraSites();
        if ($shop !== 3 && ($checkout[$host] ?? null) !== (self::sites()[$host] ?? false)) return false;
        return self::catalogueEligible($shop);
    }

    private static function catalogueEligible(int $shop): bool
    {
        $host = (string) StorefrontTenant::domain();
        $pilot = config('ra_quick_models.phonelabs') && $shop === 3 && $host === 'testweb.phonelabs.co.uk';
        $target = self::enrolled()[$host] ?? null;
        if (!$pilot && !$target) return false;
        $site = RaStaffPortalOrigin::site();
        if (!$site || !StorefrontTenant::bound() || StorefrontTenant::shop() !== $shop
            || $site->host !== $host || (int)$site->ra_shop_id !== $shop
            || !request()->isSecure() || request()->getHost() !== $host
            || request()->attributes->get(RaDedicatedStorefront::ORIGIN) !== true
            || request()->attributes->get(RaDedicatedStorefront::CUSTOMER) !== true) return false;
        $branch = StorefrontTenant::branch();
        if ((self::sites()[$host] ?? null) !== [$shop,$branch]) return false;
        // Two audited rows have no default. Require the same resolved public branch.
        $default = in_array($host,self::NULL_DEFAULTS,true) ? null : $branch;
        $matches = static fn ($value) => ($value === null ? null : (int)$value) === $default;
        if (!$matches($site->default_branch_id)) return false;

        $rows = DB::table('ra_frontend_sites')->where('host',$host)
            ->get(['id','ra_shop_id','default_branch_id','status','preview_only','storefront_enabled']);
        $row = $rows->first();
        return $rows->count() === 1 && (int)$row->id === (int)$site->id
            && (int)$row->ra_shop_id === $shop && $matches($row->default_branch_id)
            && $row->status === 'active' && $row->storefront_enabled && (string)$row->preview_only === '0'
            && !DB::table('ra_storefront_domains')->where('domain',$host)->where('ra_shop_id','<>',$shop)->exists()
            && DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()
            && DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)
                ->where('is_active',true)->whereNull('deleted_at')->exists();
    }

    /** The look only, on any shop's own signed testweb. Payment and checkout rules keep using eligible(). */
    private static function lookEligible(int $shop): bool
    {
        if (self::catalogueEligible($shop)) return true;
        $host = (string) StorefrontTenant::domain();
        $site = RaStaffPortalOrigin::site();
        return config('ra_quick_models.all_testwebs') && RaCollectionRollout::isTestweb($host)
            && $site && StorefrontTenant::bound() && StorefrontTenant::shop() === $shop
            && $site->host === $host && (int)$site->ra_shop_id === $shop
            && $site->status === 'active' && $site->storefront_enabled
            && request()->isSecure() && request()->getHost() === $host
            && request()->attributes->get(RaDedicatedStorefront::ORIGIN) === true
            && request()->attributes->get(RaDedicatedStorefront::CUSTOMER) === true
            && !DB::table('ra_storefront_domains')->where('domain',$host)->where('ra_shop_id','<>',$shop)->exists();
    }

    public static function page(string $html, int $shop, string $nonce): string
    {
        if ((!config('ra_quick_models.phonelabs') && !config('ra_quick_models.targets')
            && !config('ra_quick_models.all_testwebs'))
            || !str_contains($html, 'function sourceProducts()')
            || !str_contains($html, 'class="maintabs"')) return $html;

        $at = strripos($html, '</body>');
        if ($at === false) return $html;
        $dir = resource_path('views/ra/website/quick-models/');
        try {
            if (!self::lookEligible($shop)) return $html;
            $candidate = RaTestwebCatalogueUx::render(RaTestwebBasketUx::render(self::contact($html)));
            $at = strripos($candidate, '</body>');
            $css = file_get_contents($dir.'picker.css');
            $js = file_get_contents($dir.'picker.js');
            $icons = json_decode(file_get_contents($dir.'marks.json'), true, 16, JSON_THROW_ON_ERROR);
            $marks = array_intersect_key($icons, array_flip(self::catalogueEligible($shop) ? self::methods($shop) : []));
            $js = str_replace(['__RA_MARKS__','/*__RA_POLICY_ALIASES__*/[]'], [
                json_encode($marks, JSON_HEX_TAG | JSON_THROW_ON_ERROR),
                json_encode(self::policyAliases($shop), JSON_HEX_TAG | JSON_THROW_ON_ERROR),
            ], $js);
            $tag = '<style nonce="'.$nonce.'">'.$css.'</style><script nonce="'.$nonce.'">'.$js.'</script>';
            return substr_replace($candidate, $tag, $at, 0);
        } catch (\Throwable $e) {
            report($e);
            return $html;
        }
    }

    /** A policy for another domain is visible only when both signed testweb aliases are verified for this exact shop/branch. */
    private static function policyAliases(int $shop): array
    {
        $host = (string) StorefrontTenant::domain();
        $branch = StorefrontTenant::branch();
        $scope = [$shop, $branch];
        if ((self::VERIFIED[$host] ?? null) !== $scope) return [];
        $candidates = array_keys(array_filter(self::VERIFIED, static fn ($pair) => $pair === $scope));
        if (count($candidates) < 2) return [];
        $valid = [];
        foreach ($candidates as $alias) {
            $rows = DB::table('ra_frontend_sites')->where('host', $alias)
                ->get(['ra_shop_id','default_branch_id','status','preview_only','storefront_enabled']);
            $row = $rows->first();
            if ($rows->count() === 1 && (int) $row->ra_shop_id === $shop && (int) $row->default_branch_id === $branch
                && $row->status === 'active' && (bool) $row->storefront_enabled && !(bool) $row->preview_only
                && !DB::table('ra_storefront_domains')->where('domain', $alias)->where('ra_shop_id', '<>', $shop)->exists()) {
                $valid[] = $alias;
            }
        }
        if (!in_array($host, $valid, true)) return [];
        return array_values(array_map(static fn ($alias) => substr($alias, 8), array_diff($valid, [$host])));
    }

    // Adapt #451 only on enrolled pages. Keep #453's existing form key and wire payload.
    // An upstream template that already uses fullName is left intact.
    private static function contact(string $html): string
    {
        if (!config('ra_quick_models.full_name')) return $html;
        $pair = '<div class="formgrid twocol">'."\${field('First name *','first','First name')}\${field('Last name *','last','Last name')}</div>";
        if (substr_count($html,$pair) !== 1) return $html;
        $edits = [
            $pair => "\${field('Full name *','first','Full name')}",
            'S.form.first?.trim()&&S.form.last?.trim()' => 'S.form.first?.trim()',
            "[S.form.first,S.form.last].filter(Boolean).join(' ')" => "String(S.form.first||'').trim()",
            "[S.form.first,S.form.last].map(v=>v.trim()).join(' ')" => "String(S.form.first||'').trim()",
        ];
        foreach ($edits as $from=>$to) if (!str_contains($html,$from)) return $html;
        return strtr($html,$edits);
    }

    private static function methods(int $shop): array
    {
        $additional = $shop !== 3 && self::eligible($shop) && config('ra_stripe.mode') === 'live';
        if ($additional ? !RaTestwebPaymentReview::scoped($shop) : RaPaymentMethods::topMobileOnlineHold($shop)) return [];

        try {
            $sections = RaWebsiteSections::publicSections($shop) ?? ['repair','buy','accessories'];
            $pay = app(RaPaymentMethods::class);
            $repair = app(RaWebsiteHome::class)->publicRepair($shop) ?? [];
            $options = $repair['paymentOptions'] ?? [];
            $methods = [];
            $online = false;
            if (in_array('repair', $sections, true)) {
                $online = ($repair['collectReturn']['enabled'] ?? false)
                    && ($repair['collectReturn']['onlinePaymentAvailable'] ?? false);
                foreach (['store'=>'store', 'postal'=>'postal', 'atHome'=>'home'] as $way=>$key) {
                    if (($repair[$way]['enabled'] ?? false) && ($options[$key]['online'] ?? false)) $online = true;
                }
                if ($online) $methods = $pay->eligible($shop, 'repair');
            }
            // Match the online repair checkout before folding in retail permissions.
            // publicPayments() gates instalment copy, not Stripe's payment method.
            $klarna = in_array('klarna', $methods, true);
            if (array_intersect(['buy','accessories'], $sections)
                && ($repair['retailPayment']['online'] ?? app(RaStorefrontOnlinePay::class)->available($shop))) {
                $methods = array_merge($methods, $pay->eligible($shop, 'buy'));
            }
            if ($additional) $klarna = in_array('klarna', $methods, true);
            $wallets = app(RaWebsiteWallets::class);
            $row = $wallets->configFor($shop) ? $wallets->row($shop) : null;
            return self::marks($methods, $row, $klarna);
        } catch (\Throwable $e) {
            report($e);
            return [];
        }
    }

    public static function marks(array $methods, ?object $wallets, bool $klarna): array
    {
        $out = in_array('card', $methods, true) ? ['visa','mastercard'] : [];
        if ($klarna && in_array('klarna', $methods, true)) $out[] = 'klarna';
        foreach (['apple_pay','google_pay'] as $key) {
            if (!empty($wallets->$key) && in_array($key, $methods, true)) $out[] = $key;
        }
        return $out;
    }
}
