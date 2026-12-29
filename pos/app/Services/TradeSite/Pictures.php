<?php

namespace App\Services\TradeSite;

/** Pictures for a trade website sit in the server's private storage with a list of which model and colour each one is for. */
final class Pictures
{
    private const TYPES = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg'];
    private const OURS = ['trade.js' => 'application/javascript', 'design-1.js' => 'application/javascript', 'design-2.js' => 'application/javascript', 'footer.js' => 'application/javascript', 'banners.js' => 'application/javascript', 'banners.css' => 'text/css', 'trade.css' => 'text/css', 'design-1.css' => 'text/css', 'design-2.css' => 'text/css'];

    /** @return list<array{m:string,c:string,f:string}> */
    public static function all(object $site): array
    {
        $j = @json_decode((string) @file_get_contents(TradeSite::dir($site).'/pictures.json'), true);
        return is_array($j) ? array_values(array_filter($j, fn ($p) => isset($p['m'], $p['c'], $p['f']))) : [];
    }

    public static function find(array $all, string $model, string $colour): ?string
    {
        foreach ($all as $p) if (strcasecmp($p['m'], $model) === 0 && strcasecmp($p['c'], $colour) === 0) return '/trade/assets/'.$p['f'];
        foreach ($all as $p) if (strcasecmp($p['m'], $model) === 0 && $p['c'] === '*') return '/trade/assets/'.$p['f'];
        return null;
    }

    /** @return array{0: string, 1: string}|null file and its type */
    public static function file(object $site, string $name): ?array
    {
        if (isset(self::OURS[$name])) return [resource_path('trade-site/'.$name), self::OURS[$name]];
        if (in_array($name, ['manrope.woff2', 'oswald.woff2'], true)) return [resource_path('storefront-themes/_fonts/'.$name), 'font/woff2'];
        if (!preg_match('/^[a-z0-9_-]{1,60}\.(webp|png|jpg)$/D', $name, $m)) return null;
        $f = TradeSite::dir($site).'/'.$name;
        return is_file($f) ? [$f, self::TYPES[$m[1]]] : null;
    }

    /** Changes when any of our own files do, so browsers fetch the new ones. */
    /** One of our own style or script files, to go inside the page. */
    public static function own(string $name): string
    {
        return isset(self::OURS[$name]) ? (string) file_get_contents(resource_path('trade-site/'.$name)) : '';
    }

    public static function version(): string
    {
        return substr(md5(implode('|', array_map(fn ($n) => (string) @filemtime(resource_path('trade-site/'.$n)), array_keys(self::OURS)))), 0, 10);
    }
}
