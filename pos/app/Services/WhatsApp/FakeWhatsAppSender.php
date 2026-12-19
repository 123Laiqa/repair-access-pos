<?php

namespace App\Services\WhatsApp;

/** Test double: records messages in memory and never contacts Meta. */
final class FakeWhatsAppSender implements WhatsAppSender
{
    public static array $sent = [];
    public static bool $fail = false;

    public function sendTemplate(string $toE164, array $values): array
    {
        if (self::$fail) return ['ok' => false, 'id' => null, 'error' => 'Simulated: not a WhatsApp number'];
        self::$sent[] = ['to' => $toE164, 'values' => $values];
        return ['ok' => true, 'id' => 'wamid.FAKE'.count(self::$sent), 'error' => null];
    }

    public function sendText(string $toE164, string $body): array
    {
        if (self::$fail) return ['ok' => false, 'id' => null, 'error' => 'Simulated: not a WhatsApp number'];
        self::$sent[] = ['to' => $toE164, 'text' => $body];
        return ['ok' => true, 'id' => 'wamid.FAKE'.count(self::$sent), 'error' => null];
    }

    public function sendNamedTemplate(string $toE164, string $template, array $values): array
    {
        if (self::$fail) return ['ok' => false, 'id' => null, 'error' => 'Simulated: not a WhatsApp number'];
        self::$sent[] = ['to' => $toE164, 'template' => $template, 'values' => $values];
        return ['ok' => true, 'id' => 'wamid.FAKE'.count(self::$sent), 'error' => null];
    }

    public function name(): string { return 'wa-fake'; }
}
