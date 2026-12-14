<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Existing POS shops and their trade supplier (staging brief 14 Dec, 03:08).
 *
 * - Supplier-only (the default): the signed-in owner accepts and the trader becomes the shop's supplier. The shop,
 *   its plan, till, stock and records are untouched, and the trader gets no access to the shop's inventory.
 * - Sponsored transfer: only where Super Admin allowed it for the trader, and only with the owner's separate tick.
 *   The Super Admin-set core POS price is recorded (not billed) and the trader may pause or restore counter sales;
 *   websites, marketing, apps and paid add-ons stay with Super Admin.
 * - Direct management: the owner can switch back at any time. It takes effect at once, needs no one else's approval,
 *   removes the trader's till control and restores counter sales. Account, records and paid services are kept.
 */
final class RaTradeSupplierLinks
{
    /** The open existing-shop invite behind a link, for the signed-in owner of that shop (404 for anyone else). */
    public static function inviteFor(string $token, User $user): object
    {
        $invite = RaTradeInvites::byToken($token, 'existing');
        abort_unless($invite, 404);
        abort_unless(!$user->trashed() && $user->ra_status === 'active' && $user->ra_role === 'owner'
            && (int) $user->ra_shop_id === (int) $invite->target_shop_id && strtolower((string) $user->email) === strtolower((string) $invite->email), 404);
        return $invite;
    }

    public function accept(string $token, User $user, array $in): object
    {
        $d = Validator::make($in, ['sponsor' => 'nullable', 'offer_pence' => 'nullable|integer|min:0', 'accept_terms' => 'nullable'])->validate();
        $yes = fn ($v) => in_array($v, ['1', 1, true, 'on', 'yes'], true);
        return DB::transaction(function () use ($token, $user, $d, $yes) {
            $found = self::inviteFor($token, $user);
            $invite = DB::table('ra_trade_invites')->where('id', $found->id)->lockForUpdate()->first();
            abort_unless($invite->status === 'sent' && $invite->expires_at > now(), 404);
            abort_unless(RaTradeInvites::isTrader((int) $invite->trader_shop_id), 404);
            if (DB::table('ra_trade_shop_links')->where('ra_shop_id', $invite->target_shop_id)->exists()) {
                throw ValidationException::withMessages(['invite' => 'Your shop already has a trade supplier.']);
            }
            // Sponsorship needs both the trader's Super Admin permission (now, not only when invited) and the owner's own tick.
            $sponsor = $yes($d['sponsor'] ?? null);
            $offer = (int) ($invite->offer_monthly_pence ?? 0);
            if ($sponsor) {
                $allowed = (bool) $invite->sponsor_offered && RaTradeInviteTerms::forTrader((int) $invite->trader_shop_id)['sponsored_transfers_allowed'];
                if (!$allowed) throw ValidationException::withMessages(['sponsor' => 'Sponsorship is not available for this invite.']);
                if ((int) ($d['offer_pence'] ?? -1) !== $offer) {
                    throw ValidationException::withMessages(['offer_pence' => 'The sponsorship price has changed to '.RaTradeInviteTerms::label($offer).'. Please review it and accept again.']);
                }
                if ($offer > 0 && !$yes($d['accept_terms'] ?? null)) {
                    throw ValidationException::withMessages(['accept_terms' => 'Please confirm you accept the monthly price.']);
                }
            }
            $shop = (int) $invite->target_shop_id;
            DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $invite->trader_shop_id, 'ra_shop_id' => $shop, 'invite_id' => $invite->id,
                'kind' => $sponsor ? 'sponsored' : 'supplier', 'pos_enabled' => true, 'sponsored_at' => $sponsor ? now() : null,
                'core_monthly_pence' => $sponsor ? $offer : null, 'core_terms_accepted_at' => $sponsor ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_trade_invites')->where('id', $invite->id)->update(['status' => 'accepted', 'accepted_at' => now(), 'token_hash' => null,
                'ra_shop_id' => $shop, 'user_id' => $user->id, 'opened_at' => $invite->opened_at ?? now(), 'updated_at' => now()]);
            $details = ['invite_id' => $invite->id, 'kind' => $sponsor ? 'sponsored' : 'supplier'] + ($sponsor ? ['core_monthly_pence' => $offer] : []);
            self::audit($user->id, $shop, 'trade_supplier.accepted', $details + ['trader_shop_id' => (int) $invite->trader_shop_id]);
            self::audit($user->id, (int) $invite->trader_shop_id, 'trade_supplier.accepted', $details + ['shop_id' => $shop]);
            return DB::table('ra_trade_shop_links')->where('ra_shop_id', $shop)->first();
        });
    }

    /** Owner only: back to direct Repair Access management, at once. */
    public function goDirect(int $shop, int $actor, bool $confirmed): object
    {
        if (!$confirmed) throw ValidationException::withMessages(['confirm' => 'Tick the box to confirm the switch.']);
        return DB::transaction(function () use ($shop, $actor) {
            $link = DB::table('ra_trade_shop_links')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless($link, 404);
            if (!RaTradeInvites::managed($link)) throw ValidationException::withMessages(['confirm' => 'Your shop is already managed directly by Repair Access.']);
            DB::table('ra_trade_shop_links')->where('id', $link->id)->update(['kind' => 'supplier', 'pos_enabled' => true, 'pos_changed_at' => now(), 'pos_changed_by' => $actor,
                'core_monthly_pence' => null, 'direct_since' => now(), 'direct_by' => $actor, 'updated_at' => now()]);
            $details = ['from' => $link->kind ?? 'invited', 'till_was_paused' => !(bool) $link->pos_enabled, 'core_monthly_pence_was' => $link->core_monthly_pence];
            self::audit($actor, $shop, 'trade_supplier.direct_management', $details + ['trader_shop_id' => (int) $link->trader_shop_id]);
            self::audit($actor, (int) $link->trader_shop_id, 'trade_supplier.direct_management', $details + ['shop_id' => $shop]);
            return DB::table('ra_trade_shop_links')->where('id', $link->id)->first();
        });
    }

    public static function relationship(object $link): string
    {
        return match ($link->kind ?? 'invited') {
            'supplier' => 'Supplier only',
            'sponsored' => 'Sponsored by your supplier',
            default => 'Set up by your supplier',
        };
    }

    private static function audit(int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
