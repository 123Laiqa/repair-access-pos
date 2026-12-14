<?php

namespace App\Services;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

/**
 * Trade POS invited shops: a trader invites a retailer, the owner sets up their own account from a
 * single-use link, and the shop gets the core POS at the price Super Admin set for that trader (free by default).
 * No plan row is created, so nothing is ever charged from here.
 * The trader can pause and restore the invited shop's own till and new counter sales; nothing else.
 */
final class RaTradeInvites
{
    public const MANAGERS = ['owner', 'manager'];

    public static function enabled(): bool
    {
        return (bool) config('ra_trade_invites.enabled') && Schema::hasTable('ra_trade_invites');
    }

    /** A trader is an approved shop that sells to the trade. */
    public static function isTrader(int $shop): bool
    {
        return DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')
            ->whereIn('business_mode', ['trade', 'both'])->exists();
    }

    public static function validateInvite(array $in): array
    {
        $d = Validator::make($in, [
            'shop_name' => 'nullable|string|max:160', 'owner_name' => 'nullable|string|max:100',
            'email' => 'nullable|email:rfc|max:190', 'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255', 'city' => 'nullable|string|max:100', 'postcode' => 'nullable|string|max:20',
        ])->validate();
        // Only the email is needed for an emailed invite; with no email the trader gets a link to share (for example on WhatsApp).
        $d['email'] = strtolower(trim((string) ($d['email'] ?? ''))) ?: null;
        foreach (['shop_name', 'owner_name', 'phone', 'address', 'city', 'postcode'] as $k) $d[$k] = trim((string) ($d[$k] ?? '')) ?: null;
        $d['channel'] = $d['email'] ? 'email' : 'share';
        return $d;
    }

    private static function open($q)
    {
        return $q->where('status', 'sent')->where('expires_at', '>', now());
    }

    /** Refuses duplicates: an existing account, or a live invite from another trader. */
    private static function checkEmail(int $trader, string $email, ?int $exceptInvite = null): void
    {
        if (User::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already has a Repair Access account. Linking an existing shop to a trader is not available yet, so no invite was sent.']);
        }
        $other = self::open(DB::table('ra_trade_invites')->where('email', $email))->when($exceptInvite, fn ($q) => $q->where('id', '!=', $exceptInvite))->first();
        if ($other && (int) $other->trader_shop_id !== $trader) {
            throw ValidationException::withMessages(['email' => 'Another trader has already invited this email. A shop can have only one inviting trader for now.']);
        }
        if ($other) throw ValidationException::withMessages(['email' => 'You have already invited this email. Use Resend on the invite instead.']);
    }

    /** @return array{0:object,1:string} the invite and its setup link */
    public function invite(int $trader, int $actor, array $in): array
    {
        $d = self::validateInvite($in);
        return DB::transaction(function () use ($trader, $actor, $d) {
            DB::table('ra_shops')->where('id', $trader)->lockForUpdate()->first();
            if ($d['email']) self::checkEmail($trader, $d['email']);
            // The price is Super Admin's offer for this trader; the trader cannot set or change it.
            $terms = RaTradeInviteTerms::forTrader($trader);
            if (!$terms['invites_allowed']) {
                throw ValidationException::withMessages(['email' => 'Repair Access has not enabled shop invitations for your account. Please contact Repair Access.']);
            }
            $offer = RaTradeInviteTerms::available() ? ['offer_monthly_pence' => $terms['default_monthly_pence'], 'offer_source' => 'default', 'offer_set_at' => now()] : [];
            $token = Str::random(48);
            $id = DB::table('ra_trade_invites')->insertGetId($d + $offer + ['trader_shop_id' => $trader, 'invited_by' => $actor, 'status' => 'sent',
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::days()), 'sent_at' => now(), 'send_count' => 1,
                'created_at' => now(), 'updated_at' => now()]);
            self::audit($actor, $trader, 'trade_invite.sent', ['invite_id' => $id]);
            $invite = DB::table('ra_trade_invites')->find($id);
            $link = route('ra.trade-invite.show', ['token' => $token]);
            DB::afterCommit(fn () => $this->deliver($invite, $link));
            return [$invite, $link];
        });
    }

    /** A new link replaces the old one, which stops working. */
    public function resend(int $trader, int $actor, int $id): array
    {
        return DB::transaction(function () use ($trader, $actor, $id) {
            $invite = DB::table('ra_trade_invites')->where('id', $id)->where('trader_shop_id', $trader)->lockForUpdate()->first();
            abort_unless($invite, 404);
            if ($invite->status !== 'sent') throw ValidationException::withMessages(['invite' => 'Only an invite that has not been accepted or cancelled can be sent again.']);
            if ($invite->email) self::checkEmailForResend($trader, $invite);
            $token = Str::random(48);
            DB::table('ra_trade_invites')->where('id', $id)->update(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::days()),
                'sent_at' => now(), 'send_count' => (int) $invite->send_count + 1, 'updated_at' => now()]);
            self::audit($actor, $trader, 'trade_invite.resent', ['invite_id' => $id]);
            $invite = DB::table('ra_trade_invites')->find($id);
            $link = route('ra.trade-invite.show', ['token' => $token]);
            DB::afterCommit(fn () => $this->deliver($invite, $link));
            return [$invite, $link];
        });
    }

    private static function checkEmailForResend(int $trader, object $invite): void
    {
        if (User::withTrashed()->whereRaw('lower(email) = ?', [$invite->email])->exists()) {
            throw ValidationException::withMessages(['invite' => 'This email now has a Repair Access account, so the invite cannot be sent again.']);
        }
        $other = self::open(DB::table('ra_trade_invites')->where('email', $invite->email))->where('id', '!=', $invite->id)->where('trader_shop_id', '!=', $trader)->exists();
        if ($other) throw ValidationException::withMessages(['invite' => 'Another trader has invited this email since, so it cannot be sent again.']);
    }

    public function cancel(int $trader, int $actor, int $id): void
    {
        $n = DB::table('ra_trade_invites')->where('id', $id)->where('trader_shop_id', $trader)->where('status', 'sent')
            ->update(['status' => 'cancelled', 'token_hash' => null, 'updated_at' => now()]);
        abort_unless($n, 404);
        self::audit($actor, $trader, 'trade_invite.cancelled', ['invite_id' => $id]);
    }

    public static function byToken(string $token): ?object
    {
        return self::open(DB::table('ra_trade_invites')->where('token_hash', hash('sha256', $token)))->first();
    }

    public static function markOpened(object $invite): void
    {
        if (!$invite->opened_at) DB::table('ra_trade_invites')->where('id', $invite->id)->whereNull('opened_at')->update(['opened_at' => now()]);
    }

    public static function validateAccept(array $in): array
    {
        $d = Validator::make($in, [
            'shop_name' => 'required|string|max:160', 'owner_name' => 'required|string|max:100', 'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email:rfc|max:190', 'offer_pence' => 'nullable|integer|min:0', 'accept_terms' => 'nullable',
            'address' => 'nullable|string|max:255', 'city' => 'nullable|string|max:100', 'postcode' => 'nullable|string|max:20',
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ])->validate();
        foreach (['shop_name', 'owner_name', 'phone', 'address', 'city', 'postcode'] as $k) $d[$k] = trim((string) ($d[$k] ?? '')) ?: null;
        $d['email'] = strtolower(trim((string) ($d['email'] ?? ''))) ?: null;
        return $d;
    }

    /** Creates the shop, its owner and main branch, and links it to the inviting trader. Single use. */
    public function accept(string $token, array $in): object
    {
        $d = self::validateAccept($in);
        return DB::transaction(function () use ($token, $d) {
            $invite = DB::table('ra_trade_invites')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            abort_unless($invite && $invite->status === 'sent' && $invite->expires_at > now(), 404);
            // A shared-link invite has no email yet: the owner gives theirs here. An emailed invite keeps the invited address.
            $email = $invite->email ?: $d['email'];
            // The owner must accept exactly the price shown to them; a price changed since then is shown again first.
            $offer = (int) ($invite->offer_monthly_pence ?? 0);
            if ((int) ($d['offer_pence'] ?? 0) !== $offer) {
                throw ValidationException::withMessages(['offer_pence' => 'The price for this invite has changed to '.RaTradeInviteTerms::label($offer).'. Please review it and accept again.']);
            }
            if ($offer > 0 && !in_array($d['accept_terms'] ?? null, ['1', 1, true, 'on', 'yes'], true)) {
                throw ValidationException::withMessages(['accept_terms' => 'Please confirm you accept the monthly price.']);
            }
            if (!$email) throw ValidationException::withMessages(['email' => 'Enter the email you will sign in with.']);
            if (User::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages(['email' => 'This email already has a Repair Access account. Please sign in instead, or ask the trader who invited you.']);
            }
            abort_unless(self::isTrader((int) $invite->trader_shop_id), 404);
            $base = Str::slug($d['shop_name']) ?: 'shop';
            $slug = $base.'-'.Str::lower(Str::random(6));
            $shop = RaShop::create(['name' => $d['shop_name'], 'slug' => $slug, 'contact_email' => $email, 'phone' => $d['phone'],
                'status' => 'approved', 'reviewed_at' => now(), 'review_note' => 'Invited by trade supplier (shop '.$invite->trader_shop_id.')']
                + (Schema::hasColumn('ra_shops', 'business_mode') ? ['business_mode' => 'retail'] : []));
            $user = User::create(['name' => $d['owner_name'], 'email' => $email, 'password' => $d['password'], 'ra_role' => 'owner',
                'ra_shop_id' => $shop->id, 'ra_status' => 'active']);
            $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Main branch', 'address' => $d['address'], 'city' => $d['city'],
                'postcode' => $d['postcode'], 'phone' => $d['phone'], 'is_active' => true]);
            if (Schema::hasColumn('ra_shops', 'main_branch_id')) DB::table('ra_shops')->where('id', $shop->id)->update(['main_branch_id' => $branch->id]);
            DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $invite->trader_shop_id, 'ra_shop_id' => $shop->id, 'invite_id' => $invite->id,
                'pos_enabled' => true, 'created_at' => now(), 'updated_at' => now()]
                + (Schema::hasColumn('ra_trade_shop_links', 'core_monthly_pence') ? ['core_monthly_pence' => $offer, 'core_terms_accepted_at' => now()] : []));
            DB::table('ra_trade_invites')->where('id', $invite->id)->update(['status' => 'accepted', 'accepted_at' => now(), 'token_hash' => null,
                'ra_shop_id' => $shop->id, 'user_id' => $user->id, 'email' => $email, 'shop_name' => $d['shop_name'], 'owner_name' => $d['owner_name'], 'opened_at' => $invite->opened_at ?? now(), 'updated_at' => now()]);
            self::audit($user->id, $shop->id, 'trade_invite.accepted', ['invite_id' => $invite->id, 'trader_shop_id' => (int) $invite->trader_shop_id, 'core_monthly_pence' => $offer]);
            self::audit($user->id, (int) $invite->trader_shop_id, 'trade_invite.accepted', ['invite_id' => $invite->id, 'shop_id' => $shop->id]);
            return DB::table('ra_trade_invites')->find($invite->id);
        });
    }

    /** Invites and linked shops for the trader's Invited shops page. */
    public static function forTrader(int $trader): array
    {
        $invites = DB::table('ra_trade_invites')->where('trader_shop_id', $trader)->orderByDesc('id')->limit(500)->get();
        $links = DB::table('ra_trade_shop_links as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->where('l.trader_shop_id', $trader)
            ->get(['l.*', 's.name as shop_name', 's.status as shop_status'])->keyBy('ra_shop_id');
        return [$invites, $links];
    }

    public static function stage(object $invite): string
    {
        if ($invite->status === 'accepted') return 'Set up';
        if ($invite->status === 'cancelled') return 'Cancelled';
        if ($invite->expires_at <= now()) return 'Link expired';
        return $invite->opened_at ? 'Link opened' : 'Invite sent';
    }

    public function setPos(int $trader, int $actor, int $shop, bool $on): void
    {
        DB::transaction(function () use ($trader, $actor, $shop, $on) {
            $link = DB::table('ra_trade_shop_links')->where('trader_shop_id', $trader)->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless($link, 404);
            if ((bool) $link->pos_enabled === $on) return;
            DB::table('ra_trade_shop_links')->where('id', $link->id)->update(['pos_enabled' => $on, 'pos_changed_at' => now(), 'pos_changed_by' => $actor, 'updated_at' => now()]);
            self::audit($actor, $trader, $on ? 'trade_shop.pos_restored' : 'trade_shop.pos_paused', ['shop_id' => $shop]);
            self::audit($actor, $shop, $on ? 'trade_shop.pos_restored' : 'trade_shop.pos_paused', ['trader_shop_id' => $trader]);
        });
    }

    /** True when the shop's inviting trader has paused its till. Only the free till: nothing else is touched. */
    public static function posPaused(int $shop): bool
    {
        if (!self::enabled()) return false;
        return DB::table('ra_trade_shop_links')->where('ra_shop_id', $shop)->where('pos_enabled', false)->exists();
    }

    /**
     * Trade repairs for invited shops (batch 3): null when the shop is not an invited shop (or the feature is off),
     * so nothing changes for anyone else. Otherwise the id of the inviting trader's approved repair provider
     * application, or 0 when that trader does not offer trade repairs; the shop may book only with that provider.
     */
    public static function repairProviderFor(int $shop): ?int
    {
        if (!self::enabled()) return null;
        $link = self::link($shop);
        if (!$link) return null;
        $id = DB::table('ra_trade_provider_applications as a')->join('ra_shops as s', 's.id', '=', 'a.ra_shop_id')
            ->where('a.ra_shop_id', $link->trader_shop_id)->where('a.status', 'approved')->where('s.status', 'approved')
            ->orderByDesc('a.id')->value('a.id');
        return (int) ($id ?? 0);
    }

    public static function link(int $shop): ?object
    {
        if (!Schema::hasTable('ra_trade_shop_links')) return null;
        return DB::table('ra_trade_shop_links as l')->join('ra_shops as s', 's.id', '=', 'l.trader_shop_id')->where('l.ra_shop_id', $shop)
            ->first(['l.*', 's.name as trader_name']);
    }

    private function deliver(object $invite, string $link): void
    {
        if (!config('ra_trade_invites.send_email') || !$invite->email) return;
        $trader = DB::table('ra_shops')->where('id', $invite->trader_shop_id)->value('name');
        $hello = $invite->owner_name ? "Hello {$invite->owner_name}," : 'Hello,';
        $what = $invite->shop_name ?: 'your shop';
        $body = "{$hello}\n\n{$trader} has invited {$what} to use Repair Access POS. Price: ".RaTradeInviteTerms::label((int) ($invite->offer_monthly_pence ?? 0)).".\n\n"
            ."Set your own password and check your shop details here:\n{$link}\n\n"
            ."The link works once and expires on ".$invite->expires_at.". If you were not expecting this, you can ignore this email.\n";
        try {
            $mailer = config('ra_trade_invites.mailer');
            ($mailer ? Mail::mailer($mailer) : Mail::mailer())->raw($body, fn ($m) => $m->to($invite->email)->subject($trader.' invited you to Repair Access POS'));
        } catch (\Throwable $e) {
            Log::warning('ra_trade_invites mail failed', ['invite' => $invite->id, 'error' => class_basename($e)]);
        }
    }

    private static function days(): int
    {
        return max(1, min(30, (int) config('ra_trade_invites.link_days', 7)));
    }

    private static function audit(?int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
