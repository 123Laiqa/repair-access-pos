<?php

namespace App\Services\TradeSite;

/** POS records are often typed in capitals ("APPLE", "15 PRO MAX"). The website shows them the way people write them. */
final class Names
{
    public const GRADES = ['New' => ['New', 'Never used.'], 'A+' => ['Grade A+', 'Looks like new.'], 'A' => ['Grade A', 'Very light marks at most.'], 'B' => ['Grade B', 'Light scratches you can see up close.'], 'C' => ['Grade C', 'Clear signs of use. Works fully.']];
    private const KEEP = ['SE', 'FE', 'XR', 'XS', 'GT', '5G', '4G', 'LTE', 'GPS', 'HP', 'LG', 'TCL', 'ZTE', 'HTC', 'II', 'III'];
    private const FIXED = ['iphone' => 'iPhone', 'ipad' => 'iPad', 'ipod' => 'iPod', 'macbook' => 'MacBook', 'oneplus' => 'OnePlus', 'airpods' => 'AirPods', 'wifi' => 'WiFi', 'wi-fi' => 'WiFi'];
    private const HEX = ['black' => '#33363c', 'midnight' => '#23282f', 'graphite' => '#54534f', 'grey' => '#8d8f8e', 'gray' => '#8d8f8e', 'silver' => '#d9dadb', 'white' => '#f1efe9', 'starlight' => '#f2ebdd', 'cream' => '#f0e6d2', 'gold' => '#cdb093', 'desert' => '#cdb093', 'natural' => '#b9b4aa', 'titanium' => '#b9b4aa',
        'purple' => '#6b5f78', 'lavender' => '#c9c0dd', 'violet' => '#7d6b9e', 'blue' => '#8fb0cc', 'navy' => '#2b3a55', 'green' => '#7f9d86', 'mint' => '#bfe0d0', 'teal' => '#4d9a9b', 'yellow' => '#f2d86b', 'orange' => '#e58b4a', 'coral' => '#f0826a', 'red' => '#b4282f', 'pink' => '#eab8bf', 'rose' => '#dfb3a8', 'bronze' => '#a37d5e', 'brown' => '#7d5f4a'];

    public static function words(string $s): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
        if ($s === '') return '';
        $caps = $s === mb_strtoupper($s) || $s === mb_strtolower($s);
        $out = array_map(function ($w) use ($caps) {
            if ($f = self::FIXED[strtolower($w)] ?? null) return $f;
            if (!$caps || in_array(strtoupper($w), self::KEEP, true)) return $caps ? strtoupper($w) : $w;
            return mb_strtoupper(mb_substr($w, 0, 1)).mb_strtolower(mb_substr($w, 1));
        }, explode(' ', $s));
        return implode(' ', $out);
    }

    /** "DEEP PURPLE" reads better as "Deep purple" beside a phone, but brand and model keep their capitals. */
    public static function brand(string $make): string
    {
        return self::words($make);
    }

    public static function model(string $make, string $model, string $type): string
    {
        $m = self::words($model);
        if (strcasecmp(trim($make), 'apple') === 0) return stripos($type, 'phone') !== false && !preg_match('/^(iPhone|iPad|iPod|MacBook)/', $m) ? 'iPhone '.$m : $m;
        $b = self::words($make);
        return $b === '' || stripos($m, $b) === 0 ? $m : $b.' '.$m;
    }

    public static function size(string $s): string
    {
        $s = strtoupper(preg_replace('/\s+/', '', $s) ?? '');
        return preg_match('/^\d+$/D', $s) ? $s.'GB' : $s;
    }

    public static function grade(string $g): string
    {
        $g = trim(preg_replace('/^grade\s*/i', '', trim($g)) ?? '');
        foreach (array_keys(self::GRADES) as $k) if (strcasecmp($g, $k) === 0) return $k;
        return self::words($g);
    }

    public static function hex(string $colour): string
    {
        $words = array_reverse(preg_split('/[\s\/-]+/', strtolower($colour)) ?: []);
        foreach ($words as $w) if (isset(self::HEX[$w])) return self::HEX[$w];
        return '#9aa4a6';
    }
}
