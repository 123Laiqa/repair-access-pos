<?php

namespace App\Http\Controllers;

use App\Models\{Activity, AuditLog, Client, Contact, PosInstallation, PosLogin, PosLoginShop, PosMapping};
use App\Services\{OtherEmails, PosLogins};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Logins at POS shops: the POS's signed message, and the office page for shops and people that need someone to say who they are. */
class PosLoginController extends Controller
{
    /** Only the POS server, with its signature over the time, address and body. Anything not listed here is left out, so a password or code could never be kept. */
    public function receive(Request $r)
    {
        abort_unless(PosLogins::on(), 404);
        $inst = PosInstallation::where('active', true)->where('key', (string) $r->header('X-RA-Installation'))->first(); $ts = (string) $r->header('X-RA-Timestamp');
        abort_unless($inst && (string) $inst->shared_secret !== '' && ctype_digit($ts) && abs(time() - (int) $ts) <= 300, 401);
        $base = $ts."\n".$r->method()."\n/".ltrim($r->path(), '/')."\n".hash('sha256', $r->getContent());
        abort_unless(hash_equals(hash_hmac('sha256', $base, $inst->shared_secret), (string) $r->header('X-RA-Signature')), 401);
        $d = $r->validate(['sent_at' => 'required|integer|min:1', 'shop.id' => 'required|integer|min:1', 'shop.name' => 'required|string|max:190', 'shop.status' => 'nullable|string|max:30',
            'logins' => 'present|array|max:500', 'logins.*.id' => 'required|integer|min:1|distinct', 'logins.*.name' => 'required|string|max:190', 'logins.*.email' => 'required|string|max:190',
            'logins.*.other_emails' => 'present|array|max:10', 'logins.*.other_emails.*' => 'string|max:190', 'logins.*.level' => ['required', Rule::in(array_keys(PosLogin::LEVELS))],
            'logins.*.active' => 'required|boolean', 'logins.*.all_branches' => 'required|boolean', 'logins.*.branches' => 'present|array|max:200', 'logins.*.branches.*' => 'string|max:190']);
        return response()->json(['result' => PosLogins::receive($inst, $d)])->header('Cache-Control', 'no-store, private');
    }

    public function index()
    {
        abort_unless(PosLogins::on(), 404);
        $shops = PosLoginShop::with('logins')->orderBy('name')->get()->each(fn ($s) => $s->setAttribute('customer', $s->client()));
        $unsure = $shops->flatMap(fn ($s) => $s->logins->map(fn ($l) => ['login' => $l, 'shop' => $s, 'maybe' => PosLogins::unsure($l, $s->customer)]))->filter(fn ($x) => $x['maybe']->isNotEmpty())->values();
        [$linked, $new] = $shops->partition(fn ($s) => $s->customer);
        $clients = Client::orderBy('legal_name')->get(); $like = [];
        foreach ($new as $s) { // a hint only: a person decides
            $by = Contact::whereIn('person_key', OtherEmails::people($s->logins->where('level', 'owner')->pluck('email')->all()))->pluck('client_id');
            $like[$s->id] = $clients->filter(fn ($c) => $by->contains($c->id) || mb_strtolower($c->displayName()) === mb_strtolower($s->name))->values();
        }
        return response()->view('support.pos_logins', compact('linked', 'new', 'unsure', 'clients', 'like'))->header('Cache-Control', 'private, no-store');
    }

    /** Link a POS shop to a customer already here, or start a new customer from it. */
    public function link(Request $r, PosLoginShop $shop)
    {
        abort_unless(PosLogins::on(), 404);
        $d = $r->validate(['client_id' => 'required'], ['client_id.required' => 'Choose the customer.']);
        if ($shop->client()) return back()->with('error', $shop->name.' is linked already.');
        if ($d['client_id'] !== 'new') $client = Client::findOrFail((int) $d['client_id']);
        else {
            abort_unless($r->user()->can_('clients.create'), 403);
            if (Client::whereRaw('lower(legal_name) = ?', [mb_strtolower($shop->name)])->orWhereRaw('lower(trading_name) = ?', [mb_strtolower($shop->name)])->exists())
                return back()->with('error', 'There is already a customer called '.$shop->name.'. Choose it from the list.');
        }
        DB::transaction(function () use (&$client, $shop, $r) {
            if (!isset($client)) {
                $client = Client::create(['legal_name' => $shop->name, 'status' => 'onboarding', 'timezone' => 'Europe/London']);
                Activity::create(['client_id' => $client->id, 'type' => 'client.created', 'summary' => 'Customer added from a POS sign-up', 'actor_user_id' => $r->user()->id, 'actor_label' => $r->user()->name]);
                AuditLog::record('client.created', $client, ['source' => 'POS sign-up', 'pos_shop_id' => $shop->pos_shop_id]);
            }
            PosLogins::link($shop, $client);
        });
        return back()->with('ok', $shop->name.' is linked to '.$client->displayName().'.');
    }

    /** A person says who a login is: one of the contacts, or someone new. */
    public function settle(Request $r, PosLogin $login)
    {
        abort_unless(PosLogins::on(), 404);
        $client = $login->shop->client(); $maybe = PosLogins::unsure($login, $client);
        if ($maybe->isEmpty()) return back()->with('error', 'That is settled already.');
        $pick = $r->validate(['contact' => ['required', Rule::in([...$maybe->pluck('id')->map(fn ($i) => (string) $i), 'new'])]], ['contact.*' => 'Choose who it is.'])['contact'];
        $pick === 'new' ? PosLogins::make($login, $client) : PosLogins::join($login, $maybe->firstWhere('id', (int) $pick));
        AuditLog::record('client.pos_login_matched', $client, ['login' => $login->name, 'as' => $pick === 'new' ? 'a new contact' : 'contact '.$pick]);
        return back()->with('ok', $login->name.' saved.');
    }
}
