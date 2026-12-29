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

    private static function eligible(int $shop): bool
    {
        $host = (string) StorefrontTenant::domain();
        $pilot = config('ra_quick_models.phonelabs') && $shop === 3 && $host === 'testweb.phonelabs.co.uk';
        $target = self::targets((string) config('ra_quick_models.targets', ''))[$host] ?? null;
        if (!$pilot && !$target) return false;
        $site = RaStaffPortalOrigin::site();
        if (!$site || !StorefrontTenant::bound() || StorefrontTenant::shop() !== $shop
            || $site->host !== $host || (int)$site->ra_shop_id !== $shop
            || !request()->isSecure() || request()->getHost() !== $host
            || request()->attributes->get(RaDedicatedStorefront::ORIGIN) !== true
            || request()->attributes->get(RaDedicatedStorefront::CUSTOMER) !== true) return false;
        $branch = StorefrontTenant::branch();
        if (self::VERIFIED[$host] !== [$shop,$branch]) return false;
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

    public static function page(string $html, int $shop, string $nonce): string
    {
        if ((!config('ra_quick_models.phonelabs') && !config('ra_quick_models.targets'))
            || !str_contains($html, 'function sourceProducts()')
            || !str_contains($html, 'class="maintabs"')) return $html;

        $at = strripos($html, '</body>');
        if ($at === false) return $html;
        $dir = resource_path('views/ra/website/quick-models/');
        try {
            if (!self::eligible($shop)) return $html;
            $candidate = self::contact($html);
            $at = strripos($candidate, '</body>');
            $css = file_get_contents($dir.'picker.css');
            $js = file_get_contents($dir.'picker.js');
            $icons = json_decode(file_get_contents($dir.'marks.json'), true, 16, JSON_THROW_ON_ERROR);
            $channels = [];
            $marks = array_intersect_key($icons, array_flip(self::methods($shop, $channels)));
            foreach ($channels as $id=>$allowed) {
                if (isset($marks[$id])) $marks[$id]['channels'] = $allowed;
            }
            $js = str_replace('__RA_MARKS__', json_encode($marks, JSON_HEX_TAG | JSON_THROW_ON_ERROR), $js);
            $tag = '<style nonce="'.$nonce.'">'.$css.'</style><script nonce="'.$nonce.'">'.$js.'</script>';
            return substr_replace($candidate, $tag, $at, 0);
        } catch (\Throwable $e) {
            report($e);
            return $html;
        }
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

    private static function methods(int $shop, array &$channels): array
    {
        try {
            // Only called after the signed testweb registry check. A generic retail
            // setting alone cannot establish that the merchant can take online payments.
            if ($shop !== 3 && !RaTestwebPaymentReview::scoped($shop)) return [];
            $sections = RaWebsiteSections::publicSections($shop) ?? ['repair','buy','accessories'];
            $pay = app(RaPaymentMethods::class);
            $repair = app(RaWebsiteHome::class)->publicRepair($shop) ?? [];
            $review = $shop === 3 ? null : app(RaTestwebPaymentReview::class);
            $options = $repair['paymentOptions'] ?? [];
            $methods = [];
            $online = false;
            if (in_array('repair', $sections, true)) {
                $online = ($repair['collectReturn']['enabled'] ?? false)
                    && ($repair['collectReturn']['onlinePaymentAvailable'] ?? false);
                foreach (['store'=>'store', 'postal'=>'postal', 'atHome'=>'home'] as $way=>$key) {
                    if (($repair[$way]['enabled'] ?? false) && ($options[$key]['online'] ?? false)) $online = true;
                }
                if ($online) $methods = $review?->methods($shop,'repair') ?? $pay->eligible($shop, 'repair');
            }
            // Match the online repair checkout before folding in retail permissions.
            // publicPayments() gates instalment copy, not Stripe's payment method.
            $repairMethods = $methods;
            $retailMethods = [];
            $klarna = in_array('klarna', $methods, true);
            if (array_intersect(['buy','accessories'], $sections)
                && ($repair['retailPayment']['online'] ?? app(RaStorefrontOnlinePay::class)->available($shop))) {
                if (!$review || ($repair['retailPayment']['online'] ?? false)) {
                    $retailMethods = $review?->methods($shop,'buy') ?? $pay->eligible($shop, 'buy');
                    $methods = array_merge($methods, $retailMethods);
                }
            }
            $wallets = app(RaWebsiteWallets::class);
            $row = $wallets->configFor($shop) ? $wallets->row($shop) : null;
            if ($review) {
                foreach (self::marks($repairMethods, $row, false) as $id) $channels[$id] = ['repair'];
                foreach (self::marks($retailMethods, $row, false) as $id) {
                    $channels[$id] = array_merge($channels[$id] ?? [], array_intersect(['buy','accessories'], $sections));
                }
            }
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
