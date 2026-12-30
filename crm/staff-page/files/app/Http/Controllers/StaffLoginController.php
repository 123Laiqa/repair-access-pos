<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Team;
use App\Models\User;
use App\Services\SignInEmail;
use App\Services\StaffMailbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/** One staff member: what they can open, how they sign in, and their work mailbox. Administrators only (see routes). */
class StaffLoginController extends Controller
{
    public function show(User $user)
    {
        return response()->view('admin.staff_member', ['usr' => $user->load('roleRows', 'teams'), 'teams' => Team::orderBy('name')->get(), 'others' => SignInEmail::others($user), 'box' => StaffMailbox::name($user->email)])->header('Cache-Control', 'no-store, private');
    }

    /** A new person with a work mailbox and a CRM login, both opened with the password typed here. Nothing is emailed. */
    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'mailbox' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9]*([._-][a-z0-9]+)*$/'], 'department' => 'nullable|string|max:60',
            'roles' => 'array', 'roles.*' => [Rule::in(array_keys(config('crm.roles')))]] + $this->passwordRule());
        $email = $d['mailbox'].'@'.StaffMailbox::DOMAIN;
        if (SignInEmail::taken($email)) throw ValidationException::withMessages(['mailbox' => 'Someone already signs in with '.$email.'.']);
        if ($no = StaffMailbox::create($d['mailbox'], $d['password'], $r->user()->name)) throw ValidationException::withMessages(['mailbox' => $no]);
        $user = DB::transaction(function () use ($d, $email, $r) {
            $u = User::create(['name' => $d['name'], 'email' => $email, 'department' => $d['department'] ?? null, 'password' => $d['password'], 'status' => 'active']);
            foreach (array_unique($d['roles'] ?? []) as $role) $u->roleRows()->create(['role' => $role, 'granted_by' => $r->user()->id]);
            AuditLog::record('user.created', $u, ['roles' => $d['roles'] ?? [], 'mailbox' => true]);
            return $u;
        });
        return redirect()->route('admin.staff', $user)->with('ok', "{$user->name} can sign in with {$email} and the password you typed. The same password opens their mailbox. Ask them to change it.");
    }

    public function resetLink(User $user)
    {
        abort_unless($user->isActive(), 422, 'Reactivate this person first.');
        $sent = false;
        try { $s = Password::sendResetLink(['email' => $user->email]); $sent = $s === Password::RESET_LINK_SENT; } catch (\Throwable $e) { report($e); $s = null; }
        if ($sent) AuditLog::record('user.reset_link_sent', $user);
        return $sent ? back()->with('ok', 'A reset link is on its way to '.$user->email.'. It works for '.config('auth.passwords.users.expire').' minutes.')
            : back()->withErrors(['reset' => $s === Password::RESET_THROTTLED ? 'A link was sent a moment ago. Wait a minute and try again.' : 'The link could not be sent.']);
    }

    /** For handing someone their login yourself. Their old password stops working and they are signed out. */
    public function password(Request $r, User $user)
    {
        $this->notAnotherOwner($r, $user);
        $d = $r->validate($this->passwordRule());
        $user->forceFill(['password' => $d['password'], 'remember_token' => Str::random(60)])->save();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        DB::table('sessions')->where('user_id', $user->id)->when($user->id === $r->user()->id, fn ($q) => $q->where('id', '!=', $r->session()->getId()))->delete();
        AuditLog::record('user.password_set', $user);
        return back()->with('ok', "New password saved for {$user->name}. Give it to them yourself and ask them to change it.");
    }

    /** A second address opens the same account. Reset links always go to the main one. */
    public function addEmail(Request $r, User $user)
    {
        $this->notAnotherOwner($r, $user);
        $email = strtolower($r->validate(['email' => 'required|email|max:190'])['email']);
        if (SignInEmail::taken($email)) throw ValidationException::withMessages(['email' => 'Someone already signs in with that address.']);
        if (count(SignInEmail::others($user)) >= 3) throw ValidationException::withMessages(['email' => 'Three extra addresses is the most.']);
        DB::table('user_sign_in_emails')->insert(['user_id' => $user->id, 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);
        AuditLog::record('user.sign_in_email_added', $user, ['email' => $email]);
        return back()->with('ok', $user->name.' can also sign in with '.$email.'.');
    }

    public function removeEmail(Request $r, User $user, int $id)
    {
        $this->notAnotherOwner($r, $user);
        if (DB::table('user_sign_in_emails')->where('user_id', $user->id)->where('id', $id)->delete()) AuditLog::record('user.sign_in_email_removed', $user);
        return back()->with('ok', 'That address no longer opens this account.');
    }

    public function mailbox(Request $r, User $user)
    {
        $this->notAnotherOwner($r, $user);
        $d = $r->validate(['mailbox' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9]*([._-][a-z0-9]+)*$/'], 'what' => 'required|in:new,password'] + $this->passwordRule());
        $address = $d['mailbox'].'@'.StaffMailbox::DOMAIN;
        $theirs = array_map('strtolower', [$user->email, ...array_values(SignInEmail::others($user))]);
        if ($d['what'] === 'password' && !in_array($address, $theirs, true)) throw ValidationException::withMessages(['mailbox' => 'That is not this person\'s mailbox.']);
        if ($d['what'] === 'new' && !in_array($address, $theirs, true) && SignInEmail::taken($address)) throw ValidationException::withMessages(['mailbox' => 'That address belongs to someone else.']);
        $no = $d['what'] === 'new' ? StaffMailbox::create($d['mailbox'], $d['password'], $r->user()->name) : StaffMailbox::password($d['mailbox'], $d['password'], $r->user()->name);
        if ($no) throw ValidationException::withMessages(['mailbox' => $no]);
        if (!in_array($address, $theirs, true)) DB::table('user_sign_in_emails')->insert(['user_id' => $user->id, 'email' => $address, 'created_at' => now(), 'updated_at' => now()]);
        AuditLog::record($d['what'] === 'new' ? 'user.mailbox_created' : 'user.mailbox_password_set', $user, ['mailbox' => $address]);
        return back()->with('ok', $d['what'] === 'new' ? "Mailbox {$address} is ready. {$user->name} can also sign in to the CRM with it." : "New password saved for the mailbox {$address}.");
    }

    /** One owner can't take over another's sign-in. */
    private function notAnotherOwner(Request $r, User $user): void
    {
        abort_if($user->id !== $r->user()->id && in_array('owner', $user->roles(), true), 403);
    }

    private function passwordRule(): array
    {
        return ['password' => ['required', 'confirmed', 'max:100', 'regex:/^[\x21-\x7E]+$/', PasswordRule::min(12)->mixedCase()->numbers()]];
    }
}
