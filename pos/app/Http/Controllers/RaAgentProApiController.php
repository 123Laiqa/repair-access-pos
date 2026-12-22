<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AgentPro\{AgentPro, AgentProSettings};
use App\Services\RaMobileStaff;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The Repair Agent Pro app. Owners only, with the same two-step phone sign-in as the staff app. */
final class RaAgentProApiController extends Controller
{
    public function __construct(private AgentPro $agent, private RaMobileStaff $staff) {}

    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    private function stop(int $status, string $error, string $message): never
    {
        throw new HttpResponseException($this->json(compact('error', 'message'), $status));
    }

    /** @return array{0: User, 1: object, 2: array} */
    private function owner(Request $r): array
    {
        abort_unless(AgentProSettings::ready(), 404);
        [$u, $s] = $this->staff->authenticate($r->bearerToken());
        if (!$u) throw new HttpResponseException($this->json($s[1], $s[0]));
        return [$u, $s, $this->allowed($u)];
    }

    private function allowed(User $u): array
    {
        if ($u->ra_role !== 'owner') $this->stop(403, 'owner_only', 'Repair Agent Pro is for the shop owner.');
        return AgentProSettings::tier((int) $u->ra_shop_id) ?? $this->stop(403, 'not_in_plan', 'Repair Agent Pro is not switched on for your shop yet.');
    }

    public function login(Request $r)
    {
        abort_unless(AgentProSettings::ready(), 404);
        $d = $r->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200', 'device_name' => 'required|string|max:80', 'platform' => 'required|in:ios,android,web']);
        [$status, $body] = $this->staff->start($d['email'], $d['password'], $d['device_name'], $d['platform']);
        if ($status === 200) $this->allowed(User::where('email', mb_strtolower(trim($d['email'])))->firstOrFail()); // the password was right
        return $this->json($body, $status);
    }

    public function mfa(Request $r)
    {
        abort_unless(AgentProSettings::ready(), 404);
        $d = $r->validate(['challenge_token' => 'required|string|max:100', 'code' => 'required|string|max:20']);
        [$status, $body] = $this->staff->verify($d['challenge_token'], $d['code']);
        return $this->json($body, $status);
    }

    public function logout(Request $r)
    {
        [$u, $s] = $this->owner($r);
        $this->staff->revoke($u, (int) $s->id, 'signed_out');
        return $this->json(['ok' => true]);
    }

    public function me(Request $r)
    {
        [$u, , $tier] = $this->owner($r);
        $a = $this->agent->allowance((int) $u->ra_shop_id, $tier);
        unset($a['cost']); // our cost, not the owner's business
        return $this->json(['name' => $u->name, 'shop' => DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name'), 'plan' => $tier['name'], 'can_think_harder' => $tier['strong'] && AgentProSettings::models(true) !== [],
            'allowance' => $a, 'notes' => $this->agent->notes($u),
            // Which outside AI companies can see a message right now. Empty: nothing leaves the POS.
            'ai_companies' => array_values(array_unique(array_map(fn ($m) => AgentProSettings::PROVIDERS[$m['provider']], [...AgentProSettings::models(false), ...AgentProSettings::models(true)])))]);
    }

    public function chats(Request $r)
    {
        [$u] = $this->owner($r);
        return $this->json(['chats' => $this->agent->chats($u)]);
    }

    public function chat(Request $r, int $id)
    {
        [$u] = $this->owner($r);
        return $this->json(['messages' => $this->agent->messages($u, $id)]);
    }

    public function forget(Request $r, int $id)
    {
        [$u] = $this->owner($r);
        $this->agent->forget($u, $id);
        return $this->json(['ok' => true]);
    }

    public function forgetAll(Request $r)
    {
        [$u] = $this->owner($r);
        $this->agent->forget($u, null);
        return $this->json(['ok' => true]);
    }

    public function forgetNote(Request $r, int $id)
    {
        [$u] = $this->owner($r);
        abort_unless(DB::table('ra_agent_pro_notes')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->delete(), 404);
        return $this->json(['ok' => true]);
    }

    public function send(Request $r)
    {
        [$u, , $tier] = $this->owner($r);
        $d = $r->validate(['chat_id' => 'nullable|integer', 'text' => 'required|string|max:4000', 'via' => 'required|in:text,voice', 'seconds' => 'required_if:via,voice|integer|min:1|max:300', 'key' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{8,60}$/'], 'harder' => 'sometimes|boolean']);
        $out = $this->agent->send($u, $tier, $d['chat_id'] ?? null, trim($d['text']), $d['via'], (int) ($d['seconds'] ?? 0), $d['key'], (bool) ($d['harder'] ?? false));
        $a = $this->agent->allowance((int) $u->ra_shop_id, $tier);
        unset($a['cost']);
        return $this->json($out + ['allowance' => $a]);
    }

    public function decide(Request $r, int $id)
    {
        [$u] = $this->owner($r);
        return $this->json(['card' => $this->agent->decide($u, $id, $r->validate(['answer' => 'required|in:yes,no,undo'])['answer'])]);
    }
}
