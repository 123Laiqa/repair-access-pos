<?php

namespace App\Services\Sms;

interface SmsProvider
{
    /** @return array{ok: bool, id: ?string, error: ?string} */
    public function send(string $to, string $body, string $from): array;

    public function name(): string;
}
