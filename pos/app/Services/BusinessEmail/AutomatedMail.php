<?php

namespace App\Services\BusinessEmail;

/** Spots automatic mail, mailing lists and bounces so an auto-reply never answers them (RFC 3834). */
final class AutomatedMail
{
    /** Why a message must not get an automatic reply, or null when it looks like a person wrote it. */
    public static function reason(string $rawHeaders, string $from = ''): ?string
    {
        $h = [];
        foreach (preg_split("/\r?\n(?![ \t])/", $rawHeaders) as $line) {
            if (preg_match('/^([A-Za-z0-9-]+):\s*(.*)$/s', $line, $m)) $h[strtolower($m[1])] = trim(preg_replace('/\s+/', ' ', $m[2]));
        }
        if (isset($h['auto-submitted']) && strtolower($h['auto-submitted']) !== 'no') return 'Sent automatically (Auto-Submitted)';
        if (isset($h['precedence']) && in_array(strtolower($h['precedence']), ['bulk', 'junk', 'list', 'auto_reply'], true)) return 'Bulk or list mail (Precedence)';
        foreach (['list-id', 'list-unsubscribe'] as $k) if (isset($h[$k])) return 'Mailing list mail';
        foreach (['x-autoreply', 'x-autorespond', 'x-auto-response-suppress'] as $k) if (isset($h[$k])) return 'Automatic reply';
        if (isset($h['return-path']) && trim($h['return-path'], '<> ') === '') return 'Bounce or delivery report';
        if (isset($h['content-type']) && stripos($h['content-type'], 'multipart/report') === 0) return 'Bounce or delivery report';
        return self::senderReason($from);
    }

    public static function senderReason(string $from): ?string
    {
        $local = strtolower((string) strstr(strtolower(trim($from)), '@', true));
        if ($local === '') return null;
        if (preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounces?|notifications?)([+._-].*)?$/', $local)) return 'Sent from an automatic address';
        return null;
    }
}
