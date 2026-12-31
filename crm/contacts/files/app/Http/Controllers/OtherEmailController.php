<?php

namespace App\Http\Controllers;

use App\Models\{AuditLog, Client, Contact, OtherEmail};
use App\Services\OtherEmails;
use Illuminate\Http\Request;

/** Further email addresses of a person or a business: add, make the main one, remove. */
class OtherEmailController extends Controller
{
    public function store(Request $r, Client $client)
    {
        $who = $this->who($r, $client);
        $email = OtherEmails::clean($r->validate(['email' => 'required|email|max:190'], ['email.*' => 'Enter a full email address.'])['email']);
        $others = $who instanceof Contact && OtherEmails::people([$email])->reject(fn ($k) => $k === $who->person_key)->isNotEmpty();
        OtherEmails::add($who, $email);
        $this->note('client.email_added', $client, $who);
        return back()->with('ok', $email.' saved.'.($others ? ' Someone else has this address too, so support will be asked to check who is writing.' : ''));
    }

    public function main(Request $r, Client $client, OtherEmail $email)
    {
        $who = $this->who($r, $client); $this->mine($email, $who);
        OtherEmails::makeMain($who, $email);
        $this->note('client.email_main_changed', $client, $who);
        return back()->with('ok', $email->email.' is now the main address.');
    }

    public function destroy(Request $r, Client $client, OtherEmail $email)
    {
        $who = $this->who($r, $client); $this->mine($email, $who);
        $email->delete();
        $this->note('client.email_removed', $client, $who);
        return back()->with('ok', $email->email.' removed.');
    }

    /** The contact named in the form, or the business itself. */
    private function who(Request $r, Client $client): Contact|Client
    {
        abort_unless(OtherEmails::on() && Client::query()->visibleTo($r->user())->whereKey($client->id)->exists(), 404);
        return $r->filled('contact') ? $client->contacts()->findOrFail((int) $r->input('contact')) : $client;
    }

    private function mine(OtherEmail $e, Contact|Client $who): void { abort_unless([$e->owner_type, $e->owner_key] === OtherEmails::owner($who), 404); }

    private function note(string $what, Client $client, Contact|Client $who): void { AuditLog::record($what, $client, ['for' => $who instanceof Contact ? $who->name : 'the business']); }
}
