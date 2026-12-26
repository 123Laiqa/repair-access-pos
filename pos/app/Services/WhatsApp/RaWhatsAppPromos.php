<?php

namespace App\Services\WhatsApp;

use App\Services\RaCustomerRecords;
use App\Services\RaSms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * One-go list 4b (19 Dec call): giveaway, promotion and discount messages on WhatsApp.
 *
 * Staff draft an offer; nothing is sent until the shop owner approves that exact wording and audience.
 * Each approval is a single send. A promotion goes only to customers whose latest WhatsApp marketing choice
 * is "Agreed" for their current number, never to numbers that replied STOP, and only from the shop's own
 * connected number, counted against its monthly WhatsApp limit. Every message carries a stop link.
 */
final class RaWhatsAppPromos
{
    public const KINDS = ['promotion' => 'Promotion', 'discount' => 'Discount', 'giveaway' => 'Giveaway'];

    public static function enabled(): bool
    {
        return (bool) config('ra_whatsapp.promos') && RaWhatsAppNumbers::enabled() && Schema::hasTable('ra_whatsapp_promos');
    }

    public static function forShop(int $shop)
    {
        return DB::table('ra_whatsapp_promos')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(100)->get();
    }

    public static function find(int $shop, int $id): object
    {
        $p = DB::table('ra_whatsapp_promos')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($p, 404);
        return $p;
    }

    /** Create or edit a draft. Approved or sent promotions can't be changed. */
    public static function save(int $shop, int $actor, array $d, ?int $id = null): int
    {
        abort_unless(self::enabled(), 404);
        $clean = fn ($v, $n) => mb_substr(trim(preg_replace('/\s+/', ' ', (string) $v)), 0, $n); // Meta refuses new lines in template values
        $row = ['kind' => (string) ($d['kind'] ?? ''), 'title' => $clean($d['title'] ?? '', 120), 'offer' => $clean($d['offer'] ?? '', 600),
            'discount_code' => $clean($d['discount_code'] ?? '', 40) ?: null, 'ra_giveaway_id' => ($d['ra_giveaway_id'] ?? null) ? (int) $d['ra_giveaway_id'] : null];
        if (!isset(self::KINDS[$row['kind']])) throw ValidationException::withMessages(['kind' => 'Choose promotion, discount or giveaway.']);
        if ($row['title'] === '') throw ValidationException::withMessages(['title' => 'Give the promotion a name.']);
        if (mb_strlen($row['offer']) < 5) throw ValidationException::withMessages(['offer' => 'Write the offer your customers will read.']);
        if ($row['kind'] === 'discount' && !$row['discount_code']) throw ValidationException::withMessages(['discount_code' => 'Add the discount code customers should use.']);
        if ($row['kind'] === 'giveaway') {
            $ok = $row['ra_giveaway_id'] && Schema::hasTable('ra_giveaways') && DB::table('ra_giveaways')->where('ra_shop_id', $shop)
                ->where('id', $row['ra_giveaway_id'])->where('status', 'open')->exists();
            if (!$ok) throw ValidationException::withMessages(['ra_giveaway_id' => 'Choose one of your open giveaways.']);
        } else $row['ra_giveaway_id'] = null;
        if ($id) {
            $n = DB::table('ra_whatsapp_promos')->where('ra_shop_id', $shop)->where('id', $id)->where('status', 'draft')->update($row + ['updated_at' => now()]);
            abort_unless($n, 409, 'Only a draft can be changed.');
            return $id;
        }
        $id = (int) DB::table('ra_whatsapp_promos')->insertGetId($row + ['ra_shop_id' => $shop, 'status' => 'draft', 'created_by' => $actor,
            'created_at' => now(), 'updated_at' => now()]);
        self::audit($shop, $actor, 'whatsapp.promo_drafted', ['promo' => $id]);
        return $id;
    }

    /** The offer text customers read (template value {{2}}). */
    public static function offerText(object $p): string
    {
        $t = $p->offer;
        if ($p->discount_code) $t .= ' Use code '.$p->discount_code.'.';
        if ($p->ra_giveaway_id && ($tok = DB::table('ra_giveaways')->where('id', $p->ra_giveaway_id)->value('public_token'))) {
            $t .= ' Enter here: '.url('/giveaway/'.$tok);
        }
        return mb_substr($t, 0, 900);
    }

    /** Customers who may receive it right now: id => WhatsApp number. */
    public static function audience(int $shop): array
    {
        $records = app(RaCustomerRecords::class);
        $out = [];
        $ids = DB::table('ra_customer_record_events')->where('ra_shop_id', $shop)->where('channel', 'marketing_whatsapp')
            ->where('decision', 'granted')->distinct()->pluck('ra_customer_id');
        foreach ($ids as $cid) {
            $contact = $records->marketingContact($shop, (int) $cid, 'marketing_whatsapp');
            $e164 = $contact ? RaSms::e164($contact) : null;
            if (!$e164 || RaWhatsApp::optedOut($e164) || in_array($e164, $out, true)) continue;
            $out[(int) $cid] = $e164;
        }
        return $out;
    }

    /** What the owner is shown before approving. The hash binds the approval to exactly this wording and audience. */
    public static function preview(int $shop, object $p): array
    {
        $audience = self::audience($shop);
        $shopName = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $text = self::offerText($p);
        $ready = RaWhatsAppNumbers::senderFor($shop) !== null && RaWhatsAppNumbers::templateReady($shop, (string) config('ra_whatsapp.promo_template'));
        return ['audience' => count($audience), 'shop' => $shopName, 'text' => $text, 'ready' => $ready, 'usage' => RaWhatsAppNumbers::usage($shop),
            'template' => (string) config('ra_whatsapp.promo_template'),
            'hash' => hash('sha256', json_encode([$p->id, $p->kind, $p->title, $text, array_keys($audience)]))];
    }

    /** Owner only: approve this one send. Snapshots the audience so later sign-ups don't join an approved send. */
    public static function approve(int $shop, int $owner, int $id, string $hash): object
    {
        abort_unless(self::enabled(), 404);
        return DB::transaction(function () use ($shop, $owner, $id, $hash) {
            $p = DB::table('ra_whatsapp_promos')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            abort_unless($p, 404);
            if ($p->status !== 'draft') throw ValidationException::withMessages(['promo' => 'This promotion has already been approved or cancelled.']);
            $pv = self::preview($shop, $p);
            if (!hash_equals($pv['hash'], $hash)) throw ValidationException::withMessages(['promo' => 'The wording or the customers who agreed to offers changed. Check the preview again before approving.']);
            if (!$pv['ready']) throw ValidationException::withMessages(['promo' => 'Connect your shop\'s own WhatsApp number, and wait for Meta to approve the offer message, before sending offers.']);
            if ($pv['audience'] < 1) throw ValidationException::withMessages(['promo' => 'No customers have agreed to WhatsApp offers yet.']);
            foreach (self::audience($shop) as $cid => $e164) {
                DB::table('ra_whatsapp_promo_recipients')->insertOrIgnore(['ra_whatsapp_promo_id' => $id, 'ra_shop_id' => $shop,
                    'ra_customer_id' => $cid, 'to_e164' => $e164, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('ra_whatsapp_promos')->where('id', $id)->update(['status' => 'approved', 'audience' => $pv['audience'], 'approved_hash' => $hash,
                'approved_by' => $owner, 'approved_at' => now(), 'updated_at' => now()]);
            self::audit($shop, $owner, 'whatsapp.promo_approved', ['promo' => $id, 'audience' => $pv['audience'], 'hash' => $hash]);
            return DB::table('ra_whatsapp_promos')->where('id', $id)->first();
        }, 3);
    }

    public static function cancel(int $shop, int $actor, int $id): void
    {
        $n = DB::table('ra_whatsapp_promos')->where('ra_shop_id', $shop)->where('id', $id)->whereIn('status', ['draft', 'approved', 'sending'])
            ->update(['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()]);
        abort_unless($n, 409, 'This promotion has already finished.');
        DB::table('ra_whatsapp_promo_recipients')->where('ra_whatsapp_promo_id', $id)->where('status', 'pending')
            ->update(['status' => 'skipped', 'note' => 'Cancelled', 'updated_at' => now()]);
        self::audit($shop, $actor, 'whatsapp.promo_cancelled', ['promo' => $id]);
    }

    /** Sends approved promotions in small batches (scheduled every minute while the switch is on). */
    public static function run(): array
    {
        if (!self::enabled()) return ['sent' => 0];
        $sent = 0;
        foreach (DB::table('ra_whatsapp_promos')->whereIn('status', ['approved', 'sending'])->whereNotIn('ra_shop_id', \App\Services\RaPrivacyLock::lockedShops())->orderBy('id')->limit(5)->get() as $p) {
            $sent += self::sendBatch($p);
        }
        return ['sent' => $sent];
    }

    private static function sendBatch(object $p): int
    {
        $shop = (int) $p->ra_shop_id;
        DB::table('ra_whatsapp_promos')->where('id', $p->id)->where('status', 'approved')->update(['status' => 'sending', 'updated_at' => now()]);
        $sender = RaWhatsAppNumbers::senderFor($shop);
        $records = app(RaCustomerRecords::class);
        $shopName = mb_substr((string) DB::table('ra_shops')->where('id', $shop)->value('name'), 0, 60);
        $text = self::offerText($p);
        $sent = 0;
        $rows = DB::table('ra_whatsapp_promo_recipients')->where('ra_whatsapp_promo_id', $p->id)->where('status', 'pending')
            ->orderBy('id')->limit((int) config('ra_whatsapp.promo_batch', 50))->get();
        foreach ($rows as $r) {
            // Claim the row first so a second runner can't send it again.
            if (!DB::table('ra_whatsapp_promo_recipients')->where('id', $r->id)->where('status', 'pending')->update(['status' => 'sending', 'updated_at' => now()])) continue;
            $mark = fn (string $status, ?string $note = null, ?string $wa = null) => DB::table('ra_whatsapp_promo_recipients')->where('id', $r->id)
                ->update(['status' => $status, 'note' => $note ? mb_substr($note, 0, 250) : null, 'wa_message_id' => $wa, 'updated_at' => now()]);
            $contact = $records->marketingContact($shop, (int) $r->ra_customer_id, 'marketing_whatsapp');
            if (!$contact || RaSms::e164($contact) !== $r->to_e164 || RaWhatsApp::optedOut($r->to_e164)) { $mark('skipped', 'Stopped offers or changed number since approval'); continue; }
            if (!$sender) { $mark('failed', 'The shop\'s WhatsApp number is no longer connected'); continue; }
            if ($refused = RaWhatsAppNumbers::take($shop)) { $mark('failed', $refused); continue; }
            $stop = RaCustomerRecords::stopUrl($shop, (int) $r->ra_customer_id, 'whatsapp');
            $res = $sender->sendNamedTemplate($r->to_e164, (string) config('ra_whatsapp.promo_template'), [$shopName, $text, $stop]);
            if (!$res['ok']) { $mark('failed', $res['error']); continue; }
            $mark('sent', null, $res['id']);
            DB::table('ra_whatsapp_messages')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_customer_id' => $r->ra_customer_id, 'phone_e164' => $r->to_e164,
                'direction' => 'out', 'body' => $text.' (Offer. Stop offers: '.$stop.')', 'wa_message_id' => $res['id'], 'status' => 'sent',
                'sent_by' => $p->approved_by, 'created_at' => now(), 'updated_at' => now()]);
            $sent++;
        }
        $counts = DB::table('ra_whatsapp_promo_recipients')->where('ra_whatsapp_promo_id', $p->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $done = !($counts['pending'] ?? 0) && !($counts['sending'] ?? 0);
        DB::table('ra_whatsapp_promos')->where('id', $p->id)->where('status', 'sending')->update(['sent' => (int) ($counts['sent'] ?? 0),
            'skipped' => (int) ($counts['skipped'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0),
            'status' => $done ? 'sent' : 'sending', 'finished_at' => $done ? now() : null, 'updated_at' => now()]);
        if ($done) self::audit($shop, null, 'whatsapp.promo_sent', ['promo' => (int) $p->id, 'sent' => (int) ($counts['sent'] ?? 0)]);
        return $sent;
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }
}
