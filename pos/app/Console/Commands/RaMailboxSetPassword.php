<?php

namespace App\Console\Commands;

use App\Services\BusinessEmail\MailboxProvisioner;
use App\Services\BusinessEmail\MailConnector;
use App\Services\RaBusinessEmail;
use App\Services\RaEmailTemplates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Owner-approved (19 Dec call): give a connected hosted mailbox a password chosen elsewhere, so the same password can
 * also be used by another app of the shop (the SPT app's sign-up emails). The password is read from standard input,
 * never from the command line, and is never printed.
 */
class RaMailboxSetPassword extends Command
{
    protected $signature = 'ra:mailbox-set-password {shop : POS shop id} {address : The connected mailbox address}';

    protected $description = 'Set a connected hosted mailbox to a password read from standard input, check the login and save it encrypted';

    public function handle(MailboxProvisioner $provisioner, MailConnector $connector, RaBusinessEmail $mail): int
    {
        $shop = (int) $this->argument('shop');
        $address = strtolower(trim((string) $this->argument('address')));
        $password = trim((string) stream_get_contents(STDIN));
        if (strlen($password) < 16) { $this->error('FAIL: no password of at least 16 characters on standard input; nothing changed.'); return self::FAILURE; }
        $mb = DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('email', $address)->whereNotNull('secret')->first();
        if (!$mb) { $this->error("FAIL: $address is not a connected mailbox of shop $shop; nothing changed."); return self::FAILURE; }
        if (!\App\Services\RaEmailManagement::hostedServer($shop, $address)) { $this->error("FAIL: $address is not on our hosting; nothing changed."); return self::FAILURE; }

        try {
            $provisioner->changePassword($shop, $address, $password);
        } catch (\Throwable $e) {
            $this->error('FAIL: the hosting did not accept the new password ('.class_basename($e).'); nothing changed.');
            return self::FAILURE;
        }
        $cfg = array_merge($mail->cfg($mb), ['password' => $password]);
        try {
            $connector->verify($cfg);
        } catch (\Throwable $e) {
            DB::table('ra_business_mailboxes')->where('id', $mb->id)->update(['secret' => Crypt::encryptString($password), 'status' => 'error',
                'last_error' => mb_substr($e->getMessage(), 0, 300), 'last_checked_at' => now(), 'updated_at' => now()]);
            $this->error('FAIL: password changed on the hosting and saved, but the login check failed: '.$e->getMessage());
            return self::FAILURE;
        }
        DB::table('ra_business_mailboxes')->where('id', $mb->id)->update(['secret' => Crypt::encryptString($password), 'status' => 'connected',
            'last_error' => null, 'last_checked_at' => now(), 'updated_at' => now()]);
        $owner = (int) DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->value('id');
        RaEmailTemplates::audit($shop, $owner, 'mailbox_password_reset', ['mailbox' => $mb->id, 'via' => 'console']);
        $this->line("$address: password changed on the hosting, login check passed, saved in the POS (not printed).");
        return self::SUCCESS;
    }
}
