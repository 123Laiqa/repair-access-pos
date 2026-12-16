<?php

namespace App\Services\Marketing;

/** Keeps a generated SVG to plain drawing: no scripts, event handlers, outside links or embedded HTML. */
final class SvgSanitizer
{
    public static function clean(string $svg): ?string
    {
        if (!preg_match('/<svg\b.*<\/svg>/is', $svg, $m)) return null;
        $svg = $m[0];
        if (strlen($svg) > 400000) return null;
        $svg = preg_replace('/<\s*(script|foreignObject|iframe|object|embed|audio|video|image|use|a|style)\b.*?(<\/\s*\1\s*>|\/>)/is', '', $svg);
        $svg = preg_replace('/<\s*(script|foreignObject|iframe|object|embed|audio|video|image|use|a|style)\b[^>]*>/is', '', $svg);
        $svg = preg_replace('/\s(on[a-z]+|xlink:href|href)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $svg);
        $svg = preg_replace('/url\(\s*[\'"]?\s*(?!#)[^)]*\)/i', 'none', $svg);
        return str_contains(strtolower($svg), 'javascript:') ? null : $svg;
    }
}
