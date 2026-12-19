<?php

namespace App\Services\BusinessEmail;

use App\Services\Hosting\WhmHostingDriver;
use RuntimeException;

/**
 * Creates a new business mailbox inside the cPanel account that hosts the shop's own domain, through the reseller's
 * server-only WHM token (owner, 18 Dec 2026: "we have full cPanel access, so we let the customer create business
 * emails from here"). Only on RA_EMAIL_PROVISIONING_ENABLED with the WHM driver configured. It never deletes, edits
 * or reads an existing mailbox: an address that already exists is reported, not recreated.
 */
final class WhmMailboxProvisioner implements MailboxProvisioner
{
    public function __construct(private WhmHostingDriver $whm) {}

    public function configured(): bool
    {
        // Mailboxes on our own cPanel hosting (owner, 19 Dec call): RA_EMAIL_PROVISION_DRIVER=whm turns this on without
        // changing how new POS hosting is set up (RA_HOSTING_DRIVER).
        return (config('ra_hosting_setup.driver') === 'whm' || config('ra_business_email.provision_driver') === 'whm')
            && (string) config('ra_hosting_setup.whm.host') !== '' && (string) config('ra_hosting_setup.whm.user') !== ''
            && (string) config('ra_hosting_setup.whm.token') !== '';
    }

    public static function password(): string
    {
        // 20 characters from four groups, so cPanel's password strength check always passes. Shown to the owner once.
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '-_.!@#'];
        $chars = [];
        foreach ($sets as $set) $chars[] = $set[random_int(0, strlen($set) - 1)];
        $all = implode('', $sets);
        while (count($chars) < 20) $chars[] = $all[random_int(0, strlen($all) - 1)];
        for ($i = count($chars) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]]; }
        return implode('', $chars);
    }

    public function create(int $shop, string $address, int $quotaMb, ?string $password = null): array
    {
        [$local, $domain] = explode('@', strtolower($address), 2) + [1 => ''];
        try {
            $accounts = array_values(array_filter($this->whm->findDomain($domain), fn ($a) => empty($a['suspended'])));
        } catch (RuntimeException) {
            throw new ProvisioningException('The hosting server could not be reached. Please try again in a few minutes.');
        }
        if (count($accounts) !== 1) {
            throw new ProvisioningException('Your domain is not set up on Repair Access hosting yet, so email addresses cannot be created here. Contact Repair Access support.');
        }
        $user = (string) $accounts[0]['user'];
        try {
            if (in_array(strtolower($address), $this->whm->mailboxes($user, $domain), true)) {
                throw new ProvisioningException('This address already exists on your hosting. Use "Connect a mailbox" with its password instead.');
            }
            $password = $password ?? self::password();
            $this->whm->addMailbox($user, $local, $domain, $password, $quotaMb);
        } catch (ProvisioningException $e) {
            throw $e;
        } catch (RuntimeException) {
            throw new ProvisioningException('The hosting server did not create the address. Please try again in a few minutes.');
        }
        $host = (string) (config('ra_business_email.provision_mail_host') ?: 'mail.'.$domain);
        return ['password' => $password, 'imap_host' => $host, 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => $host, 'smtp_port' => 465, 'smtp_encryption' => 'ssl'];
    }

    public function changePassword(int $shop, string $address, string $password): void
    {
        [$local, $domain] = explode('@', strtolower($address), 2) + [1 => ''];
        try {
            $accounts = array_values(array_filter($this->whm->findDomain($domain), fn ($a) => empty($a['suspended'])));
            if (count($accounts) !== 1) throw new ProvisioningException('This address is not on Repair Access hosting, so its password is changed with your email provider.');
            $user = (string) $accounts[0]['user'];
            if (!in_array(strtolower($address), $this->whm->mailboxes($user, $domain), true)) {
                throw new ProvisioningException('This address was not found on your hosting.');
            }
            $this->whm->setMailboxPassword($user, $local, $domain, $password);
        } catch (ProvisioningException $e) {
            throw $e;
        } catch (RuntimeException) {
            throw new ProvisioningException('The hosting server did not change the password. Please try again in a few minutes.');
        }
    }
}
