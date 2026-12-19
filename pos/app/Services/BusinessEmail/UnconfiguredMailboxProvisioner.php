<?php

namespace App\Services\BusinessEmail;

/** Default provisioner: no hosting connection is set up, so nothing is ever created. */
final class UnconfiguredMailboxProvisioner implements MailboxProvisioner
{
    public const MESSAGE = 'Creating new email addresses from the POS is not set up yet. Your request is saved; create the address with your email provider for now and connect it here.';

    public function configured(): bool { return false; }

    public function create(int $shop, string $address, int $quotaMb, ?string $password = null): array
    {
        throw new ProvisioningException(self::MESSAGE);
    }

    public function changePassword(int $shop, string $address, string $password): void
    {
        throw new ProvisioningException('Changing the password from the POS is not set up yet. Change it with your email provider, then enter it here.');
    }
}
