<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AgentChat\{RaAgentChat as Chat, RaAgentFiles, RaAgentJobs, RaAgentShares as Shares, RaAgentStock, RaAgentTables, RaAgentTrial, RaAgentTyped};
use App\Services\AgentPro\{AgentPro, AgentProSettings, EvaHands};
use App\Services\{RaBankTransfer, RaSupportChat};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

/** The new Repair Agent chat. Shops not named in RA_AGENT_CHAT_SHOPS get "not found" and keep the window they had. */
class RaAgentChatController extends Controller
{
    private function person(Request $r, bool $owner = false): User
    {
        $u = $r->user();
        abort_unless(Chat::for($u), 404);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        abort_if($owner && $u->ra_role !== 'owner', 403, 'Only the shop owner can do this.');
        return $u;
    }

    private function json(array $d): JsonResponse
    {
        return response()->json($d)->header('Cache-Control', 'no-store, private');
    }

    private function now(User $u, object $t, int $after, ?string $go = null, ?array $do = null): JsonResponse
    {
        return $this->json(['chat' => (int) $t->id, 'messages' => Chat::messages($u, $t, $after), 'chats' => Chat::chats($u), 'web' => Chat::web($u), 'left' => Shares::buttons($u), 'use' => Shares::use($u), 'trial' => RaAgentTrial::shown($u), 'go' => $go] + ($do ? ['do' => $do] : []));
    }

    public function show(Request $r)
    {
        $u = $this->person($r);
        Chat::started($u);
        return response()->view('ra.agent.index', ['page' => 'chat', 'chats' => Chat::chats($u), 'open' => $r->integer('chat') ? (int) Chat::chat($u, $r->integer('chat'))->id : null])->header('Cache-Control', 'no-store, private');
    }

    public function state(Request $r): JsonResponse
    {
        $u = $this->person($r);
        $t = $r->integer('chat') ? Chat::chat($u, $r->integer('chat')) : null;
        if ($t && $r->boolean('read')) app(RaSupportChat::class)->shopRead($t);
        return $this->json(['messages' => $t ? Chat::messages($u, $t, max(0, $r->integer('after'))) : [], 'chats' => Chat::chats($u), 'web' => Chat::web($u), 'left' => Shares::buttons($u), 'use' => Shares::use($u), 'trial' => RaAgentTrial::shown($u)]);
    }

    public function send(Request $r): JsonResponse
    {
        $u = $this->person($r);
        $d = $r->validate(['body' => 'required|string|max:4000', 'token' => ['required', 'regex:/^[A-Za-z0-9-]{8,64}$/'], 'chat' => 'nullable|integer', 'after' => 'nullable|integer|min:0',
            'page' => 'nullable|string|max:500', 'waiting' => 'nullable|boolean', 'call' => 'nullable|boolean']);
        [$t, $go, $do] = Chat::send($u, $d['chat'] ?? null, $d['body'], $d['token'], array_intersect_key($d, ['page' => 1, 'waiting' => 1, 'call' => 1])) + [2 => null];
        return $this->now($u, $t, (int) ($d['after'] ?? 0), $go, $do);
    }

    /** A typed job goes on: what the page beside the chat answered, or that a card on it was tapped. */
    public function step(Request $r): JsonResponse
    {
        $u = $this->person($r);
        $d = $r->validate(['turn' => 'required|uuid', 'after' => 'nullable|integer|min:0', 'results' => 'nullable|array|max:8', 'told' => 'nullable|string|max:60000', 'stop' => 'nullable|boolean']);
        [$t, $go, $do] = RaAgentTyped::step($u, $d['turn'], $d['results'] ?? null, $d['told'] ?? null, (bool) ($d['stop'] ?? false));
        return $this->now($u, $t, (int) ($d['after'] ?? 0), $go, $do);
    }

    private function tables(Request $r): User
    {
        $u = $this->person($r);
        abort_unless(RaAgentTables::on($u), 404);
        return $u;
    }

    /** What one of Eva's tables shows: its rows, a row's form, or how a price card stands. */
    public function table(Request $r): JsonResponse
    {
        $u = $this->tables($r);
        $d = $r->validate(['section' => 'required_without:card|string|max:60', 'q' => 'nullable|string|max:100', 'only' => 'nullable|string|max:40', 'n' => 'nullable|integer|min:1|max:1000', 'id' => 'nullable|string|max:24', 'step' => 'nullable|required_with:id|string|max:20', 'fill' => 'nullable|array|max:12', 'fill.*' => 'nullable|string|max:1000', 'card' => 'nullable|uuid']);
        if (isset($d['card'])) return $this->json(RaAgentTables::card($u, $d['card']) ?? ['type' => 'price_ask', 'id' => $d['card'], 'status' => 'expired', 'name' => '', 'lines' => [], 'app' => false, 'say' => null]);
        return $this->json(isset($d['id']) ? RaAgentTables::form($u, $d['section'], $d['id'], $d['step'], array_map('strval', array_filter($d['fill'] ?? [], 'is_scalar'))) : RaAgentTables::view($u, $d));
    }

    /** One of Eva's own steps in a call. Typed chat does the same on the server. */
    public function tableAsk(Request $r): JsonResponse
    {
        $u = $this->tables($r);
        $d = $r->validate(['tool' => 'required|in:'.implode(',', RaAgentTables::TOOLS), 'args' => 'nullable|array|max:10']);
        // In a call her own ears are the only record of their yes, so the words she passes on must at least be one.
        return $this->json(RaAgentTables::tool($u, $d['tool'], $d['args'] ?? [], fn (string $w) => RaAgentTyped::agreed($w, ['said' => $w, 'asked' => true])));
    }

    /** The person's own tap: Save on a row's form, or Yes and No on a price card. */
    public function tableSave(Request $r): JsonResponse
    {
        $u = $this->tables($r);
        $d = $r->validate(['card' => 'nullable|uuid', 'yes' => 'required_with:card|boolean', 'section' => 'required_without:card|string|max:60', 'id' => 'required_without:card|string|max:24', 'step' => 'required_without:card|string|max:20', 'values' => 'nullable|array|max:60', 'values.*' => 'nullable|string|max:4000', 'was' => 'nullable|array|max:60', 'was.*' => 'nullable|string|max:4000', 'chat' => 'nullable|integer']);
        [$ok, $say] = isset($d['card']) ? RaAgentTables::answer($u, $d['card'], (bool) $d['yes']) : RaAgentTables::save($u, $d['section'], $d['id'], $d['step'], $d['values'] ?? [], $d['was'] ?? []);
        // The chat keeps that it happened, so the next typed message knows. Nothing about a customer is in it.
        if ($ok && !empty($d['chat']) && !(isset($d['card']) && !$d['yes'])) RaAgentTyped::noted((int) Chat::chat($u, (int) $d['chat'])->id, true);
        return $this->json(['ok' => $ok, 'say' => $say] + (isset($d['card']) ? ['card' => RaAgentTables::card($u, $d['card'])] : []));
    }

    /** The tap on a card with prices, models and stock. */
    public function job(Request $r, int $id): JsonResponse
    {
        $u = $this->person($r);
        abort_unless(RaAgentTyped::on($u), 404);
        $d = $r->validate(['answer' => 'required|in:yes,no', 'chat' => 'required|integer', 'after' => 'nullable|integer|min:0']);
        $t = Chat::chat($u, (int) $d['chat']);
        $done = RaAgentJobs::answer($u, $id, $d['answer'] === 'yes', true);
        Chat::answer($t, $done['answer']);
        if ($d['answer'] === 'yes') RaAgentTyped::noted((int) $t->id, true);
        return $this->json($this->now($u, $t, (int) ($d['after'] ?? 0))->getData(true) + ['card' => RaAgentJobs::card($u, $id), 'carry' => $done['booking']]);
    }

    /** A file. A stock template is read, checked and let go. Any other goes to RaAgentFiles, where that is on for the shop. */
    public function file(Request $r): JsonResponse
    {
        $u = $this->person($r);
        $d = $r->validate(['file' => 'required|file|max:2048', 'body' => 'nullable|string|max:1500', 'token' => ['required', 'regex:/^[A-Za-z0-9-]{8,64}$/'], 'chat' => 'nullable|integer', 'after' => 'nullable|integer|min:0', 'branch_id' => 'nullable|integer'],
            ['file.max' => 'That file is over 2 MB. Split it into smaller files.', 'file.uploaded' => 'That file is over 2 MB. Split it into smaller files.']);
        $go = $do = null;
        $name = mb_strimwidth(preg_replace('/[^\P{C}]/u', '', basename((string) $r->file('file')->getClientOriginalName())), 0, 80, '…') ?: 'File';
        [$t, $new] = Chat::say($u, $d['chat'] ?? null, trim((string) ($d['body'] ?? '')) ?: 'Check this file', $d['token'], ['type' => 'file', 'name' => $name], 'Load my stock');
        if ($new && Chat::spend($u, $t)) RaAgentFiles::on((int) $u->ra_shop_id) ? [$go, $do] = RaAgentFiles::take($r, $u, $t, $name, trim((string) ($d['body'] ?? ''))) : RaAgentStock::check($r, $u, $t, $name);
        return $this->now($u, $t, (int) ($d['after'] ?? 0), $go, $do);
    }

    /** A tap on a file's card: convert it, answer a question, leave rows out, start the answers again, or load what is ready. */
    public function files(Request $r, int $id): JsonResponse
    {
        $u = $this->person($r);
        $d = $r->validate(['do' => 'required|in:convert,answer,skip,again,load,more', 'ask' => 'nullable|required_if:do,answer,skip|string|max:400', 'value' => 'nullable|required_if:do,answer|string|max:400', 'hash' => 'nullable|required_if:do,load|string|size:64', 'after' => 'nullable|integer|min:0']);
        [$t, $left] = in_array($d['do'], ['load', 'more'], true) ? RaAgentFiles::load($u, $id, $d['do'] === 'load' ? $d['hash'] : null) : [RaAgentFiles::act($u, $id, $d), 0];
        if ($left) return $this->json(['more' => $left]);
        $m = DB::table('ra_support_chat_messages')->where('id', $id)->first();
        return $this->json($this->now($u, $t, (int) ($d['after'] ?? 0))->getData(true) + ['card' => RaAgentFiles::card($u, $m, json_decode($m->data, true))]);
    }

    /** The one template, empty, or a person's own file turned into it. */
    public function template(Request $r, ?int $id = null)
    {
        [$path, $name] = RaAgentFiles::file($this->person($r), $id);
        return response()->download($path, $name, ['Cache-Control' => 'no-store, private'])->deleteFileAfterSend();
    }

    /** A screenshot of a bank payment to us. Eva passes it on with the shop, the amount and the reference; our team checks the bank. */
    public function payment(Request $r): JsonResponse
    {
        $u = $this->person($r, true);
        $d = $r->validate(['file' => 'required|file|max:4096', 'payment' => 'required|integer', 'token' => ['required', 'regex:/^[A-Za-z0-9-]{8,64}$/'], 'chat' => 'nullable|integer', 'after' => 'nullable|integer|min:0'],
            ['file.max' => 'That picture is too big. Send a screenshot.', 'file.uploaded' => 'That picture is too big. Send a screenshot.']);
        $p = collect(RaBankTransfer::provable($u))->firstWhere('id', (int) $d['payment']);
        abort_unless($p, 404, 'That payment is not waiting any more.');
        $jpeg = RaBankTransfer::readPicture($r->file('file'));
        [$t, $new] = Chat::say($u, $d['chat'] ?? null, 'Screenshot of my payment '.$p['reference'], $d['token'], ['type' => 'file', 'name' => 'Payment screenshot'], 'Payment '.$p['reference']);
        if ($new) {
            try {
                RaBankTransfer::addPicture((int) $u->ra_shop_id, $p['id'], (int) $u->id, $jpeg);
                $say = 'Thank you. I sent your screenshot to our team with your shop’s name, the amount '.$p['amount'].' and the reference '.$p['reference'].". They check our bank, and your payment then shows as Paid.\nYour payment: ".route('ra.billing.bank.show', $p['id'], false);
            } catch (\Illuminate\Validation\ValidationException $e) { $say = $e->validator->errors()->first(); }
            catch (\Throwable $e) { report($e); $say = 'Your screenshot could not be sent just now. Please try again.'; }
            Chat::answer($t, $say);
        }
        return $this->now($u, $t, (int) ($d['after'] ?? 0));
    }

    public function load(Request $r, int $id): JsonResponse
    {
        $u = $this->person($r);
        return $this->now($u, RaAgentStock::load($r, $u, $id), max(0, $r->integer('after')));
    }

    /** The owner's tap on a "switch this on?" card: yes, no or undo. */
    public function decide(Request $r, int $id): JsonResponse
    {
        $u = $this->person($r, true);
        abort_unless(AgentProSettings::ready(), 404);
        $card = app(AgentPro::class)->decide($u, $id, $r->validate(['answer' => 'required|in:yes,no,undo'])['answer']);
        return $this->json(['card' => $card, 'page' => Chat::pageOf($u, (string) ($card['name'] ?? ''))]);
    }

    /** Eva finished a job on this person's screen. Only the number is kept. */
    public function task(Request $r): JsonResponse
    {
        $u = $this->person($r);
        abort_unless(EvaHands::on($u) || RaAgentTyped::on($u), 404);
        Shares::count((int) $u->ra_shop_id, (int) $u->id, 'tasks', 1);
        return $this->json(['use' => Shares::use($u)]);
    }

    public function pages(Request $r): JsonResponse
    {
        return $this->json(['data' => Chat::pages($this->person($r))]);
    }

    public function view(Request $r)
    {
        $u = $this->person($r);
        $view = $r->validate(['view' => 'required|in:ai,classic'])['view'];
        Chat::setView($u, $view);
        return redirect()->route($view === 'ai' ? 'ra.agent' : 'ra.pos');
    }

    public function usage(Request $r)
    {
        $u = $this->person($r, true);
        return response()->view('ra.agent.index', ['page' => 'usage', 'chats' => Chat::chats($u), 'open' => null, 'table' => Shares::table((int) $u->ra_shop_id)])->header('Cache-Control', 'no-store, private');
    }

    public function saveUsage(Request $r): JsonResponse
    {
        $u = $this->person($r, true);
        $shop = (int) $u->ra_shop_id;
        $d = $r->validate(['share' => 'required_without:person|boolean', 'person' => 'nullable|integer'] + array_map(fn () => 'required_with:person|integer|min:0|max:100000', Shares::KINDS));
        if (isset($d['person'])) Shares::give($shop, (int) $d['person'], array_map('intval', array_intersect_key($d, Shares::KINDS)));
        else Shares::keep($shop, (bool) $d['share']);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $shop, 'action' => 'agent.usage_shared', 'details' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);
        return $this->json(Shares::table($shop));
    }
}
