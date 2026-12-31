<?php

namespace App\Services;

use App\Services\AgentPro\EvaVoice;
use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\{DB, Storage};

/** The shop's website logo in the top bar and phone menu of the standard design. The dark foot of the page keeps the name in words. */
final class RaPlainLogo
{
    public static function page(string $html, int $shop): string
    {
        if (!EvaVoice::named((string) config('ra_plain_logo.shops'), $shop) || !RaCollectionRollout::isTestweb((string) StorefrontTenant::domain())
            || str_contains($html, 'id="ra-theme-branding"') || ($at = stripos($html, '</head>')) === false) return $html;
        $path = (string) DB::table('ra_shops')->where('id', $shop)->value('logo_path');
        if (!preg_match('~^'.$shop.'/logo-[a-z0-9]{16}\.(png|jpg|webp)$~D', $path) || !Storage::disk('local')->exists('website-media/'.$path)) return $html;
        $size = @getimagesizefromstring((string) Storage::disk('local')->get('website-media/'.$path));
        if (!$size || !$size[0] || !$size[1]) return $html;
        $logo = 'a.logo:not(.footer *)';
        $css = $logo.'{font-size:0;flex:none;height:62px;max-width:190px;aspect-ratio:'.$size[0].'/'.$size[1].';background:url("/website-media/'.$path.'") left center/contain no-repeat}'
            .'@media(max-width:700px){'.$logo.'{font-size:0;flex:none;height:52px;max-width:150px}}';
        return substr_replace($html, '<style id="ra-plain-logo">'.$css.'</style>', $at, 0);
    }
}
