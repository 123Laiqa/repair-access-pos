<?php

namespace App\Services\Phones;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The shop's logo for its papers. It is kept privately as one small JPEG, so any PDF or receipt can use it as it is. */
final class Papers
{
    /** @return array{0: string, 1: int, 2: int}|null the picture, its width and its height */
    public static function logo(int $shop): ?array
    {
        $f = (string) PhoneRules::shop($shop)['logo'];
        if (!preg_match('/^\d+-[a-z0-9]{16}\.jpg$/D', $f) || !str_starts_with($f, $shop.'-')) return null;
        $b = Storage::disk('local')->get('paper-logos/'.$f);
        $i = $b ? @getimagesizefromstring($b) : false;
        return $i && $i[2] === IMAGETYPE_JPEG ? [$b, $i[0], $i[1]] : null;
    }

    public static function dataUri(int $shop): ?string
    {
        return ($l = self::logo($shop)) ? 'data:image/jpeg;base64,'.base64_encode($l[0]) : null;
    }

    /** Saves a new logo and gives its name for the rules. */
    public static function keep(int $shop, UploadedFile $file): string
    {
        $i = $file->isValid() ? @getimagesize($file->getRealPath()) : false;
        if (!$i || !in_array($i[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) PhoneTrade::no('Choose a PNG, JPG or WebP picture.', 'logo');
        if ($i[0] > 5000 || $i[1] > 5000 || $i[0] < 20 || $i[1] < 20) PhoneTrade::no('That picture is too big or too small. Use one up to 5000 pixels wide.', 'logo');
        $from = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (!$from) PhoneTrade::no('That picture could not be read. Try another one.', 'logo');
        $by = min(1, 640 / $i[0], 240 / $i[1]);
        [$w, $h] = [max(1, (int) round($i[0] * $by)), max(1, (int) round($i[1] * $by))];
        $to = imagecreatetruecolor($w, $h);
        imagefill($to, 0, 0, imagecolorallocate($to, 255, 255, 255)); // paper is white, and a see-through logo would print black
        imagecopyresampled($to, $from, 0, 0, 0, 0, $w, $h, $i[0], $i[1]);
        ob_start(); imagejpeg($to, null, 90); $jpg = (string) ob_get_clean();
        $name = $shop.'-'.Str::lower(Str::random(16)).'.jpg';
        if (!Storage::disk('local')->put('paper-logos/'.$name, $jpg)) PhoneTrade::no('The logo could not be saved. Try again.', 'logo');
        return $name;
    }

    public static function drop(int $shop, string $name): void
    {
        if (preg_match('/^\d+-[a-z0-9]{16}\.jpg$/D', $name) && str_starts_with($name, $shop.'-')) Storage::disk('local')->delete('paper-logos/'.$name);
    }

    /** Draws the logo at the top of the first page. Everything else then starts this much lower. */
    public static function top(PhonePdf $p, int $shop): int
    {
        if (!$l = self::logo($shop)) return 0;
        $by = min(46 / $l[2], 200 / $l[1]);
        $p->picture($l[0], $l[1], $l[2], 40, 822 - $l[2] * $by, $l[1] * $by, $l[2] * $by);
        return 44;
    }

    /** The shop's own words under a paper. */
    public static function end(PhonePdf $p, int $shop, string $rule): void
    {
        if (($t = trim((string) PhoneRules::shop($shop)[$rule])) === '') return;
        $p->y -= 10; $p->room(40);
        $p->para('Terms', 9, true);
        $p->para($t);
    }
}
