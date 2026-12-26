<?php

namespace App\Services\Marketing\Social;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The picture that goes out with a post: a plain card in the shop's own words, or the shop's own photo. Made here; no picture service is called. */
final class PostPicture
{
    /** look => [background, circle, big line, small lines] */
    public const LOOKS = ['navy' => ['#0f2540', '#29405d', '#ffc933', '#ffffff'], 'yellow' => ['#ffc933', '#ffdc70', '#0f2540', '#0f2540'], 'mint' => ['#a9e8c9', '#c8f2dd', '#0f2540', '#0f2540'], 'white' => ['#ffffff', '#e9eef2', '#0f2540', '#52657b']];

    public static function ready(): bool
    {
        return function_exists('imagettftext') && is_file(self::font());
    }

    private static function font(): string { return resource_path('pos-fonts/inter-700.ttf'); }

    /** Saves the card as a finished design of the shop, so the posting that already exists can send it. */
    public static function card(int $shop, int $user, array $art): int
    {
        if (!self::ready()) throw ValidationException::withMessages(['post' => 'The picture could not be made on this server. Add your own photo instead.']);
        [$bg, $ring, $big, $small] = array_map(fn ($h) => sscanf($h, '#%02x%02x%02x'), self::LOOKS[$art['look'] ?? 'navy'] ?? self::LOOKS['navy']);
        $i = imagecreatetruecolor(1080, 1080); $c = fn ($x) => imagecolorallocate($i, ...$x);
        imagefilledrectangle($i, 0, 0, 1080, 1080, $c($bg)); imagefilledellipse($i, 900, 200, 860, 860, $c($ring));
        $y = 470; $big = $c($big); $small = $c($small);
        foreach ([[(string) ($art['big'] ?? ''), 104, $big], [(string) ($art['mid'] ?? ''), 58, $small], [(string) ($art['low'] ?? ''), 44, $small]] as [$text, $size, $ink]) {
            foreach (self::lines($text, $size, 920) as $line) { imagettftext($i, $size * .75, 0, 80, $y, $ink, self::font(), $line); $y += (int) round($size * 1.18); }
            $y += 14;
        }
        ob_start(); imagepng($i, null, 7); $bytes = ob_get_clean(); imagedestroy($i);

        return self::keep($shop, $user, $bytes, 'png', 'image/png');
    }

    private static function lines(string $text, int $size, int $wide): array
    {
        $out = []; $line = '';
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $try = trim("$line $w"); $box = imagettfbbox($size * .75, 0, self::font(), $try);
            if ($line !== '' && $box[2] - $box[0] > $wide) { $out[] = $line; $line = $w; } else $line = $try;
        }
        return array_slice($line === '' ? $out : [...$out, $line], 0, 4);
    }

    /** The shop's own photo, saved again as a plain JPEG so hidden details such as where it was taken are gone. */
    public static function photo(int $shop, int $user, UploadedFile $file): int
    {
        if (!function_exists('imagecreatefromstring')) throw ValidationException::withMessages(['photo' => 'Photos can not be added on this server.']);
        $from = (string) $file->getRealPath(); $info = @getimagesize($from); $src = $info && $info[0] * $info[1] <= 50_000_000 ? @imagecreatefromstring((string) file_get_contents($from)) : false;
        if (!$src) throw ValidationException::withMessages(['photo' => 'That photo could not be read. Use a JPG, PNG or WebP picture.']);
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') && ($rot = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($from)['Orientation'] ?? 1)] ?? 0)) $src = imagerotate($src, $rot, 0);
        $w = imagesx($src); $h = imagesy($src); $scale = min(1, 1600 / max($w, $h)); $nw = max(1, (int) round($w * $scale)); $nh = max(1, (int) round($h * $scale));
        $flat = imagecreatetruecolor($nw, $nh); imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255)); imagecopyresampled($flat, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start(); imagejpeg($flat, null, 86); $bytes = ob_get_clean(); imagedestroy($src); imagedestroy($flat);

        return self::keep($shop, $user, $bytes, 'jpg', 'image/jpeg');
    }

    private static function keep(int $shop, int $user, string $bytes, string $ext, string $mime): int
    {
        $path = "marketing/$shop/post-".Str::lower(Str::random(24)).".$ext"; Storage::disk('local')->put($path, $bytes);
        return (int) DB::table('ra_design_jobs')->insertGetId(['ra_shop_id' => $shop, 'product_key' => 'week-post', 'kind' => 'banner', 'provider' => 'pos', 'prompt' => 'Made in the week plan', 'size' => '1080x1080', 'status' => 'done',
            'cost_pence' => 0, 'price_pence' => 0, 'result_path' => $path, 'result_mime' => $mime, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    }
}
