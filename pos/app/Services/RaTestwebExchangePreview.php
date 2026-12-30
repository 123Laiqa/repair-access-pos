<?php

namespace App\Services;

use App\Support\StorefrontTenant;

/** Indicative basket only. No routes, order creation, stock reservation or merchant access. */
final class RaTestwebExchangePreview
{
    public const HOST = 'testweb.5gconnect.co.uk';
    public const SHOP = 19;
    public const BRANCH = 23;

    public static function enabled(int $shop): bool
    {
        return config('ra_exchange.fiveg_review') === true
            && $shop === self::SHOP && StorefrontTenant::bound()
            && StorefrontTenant::domain() === self::HOST
            && StorefrontTenant::shop() === self::SHOP && StorefrontTenant::branch() === self::BRANCH
            && RaQuickModels::eligible($shop);
    }

    public static function page(string $html, int $shop, string $nonce): string
    {
        try {
            if (!self::enabled($shop) || str_contains($html,'ra 5G exchange estimate only')) return $html;
            foreach (['function basket(){','function sellOptions(){','function wizard(){','function createRecord(type){',
                'function buyCheckout(){','function selectedSellOffer(){','function addItem(','function action(a,v,el){',
                'ra signed testweb basket UX'] as $marker) {
                if (substr_count($html,$marker)!==1) return $html;
            }
            // Use the final native/theme functions, after the existing shared overlays.
            $at=strripos($html,'</body>');
            if ($at===false) return $html;
            $script=file_get_contents(resource_path('views/ra/website/5g-exchange-preview.js'));
            if ($script===false) return $html;
            return substr_replace($html,'<script nonce="'.$nonce.'">'.$script.'</script>',$at,0);
        } catch (\Throwable $error) {
            report($error);
            return $html;
        }
    }
}
