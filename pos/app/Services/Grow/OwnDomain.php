<?php

namespace App\Services\Grow;

use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A shop without its own website address is asked to choose one. Nothing is bought: we look at the choice and answer the shop. */
final class OwnDomain
{
    public const STATUS = ['asked' => 'Waiting for us to check', 'checked' => 'Free to buy', 'taken' => 'Taken, please choose another', 'done' => 'Set up'];

    public static function has(int $shop): bool
    {
        if (DB::table('ra_storefront_domains')->where('ra_shop_id', $shop)->exists() || trim((string) DB::table('ra_shops')->where('id', $shop)->value('website_url')) !== '') return true;
        $ours = array_filter(['phonelabsburnley.co.uk', trim((string) config('ra_storefront_themes.sites_domain'), '.')]);
        return DB::table(RaFrontendSites::TABLE)->where('ra_shop_id', $shop)->where('status', '!=', 'released')->pluck('host')
            ->contains(fn ($h) => !array_filter($ours, fn ($o) => $h === $o || str_ends_with($h, ".$o")));
    }

    public static function choice(int $shop): ?object
    {
        return DB::table('ra_domain_choices')->where('ra_shop_id', $shop)->first();
    }

    /** Shown once in each sign-in, to the owner, until they choose or press Not now. */
    public static function remind(?object $u): bool
    {
        if (!Grow::for('domain', $u) || $u->ra_role !== 'owner' || session('ra_domain_later') || request()->routeIs('ra.domain*')) return false;
        $c = self::choice((int) $u->ra_shop_id);
        return (!$c || $c->status === 'taken') && !self::has((int) $u->ra_shop_id);
    }

    public static function save(object $u, string $typed, bool $owned): string
    {
        $d = preg_replace(['~^\s*(https?://)?(www\.)?~i', '~[/?#].*$~s'], '', trim($typed)); $d = strtolower(rtrim(preg_replace('/\s+/', '', $d), '.'));
        if ($d !== '' && !str_contains($d, '.')) $d .= '.co.uk';
        if (!RaFrontendSites::validHost($d) || strlen($d) > 100) throw ValidationException::withMessages(['domain' => 'Type a name like mikesphones.co.uk. Use letters, numbers and dashes only.']);
        DB::table('ra_domain_choices')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id], ['domain' => $d, 'owned' => $owned, 'status' => 'asked', 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        Grow::audit($u, 'domain.chosen', ['domain' => $d, 'owned' => $owned]);
        return $d;
    }
}
