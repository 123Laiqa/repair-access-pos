<?php

namespace App\Services\Hosting;

/** One hosting backend for signup auto-setup. Implementations must be safe to call again for the same setup. */
interface RaHostingDriver
{
    public function name(): string;

    /** Domains in the reseller account, lower case, or null when this driver cannot list them. */
    public function domains(): ?array;

    /**
     * Make the POS answer on $setup->pos_host for the shop: hosting space, the forwarder package from
     * RaFrontendSites::package($site), and DNS. Returns ['done' => bool, 'message' => string].
     * 'done' => false leaves the setup waiting for an operator; throwing marks it failed.
     */
    public function setUpPos(object $setup, object $site): array;
}
