<?php

namespace App\Services\ThemeStore;

/** Staging test payments: no money moves. The test page sends a "paid" or "failed" event like a provider would. */
class SimulatedThemeGateway implements ThemeCheckoutGateway
{
    public function name(): string
    {
        return 'simulated';
    }

    public function start(object $order): array
    {
        $ref = 'sim_'.bin2hex(random_bytes(12));
        return ['ref' => $ref, 'url' => route('ra.website.themes.test-pay', $ref)];
    }
}
