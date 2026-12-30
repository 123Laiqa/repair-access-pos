<?php

namespace App\Http\Controllers;

use App\Services\RaHostingAutoSetup;
use Illuminate\Http\Request;
use Throwable;

/** Work mailboxes on our own domain. Only the CRM server can call this, with its signature; it checks who is signed in there. A password is passed on and never kept, logged or sent back. */
class RaStaffMailboxController extends Controller
{
    public function create(Request $r)
    {
        [$name, $address, $password, $cp, $user, $have] = $this->open($r);
        if (in_array($address, $have, true)) return $this->no('That mailbox already exists.', 409);
        return $this->run($r, 'created', $address, fn () => $cp->addMailbox($user, $name, config('ra_staff_mail.domain'), $password, (int) config('ra_staff_mail.quota_mb')));
    }

    public function password(Request $r)
    {
        [$name, $address, $password, $cp, $user, $have] = $this->open($r);
        if (!in_array($address, $have, true)) return $this->no('There is no such mailbox yet.', 404);
        return $this->run($r, 'password_changed', $address, fn () => $cp->setMailboxPassword($user, $name, config('ra_staff_mail.domain'), $password));
    }

    private function open(Request $r): array
    {
        RaSupportAccessController::verifySignature($r);
        abort_unless(config('ra_staff_mail.enabled'), 404);
        $d = $r->validate(['name' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9]*([._-][a-z0-9]+)*$/'], 'password' => ['required', 'string', 'min:12', 'max:100', 'regex:/^[\x21-\x7E]+$/'], 'by' => 'required|string|max:120']);
        if (in_array($d['name'], config('ra_staff_mail.reserved'), true)) abort($this->no('That address is kept for the whole team.', 422));
        $domain = (string) config('ra_staff_mail.domain');
        try {
            $cp = app(RaHostingAutoSetup::class)->driver(); $found = $cp->findDomain($domain);
            $have = count($found) === 1 && empty($found[0]['suspended']) && ($found[0]['main_domain'] ?? '') === $domain ? $cp->mailboxes((string) $found[0]['user'], $domain) : null;
        } catch (Throwable) { $have = null; }
        if ($have === null) abort($this->no('The mail server can\'t be reached right now. Try again in a few minutes.', 503));
        return [$d['name'], $d['name'].'@'.$domain, $d['password'], $cp, (string) $found[0]['user'], $have];
    }

    private function run(Request $r, string $what, string $address, callable $do)
    {
        try { $do(); } catch (Throwable) { return $this->no('The mail server said no. Try a longer password with letters, numbers and a symbol.', 422); }
        RaHostingAutoSetup::audit(null, null, 'staff_mailbox.'.$what, ['address' => $address, 'by' => $r->input('by')]);
        return response()->json(['address' => $address])->header('Cache-Control', 'no-store, private');
    }

    private function no(string $message, int $status)
    {
        return response()->json(['message' => $message], $status)->header('Cache-Control', 'no-store, private');
    }
}
