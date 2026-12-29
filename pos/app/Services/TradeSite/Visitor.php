<?php

namespace App\Services\TradeSite;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Who is looking at the trade website: its owner, a shop with an account, or anyone. Looked up again on every request. */
final class Visitor
{
    private const BUYER = 'ra_trade_site_buyer';
    private const OWNER = 'ra_trade_site_owner';

    private function __construct(public ?object $buyer = null, public ?object $owner = null) {}

    public static function from(Request $r, object $site): self
    {
        $s = $r->session();
        $o = $s->get(self::OWNER);
        if (is_array($o) && ($o['site'] ?? 0) === (int) $site->id && ($o['until'] ?? 0) > time()) {
            $u = User::find($o['id'] ?? 0);
            if (TradeSite::owns($site, $u) && hash_equals((string) $o['mark'], self::mark((string) $u->password))) return new self(null, $u);
            $s->forget(self::OWNER);
        }
        $b = $s->get(self::BUYER);
        if (!is_array($b) || ($b['site'] ?? 0) !== (int) $site->id) return new self();
        $row = DB::table('ra_trade_site_buyers')->where('ra_trade_site_id', $site->id)->where('id', $b['id'] ?? 0)->first();
        if (!$row || !hash_equals((string) $b['mark'], self::mark($row->password))) { $s->forget(self::BUYER); return new self(); }
        return new self($row);
    }

    /** Changes with the password, so a new password signs every other browser out. */
    private static function mark(string $hash): string
    {
        return substr(hash('sha256', $hash), 0, 20);
    }

    public static function enter(Request $r, object $site, object $buyer): void
    {
        $r->session()->regenerate(true);
        $r->session()->forget(self::OWNER);
        $r->session()->put(self::BUYER, ['site' => (int) $site->id, 'id' => (int) $buyer->id, 'mark' => self::mark($buyer->password)]);
    }

    public static function enterOwner(Request $r, object $site, User $u): void
    {
        $r->session()->regenerate(true);
        $r->session()->forget(self::BUYER);
        $r->session()->put(self::OWNER, ['site' => (int) $site->id, 'id' => (int) $u->id, 'mark' => self::mark((string) $u->password), 'until' => time() + 3600 * (int) config('ra_trade_site.owner_hours')]);
    }

    public static function leave(Request $r): void
    {
        $r->session()->forget([self::BUYER, self::OWNER]);
        $r->session()->regenerate(true);
    }

    public function who(): string
    {
        if ($this->owner) return 'owner';
        return $this->buyer ? $this->buyer->status : 'visitor'; // waiting, approved, declined or suspended
    }

    public function maySeePrices(): bool
    {
        return $this->owner !== null || $this->who() === 'approved';
    }

    public function needOwner(): User
    {
        abort_unless($this->owner, 403, 'Sign in as the shop owner first.');
        return $this->owner;
    }

    public function needApproved(): object
    {
        abort_unless($this->who() === 'approved', 403, 'Ordering opens when your trade account is approved.');
        return $this->buyer;
    }
}
