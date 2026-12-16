<?php

namespace App\Services\WhatsApp;

interface WhatsAppSender
{
    /**
     * Send the approved repair update template with its body values in order.
     * @return array{ok: bool, id: ?string, error: ?string}
     */
    public function sendTemplate(string $toE164, array $values): array;

    public function name(): string;
}
