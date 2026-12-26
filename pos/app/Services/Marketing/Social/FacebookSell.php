<?php

namespace App\Services\Marketing\Social;

use App\Models\User;
use App\Services\AgentPro\{EvaHands, EvaVoice};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Validation\ValidationException;

/**
 * A Facebook Marketplace listing for a phone in stock, written from what the POS holds. The person posts it themselves: there is no way
 * from here into anyone's Facebook account. "The Page" is a pretend one, kept in our own table, until a real Facebook app exists.
 */
final class FacebookSell
{
    public const CONDITIONS = ['new' => 'New', 'like_new' => 'Used - like new', 'good' => 'Used - good', 'fair' => 'Used - fair'];

    public static function on(int $shop): bool
    {
        static $yes = false; // only a yes is remembered
        return $shop > 0 && EvaVoice::named((string) config('ra_facebook_sell.shops'), $shop) && Social::on($shop) && ($yes = $yes || Schema::hasTable('ra_facebook_listings'));
    }

    public static function for(?User $u): bool { return Social::for($u) && self::on((int) $u->ra_shop_id); }

    public static function forEva(object $u): bool { return $u instanceof User && self::for($u) && EvaHands::on($u); }

    /** Phones and other single devices on the shelf with a price, the newest first. */
    public static function phones(int $shop): Collection
    {
        return DB::table('ra_products as p')->join('ra_stocks as s', 's.ra_product_id', '=', 'p.id')->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')
            ->where('p.ra_shop_id', $shop)->where('s.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.serialized', 1)->where('p.ask_quote', 0)->where('p.price_pence', '>', 0)
            ->groupBy('p.id', 'p.name', 'p.price_pence', 'p.website_price_pence', 'd.condition', 'd.grade', 'd.colour', 'd.storage_gb')->havingRaw('SUM(s.quantity) > 0')->orderByDesc('p.id')->limit(500)
            ->get(['p.id', 'p.name', 'p.price_pence', 'p.website_price_pence', 'd.condition', 'd.grade', 'd.colour', 'd.storage_gb', DB::raw('SUM(s.quantity) as stock')])
            ->each(function ($p) { $p->pence = (int) ($p->website_price_pence ?: $p->price_pence); $p->name = self::clean($p->name); });
    }

    public static function find(int $shop, int $id): ?object
    {
        $l = DB::table('ra_facebook_listings')->where('ra_shop_id', $shop)->where('id', $id)->first();
        return $l ? self::full($l, self::phones($shop)) : null;
    }

    public static function all(int $shop): Collection
    {
        $phones = self::phones($shop);
        return DB::table('ra_facebook_listings')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(200)->get()->map(fn ($l) => self::full($l, $phones));
    }

    private static function full(object $l, Collection $phones): object
    {
        $l->photos = array_map('intval', json_decode((string) $l->photos, true) ?: []); $p = $phones->firstWhere('id', $l->ra_product_id);
        $l->sold = !$p; $l->now_pence = $p->pence ?? null; $l->price = Facts::pounds((int) $l->price_pence);
        return $l;
    }

    /** No IMEI or serial number goes on Facebook, even when someone typed one into the product name. */
    private static function clean(string $s): string
    {
        return trim(preg_replace('/\s{2,}/', ' ', preg_replace('/\b(imei|serial|s\/n)\b[:\s#]*\S*/iu', '', preg_replace('/\b\d{14,17}\b/', '', $s))), " -,\t\n");
    }

    /** Facebook's four choices, from the shop's own condition or grade. Anything else is left for the person. */
    private static function condition(object $p): ?string
    {
        $c = strtolower(trim((string) ($p->condition ?: $p->grade)));
        return match (true) {
            $c === '' || preg_match('/fault|spare|broken|crack/', $c) => null,
            (bool) preg_match('/^(brand )?new$|sealed/', $c) => 'new', (bool) preg_match('/like new|pristine|excellent|^a\+?$/', $c) => 'like_new',
            (bool) preg_match('/good|^b\+?$/', $c) => 'good', (bool) preg_match('/fair|average|well used|^c$/', $c) => 'fair', default => null,
        };
    }

    /** @return array{title:string, words:string, condition:?string} */
    private static function text(int $shop, object $p, ?string $extra = null): array
    {
        $s = Facts::shop($shop); $b = Facts::branch($shop); $where = $b && $b->city && stripos($s->name, $b->city) === false ? "$s->name in $b->city" : $s->name; $title = $p->name;
        $size = $p->storage_gb ? ($p->storage_gb >= 1024 && $p->storage_gb % 1024 === 0 ? ($p->storage_gb / 1024).'TB' : $p->storage_gb.'GB') : '';
        foreach ([$size, trim((string) $p->colour)] as $x) if ($x !== '' && !str_contains(strtolower(str_replace(' ', '', $title)), strtolower(str_replace(' ', '', $x)))) $title .= " $x";
        $title = mb_substr($title, 0, 100); $c = self::clean(trim((string) $p->condition)); $lines = ["$title, for sale at $where."];
        if ($c !== '') $lines[] = 'Condition: '.lcfirst($c).'.';
        if ($extra) $lines[] = $extra;
        $lines[] = 'We are a phone shop and it is in stock now. Send us a message with any question, or to come and see it.';

        return ['title' => $title, 'words' => implode("\n", $lines), 'condition' => self::condition($p)];
    }

    /** Writes it, or opens the one already there. Writing it also puts it on the pretend Page, so there is nothing more to press. */
    public static function write(User $u, int $product, ?string $extra = null, bool $again = false): object
    {
        $shop = (int) $u->ra_shop_id; $p = self::phones($shop)->firstWhere('id', $product); if (!$p) throw ValidationException::withMessages(['phone' => 'That phone is not in stock with a price any more.']);
        $extra = trim(self::clean(mb_substr(strip_tags((string) $extra), 0, 300))); if ($extra !== '' && !preg_match('/[.!?]$/', $extra)) $extra .= '.'; $extra = Facts::cap($extra);
        $key = ['ra_shop_id' => $shop, 'ra_product_id' => $product]; $have = DB::table('ra_facebook_listings')->where($key)->first(); $now = ['updated_at' => now()];
        if (!$have) {
            $new = DB::table('ra_facebook_listings')->insertOrIgnore($key + self::text($shop, $p, $extra) + ['price_pence' => $p->pence, 'page_at' => now(), 'created_by' => $u->id, 'created_at' => now()] + $now);
            $have = DB::table('ra_facebook_listings')->where($key)->first(); if ($new) Social::log($u->id, $shop, 'marketing.facebook_listing_written', ['listing' => $have->id, 'page' => 'pretend']);
        } elseif ($again) {
            DB::table('ra_facebook_listings')->where('id', $have->id)->update(self::text($shop, $p, $extra) + ['price_pence' => $p->pence, 'page_at' => $have->page_at ?? now()] + $now);
        } elseif ($extra !== '' && !str_contains($have->words, $extra)) {
            DB::table('ra_facebook_listings')->where('id', $have->id)->update(['words' => mb_substr($have->words."\n".$extra, 0, 4000)] + $now);
        }
        return self::find($shop, (int) $have->id);
    }

    public static function save(int $shop, int $id, array $d): void
    {
        DB::table('ra_facebook_listings')->where('ra_shop_id', $shop)->where('id', $id)->update(['title' => $d['title'], 'words' => $d['words'], 'condition' => $d['condition'] ?? null, 'updated_at' => now()]);
    }

    /** @param list<UploadedFile> $files */
    public static function addPhotos(User $u, int $id, array $files): void
    {
        $l = self::find((int) $u->ra_shop_id, $id); $most = (int) config('ra_facebook_sell.most_photos');
        if (count($l->photos) + count($files) > $most) throw ValidationException::withMessages(['photos' => "Up to $most photos. Take one off first."]);
        foreach ($files as $f) $l->photos[] = PostPicture::photo((int) $u->ra_shop_id, (int) $u->id, $f);
        self::keep($l);
    }

    public static function dropPhoto(int $shop, int $id, int $photo): void
    {
        $l = self::find($shop, $id); $l->photos = array_values(array_diff($l->photos, [$photo])); self::keep($l);
    }

    private static function keep(object $l): void
    {
        DB::table('ra_facebook_listings')->where('id', $l->id)->update(['photos' => json_encode($l->photos), 'updated_at' => now()]);
    }

    public static function photo(object $l, int $photo): ?object
    {
        $j = in_array($photo, $l->photos, true) ? DB::table('ra_design_jobs')->where('ra_shop_id', $l->ra_shop_id)->where('id', $photo)->first() : null;
        return $j && str_starts_with((string) $j->result_mime, 'image/') && Storage::disk('local')->exists($j->result_path) ? $j : null;
    }

    public static function mark(int $shop, int $id, string $column, bool $on): void
    {
        DB::table('ra_facebook_listings')->where('ra_shop_id', $shop)->where('id', $id)->update([$column => $on ? now() : null, 'updated_at' => now()]);
    }

    /** The phone someone named: every word they said must be in its name, size, colour or condition. */
    public static function match(int $shop, string $said): Collection
    {
        $flat = fn (string $s) => ' '.trim(preg_replace('/[^a-z0-9+]+/', ' ', preg_replace('/(\d+)\s*(gb|tb)\b/', '$1$2', strtolower($s)))).' '; $words = array_filter(explode(' ', trim($flat($said))), fn ($w) => !in_array($w, ['', 'the', 'a', 'an', 'my', 'our', 'phone', 'apple', 'samsung', 'in', 'one'], true));
        $hits = $words ? self::phones($shop)->filter(function ($p) use ($flat, $words) { $hay = $flat("$p->name ".($p->storage_gb ? "{$p->storage_gb}gb " : '')."$p->colour $p->condition"); foreach ($words as $w) if (!str_contains($hay, " $w ")) return false; return true; }) : collect();
        // "iPhone 13" means the iPhone 13, not the 13 Pro, when the shop has both.
        $plain = $hits->reject(fn ($p) => array_diff(array_intersect(explode(' ', trim($flat($p->name))), ['pro', 'max', 'plus', 'ultra', 'mini', 'fe', 'lite', 'air']), $words));

        return ($plain->isNotEmpty() ? $plain : $hits)->values();
    }
}
