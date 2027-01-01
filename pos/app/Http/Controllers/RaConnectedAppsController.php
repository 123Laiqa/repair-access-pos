<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Connector\{ChatGptConnector, Connector, Links, PilotConnector, Requests, Runner, Tools};
use App\Services\RaSignInMemory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB};

/** Connect Claude: the owner's switches, who is connected, what was done, the sign-in's last step, and the Yes or No cards. */
class RaConnectedAppsController extends Controller
{
    /** Only a person in their own browser gets here: no assistant may open these, not even through the POS pages it can reach. */
    private function person(Request $r): User
    {
        $u = $r->user();
        abort_if(Runner::working(), 403);
        abort_unless($u && $u->ra_shop_id && Connector::offers($u), 404);
        return $u;
    }

    private static function page(string $view, array $d, int $status = 200)
    {
        return response()->view($view, $d, $status)->withHeaders(['Cache-Control' => 'no-store', 'X-Frame-Options' => 'DENY', 'Content-Security-Policy' => "frame-ancestors 'none'", 'Referrer-Policy' => 'same-origin']);
    }

    public function index(Request $r)
    {
        $u = $this->person($r); $owner = $u->ra_role === 'owner';
        $apps = array_map(fn ($a) => ['key' => $a, 'name' => Connector::name($a)] + (array) Connector::settings((int) $u->ra_shop_id, $a), Connector::offers($u));
        $log = DB::table('ra_connector_log as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')->where('l.ra_shop_id', $u->ra_shop_id)->when(!$owner, fn ($q) => $q->where('l.user_id', $u->id))
            ->orderByDesc('l.id')->limit(100)->get(['l.*', 'u.name']);
        return self::page('ra.connector.index', ['apps' => $apps, 'owner' => $owner, 'links' => Links::of($u, $owner), 'log' => $log, 'titles' => array_column(Tools::all(), 'title', 'name') + ['asked' => 'Asked to save', 'save' => 'Save', 'answer' => 'Answer to a card'], 'url' => Connector::url(), 'cards' => Requests::cards($u), 'may' => Connector::eligible($u)]);
    }

    public function switch(Request $r)
    {
        $u = $this->person($r);
        $d = $r->validate(['assistant' => 'required|string|max:20', 'what' => 'required|in:enabled,see_data', 'to' => 'required|boolean']);
        Connector::set($u, $d['assistant'], $d['what'], (bool) $d['to']);
        $n = Connector::name($d['assistant']);
        return redirect()->route('ra.connector')->with('message', $d['what'] === 'enabled' ? ($d['to'] ? "$n is on for your shop. Each person now connects with their own login." : "$n is off. Everyone was disconnected.") : ($d['assistant']==='chatgpt' ? ($d['to'] ? 'Limited ChatGPT customer matches, repair status and stock are enabled.' : 'Limited ChatGPT customer matches, repair status and stock are disabled.') : ($d['to'] ? "$n can now see customer details and sales." : "$n can no longer see customer details and sales.")));
    }

    public function disconnect(Request $r, int $id)
    {
        abort_unless(Links::disconnect($this->person($r), $id), 404);
        return redirect()->route('ra.connector')->with('message', 'Disconnected.');
    }

    // ---- signing in from the assistant ------------------------------------------------------------------------

    /** The person signed in as always, with their two-step code. This asks whether they want to connect. */
    public function ask(Request $r)
    {
        $u = $r->user();
        abort_if(Runner::working(), 403);
        abort_unless(Connector::live(), 404);
        $q = fn (string $k) => is_string($v = $r->query($k)) ? $v : '';
        // Until the program and the address it wants are known to be right, nothing is sent back to it.
        $client = Links::client($q('client_id'), $q('redirect_uri'));
        if (!$client) return self::page('ra.connector.ask', ['no' => 'This link is not complete or is too old. Start again from the assistant.'], 400);
        $name = Connector::name($client->assistant);
        $why = match (true) {
            !Connector::offered((int) $u->ra_shop_id, $client->assistant) => "$name is not available for your shop yet.",
            !Connector::eligible($u) => 'This login can\'t be connected.',
            !Connector::on((int) $u->ra_shop_id, $client->assistant) => $u->ra_role === 'owner' ? "Turn on $name for your shop first: Plugins, Connect $name. Then connect again from $name." : "Ask the shop owner to turn on $name first: Plugins, Connect $name.",
            default => null,
        };
        if ($why) return self::page('ra.connector.ask', ['no' => $why, 'manage' => (bool) Connector::offers($u)], 403);
        $err = match (true) {
            $q('response_type') !== 'code' => 'unsupported_response_type',
            $q('code_challenge_method') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $q('code_challenge')) => 'invalid_request',
            Connector::scoped($client->assistant) && !ChatGptConnector::exactResource($q('resource')) => 'invalid_target',
            Connector::scoped($client->assistant) && $q('scope') !== 'pos' => 'invalid_scope',
            $q('resource') !== '' && rtrim($q('resource'), '/') !== Connector::url() => 'invalid_target',
            PilotConnector::supports($client->assistant) && $q('state') === '' => 'invalid_request',
            strlen($q('state')) > 2000 => 'invalid_request',
            default => null,
        };
        if ($err) return self::back($q('redirect_uri'), ['error' => $err], $q('state'));
        return self::page('ra.connector.ask', ['pilot' => PilotConnector::supports($client->assistant), 'name' => $name, 'program' => $client->name, 'user' => $u, 'shop' => DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name'), 'see' => Connector::sees((int) $u->ra_shop_id, $client->assistant),
            'local' => !in_array($q('redirect_uri'), Connector::assistants()[$client->assistant]['redirects'], true),
            'ask' => Crypt::encryptString(json_encode(['u' => $u->id, 'c' => $client->client_id, 'r' => $q('redirect_uri'), 'h' => $q('code_challenge'), 's' => $q('state'), 't' => now()->timestamp, 'resource' => $q('resource')]))]);
    }

    public function allow(Request $r)
    {
        $u = $r->user();
        abort_if(Runner::working(), 403);
        abort_unless(Connector::live(), 404);
        try { $a = json_decode(Crypt::decryptString((string) $r->input('ask')), true); } catch (\Throwable) { $a = null; }
        $client = is_array($a) ? Links::client($a['c'], $a['r']) : null;
        if (!$client || $a['u'] !== $u->id || $a['t'] < now()->subMinutes(30)->timestamp) return self::page('ra.connector.ask', ['no' => 'This page was open too long. Start again from the assistant.'], 400);
        if ($r->input('yes') !== '1') return self::back($a['r'], ['error' => 'access_denied'], $a['s']);
        if (Connector::scoped($client->assistant) && !ChatGptConnector::exactResource((string) ($a['resource'] ?? ''))) return self::back($a['r'], ['error' => 'invalid_target'], $a['s']);
        if (!Connector::on((int) $u->ra_shop_id, $client->assistant) || !Connector::eligible($u)) return self::page('ra.connector.ask', ['no' => 'This can\'t be connected now.', 'manage' => (bool) Connector::offers($u)], 403);
        return self::back($a['r'], ['code' => Links::code($u, $client, $a['r'], $a['h'])], $a['s']);
    }

    private static function back(string $to, array $with, string $state)
    {
        return redirect()->away($to.(str_contains($to, '?') ? '&' : '?').http_build_query($with + ($state !== '' ? ['state' => $state] : []) + ['iss' => Connector::base()]))->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    // ---- Yes or No --------------------------------------------------------------------------------------------

    /** How many cards wait, for the notice on every POS page. */
    public function waiting(Request $r)
    {
        $c = Requests::cards($this->person($r));
        return response()->json(['waiting' => $c->count(), 'say' => $c->isEmpty() ? '' : $c[0]['assistant'].' asks: '.$c[0]['title'], 'open' => $c->isEmpty() ? null : route('ra.connector.card', $c[0]['ref'], false)])->header('Cache-Control', 'no-store');
    }

    public function card(Request $r, string $ref)
    {
        $u = $this->person($r);
        abort_unless($row = Requests::find($u, $ref), 404);
        $state = Requests::state($u, null, $row);
        return self::page('ra.connector.card', ['card' => Requests::card($row), 'state' => $row->status, 'result' => $r->session()->get('connector_result'), 'more' => Requests::cards($u)->where('ref', '!=', $row->ref)->count()]);
    }

    public function answer(Request $r, string $ref)
    {
        $u = $this->person($r); $s = $r->session();
        abort_unless($row = Requests::find($u, $ref), 404);
        $yes = $r->validate(['yes' => 'required|boolean'])['yes'];
        $fresh = !$u->mfaRequired() || ($s->get('ra_mfa_passed') === $u->id && $s->get(RaSignInMemory::SESSION_TRUSTED) !== $u->id);
        if ($yes && !$fresh && Requests::sensitive($row)) {
            // The same new code the POS itself asks for before this job.
            $s->forget(['ra_mfa_passed', RaSignInMemory::SESSION_TRUSTED]);
            $s->put('url.intended', route('ra.connector.card', $row->ref));
            return redirect()->route($u->hasMfa() ? 'ra.mfa.challenge' : 'ra.mfa.setup')->withErrors(['code' => 'Enter your authenticator code to do this.']);
        }
        $out = Requests::tap($u, $row->ref, (bool) $yes, 'pos', $fresh);
        $says = Requests::says($u, $row->ref);
        return redirect()->route('ra.connector.card', $row->ref)->with('connector_result', $out['refused'] ?? $says);
    }
}
