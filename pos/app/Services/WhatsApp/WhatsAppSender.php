<?php

namespace App\Services\WhatsApp;

interface WhatsAppSender
{
    /**
     * Send the approved repair update template with its body values in order.
     * @return array{ok: bool, id: ?string, error: ?string}
     */
    public function sendTemplate(string $toE164, array $values): array;

    /**
     * Send a plain reply. Meta only allows this within 24 hours of the customer's last message.
     * @return array{ok: bool, id: ?string, error: ?string}
     */
    public function sendText(string $toE164, string $body): array;

    /**
     * Send a named Meta-approved template (for example a marketing offer) with its body values in order.
     * @return array{ok: bool, id: ?string, error: ?string}
     */
    public function sendNamedTemplate(string $toE164, string $template, array $values): array;

    public function name(): string;
}
