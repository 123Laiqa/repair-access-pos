<?php

namespace App\Services\BusinessEmail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;

// Real connector: SMTP via Symfony Mailer, IMAP via webklex/php-imap (pure PHP, no ext-imap needed).
final class ImapSmtpConnector implements MailConnector
{
    private function tlsOptions(): array
    {
        $verify = (bool) config('ra_business_email.verify_tls', true);
        return ['verify_peer' => $verify, 'verify_peer_name' => $verify, 'allow_self_signed' => !$verify];
    }

    /** @var array<string, EsmtpTransport> SMTP connections reused within one request (e.g. a newsletter run). */
    private array $pool = [];

    public function __destruct()
    {
        foreach ($this->pool as $t) { try { $t->stop(); } catch (\Throwable) {} }
    }

    private function smtp(array $cfg): EsmtpTransport
    {
        $key = hash('sha256', json_encode([$cfg['smtp_host'], $cfg['smtp_port'], $cfg['smtp_encryption'], $cfg['username'], $cfg['password']]));
        return $this->pool[$key] ??= $this->newSmtp($cfg);
    }

    private function newSmtp(array $cfg): EsmtpTransport
    {
        $t = new EsmtpTransport($cfg['smtp_host'], (int) $cfg['smtp_port'], $cfg['smtp_encryption'] === 'ssl');
        if ($cfg['smtp_encryption'] === 'starttls') { $t->setAutoTls(true); $t->setRequireTls(true); }
        $stream = $t->getStream();
        $stream->setStreamOptions(['ssl' => $this->tlsOptions()]);
        $stream->setTimeout((float) config('ra_business_email.timeout', 15));
        $t->setUsername($cfg['username']);
        $t->setPassword($cfg['password']);
        return $t;
    }

    private function imap(array $cfg): Client
    {
        $cm = new ClientManager(['options' => ['rfc822' => false, 'debug' => false, 'soft_fail' => false, 'fetch_order' => 'desc']]);
        $c = $cm->make(['host' => $cfg['imap_host'], 'port' => (int) $cfg['imap_port'], 'protocol' => 'imap',
            'encryption' => $cfg['imap_encryption'] === 'ssl' ? 'ssl' : 'starttls',
            'validate_cert' => (bool) config('ra_business_email.verify_tls', true),
            'username' => $cfg['username'], 'password' => $cfg['password'], 'authentication' => null,
            'timeout' => (int) config('ra_business_email.timeout', 15)]);
        try { $c->connect(); } catch (\Throwable $e) { throw new MailConnectorException($this->explain($e, 'incoming mail (IMAP)')); }
        return $c;
    }

    private function explain(\Throwable $e, string $what): string
    {
        $m = strtolower($e->getMessage());
        if (str_contains($m, 'auth') || str_contains($m, 'login') || str_contains($m, 'credentials') || str_contains($m, '535')) return "The $what server refused the username or password.";
        if (str_contains($m, 'certificate') || str_contains($m, 'ssl') || str_contains($m, 'tls') || str_contains($m, 'crypto')) return "Could not make a secure connection to the $what server. Check the host name and security setting.";
        if (str_contains($m, 'timed out') || str_contains($m, 'timeout')) return "The $what server did not answer in time.";
        return "Could not connect to the $what server. Check the host name and port.";
    }

    public function verify(array $cfg): void
    {
        $c = $this->imap($cfg);
        $c->disconnect();
        $t = $this->newSmtp($cfg);
        try { $t->start(); $t->stop(); } catch (\Throwable $e) { throw new MailConnectorException($this->explain($e, 'outgoing mail (SMTP)')); }
    }

    public function send(array $cfg, Email $email): array
    {
        try {
            $sent = $this->smtp($cfg)->send($email);
        } catch (\Throwable $e) {
            throw new MailConnectorException($this->explain($e, 'outgoing mail (SMTP)'));
        }
        return [$sent?->getMessageId(), $sent?->toString() ?? ''];
    }

    public function folders(array $cfg): array
    {
        $c = $this->imap($cfg);
        try {
            $out = [];
            foreach ($c->getFolders(false) as $f) $out[] = (string) $f->path;
            return $out;
        } catch (\Throwable $e) {
            throw new MailConnectorException('Could not read the folder list.');
        } finally { $c->disconnect(); }
    }

    private static function addr($attr): array
    {
        $out = [];
        if ($attr) foreach ($attr->toArray() as $a) if (!empty($a->mail)) $out[] = ['email' => (string) $a->mail, 'name' => (string) ($a->personal ?? '')];
        return $out;
    }

    public function list(array $cfg, string $folder, int $page, int $perPage, string $search = ''): array
    {
        $c = $this->imap($cfg);
        try {
            $f = $c->getFolderByPath($folder);
            if (!$f) return ['total' => 0, 'items' => []];
            $q = $search !== '' ? $f->query()->whereText($search) : $f->query()->all();
            $p = $q->setFetchBody(false)->leaveUnread()->setFetchOrder('desc')->paginate($perPage, $page);
            $items = [];
            foreach ($p as $m) {
                $from = self::addr($m->getFrom())[0] ?? ['email' => '', 'name' => ''];
                $date = $m->getDate()?->first();
                $items[] = ['uid' => (int) $m->getUid(), 'from' => $from['email'], 'from_name' => $from['name'],
                    'subject' => (string) $m->getSubject(), 'date' => $date ? \Carbon\Carbon::parse($date)->toIso8601String() : null,
                    'seen' => $m->getFlags()->has('seen')];
            }
            return ['total' => $p->total(), 'items' => $items];
        } catch (MailConnectorException $e) { throw $e;
        } catch (\Throwable $e) { throw new MailConnectorException('Could not read this folder.');
        } finally { $c->disconnect(); }
    }

    private function find(Client $c, string $folder, int $uid, bool $peek = false)
    {
        $f = $c->getFolderByPath($folder);
        if (!$f) return null;
        try { $q = $f->query(); if ($peek) $q->leaveUnread(); return $q->getMessageByUid($uid); } catch (\Throwable) { return null; }
    }

    public function message(array $cfg, string $folder, int $uid, bool $markSeen = true): ?array
    {
        $c = $this->imap($cfg);
        try {
            $m = $this->find($c, $folder, $uid, !$markSeen);
            if (!$m) return null;
            if ($markSeen) { try { $m->setFlag('Seen'); } catch (\Throwable) {} }
            $rawHeader = '';
            try { $rawHeader = (string) ($m->getHeader()?->raw ?? ''); } catch (\Throwable) {}
            $from = self::addr($m->getFrom())[0] ?? ['email' => '', 'name' => ''];
            $date = $m->getDate()?->first();
            $atts = [];
            foreach (array_values($m->getAttachments()->all()) as $i => $a) {
                $atts[] = ['id' => (string) $i, 'name' => (string) ($a->name ?: 'attachment'), 'size' => (int) $a->size, 'type' => (string) ($a->getMimeType() ?: 'application/octet-stream')];
            }
            return ['uid' => (int) $m->getUid(), 'from' => $from['email'], 'from_name' => $from['name'],
                'to' => self::addr($m->getTo()), 'cc' => self::addr($m->getCc()), 'reply_to' => self::addr($m->getReplyTo())[0]['email'] ?? null,
                'subject' => (string) $m->getSubject(), 'date' => $date ? \Carbon\Carbon::parse($date)->toIso8601String() : null,
                'message_id' => (string) $m->getMessageId(), 'references' => (string) $m->getReferences(),
                'text' => $m->hasTextBody() ? $m->getTextBody() : '', 'html' => $m->hasHTMLBody() ? $m->getHTMLBody() : '', 'attachments' => $atts,
                'automated' => AutomatedMail::reason($rawHeader, $from['email'])];
        } catch (MailConnectorException $e) { throw $e;
        } catch (\Throwable $e) { throw new MailConnectorException('Could not open this message.');
        } finally { $c->disconnect(); }
    }

    public function attachment(array $cfg, string $folder, int $uid, string $attachmentId): ?array
    {
        $c = $this->imap($cfg);
        try {
            $m = $this->find($c, $folder, $uid);
            if (!$m) return null;
            foreach (array_values($m->getAttachments()->all()) as $i => $a) {
                if ((string) $i === $attachmentId) return ['name' => (string) ($a->name ?: 'attachment'), 'type' => (string) ($a->getMimeType() ?: 'application/octet-stream'), 'content' => (string) $a->content];
            }
            return null;
        } finally { $c->disconnect(); }
    }

    public function appendSent(array $cfg, string $folder, string $raw): void
    {
        $c = $this->imap($cfg);
        try {
            $f = $c->getFolderByPath($folder);
            $f?->appendMessage($raw, ['\\Seen']);
        } finally { $c->disconnect(); }
    }
}
