<?php

namespace App\Services\RepairPay;

/** Test double for pay-by-link. Never charges. Tests mark sessions paid through $paid. */
final class FakeRepairPayGateway implements RepairPayGateway
{
    public static array $paid = [];

    public function start(object $link, string $successUrl, string $cancelUrl): array
    {
        $id = 'fake_cs_'.$link->id.'_'.bin2hex(random_bytes(4));
        return ['session_id' => $id, 'redirect_url' => $successUrl.'?session='.$id];
    }

    public function verify(object $link): array
    {
        $paid = isset(self::$paid[$link->gateway_session_id]);
        return ['paid' => $paid, 'amount_pence' => $paid ? (int) self::$paid[$link->gateway_session_id] : 0, 'currency' => 'GBP'];
    }

    public function name(): string { return 'fake'; }
}
