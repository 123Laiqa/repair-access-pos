<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\{Auth, DB, Event, Http, Schema};
use Illuminate\Validation\ValidationException;
use Psr\Http\Message\RequestInterface;

/**
 * A test copy is a shop someone tries things out on with records brought from a shop's old POS (owner, 29 Dec 2026). The records may be
 * real people, so a test copy never emails, texts or messages anyone, never takes a card payment and never orders from a real supplier.
 */
final class TestCopy
{
    public const NO = 'This is a test copy, so nothing is sent to anyone and no card is charged.';
    /** What a signed-in person on a test copy may still reach: Eva's answers and the free postcode lookup. */
    private const MAY_REACH = ['generativelanguage.googleapis.com', 'api.postcodes.io', '127.0.0.1', 'localhost'];

    /** @return int[] */
    public static function ids(): array
    {
        if (app()->bound('ra.test_copies')) return app('ra.test_copies');
        try {
            $ids = DB::table('ra_shops')->where('test_copy', true)->pluck('id')->map(fn ($i) => (int) $i)->all();
        } catch (QueryException $e) {
            if (Schema::hasTable('ra_shops') && Schema::hasColumn('ra_shops', 'test_copy')) throw $e; // a real database fault must not open the gate
            return [];
        }
        app()->instance('ra.test_copies', $ids);
        return $ids;
    }

    public static function flush(): void
    {
        app()->forgetInstance('ra.test_copies');
    }

    public static function is(int|string|null $shop): bool
    {
        return $shop && in_array((int) $shop, self::ids(), true);
    }

    /** The person using the POS right now works in a test copy. */
    public static function here(): bool
    {
        return self::is(Auth::user()->ra_shop_id ?? null);
    }

    public static function stop(int|string|null $shop, string $field = 'test_copy'): void
    {
        if (self::is($shop)) throw ValidationException::withMessages([$field => self::NO]);
    }

    /** The last gate, whatever page or timer tried to send. */
    public static function boot(): void
    {
        Event::listen(MessageSending::class, function (MessageSending $e) {
            if (self::here()) return false;
            $to = array_map(fn ($a) => strtolower($a->getAddress()), [...$e->message->getTo(), ...$e->message->getCc(), ...$e->message->getBcc()]);
            if (self::ids() && $to && self::onlyHere($to)) return false;
        });
        Http::globalRequestMiddleware(function (RequestInterface $r) {
            if (self::here() && !in_array(strtolower($r->getUri()->getHost()), self::MAY_REACH, true)) throw new \RuntimeException(self::NO);
            return $r;
        });
    }

    /** An address known only from a test copy: its made-up logins, or a customer or supplier no real shop has. */
    private static function onlyHere(array $to): bool
    {
        if (DB::table('users')->whereIn('ra_shop_id', self::ids())->whereIn('email', $to)->exists()) return true;
        if (DB::table('users')->whereIn('email', $to)->exists()) return false;
        $known = fn (bool $in) => collect(['ra_customers', 'ra_suppliers'])->contains(fn ($t) => Schema::hasColumn($t, 'email')
            && DB::table($t)->{$in ? 'whereIn' : 'whereNotIn'}('ra_shop_id', self::ids())->whereIn('email', $to)->exists());
        return $known(true) && !$known(false);
    }
}
