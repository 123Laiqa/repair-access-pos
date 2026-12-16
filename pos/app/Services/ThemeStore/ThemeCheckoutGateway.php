<?php

namespace App\Services\ThemeStore;

/** Takes the Theme Store payment. Results arrive as events (RaThemeStore::paymentEvent), never from the browser alone. */
interface ThemeCheckoutGateway
{
    public function name(): string;

    /** @return array{ref:string,url:string} */
    public function start(object $order): array;
}
