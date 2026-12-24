<?php

namespace App\Services\DevicePrices;

use App\Services\RepairPrices\RaRepairPriceSheet as Models;

/** Matches market prices to models however each side writes the name. Only for matching: names on screen are never changed. */
final class RaModelSpelling
{
    /** One spelling for the same model: "S23+" and "S23 Plus", "Z Flip 5" and "Flip5", "iPad Air 4" and "iPad Air (4th generation)", "A52 (A526)" and "A52". */
    public static function key(string $brand, string $model): string
    {
        // A maker's code in brackets names the same phone; a year does not. "A51 5G" keeps its 5G: that is another phone from "A51".
        if (preg_match('/\bA12\s*\(A127/i', $model)) $model = 'Galaxy A12 Nacho';
        $model = preg_replace('/\(\s*(?!20[012]\d\s*\))(sm-)?[a-z]?\d{3,4}[a-z]{0,2}\s*\)/i', ' ', $model);
        $m = ' '.preg_replace('/[^a-z0-9.]+/', ' ', str_replace('+', ' plus ', Models::modelKey($brand, $model))).' ';
        $m = preg_replace(['/ (inch|samsung|google|huawei|oneplus|apple|galaxy|wi fi)(?= )/', '/ (\d+)(st|nd|rd|th)( gen(eration)?)?(?= )/', '/ z? ?(flip|fold) ?(\d)/', '/ a (\d\d) /', '/(\d)xl /'], ['', ' g$1', ' $1$2', ' a$1 ', '$1 xl '], $m);
        $m = trim(preg_replace('/\s+/', ' ', $m));
        if (preg_match('/^iphone se\b(.*)$/', $m, $x)) return 'iphone se g'.(preg_match('/2022|g3|\b3\b/', $x[1]) ? 3 : (preg_match('/2020|g2|\b2\b/', $x[1]) ? 2 : (preg_match('/2016|g1|\b1\b/', $x[1]) ? 1 : 0)));
        if ($m === 'iphone 17 air') return 'iphone air';
        if (str_starts_with($m, 'ipad')) {
            $m = preg_replace(['/ 20[12]\d$/', '/^ipad (air|mini) (\d)$/'], ['', 'ipad $1 g$2'], $m);
            return ['ipad a16 11' => 'ipad a16', 'ipad pro 11 m1' => 'ipad pro 11 g3', 'ipad air 11 m4' => 'ipad air 11 g8', 'ipad air 13 m4' => 'ipad air 13 g8'][$m] ?? $m;
        }
        // Sold only as 5G, so the name with and without it is one phone.
        if (preg_match('/^(a2[56]|a3[3-6]|a42|a52s|a5[3-6]|a90|s2[1-6].*|flip\d|fold\d) 5g$/', $m, $x)) $m = $x[1];
        return $m;
    }
}
