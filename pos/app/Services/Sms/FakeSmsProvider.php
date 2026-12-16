<?php

namespace App\Services\Sms;

/** Test double: records messages in memory and never contacts a provider. */
final class FakeSmsProvider implements SmsProvider
{
    public static array $sent = [];
    public static bool $fail = false;

    public function send(string $to, string $body, string $from): array
    {
        if (self::$fail) return ['ok' => false, 'id' => null, 'error' => 'Simulated provider failure'];
        self::$sent[] = compact('to', 'body', 'from');
        return ['ok' => true, 'id' => 'FAKE'.count(self::$sent), 'error' => null];
    }

    public function name(): string { return 'fake'; }
}
