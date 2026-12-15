<?php

namespace App\Services\RepairPay;

interface RepairPayGateway
{
    /** @return array{session_id: string, redirect_url: string} */
    public function start(object $link, string $successUrl, string $cancelUrl): array;

    /** @return array{paid: bool, amount_pence: int, currency: string} */
    public function verify(object $link): array;

    public function name(): string;
}
