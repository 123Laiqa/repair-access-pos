<?php

namespace App\Services\Hosting;

/** Records the setup for an operator. Calls nothing outside this application. */
final class ManualHostingDriver implements RaHostingDriver
{
    public function name(): string
    {
        return 'manual';
    }

    public function domains(): ?array
    {
        return null;
    }

    public function setUpPos(object $setup, object $site): array
    {
        return ['done' => false, 'message' => 'Waiting for an operator to finish the hosting steps.'];
    }
}
