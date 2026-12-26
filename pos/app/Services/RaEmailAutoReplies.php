<?php

namespace App\Services;

use App\Services\BusinessEmail\AutomatedMail;
use App\Services\BusinessEmail\EmailTemplateCatalogue as Catalogue;
use App\Services\BusinessEmail\MailConnector;
use App\Services\BusinessEmail\MailConnectorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Opt-in automatic replies from a shop mailbox, using one of the shop's templates. Rules start switched off and in
 * dry run, which only records who would get which reply. A message gets at most one reply per rule (by Message-ID),
 * a sender at most one per cooldown, and automatic mail, lists, bounces and the shop's own addresses never get one.
 * No AI writes or sends these messages.
 */
final class RaEmailAutoReplies
{
    public function __construct(private RaBusinessEmail $mail, private RaEmailTemplates $templates, private MailConnector $connector) {}

    // ---- rules (shop owner) ---------------------------------------------------------------------------------

    public function create($owner, array $in): int
    {
        abort_unless(RaBusinessEmail::isOwner($owner), 403);
        $d = validator($in, ['mailbox_id' => 'required|integer', 'name' => 'required|string|max:120', 'trigger_type' => 'required|in:keywords,event',
            'keywords' => 'nullable|string|max:500', 'event_key' => 'nullable|string|max:40', 'template_ref' => 'required|string|max:80'])->validate();
        $mb = $this->mail->access($owner, (int) $d['mailbox_id'], false, false);
        $shop = (int) $owner->ra_shop_id;
        $row = ['ra_shop_id' => $shop, 'mailbox_id' => $mb->id, 'name' => trim($d['name']), 'trigger_type' => $d['trigger_type'], 'keywords' => null, 'event_key' => null];
        if ($d['trigger_type'] === 'keywords') {
            $words = self::keywords((string) ($d['keywords'] ?? ''));
            if (!$words) throw ValidationException::withMessages(['keywords' => 'Add at least one word or phrase, for example "booking" or "appointment".']);
            $row['keywords'] = implode(', ', $words);
        } else {
            if (!isset(Catalogue::EVENTS[$d['event_key'] ?? ''])) throw ValidationException::withMessages(['event_key' => 'Choose an event from the list.']);
            $row['event_key'] = $d['event_key'];
        }
        $t = $this->templates->find($shop, $d['template_ref']);
        $extra = array_diff(array_merge(RaEmailTemplates::placeholders($t['subject'], 'template_ref'), RaEmailTemplates::placeholders($t['body_html'], 'template_ref')), Catalogue::AUTO_REPLY_PLACEHOLDERS);
        if ($extra) throw ValidationException::withMessages(['template_ref' => 'An automatic reply cannot fill in: '.implode(', ', array_unique($extra)).'. Choose another template or edit a copy.']);
        if (trim(RaEmailTemplates::render($t, [])['subject']) === '') throw ValidationException::withMessages(['template_ref' => 'This template has no subject. Edit a copy and add one.']);
        $id = (int) DB::table('ra_email_auto_reply_rules')->insertGetId($row + ['template_ref' => $t['ref'], 'enabled' => false, 'dry_run' => true,
            'created_by' => $owner->id, 'updated_by' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        RaEmailTemplates::audit($shop, (int) $owner->id, 'auto_reply_created', ['rule' => $id, 'mailbox' => $mb->id, 'template' => $t['ref']]);
        return $id;
    }

    public static function keywords(string $list): array
    {
        $out = [];
        foreach (preg_split('/[,\n]+/', $list) as $w) {
            $w = mb_strtolower(trim(preg_replace('/\s+/', ' ', $w)));
            if (mb_strlen($w) >= 3 && mb_strlen($w) <= 40) $out[$w] = $w;
        }
        return array_slice(array_values($out), 0, 10);
    }

    private function rule($owner, int $id): object
    {
        abort_unless(RaBusinessEmail::isOwner($owner), 403);
        $r = DB::table('ra_email_auto_reply_rules')->where('id', $id)->where('ra_shop_id', $owner->ra_shop_id)->first();
        abort_unless($r, 404);
        return $r;
    }

    public function setEnabled($owner, int $id, bool $on): void
    {
        $r = $this->rule($owner, $id);
        DB::table('ra_email_auto_reply_rules')->where('id', $r->id)->update(['enabled' => $on, 'updated_by' => $owner->id, 'updated_at' => now()]);
        RaEmailTemplates::audit((int) $r->ra_shop_id, (int) $owner->id, $on ? 'auto_reply_on' : 'auto_reply_off', ['rule' => $r->id]);
    }

    /** Leave dry run (only with an explicit confirmation): only mail received from now on can get a real reply. */
    public function setLive($owner, int $id, bool $live, bool $confirmed): void
    {
        $r = $this->rule($owner, $id);
        if ($live && !$confirmed) throw ValidationException::withMessages(['confirm' => 'Tick the box to confirm real replies will be sent to customers.']);
        DB::table('ra_email_auto_reply_rules')->where('id', $r->id)->update(['dry_run' => !$live, 'live_since' => $live ? now() : null,
            'updated_by' => $owner->id, 'updated_at' => now()]);
        RaEmailTemplates::audit((int) $r->ra_shop_id, (int) $owner->id, $live ? 'auto_reply_live' : 'auto_reply_dry_run', ['rule' => $r->id]);
    }

    /** Owner's "preview now": run one rule as a dry run straight away. */
    public function previewNow($owner, int $id): array
    {
        $r = $this->rule($owner, $id);
        return $this->runRule($r, true);
    }

    // ---- processing -----------------------------------------------------------------------------------------

    /** Run every switched-on keyword rule (the scheduled command). */
    public function runAll(?int $ruleId = null): array
    {
        $totals = ['would_send' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];
        if (!RaEmailManagement::enabled()) return $totals;
        $rules = DB::table('ra_email_auto_reply_rules')->where('enabled', true)->where('trigger_type', 'keywords')->whereNotIn('ra_shop_id', \App\Services\RaPrivacyLock::lockedShops())->when($ruleId, fn ($q) => $q->where('id', $ruleId))->get();
        foreach ($rules as $r) foreach ($this->runRule($r, (bool) $r->dry_run) as $k => $n) $totals[$k] += $n;
        return $totals;
    }

    private function runRule(object $r, bool $dry): array
    {
        $n = ['would_send' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];
        $mb = DB::table('ra_business_mailboxes')->where('id', $r->mailbox_id)->where('ra_shop_id', $r->ra_shop_id)->where('status', 'connected')->whereNotNull('secret')->first();
        if (!$mb || $r->trigger_type !== 'keywords') return $n;
        if (!DB::table('ra_shops')->where('id', $r->ra_shop_id)->where('status', 'approved')->exists()) return $n;
        $cfg = $this->mail->cfg($mb);
        try {
            $list = $this->connector->list($cfg, 'INBOX', 1, max(1, (int) config('ra_business_email.auto_reply_scan_limit', 25)));
        } catch (MailConnectorException) { return $n; }
        $since = $dry ? now()->subDays(7) : ($r->live_since ? \Illuminate\Support\Carbon::parse($r->live_since) : now());
        $words = self::keywords((string) $r->keywords);
        foreach (array_reverse($list['items']) as $item) { // oldest first, so the first message from a sender gets the reply
            if (!$item['date'] || \Illuminate\Support\Carbon::parse($item['date'])->lt($since)) continue;
            try { $m = $this->connector->message($cfg, 'INBOX', (int) $item['uid'], false); } catch (MailConnectorException) { continue; }
            if (!$m) continue;
            $haystack = mb_strtolower($m['subject'].' '.RaBusinessEmail::safeText($m));
            if (!array_filter($words, fn ($w) => str_contains($haystack, $w))) continue;
            $ref = trim((string) ($m['message_id'] ?? ''), '<> ');
            $ref = $ref !== '' ? mb_substr($ref, 0, 250) : 'uid:'.$mb->id.':'.$m['uid'];
            $status = $this->handle($r, $mb, $cfg, $dry, $ref, (string) ($m['reply_to'] ?: $m['from']), (string) $m['from_name'],
                $m['automated'] ?? AutomatedMail::senderReason((string) $m['from']), (string) $m['subject'], $ref);
            if ($status) $n[$status]++;
        }
        return $n;
    }

    /**
     * An approved POS event (for example a website booking enquiry) asks for its auto-reply. Same protections as for
     * inbox mail; $reference identifies the event so a retry never sends twice.
     */
    public function forEvent(int $shop, string $eventKey, string $recipient, string $name, string $reference): array
    {
        $out = [];
        if (!RaEmailManagement::enabled() || !isset(Catalogue::EVENTS[$eventKey])) return $out;
        $rules = DB::table('ra_email_auto_reply_rules')->where('ra_shop_id', $shop)->where('enabled', true)->where('trigger_type', 'event')->where('event_key', $eventKey)->get();
        foreach ($rules as $r) {
            $mb = DB::table('ra_business_mailboxes')->where('id', $r->mailbox_id)->where('ra_shop_id', $shop)->where('status', 'connected')->whereNotNull('secret')->first();
            if (!$mb) continue;
            $out[] = $this->handle($r, $mb, $this->mail->cfg($mb), (bool) $r->dry_run, 'event:'.$eventKey.':'.mb_substr($reference, 0, 200), $recipient, $name,
                AutomatedMail::senderReason($recipient), '', null);
        }
        return $out;
    }

    private static function mask(string $email): string
    {
        [$l, $d] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($l, 0, 1).'***@'.$d;
    }

    /** One candidate message: log it and, outside dry run, send the reply. Returns the log status, or null if seen before. */
    private function handle(object $r, object $mb, array $cfg, bool $dry, string $ref, string $sender, string $name, ?string $automated, string $origSubject, ?string $messageId): ?string
    {
        $mode = $dry ? 'dry' : 'live';
        if (DB::table('ra_email_auto_reply_log')->where('rule_id', $r->id)->where('mode', $mode)->where('source_ref', $ref)->exists()) return null;
        $sender = strtolower(trim($sender, " <>\t"));
        $hash = hash('sha256', $sender);
        $base = ['ra_shop_id' => $r->ra_shop_id, 'rule_id' => $r->id, 'mailbox_id' => $mb->id, 'mode' => $mode, 'source_ref' => $ref, 'sender_hash' => $hash,
            'sender_masked' => self::mask($sender), 'created_at' => now(), 'updated_at' => now()];
        $reason = null;
        if (!filter_var($sender, FILTER_VALIDATE_EMAIL)) $reason = 'No valid address to reply to';
        elseif ($automated) $reason = $automated;
        elseif (DB::table('ra_business_mailboxes')->where('ra_shop_id', $r->ra_shop_id)->where('email', $sender)->exists()) $reason = 'Sent from one of the shop\'s own mailboxes';
        elseif (preg_match('/^(auto(matic)?[ -]?reply|out of (the )?office|undeliverable|delivery status notification)/i', $origSubject)) $reason = 'Automatic reply';
        elseif (DB::table('ra_email_auto_reply_log')->where('rule_id', $r->id)->where('mode', $mode)->where('sender_hash', $hash)
            ->whereIn('status', ['sent', 'would_send', 'sending'])->where('created_at', '>=', now()->subMinutes((int) config('ra_business_email.auto_reply_cooldown_minutes', 1440)))->exists()) {
            $reason = 'Already replied to this sender recently';
        }
        try {
            if ($reason) { DB::table('ra_email_auto_reply_log')->insert($base + ['status' => 'skipped', 'reason' => $reason]); return 'skipped'; }
            $t = $this->templates->find((int) $r->ra_shop_id, $r->template_ref);
            $values = RaEmailTemplates::shopValues((int) $r->ra_shop_id) + ['customer_name' => trim($name) !== '' ? trim($name) : 'there',
                'signature' => trim(($mb->display_name ?: '')."\n".RaEmailTemplates::shopValues((int) $r->ra_shop_id)['shop_name'])];
            $out = RaEmailTemplates::render($t, $values, 'blank', '', (int) $r->ra_shop_id);
            $logId = DB::table('ra_email_auto_reply_log')->insertGetId($base + ['status' => $dry ? 'would_send' : 'sending', 'subject' => mb_substr($out['subject'], 0, 250)]);
        } catch (\Illuminate\Database\QueryException) {
            return null; // another run logged this message first
        }
        if ($dry) return 'would_send';

        $email = (new Email())->from(new Address($mb->email, (string) $mb->display_name))->to($sender)->subject($out['subject'])->text($out['text'])->html($out['html']);
        $h = $email->getHeaders();
        $h->addTextHeader('Auto-Submitted', 'auto-replied');
        $h->addTextHeader('X-Auto-Response-Suppress', 'All');
        if ($messageId && !str_starts_with($messageId, 'uid:')) {
            $h->addIdHeader('In-Reply-To', $messageId);
            $h->addTextHeader('References', '<'.$messageId.'>');
        }
        try {
            [, $raw] = $this->connector->send($cfg, $email);
        } catch (MailConnectorException $e) {
            DB::table('ra_email_auto_reply_log')->where('id', $logId)->update(['status' => 'failed', 'reason' => mb_substr($e->getMessage(), 0, 200), 'updated_at' => now()]);
            return 'failed';
        }
        DB::table('ra_email_auto_reply_log')->where('id', $logId)->update(['status' => 'sent', 'updated_at' => now()]);
        if ($mb->sent_folder && $raw !== '') { try { $this->connector->appendSent($cfg, $mb->sent_folder, $raw); } catch (\Throwable) {} }
        RaEmailTemplates::audit((int) $r->ra_shop_id, 0, 'auto_reply_sent', ['rule' => $r->id, 'mailbox' => $mb->id, 'log' => $logId]);
        return 'sent';
    }

    public static function rules(int $shop)
    {
        return DB::table('ra_email_auto_reply_rules as r')->join('ra_business_mailboxes as m', 'm.id', '=', 'r.mailbox_id')
            ->where('r.ra_shop_id', $shop)->orderBy('r.id')->get(['r.*', 'm.email as mailbox_email']);
    }

    public static function log(int $shop)
    {
        return DB::table('ra_email_auto_reply_log')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(50)->get();
    }
}
