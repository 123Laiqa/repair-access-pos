<?php

namespace App\Services\BusinessEmail;

use Symfony\Component\Mime\Email;

/**
 * Talks to a shop's own mail server. $cfg holds: email, display_name, imap_host, imap_port, imap_encryption,
 * smtp_host, smtp_port, smtp_encryption, username, password. Methods throw MailConnectorException with a
 * message that is safe to show to the shop (never the password or the server's raw reply).
 */
interface MailConnector
{
    /** Log in to IMAP and authenticate with SMTP; send nothing. */
    public function verify(array $cfg): void;

    /** Send one message over SMTP. Returns [message_id, raw MIME] so a copy can go to Sent. */
    public function send(array $cfg, Email $email): array;

    /** Folder paths, e.g. ['INBOX', 'INBOX.Sent', 'INBOX.Drafts']. */
    public function folders(array $cfg): array;

    /** Newest first: ['total' => int, 'items' => [[uid, from, from_name, subject, date, seen]]]. A non-empty $search uses IMAP TEXT search. */
    public function list(array $cfg, string $folder, int $page, int $perPage, string $search = ''): array;

    /**
     * One message: uid, from, from_name, to[], cc[], reply_to, subject, date, message_id, references, text, html,
     * attachments[[id,name,size,type]], automated (null, or why the headers mark it as automatic mail or a bounce).
     * Marked as read unless $markSeen is false (auto-replies only peek).
     */
    public function message(array $cfg, string $folder, int $uid, bool $markSeen = true): ?array;

    /** ['name', 'type', 'content'] or null. */
    public function attachment(array $cfg, string $folder, int $uid, string $attachmentId): ?array;

    /** Save a sent copy in the given folder (best effort, the caller ignores failure). */
    public function appendSent(array $cfg, string $folder, string $raw): void;
}
