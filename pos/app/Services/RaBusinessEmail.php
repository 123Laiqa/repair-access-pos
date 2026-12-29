<?php

namespace App\Services;

use App\Services\BusinessEmail\MailConnector;
use App\Services\BusinessEmail\MailConnectorException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Business Email inside POS: a shop connects its own mailboxes (IMAP + SMTP over TLS). The owner manages them and
 * assigns staff; assigned staff read and send. Every lookup is scoped to the signed-in user's shop.
 */
final class RaBusinessEmail
{
    public function __construct(private MailConnector $connector) {}

    public static function enabled(): bool { return (bool) config('ra_business_email.enabled'); }

    // ---- who may do what -------------------------------------------------------------------------------------

    /** An active member of an approved shop, not a support-access session (support staff never read shop mail). */
    public static function member($u): bool
    {
        return $u && !$u->trashed() && $u->ra_shop_id && $u->ra_status === 'active' && $u->ra_role !== 'super_admin'
            && empty($u->ra_support_grant_id)
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    public static function isOwner($u): bool { return self::member($u) && $u->ra_role === 'owner'; }

    /** Mailboxes this user can open: all of the shop's for the owner, assigned ones for staff. */
    public function mailboxesFor($u)
    {
        if (!self::member($u)) return collect();
        $q = DB::table('ra_business_mailboxes')->where('ra_shop_id', $u->ra_shop_id);
        if ($u->ra_role !== 'owner') {
            $q->whereIn('id', DB::table('ra_business_mailbox_users')->where('user_id', $u->id)->select('mailbox_id'));
        }
        return $q->orderBy('email')->get();
    }

    public function hasAny($u): bool
    {
        return self::enabled() && self::member($u) && ($u->ra_role === 'owner' || DB::table('ra_business_mailbox_users')
            ->join('ra_business_mailboxes', 'ra_business_mailboxes.id', '=', 'ra_business_mailbox_users.mailbox_id')
            ->where('ra_business_mailbox_users.user_id', $u->id)->where('ra_business_mailboxes.ra_shop_id', $u->ra_shop_id)->exists());
    }

    /** The mailbox if this user may use it (404 otherwise, so other shops' ids are not confirmed). */
    public function access($u, int $mailboxId, bool $send = false, bool $connected = true): object
    {
        abort_unless(self::member($u), 403);
        $mb = DB::table('ra_business_mailboxes')->where('id', $mailboxId)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($mb, 404);
        if ($u->ra_role !== 'owner') {
            $a = DB::table('ra_business_mailbox_users')->where('mailbox_id', $mb->id)->where('user_id', $u->id)->first();
            abort_unless($a, 404);
            abort_if($send && !$a->can_send, 403, 'You can read this mailbox but not send from it.');
        }
        if ($connected && $mb->status !== 'connected') throw ValidationException::withMessages(['mailbox' => 'This mailbox is disconnected. The shop owner can reconnect it.']);
        return $mb;
    }

    // ---- server checks --------------------------------------------------------------------------------------

    private static function hostError(string $host): ?string
    {
        $host = strtolower(trim($host));
        $private = (bool) config('ra_business_email.allow_private_hosts');
        if (!$private && !preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) return 'Enter the server name, for example mail.yourshop.co.uk.';
        if ($private) return null;
        $ips = @gethostbynamel($host) ?: [];
        foreach ((@dns_get_record($host, DNS_AAAA) ?: []) as $r) if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
        if (!$ips) return 'That server name was not found.';
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return 'That server is on a private network address and cannot be used.';
        }
        return null;
    }

    /** Validates connection details; returns the clean config array (without the password). */
    public static function server(array $in): array
    {
        $extra = (array) config('ra_business_email.extra_ports', []);
        $d = validator($in, [
            'email' => 'required|email:rfc|max:190',
            'display_name' => 'nullable|string|max:120',
            'imap_host' => 'required|string|max:190',
            'imap_port' => 'required|integer|in:'.implode(',', array_merge([993, 143], $extra)),
            'imap_encryption' => 'required|in:ssl,starttls',
            'smtp_host' => 'required|string|max:190',
            'smtp_port' => 'required|integer|in:'.implode(',', array_merge([465, 587], $extra)),
            'smtp_encryption' => 'required|in:ssl,starttls',
            'username' => 'required|string|max:190',
        ], [
            'imap_port.in' => 'Use port 993 (SSL) or 143 (STARTTLS) for incoming mail.',
            'smtp_port.in' => 'Use port 465 (SSL) or 587 (STARTTLS) for outgoing mail.',
        ])->validate();
        $errors = [];
        foreach (['imap_host', 'smtp_host'] as $k) if ($e = self::hostError($d[$k])) $errors[$k] = $e;
        if ($errors) throw ValidationException::withMessages($errors);
        $d['email'] = strtolower(trim($d['email']));
        $d['imap_host'] = strtolower(trim($d['imap_host']));
        $d['smtp_host'] = strtolower(trim($d['smtp_host']));
        $d['display_name'] = filled($d['display_name'] ?? null) ? trim(preg_replace('/[\r\n]+/', ' ', $d['display_name'])) : null;
        return $d;
    }

    public function cfg(object $mb): array
    {
        abort_unless($mb->secret, 409, 'This mailbox is disconnected.');
        return ['email' => $mb->email, 'display_name' => $mb->display_name, 'imap_host' => $mb->imap_host, 'imap_port' => $mb->imap_port,
            'imap_encryption' => $mb->imap_encryption, 'smtp_host' => $mb->smtp_host, 'smtp_port' => $mb->smtp_port,
            'smtp_encryption' => $mb->smtp_encryption, 'username' => $mb->username, 'password' => Crypt::decryptString($mb->secret)];
    }

    private function verifyOrFail(array $cfg): void
    {
        try { $this->connector->verify($cfg); }
        catch (MailConnectorException $e) { throw ValidationException::withMessages(['password' => $e->getMessage()]); }
    }

    private function detectSent(array $cfg): ?string
    {
        try {
            $folders = $this->connector->folders($cfg);
            foreach ($folders as $f) if (preg_match('/(^|[.\/])(sent|sent items|sent messages|sent mail)$/i', $f)) return $f;
        } catch (MailConnectorException) {}
        return null;
    }

    private function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'business_email.'.$action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    // ---- owner: connect, reconnect, disconnect, assign ------------------------------------------------------

    public function connect($owner, array $in): int
    {
        \App\Support\TestCopy::stop($owner->ra_shop_id, 'email');
        abort_unless(self::isOwner($owner), 403);
        $d = self::server($in);
        $password = (string) ($in['password'] ?? '');
        if ($password === '' || strlen($password) > 300) throw ValidationException::withMessages(['password' => 'Enter the mailbox password.']);
        $shop = (int) $owner->ra_shop_id;
        $existing = DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('email', $d['email'])->first();
        if ($existing && $existing->status === 'connected') throw ValidationException::withMessages(['email' => 'This mailbox is already connected.']);
        $cfg = $d + ['password' => $password];
        $this->verifyOrFail($cfg);
        $row = $d + ['secret' => Crypt::encryptString($password), 'status' => 'connected', 'last_error' => null, 'last_checked_at' => now(),
            'sent_folder' => $this->detectSent($cfg), 'updated_at' => now()];
        if ($existing) { DB::table('ra_business_mailboxes')->where('id', $existing->id)->update($row); $id = (int) $existing->id; }
        else $id = (int) DB::table('ra_business_mailboxes')->insertGetId($row + ['ra_shop_id' => $shop, 'created_by' => $owner->id, 'created_at' => now()]);
        $this->audit($shop, (int) $owner->id, 'connected', ['mailbox' => $id, 'email' => $d['email'], 'imap_host' => $d['imap_host'], 'smtp_host' => $d['smtp_host']]);
        return $id;
    }

    /** Re-check a mailbox, optionally with a new password or server details. */
    public function reconnect($owner, int $id, array $in): void
    {
        abort_unless(self::isOwner($owner), 403);
        $mb = $this->access($owner, $id, false, false);
        $d = self::server(array_merge((array) $mb, array_filter($in, fn ($v) => $v !== null && $v !== ''), ['email' => $mb->email]));
        $password = filled($in['password'] ?? null) ? (string) $in['password'] : ($mb->secret ? Crypt::decryptString($mb->secret) : '');
        if ($password === '') throw ValidationException::withMessages(['password' => 'Enter the mailbox password.']);
        $cfg = $d + ['password' => $password];
        try { $this->connector->verify($cfg); }
        catch (MailConnectorException $e) {
            DB::table('ra_business_mailboxes')->where('id', $mb->id)->update(['last_error' => mb_substr($e->getMessage(), 0, 300), 'last_checked_at' => now(), 'updated_at' => now()]);
            throw ValidationException::withMessages(['password' => $e->getMessage()]);
        }
        unset($d['email']);
        DB::table('ra_business_mailboxes')->where('id', $mb->id)->update($d + ['secret' => Crypt::encryptString($password), 'status' => 'connected',
            'last_error' => null, 'last_checked_at' => now(), 'sent_folder' => $this->detectSent($cfg) ?? $mb->sent_folder, 'updated_at' => now()]);
        $this->audit((int) $mb->ra_shop_id, (int) $owner->id, 'reconnected', ['mailbox' => $mb->id]);
    }

    /** Forget the password and stop using the mailbox. Assignments and the send log are kept for when it is reconnected. */
    public function disconnect($owner, int $id): void
    {
        abort_unless(self::isOwner($owner), 403);
        $mb = $this->access($owner, $id, false, false);
        DB::table('ra_business_mailboxes')->where('id', $mb->id)->update(['secret' => null, 'status' => 'disconnected', 'marketing_sender' => false, 'updated_at' => now()]);
        $this->audit((int) $mb->ra_shop_id, (int) $owner->id, 'disconnected', ['mailbox' => $mb->id]);
    }

    public function setMarketingSender($owner, int $id, bool $on): void
    {
        abort_unless(self::isOwner($owner), 403);
        $mb = $this->access($owner, $id, false, $on);
        DB::transaction(function () use ($mb, $on) {
            if ($on) DB::table('ra_business_mailboxes')->where('ra_shop_id', $mb->ra_shop_id)->update(['marketing_sender' => false]);
            DB::table('ra_business_mailboxes')->where('id', $mb->id)->update(['marketing_sender' => $on, 'updated_at' => now()]);
        });
        $this->audit((int) $mb->ra_shop_id, (int) $owner->id, $on ? 'marketing_sender_set' : 'marketing_sender_cleared', ['mailbox' => $mb->id]);
    }

    public function assign($owner, int $id, int $userId, bool $canSend): void
    {
        abort_unless(self::isOwner($owner), 403);
        $mb = $this->access($owner, $id, false, false);
        $staff = DB::table('users')->where('id', $userId)->where('ra_shop_id', $mb->ra_shop_id)->where('ra_status', 'active')
            ->whereNotIn('ra_role', ['owner', 'super_admin'])->whereNull('deleted_at')->first();
        if (!$staff) throw ValidationException::withMessages(['user_id' => 'Choose an active member of staff at this shop.']);
        DB::table('ra_business_mailbox_users')->updateOrInsert(['mailbox_id' => $mb->id, 'user_id' => $staff->id],
            ['can_send' => $canSend, 'assigned_by' => $owner->id, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit((int) $mb->ra_shop_id, (int) $owner->id, 'assigned', ['mailbox' => $mb->id, 'user' => $staff->id, 'can_send' => $canSend]);
    }

    public function unassign($owner, int $id, int $userId): void
    {
        abort_unless(self::isOwner($owner), 403);
        $mb = $this->access($owner, $id, false, false);
        if (DB::table('ra_business_mailbox_users')->where('mailbox_id', $mb->id)->where('user_id', $userId)->delete()) {
            DB::table('ra_business_email_drafts')->where('mailbox_id', $mb->id)->where('user_id', $userId)->delete();
            $this->audit((int) $mb->ra_shop_id, (int) $owner->id, 'unassigned', ['mailbox' => $mb->id, 'user' => $userId]);
        }
    }

    // ---- reading ----------------------------------------------------------------------------------------------

    /** Folder key in the URL → IMAP path. Only the inbox and the detected Sent folder are exposed. */
    public function folderPath(object $mb, string $key): string
    {
        if ($key === 'inbox') return 'INBOX';
        if ($key === 'sent' && $mb->sent_folder) return $mb->sent_folder;
        abort(404);
    }

    private function wrap(callable $fn)
    {
        try { return $fn(); }
        catch (MailConnectorException $e) { throw ValidationException::withMessages(['mailbox' => $e->getMessage()]); }
    }

    public function list($u, int $id, string $key, int $page, string $search = ''): array
    {
        $mb = $this->access($u, $id);
        $per = (int) config('ra_business_email.per_page', 25);
        // Search text goes to the mail server as an IMAP search string: printable text only, length-limited.
        $search = trim(mb_substr(preg_replace('/[\x00-\x1f\x7f"\\\\]+/u', ' ', $search), 0, 100));
        return $this->wrap(fn () => $this->connector->list($this->cfg($mb), $this->folderPath($mb, $key), max(1, $page), $per, $search)) + ['per_page' => $per, 'search' => $search];
    }

    /** @var callable|null test hook: fn(string $name, int $type): array (dns_get_record shape) */
    public static $dnsResolver = null;

    /**
     * Read-only check of the mailbox domain's mail DNS: MX, SPF, DMARC and the common cPanel DKIM selector.
     * Nothing is changed; existing providers and MX records are only reported.
     */
    public function dnsReadiness($u, int $id): array
    {
        $mb = $this->access($u, $id, false, false);
        abort_unless(self::isOwner($u), 403);
        $domain = strtolower(substr(strrchr($mb->email, '@'), 1));
        $look = self::$dnsResolver ?? fn (string $n, int $t) => @dns_get_record($n, $t) ?: [];
        $txt = fn (string $n) => array_map(fn ($r) => (string) ($r['txt'] ?? implode('', (array) ($r['entries'] ?? []))), $look($n, DNS_TXT));
        $mx = array_map(fn ($r) => strtolower((string) ($r['target'] ?? '')), $look($domain, DNS_MX));
        $spf = array_values(array_filter($txt($domain), fn ($t) => stripos($t, 'v=spf1') === 0));
        $dmarc = array_values(array_filter($txt('_dmarc.'.$domain), fn ($t) => stripos($t, 'v=DMARC1') === 0));
        $dkim = array_values(array_filter($txt('default._domainkey.'.$domain), fn ($t) => stripos($t, 'v=DKIM1') !== false || str_contains($t, 'p=')));
        $smtpHost = strtolower($mb->smtp_host);
        return ['domain' => $domain, 'checks' => [
            ['key' => 'mx', 'label' => 'Incoming mail (MX)', 'ok' => (bool) $mx, 'detail' => $mx ? implode(', ', array_slice($mx, 0, 3)) : 'No MX record found.'],
            ['key' => 'spf', 'label' => 'SPF', 'ok' => count($spf) === 1, 'detail' => count($spf) === 1 ? $spf[0] : (count($spf) > 1 ? 'More than one SPF record: receivers may reject mail.' : 'No SPF record found.')],
            ['key' => 'dkim', 'label' => 'DKIM (selector "default")', 'ok' => (bool) $dkim, 'detail' => $dkim ? 'Found.' : 'Not found for the "default" selector. Your provider may use another selector.'],
            ['key' => 'dmarc', 'label' => 'DMARC', 'ok' => (bool) $dmarc, 'detail' => $dmarc ? $dmarc[0] : 'No DMARC record found.'],
        ], 'note' => 'Read-only check. The POS never changes DNS or MX records; your current email provider stays as it is.', 'smtp_host' => $smtpHost];
    }

    public function message($u, int $id, string $key, int $uid): array
    {
        $mb = $this->access($u, $id);
        $m = $this->wrap(fn () => $this->connector->message($this->cfg($mb), $this->folderPath($mb, $key), $uid));
        abort_unless($m, 404);
        $m['body'] = self::safeText($m);
        return $m;
    }

    public function attachment($u, int $id, string $key, int $uid, string $aid): array
    {
        $mb = $this->access($u, $id);
        $a = $this->wrap(fn () => $this->connector->attachment($this->cfg($mb), $this->folderPath($mb, $key), $uid, $aid));
        abort_unless($a, 404);
        $this->audit((int) $mb->ra_shop_id, (int) $u->id, 'attachment_downloaded', ['mailbox' => $mb->id, 'uid' => $uid]);
        return $a;
    }

    /** Messages are shown as plain text: HTML from outside senders is never rendered in the POS. */
    public static function safeText(array $m): string
    {
        $t = trim((string) ($m['text'] ?? ''));
        if ($t !== '') return $t;
        $h = (string) ($m['html'] ?? '');
        $h = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $h);
        $h = preg_replace('#<(br|/p|/div|/tr|/li|/h[1-6])\b[^>]*>#i', "\n", $h);
        $t = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $t)));
    }

    // ---- sending ----------------------------------------------------------------------------------------------

    private static function recipients(?string $list, string $field): array
    {
        $out = [];
        foreach (preg_split('/[,;\s]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY) as $e) {
            $e = strtolower(trim($e, " <>\t"));
            if (!filter_var($e, FILTER_VALIDATE_EMAIL)) throw ValidationException::withMessages([$field => "\"$e\" is not a valid email address."]);
            $out[$e] = $e;
        }
        return array_values($out);
    }

    /** Prefill for reply / reply all / forward. */
    public function prefill($u, int $id, string $mode, string $key, int $uid): array
    {
        $mb = $this->access($u, $id, true);
        $m = $this->message($u, $id, $key, $uid);
        $subject = trim(preg_replace('/^((re|fwd?):\s*)+/i', '', $m['subject']));
        $quoted = "\n\n".'On '.($m['date'] ? \Carbon\Carbon::parse($m['date'])->format('j M Y H:i') : 'an earlier date').', '.($m['from_name'] ?: $m['from']).' wrote:'."\n"
            .preg_replace('/^/m', '> ', mb_substr($m['body'], 0, 20000));
        if ($mode === 'forward') {
            return ['to' => '', 'cc' => '', 'subject' => 'Fwd: '.$subject, 'body' => $quoted, 'attachments' => $m['attachments']];
        }
        $to = [$m['reply_to'] ?: $m['from']];
        $cc = [];
        if ($mode === 'replyall') {
            foreach (array_merge($m['to'], $m['cc']) as $a) if ($a['email'] !== $mb->email && !in_array($a['email'], $to, true)) $cc[] = $a['email'];
        }
        return ['to' => implode(', ', array_filter($to)), 'cc' => implode(', ', array_unique($cc)), 'subject' => 'Re: '.$subject, 'body' => $quoted, 'attachments' => []];
    }

    /**
     * Send from a mailbox. $d: to, cc, subject, body, client_token, mode (new|reply|replyall|forward), folder, uid,
     * forward_attachments (ids). The client token makes a repeated submit a no-op once the first one was sent.
     */
    public function send($u, int $id, array $d, array $files = []): object
    {
        \App\Support\TestCopy::stop($u->ra_shop_id, 'to');
        $mb = $this->access($u, $id, true);
        $mode = in_array($d['mode'] ?? 'new', ['new', 'reply', 'replyall', 'forward'], true) ? ($d['mode'] ?? 'new') : 'new';
        $to = self::recipients($d['to'] ?? '', 'to');
        $cc = self::recipients($d['cc'] ?? '', 'cc');
        if (!$to) throw ValidationException::withMessages(['to' => 'Add at least one recipient.']);
        if (count($to) + count($cc) > 50) throw ValidationException::withMessages(['to' => 'Send to 50 people or fewer at a time.']);
        $subject = trim(preg_replace('/[\r\n]+/', ' ', (string) ($d['subject'] ?? '')));
        if ($subject === '' || mb_strlen($subject) > 250) throw ValidationException::withMessages(['subject' => 'Add a subject (250 characters or fewer).']);
        $body = (string) ($d['body'] ?? '');
        if (mb_strlen($body) > 100000) throw ValidationException::withMessages(['body' => 'The message is too long.']);
        // Designed email (compose box with a template): the shop's own design around limited, cleaned markup, with a
        // plain-text copy for mail apps that need it. Anything still in [square brackets] has not been filled in.
        $html = null;
        if (filled($d['body_html'] ?? null)) {
            if (strlen((string) $d['body_html']) > 200000) throw ValidationException::withMessages(['body' => 'The message is too long.']);
            [$html, $body] = RaEmailCompose::designed((int) $mb->ra_shop_id, (string) $d['body_html'], $subject);
        }
        if ($left = RaEmailCompose::unfilled($subject."\n".$body)) {
            throw ValidationException::withMessages(['body' => 'Fill these in before sending: '.implode(', ', $left).'.']);
        }
        $token = (string) ($d['client_token'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $token)) throw ValidationException::withMessages(['body' => 'Please reload the page and try again.']);

        $cfg = $this->cfg($mb);
        $email = (new Email())->from(new Address($mb->email, (string) $mb->display_name))->subject($subject)->text($body);
        if ($html !== null) $email->html($html);
        foreach ($to as $a) $email->addTo($a);
        foreach ($cc as $a) $email->addCc($a);

        // Attachments: uploaded files plus, for forwards, chosen attachments of the original message.
        $max = (int) config('ra_business_email.max_attachments', 5);
        $per = (int) config('ra_business_email.max_attachment_kb', 10240) * 1024;
        $total = 0; $count = 0;
        $blocked = (array) config('ra_business_email.blocked_extensions', []);
        $add = function (string $name, string $content, string $type) use ($email, &$total, &$count, $max, $per, $blocked) {
            $name = trim(preg_replace('/[\x00-\x1f\/\\\\"]+/', '_', $name)) ?: 'attachment';
            if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $blocked, true)) throw ValidationException::withMessages(['attachments' => "$name: this file type cannot be sent."]);
            if (++$count > $max) throw ValidationException::withMessages(['attachments' => "Attach $max files or fewer."]);
            if (strlen($content) > $per) throw ValidationException::withMessages(['attachments' => "$name is too large."]);
            $total += strlen($content);
            if ($total > (int) config('ra_business_email.max_total_attachment_kb', 15360) * 1024) throw ValidationException::withMessages(['attachments' => 'The attachments are too large in total.']);
            $email->attach($content, $name, $type ?: 'application/octet-stream');
        };
        foreach ($files as $f) {
            if (!$f instanceof UploadedFile || !$f->isValid()) throw ValidationException::withMessages(['attachments' => 'An attachment could not be uploaded.']);
            $add($f->getClientOriginalName(), (string) file_get_contents($f->getRealPath()), (string) $f->getMimeType());
        }
        $source = null;
        if (in_array($mode, ['reply', 'replyall', 'forward'], true)) {
            $key = (string) ($d['folder'] ?? 'inbox');
            $source = $this->wrap(fn () => $this->connector->message($cfg, $this->folderPath($mb, $key), (int) ($d['uid'] ?? 0)));
            abort_unless($source, 404);
            if ($mode !== 'forward' && $source['message_id']) {
                $mid = '<'.trim($source['message_id'], '<> ').'>';
                $email->getHeaders()->addIdHeader('In-Reply-To', trim($mid, '<>'));
                $refs = trim($source['references'].' '.$mid);
                $email->getHeaders()->addTextHeader('References', mb_substr(preg_replace('/[\r\n]+/', ' ', $refs), 0, 900));
            }
            if ($mode === 'forward') {
                foreach (array_unique((array) ($d['forward_attachments'] ?? [])) as $aid) {
                    $a = $this->wrap(fn () => $this->connector->attachment($cfg, $this->folderPath($mb, $key), (int) $d['uid'], (string) $aid));
                    if ($a) $add($a['name'], $a['content'], $a['type']);
                }
            }
        }

        // Claim the token: a second submit of the same form never sends twice.
        $shop = (int) $mb->ra_shop_id;
        $prior = DB::table('ra_business_email_sends')->where('mailbox_id', $mb->id)->where('client_token', $token)->first();
        if ($prior && $prior->status !== 'failed') return $prior;
        if ($prior) {
            if (!DB::table('ra_business_email_sends')->where('id', $prior->id)->where('status', 'failed')->update(['status' => 'sending', 'updated_at' => now()])) return DB::table('ra_business_email_sends')->find($prior->id);
            $sendId = (int) $prior->id;
        } else {
            try {
                $sendId = (int) DB::table('ra_business_email_sends')->insertGetId(['ra_shop_id' => $shop, 'mailbox_id' => $mb->id, 'user_id' => $u->id,
                    'client_token' => $token, 'mode' => $mode, 'recipient_count' => count($to) + count($cc), 'subject_hash' => hash('sha256', $subject),
                    'status' => 'sending', 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Illuminate\Database\QueryException) {
                return DB::table('ra_business_email_sends')->where('mailbox_id', $mb->id)->where('client_token', $token)->first();
            }
        }
        try {
            [$messageId, $raw] = $this->connector->send($cfg, $email);
        } catch (MailConnectorException $e) {
            DB::table('ra_business_email_sends')->where('id', $sendId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300), 'updated_at' => now()]);
            throw ValidationException::withMessages(['body' => $e->getMessage().' Nothing was sent; you can try again.']);
        }
        DB::table('ra_business_email_sends')->where('id', $sendId)->update(['status' => 'sent', 'message_id' => $messageId ? mb_substr($messageId, 0, 250) : null, 'error' => null, 'updated_at' => now()]);
        if ($mb->sent_folder && $raw !== '') { try { $this->connector->appendSent($cfg, $mb->sent_folder, $raw); } catch (\Throwable) {} }
        if (filled($d['draft_id'] ?? null)) DB::table('ra_business_email_drafts')->where('id', (int) $d['draft_id'])->where('mailbox_id', $mb->id)->where('user_id', $u->id)->delete();
        $this->audit($shop, (int) $u->id, 'sent', ['mailbox' => $mb->id, 'mode' => $mode, 'recipients' => count($to) + count($cc), 'attachments' => $count]);
        return DB::table('ra_business_email_sends')->find($sendId);
    }

    // ---- drafts (kept in the POS, body encrypted, private to the person who wrote them) ----------------------

    public function saveDraft($u, int $id, array $d): int
    {
        $mb = $this->access($u, $id, true);
        $row = ['mode' => in_array($d['mode'] ?? 'new', ['new', 'reply', 'replyall', 'forward'], true) ? ($d['mode'] ?? 'new') : 'new',
            'source_folder' => in_array($d['folder'] ?? null, ['inbox', 'sent'], true) ? $d['folder'] : null,
            'source_uid' => filled($d['uid'] ?? null) ? (int) $d['uid'] : null,
            'to' => mb_substr((string) ($d['to'] ?? ''), 0, 5000), 'cc' => mb_substr((string) ($d['cc'] ?? ''), 0, 5000),
            'subject' => mb_substr(trim(preg_replace('/[\r\n]+/', ' ', (string) ($d['subject'] ?? ''))), 0, 250),
            'body' => Crypt::encryptString(mb_substr((string) ($d['body'] ?? ''), 0, 100000)), 'updated_at' => now()];
        if (Schema::hasColumn('ra_business_email_drafts', 'body_html')) {
            $row['body_html'] = filled($d['body_html'] ?? null) ? Crypt::encryptString(RaEmailTemplates::sanitise(mb_substr((string) $d['body_html'], 0, 100000))) : null;
        }
        if (filled($d['draft_id'] ?? null)) {
            $n = DB::table('ra_business_email_drafts')->where('id', (int) $d['draft_id'])->where('mailbox_id', $mb->id)->where('user_id', $u->id)->update($row);
            abort_unless($n, 404);
            return (int) $d['draft_id'];
        }
        return (int) DB::table('ra_business_email_drafts')->insertGetId($row + ['mailbox_id' => $mb->id, 'user_id' => $u->id, 'created_at' => now()]);
    }

    public function drafts($u, int $id)
    {
        $mb = $this->access($u, $id, true);
        return DB::table('ra_business_email_drafts')->where('mailbox_id', $mb->id)->where('user_id', $u->id)->orderByDesc('updated_at')->get(['id', 'to', 'subject', 'mode', 'updated_at']);
    }

    public function draft($u, int $id, int $draftId): object
    {
        $mb = $this->access($u, $id, true);
        $d = DB::table('ra_business_email_drafts')->where('id', $draftId)->where('mailbox_id', $mb->id)->where('user_id', $u->id)->first();
        abort_unless($d, 404);
        $d->body = $d->body ? Crypt::decryptString($d->body) : '';
        $d->body_html = !empty($d->body_html) ? Crypt::decryptString($d->body_html) : null;
        return $d;
    }

    public function deleteDraft($u, int $id, int $draftId): void
    {
        $mb = $this->access($u, $id, true);
        DB::table('ra_business_email_drafts')->where('id', $draftId)->where('mailbox_id', $mb->id)->where('user_id', $u->id)->delete();
    }

    // ---- marketing emails -------------------------------------------------------------------------------------

    /** The shop's connected mailbox chosen for marketing emails, or null (then the POS's own mail sender is used). */
    public static function marketingMailbox(int $shop): ?object
    {
        if (!self::enabled()) return null;
        return DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('marketing_sender', true)->where('status', 'connected')->whereNotNull('secret')->first();
    }

    /** Send a prepared message through a mailbox (used by the newsletter); the From address is set here. */
    public function sendPrepared(object $mb, Email $email): void
    {
        \App\Support\TestCopy::stop($mb->ra_shop_id, 'to');
        $email->from(new Address($mb->email, (string) $mb->display_name));
        $this->connector->send($this->cfg($mb), $email);
    }
}
