<?php

namespace App\Services;

use App\Support\RaPortalHosts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Website newsletter sign-ups (explicit consent, one row per shop and address) and shop marketing emails.
 * Unsubscribed addresses are kept as a suppression record and are never emailed; signing up again needs fresh consent.
 */
final class RaNewsletter
{
    public const SOURCES = ['website_footer', 'customer_app', 'checkout'];

    public static function enabled(): bool { return (bool) config('ra_newsletter.enabled'); }
    public static function sendEnabled(): bool { return (bool) config('ra_newsletter.send_enabled'); }

    /** Returns a generic message whatever the address's previous state, so the form reveals nothing. */
    public static function subscribe(int $shop, mixed $email, mixed $consent, string $source, ?string $ip): string
    {
        if (!self::enabled()) throw ValidationException::withMessages(['email' => 'Newsletter sign-up is not available.']);
        if ($consent !== true) throw ValidationException::withMessages(['consent' => 'Tick the box to agree to receive emails.']);
        $email = is_string($email) ? strtolower(trim($email)) : '';
        if ($email === '' || strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
        }
        if (!in_array($source, self::SOURCES, true)) $source = 'website_footer';
        $ipKey = 'newsletter-ip:'.hash('sha256', (string) $ip);
        $mailKey = 'newsletter-email:'.$shop.':'.hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($ipKey, 10) || RateLimiter::tooManyAttempts($mailKey, 3)) {
            throw ValidationException::withMessages(['email' => 'Too many sign-ups. Please try again later.']);
        }
        RateLimiter::hit($ipKey, 3600); RateLimiter::hit($mailKey, 3600);
        $now = now();
        $row = ['status' => 'subscribed', 'source' => $source, 'consent_at' => $now, 'consent_text' => (string) config('ra_newsletter.consent_text'),
            'consent_ip_hash' => $ip ? hash('sha256', $ip) : null, 'unsubscribed_at' => null, 'unsubscribed_via' => null, 'updated_at' => $now];
        DB::transaction(function () use ($shop, $email, $row, $now) {
            $existing = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->where('email', $email)->lockForUpdate()->first();
            if ($existing) {
                // Already subscribed: keep the original consent record. Unsubscribed: this new explicit consent re-subscribes.
                if ($existing->status !== 'subscribed') DB::table('ra_newsletter_subscribers')->where('id', $existing->id)->update($row);
                return;
            }
            DB::table('ra_newsletter_subscribers')->insert($row + ['ra_shop_id' => $shop, 'email' => $email, 'created_at' => $now]);
        });
        return 'Thanks. If this address can receive our emails, you are on the list.';
    }

    public static function token(object $subscriber): string
    {
        return hash_hmac('sha256', 'newsletter-unsub|'.$subscriber->ra_shop_id.'|'.$subscriber->id.'|'.$subscriber->email, (string) config('app.key'));
    }

    public static function unsubscribeUrl(object $subscriber): string
    {
        $path = '/newsletter/unsubscribe/'.$subscriber->id.'/'.self::token($subscriber);

        return RaPortalHosts::customerLinkUrl($path, url($path));
    }

    public static function findByToken(int $id, string $token): ?object
    {
        $s = DB::table('ra_newsletter_subscribers')->where('id', $id)->first();
        return $s && hash_equals(self::token($s), $token) ? $s : null;
    }

    public static function unsubscribe(object $subscriber, string $via): void
    {
        DB::table('ra_newsletter_subscribers')->where('id', $subscriber->id)->where('status', 'subscribed')
            ->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'unsubscribed_via' => $via, 'updated_at' => now()]);
    }

    /** Create a campaign for every currently subscribed address, then send. */
    public static function createCampaign(int $shop, int $user, string $subject, string $body): int
    {
        if (!self::sendEnabled()) throw ValidationException::withMessages(['subject' => 'Sending marketing emails is not switched on for this POS.']);
        return DB::transaction(function () use ($shop, $user, $subject, $body) {
            $ids = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->where('status', 'subscribed')->orderBy('id')->pluck('id');
            if ($ids->isEmpty()) throw ValidationException::withMessages(['subject' => 'There are no subscribed addresses to email.']);
            $id = DB::table('ra_newsletter_campaigns')->insertGetId(['ra_shop_id' => $shop, 'created_by' => $user, 'subject' => $subject, 'body' => $body,
                'status' => 'sending', 'recipients' => $ids->count(), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($ids->chunk(500) as $chunk) {
                DB::table('ra_newsletter_deliveries')->insert($chunk->map(fn ($s) => ['campaign_id' => $id, 'subscriber_id' => $s, 'status' => 'pending',
                    'created_at' => now(), 'updated_at' => now()])->values()->all());
            }
            return $id;
        });
    }

    /**
     * Send pending deliveries for a campaign. Each delivery is claimed before sending, so a retry never emails anyone twice.
     * Addresses that unsubscribed after the campaign was created are skipped.
     */
    public static function send(int $shop, int $campaignId): object
    {
        $c = DB::table('ra_newsletter_campaigns')->where('id', $campaignId)->where('ra_shop_id', $shop)->first();
        abort_unless($c, 404);
        if (!self::sendEnabled()) throw ValidationException::withMessages(['subject' => 'Sending marketing emails is not switched on for this POS.']);
        \App\Support\TestCopy::stop($shop, 'subject');
        $shopRow = DB::table('ra_shops')->where('id', $shop)->first(['name', 'contact_email']);
        $limit = (int) config('ra_newsletter.max_recipients_per_run', 500);
        $mailbox = RaBusinessEmail::marketingMailbox($shop);
        $pending = DB::table('ra_newsletter_deliveries')->where('campaign_id', $c->id)->where('status', 'pending')->orderBy('id')->limit($limit)->get();
        foreach ($pending as $d) {
            if (!DB::table('ra_newsletter_deliveries')->where('id', $d->id)->where('status', 'pending')->update(['status' => 'sending', 'updated_at' => now()])) continue;
            $s = DB::table('ra_newsletter_subscribers')->where('id', $d->subscriber_id)->where('ra_shop_id', $shop)->first();
            if (!$s || $s->status !== 'subscribed') {
                DB::table('ra_newsletter_deliveries')->where('id', $d->id)->update(['status' => 'skipped', 'updated_at' => now()]);
                continue;
            }
            try {
                $unsub = self::unsubscribeUrl($s);
                $text = $c->body."\n\n--\nYou are receiving this because you signed up for emails from ".$shopRow->name.".\nUnsubscribe: ".$unsub;
                if ($mailbox) {
                    // Sent from the shop's own connected Business Email mailbox (replies come back to it).
                    $e = (new \Symfony\Component\Mime\Email())->to($s->email)->subject($c->subject)->text($text);
                    $e->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsub.'>');
                    $e->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                    app(RaBusinessEmail::class)->sendPrepared($mailbox, $e);
                } else Mail::raw($text, function ($m) use ($s, $c, $shopRow, $unsub) {
                    $m->to($s->email)->subject($c->subject)->from((string) config('mail.from.address'), $shopRow->name);
                    if (filter_var($shopRow->contact_email, FILTER_VALIDATE_EMAIL)) $m->replyTo($shopRow->contact_email, $shopRow->name);
                    $m->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsub.'>');
                    $m->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                });
                DB::table('ra_newsletter_deliveries')->where('id', $d->id)->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
            } catch (\Throwable $e) {
                report(new \RuntimeException('Newsletter delivery failed for campaign '.$c->id.' ('.get_class($e).')'));
                DB::table('ra_newsletter_deliveries')->where('id', $d->id)->update(['status' => 'failed', 'updated_at' => now()]);
            }
        }
        $counts = DB::table('ra_newsletter_deliveries')->where('campaign_id', $c->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $left = (int) ($counts['pending'] ?? 0) + (int) ($counts['sending'] ?? 0);
        DB::table('ra_newsletter_campaigns')->where('id', $c->id)->update(['sent' => (int) ($counts['sent'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0),
            'status' => $left > 0 ? 'sending' : (($counts['failed'] ?? 0) > 0 ? 'partial' : 'sent'), 'updated_at' => now()]);
        return DB::table('ra_newsletter_campaigns')->find($c->id);
    }
}
