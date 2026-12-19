<?php

namespace App\Services\BusinessEmail;

/**
 * Creates a new mailbox on the shop's hosting account (for example cPanel Email::add_pop through the reseller's
 * server-only API token). Implementations never delete or bill accounts. Throw ProvisioningException with a
 * message that is safe to show to the shop.
 */
interface MailboxProvisioner
{
    /** True once the hosting connection is configured on the server. */
    public function configured(): bool;

    /**
     * Create $address with a quota in MB. Must be safe to call again with the same address after a failure
     * (an address that already exists on the hosting account is reported, not recreated). $password is the owner's
     * own choice; when null a strong one is made.
     * @return array{password:string, imap_host:string, imap_port:int, imap_encryption:string, smtp_host:string, smtp_port:int, smtp_encryption:string}
     */
    public function create(int $shop, string $address, int $quotaMb, ?string $password = null): array;

    /** Set a new password on an address that already exists on the shop's hosting account (owner, 19 Dec call). */
    public function changePassword(int $shop, string $address, string $password): void;
}
