<?php

namespace App\Services;

use App\Services\BusinessEmail\MailboxProvisioner;
use App\Services\BusinessEmail\ProvisioningException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Email Management hub on top of Business Email: mailbox usage, the From selector, staff signatures and requests
 * for new business addresses on the shop's own verified domains. Never deletes or bills a mailbox.
 */
final class RaEmailManagement
{
    /** Password of the mailbox created by the last requestAddress() call, shown to the owner once and never stored in plain text. */
    public ?string $createdPassword = null;

    public function __construct(private RaBusinessEmail $mail, private MailboxProvisioner $provisioner) {}

    public static function enabled(): bool
    {
        return RaBusinessEmail::enabled() && (bool) config('ra_business_email.management_enabled');
    }

    public static function limit(): int
    {
        return max(0, (int) config('ra_business_email.mailbox_limit', 5));
    }

    /** "N of M mailboxes used": connected mailboxes plus new addresses being created. Storage is not reported yet. */
    public static function usage(int $shop): array
    {
        $connected = DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('status', 'connected')->count();
        $pending = DB::table('ra_email_provision_requests')->where('ra_shop_id', $shop)->whereIn('status', ['requested', 'working'])->count();
        return ['used' => $connected + $pending, 'limit' => self::limit(), 'available' => max(0, self::limit() - $connected - $pending), 'storage' => null];
    }

    /** Connected mailboxes this user may send from (the From selector). The send itself re-checks access. */
    public function sendable($u)
    {
        return $this->mail->mailboxesFor($u)->filter(function ($b) use ($u) {
            if ($b->status !== 'connected') return false;
            return $u->ra_role === 'owner' || (bool) DB::table('ra_business_mailbox_users')->where('mailbox_id', $b->id)->where('user_id', $u->id)->value('can_send');
        })->values();
    }

    // ---- signatures ---------------------------------------------------------------------------------------

    /** Suggested signature: staff name, shop name and the shop's confirmed public phone and email only. */
    public static function suggestedSignature($u): string
    {
        $v = RaEmailTemplates::shopValues((int) $u->ra_shop_id);
        return implode("\n", array_filter([trim((string) $u->name), $v['shop_name'], $v['branch_phone'], $v['branch_email']], fn ($l) => $l !== ''));
    }

    public function signature($u, int $mailboxId): ?string
    {
        $mb = $this->mail->access($u, $mailboxId, true, false);
        return DB::table('ra_email_signatures')->where('user_id', $u->id)->where('mailbox_id', $mb->id)->value('body');
    }

    public function saveSignature($u, int $mailboxId, string $body): void
    {
        $mb = $this->mail->access($u, $mailboxId, true, false);
        $body = trim(str_replace("\r", '', $body));
        if (mb_strlen($body) > 2000) throw ValidationException::withMessages(['body' => 'Keep the signature to 2,000 characters or fewer.']);
        if ($body === '') { DB::table('ra_email_signatures')->where('user_id', $u->id)->where('mailbox_id', $mb->id)->delete(); return; }
        DB::table('ra_email_signatures')->updateOrInsert(['user_id' => $u->id, 'mailbox_id' => $mb->id],
            ['ra_shop_id' => $mb->ra_shop_id, 'body' => $body, 'updated_at' => now(), 'created_at' => now()]);
    }

    // ---- new business addresses ---------------------------------------------------------------------------

    /** The shop's own website domains (registered storefront domains), without www./pos./testweb. prefixes. */
    public static function verifiedDomains(int $shop): array
    {
        $out = [];
        foreach (DB::table('ra_storefront_domains')->where('ra_shop_id', $shop)->pluck('domain') as $d) {
            $d = strtolower(trim((string) $d, " .\t"));
            $d = preg_replace('/^(www|pos|testweb|superadmin)\./', '', $d);
            if (preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $d)) $out[$d] = $d;
        }
        ksort($out);
        return array_values($out);
    }

    /**
     * Every domain this shop uses with us (owner, 19 Dec call): its website domains, the domain it signed up with, and
     * the domain of its own POS / website setup on our hosting (pos.<domain>, testweb.<domain>). Mailboxes can be created
     * on these; the hosting also checks that the domain sits in exactly one of our cPanel accounts.
     */
    public static function shopDomains(int $shop): array
    {
        $out = array_combine($v = self::verifiedDomains($shop), $v) ?: [];
        $add = function ($d) use (&$out) {
            $d = preg_replace('/^(www|pos|testweb|superadmin)\./', '', strtolower(trim((string) $d, " .\t")));
            if (preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $d)) $out[$d] = $d;
        };
        $add(RaPosMailbox::signupDomain($shop));
        if (\Illuminate\Support\Facades\Schema::hasTable('ra_hosting_setups')) {
            foreach (DB::table('ra_hosting_setups')->where('ra_shop_id', $shop)->where('status', '!=', 'cancelled')->pluck('domain') as $d) $add($d);
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('ra_frontend_sites') && \Illuminate\Support\Facades\Schema::hasColumn('ra_frontend_sites', 'host')) {
            foreach (DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->pluck('host') as $d) $add($d);
        }
        ksort($out);
        return array_values($out);
    }

    /**
     * Server settings for an address on one of this shop's own domains hosted with us (owner, 19 Dec call: shops use our
     * mail servers, so they never type servers or ports). Null for any other address.
     */
    public static function hostedServer(int $shop, string $email): ?array
    {
        $email = strtolower(trim($email));
        if (!self::enabled() || !str_contains($email, '@')) return null;
        $domain = substr($email, strrpos($email, '@') + 1);
        if (!in_array($domain, self::shopDomains($shop), true)) return null;
        $host = (string) (config('ra_business_email.provision_mail_host') ?: 'mail.'.$domain);
        return ['imap_host' => $host, 'imap_port' => 993, 'imap_encryption' => 'ssl', 'smtp_host' => $host, 'smtp_port' => 465, 'smtp_encryption' => 'ssl', 'username' => $email];
    }

    /**
     * Ask for a new address on a verified domain. Repeating the same request (same key) never creates twice; a blocked
     * or failed request is tried again. Returns the request row.
     */
    public function requestAddress($owner, string $localPart, string $domain, string $key, bool $signupDomainOk = false, ?string $password = null, bool $resetExisting = false): object
    {
        abort_unless(RaBusinessEmail::isOwner($owner), 403);
        $shop = (int) $owner->ra_shop_id;
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $key)) throw ValidationException::withMessages(['local_part' => 'Please reload the page and try again.']);
        $local = strtolower(trim($localPart));
        $domain = strtolower(trim($domain));
        if (!preg_match('/^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$/', $local) || str_contains($local, '..')) {
            throw ValidationException::withMessages(['local_part' => 'Use letters, numbers, dots, dashes or underscores, for example hello or bookings.']);
        }
        $own = self::shopDomains($shop);
        if ($password !== null && $password !== '') {
            if (!self::strongPassword($password)) {
                throw ValidationException::withMessages(['password' => 'Use 12 to 64 characters with a capital letter, a small letter and a number, or leave it empty and the POS makes one.']);
            }
        } else $password = null;
        if (!in_array($domain, $own, true)) throw ValidationException::withMessages(['domain' => 'Choose one of your shop\'s own website domains.']);
        $address = $local.'@'.$domain;

        $req = DB::table('ra_email_provision_requests')->where('ra_shop_id', $shop)->where('idempotency_key', $key)->first()
            ?? DB::table('ra_email_provision_requests')->where('ra_shop_id', $shop)->where('address', $address)->first();
        if ($req && $req->status === 'created') {
            if ($req->idempotency_key === $key) return $req;
            throw ValidationException::withMessages(['local_part' => 'That address has already been created.']);
        }
        if ($req && $req->address !== $address) throw ValidationException::withMessages(['local_part' => 'Please reload the page and try again.']);
        if (DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('email', $address)->exists()) {
            throw ValidationException::withMessages(['local_part' => 'That address is already connected.']);
        }
        if (!$req) {
            if (self::usage($shop)['available'] < 1) throw ValidationException::withMessages(['local_part' => 'All '.self::limit().' mailboxes are in use.']);
            try {
                $id = DB::table('ra_email_provision_requests')->insertGetId(['ra_shop_id' => $shop, 'requested_by' => $owner->id, 'idempotency_key' => $key,
                    'address' => $address, 'status' => 'requested', 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Illuminate\Database\QueryException) {
                return DB::table('ra_email_provision_requests')->where('ra_shop_id', $shop)->where('address', $address)->first();
            }
            RaEmailTemplates::audit($shop, (int) $owner->id, 'address_requested', ['request' => $id, 'address' => $address]);
            $req = DB::table('ra_email_provision_requests')->find($id);
        }
        return $this->attempt($owner, $req, $password, $resetExisting);
    }

    private function attempt($owner, object $req, ?string $password = null, bool $resetExisting = false): object
    {
        // Claim the request so two clicks never run the provisioner twice at once.
        $claimed = DB::table('ra_email_provision_requests')->where('id', $req->id)->whereIn('status', ['requested', 'blocked', 'failed'])
            ->update(['status' => 'working', 'updated_at' => now()]);
        if (!$claimed) return DB::table('ra_email_provision_requests')->find($req->id);
        $shop = (int) $req->ra_shop_id;
        if (!config('ra_business_email.provisioning_enabled') || !$this->provisioner->configured()) {
            DB::table('ra_email_provision_requests')->where('id', $req->id)->update(['status' => 'blocked',
                'last_error' => \App\Services\BusinessEmail\UnconfiguredMailboxProvisioner::MESSAGE, 'updated_at' => now()]);
            RaEmailTemplates::audit($shop, (int) $owner->id, 'address_blocked', ['request' => $req->id]);
            return DB::table('ra_email_provision_requests')->find($req->id);
        }
        DB::table('ra_email_provision_requests')->where('id', $req->id)->increment('attempts');
        $srv = null;
        try {
            try {
                $srv = $this->provisioner->create($shop, $req->address, (int) config('ra_business_email.provision_quota_mb', 2048), $password);
            } catch (\App\Services\BusinessEmail\AddressExistsException $e) {
                // Owner, 19 Dec call: an address that already exists on our hosting is connected by resetting its
                // password, only after the owner confirmed (devices using the old password are signed out).
                $hosted = self::hostedServer($shop, (string) $req->address);
                if (!$resetExisting || !$hosted) throw $e;
                $new = $password ?? \App\Services\BusinessEmail\WhmMailboxProvisioner::password();
                $this->provisioner->changePassword($shop, (string) $req->address, $new);
                RaEmailTemplates::audit($shop, (int) $owner->id, 'mailbox_password_reset', ['request' => $req->id]);
                $srv = $hosted + ['password' => $new];   // a password the POS made is shown once below, like a new address
            }
            $mailboxId = $this->mail->connect($owner, ['email' => $req->address, 'display_name' => DB::table('ra_shops')->where('id', $shop)->value('name'),
                'username' => $req->address] + $srv);
        } catch (ProvisioningException|ValidationException $e) {
            // Created on the hosting but the first login check failed: keep the mailbox and its password in the POS so
            // "Check and save" can finish it later; the password is never lost.
            if ($srv !== null && $e instanceof ValidationException) {
                $msg = (string) collect($e->errors())->flatten()->first();
                $mailboxId = (int) (DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('email', $req->address)->value('id') ?: DB::table('ra_business_mailboxes')->insertGetId([
                    'ra_shop_id' => $shop, 'email' => $req->address, 'display_name' => DB::table('ra_shops')->where('id', $shop)->value('name'), 'username' => $req->address,
                    'imap_host' => $srv['imap_host'], 'imap_port' => $srv['imap_port'], 'imap_encryption' => $srv['imap_encryption'],
                    'smtp_host' => $srv['smtp_host'], 'smtp_port' => $srv['smtp_port'], 'smtp_encryption' => $srv['smtp_encryption'],
                    'secret' => \Illuminate\Support\Facades\Crypt::encryptString((string) $srv['password']), 'status' => 'error', 'last_error' => mb_substr($msg, 0, 300),
                    'last_checked_at' => now(), 'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now()]));
                DB::table('ra_email_provision_requests')->where('id', $req->id)->update(['status' => 'created', 'mailbox_id' => $mailboxId,
                    'last_error' => 'Created; first login check failed: '.mb_substr($msg, 0, 200), 'updated_at' => now()]);
                $this->createdPassword = $password === null ? (string) $srv['password'] : null;
                RaEmailTemplates::audit($shop, (int) $owner->id, 'address_created', ['request' => $req->id, 'mailbox' => $mailboxId, 'login_check' => 'failed']);
                return DB::table('ra_email_provision_requests')->find($req->id);
            }
            $msg = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            DB::table('ra_email_provision_requests')->where('id', $req->id)->update(['status' => 'failed', 'last_error' => mb_substr((string) $msg, 0, 300), 'updated_at' => now()]);
            RaEmailTemplates::audit($shop, (int) $owner->id, 'address_failed', ['request' => $req->id]);
            return DB::table('ra_email_provision_requests')->find($req->id);
        }
        DB::table('ra_email_provision_requests')->where('id', $req->id)->update(['status' => 'created', 'mailbox_id' => $mailboxId, 'last_error' => null, 'updated_at' => now()]);
        // A password the owner chose is not shown back; one the POS made is shown once.
        $this->createdPassword = $password === null ? (string) $srv['password'] : null;
        RaEmailTemplates::audit($shop, (int) $owner->id, 'address_created', ['request' => $req->id, 'mailbox' => $mailboxId]);
        return DB::table('ra_email_provision_requests')->find($req->id);
    }

    public static function strongPassword(string $password): bool
    {
        return mb_strlen($password) >= 12 && mb_strlen($password) <= 64 && preg_match('/[A-Z]/', $password) && preg_match('/[a-z]/', $password) && preg_match('/[0-9]/', $password);
    }

    /**
     * Owner, 19 Dec call: change the password of a mailbox on our own hosting from inside the POS. Empty = the POS
     * makes a strong one and shows it once. The new password is saved in the POS so the mailbox keeps working.
     */
    public function changeHostedPassword($owner, int $mailboxId, ?string $password): ?string
    {
        abort_unless(RaBusinessEmail::isOwner($owner), 403);
        $shop = (int) $owner->ra_shop_id;
        $mb = DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('id', $mailboxId)->first();
        abort_unless($mb, 404);
        if (!self::hostedServer($shop, (string) $mb->email)) {
            throw ValidationException::withMessages(['new_password' => 'This mailbox is with another email provider. Change its password there, then enter it under Reconnect.']);
        }
        if (!config('ra_business_email.provisioning_enabled') || !$this->provisioner->configured()) {
            throw ValidationException::withMessages(['new_password' => 'Changing the password from the POS is not switched on yet.']);
        }
        $made = $password === null || $password === '';
        if (!$made && !self::strongPassword($password)) {
            throw ValidationException::withMessages(['new_password' => 'Use 12 to 64 characters with a capital letter, a small letter and a number, or leave it empty and the POS makes one.']);
        }
        $password = $made ? \App\Services\BusinessEmail\WhmMailboxProvisioner::password() : $password;
        try {
            $this->provisioner->changePassword($shop, (string) $mb->email, $password);
        } catch (ProvisioningException $e) {
            throw ValidationException::withMessages(['new_password' => $e->getMessage()]);
        }
        DB::table('ra_business_mailboxes')->where('id', $mb->id)->update(['secret' => \Illuminate\Support\Facades\Crypt::encryptString($password),
            'status' => 'connected', 'last_error' => null, 'updated_at' => now()]);
        RaEmailTemplates::audit($shop, (int) $owner->id, 'mailbox_password_changed', ['mailbox' => $mb->id]);
        return $made ? $password : null;
    }

    public static function requests(int $shop)
    {
        return DB::table('ra_email_provision_requests')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(50)->get();
    }
}
