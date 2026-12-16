<?php

namespace App\Services\ThemeStore;

/** Takes the Theme Store payment. Results arrive as events (RaThemeStore::paymentEvent), never from the browser alone. */
interface ThemeCheckoutGateway
{
    public function name(): string;

    /** @return array{ref:string,url:string,expires_at?:\DateTimeInterface} */
    public function start(object $order): array;

    /**
     * Asks the provider how the payment stands (used when the owner returns, in case the webhook is late).
     * @return array{status:string,payment_ref:?string,amount:?int}|null status: paid | failed | open
     */
    public function lookup(string $ref): ?array;

    /** Refunds a paid order in full. @return string provider refund reference */
    public function refund(object $order): string;
}
