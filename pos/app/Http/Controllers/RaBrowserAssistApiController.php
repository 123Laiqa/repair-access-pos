<?php

namespace App\Http\Controllers;

use App\Services\RaBrowserAssist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Browser assist machine endpoints: the customer's Chrome extension (device token) and the Repair Agent worker (AI token). */
class RaBrowserAssistApiController extends Controller
{
    public function __construct(private RaBrowserAssist $ba) {}

    private function on(): void
    {
        abort_unless(RaBrowserAssist::available(), 404);
    }

    private function device(Request $r): object
    {
        $this->on();
        $s = $this->ba->byDeviceToken($r->bearerToken());
        abort_unless($s && !str_starts_with($s->controller, 'eva_'), 401);
        return $s;
    }

    private function describe(object $s): array
    {
        $shop = $s->ra_shop_id ? DB::table('ra_shops')->where('id', $s->ra_shop_id)->value('name') : null;
        return ['status' => $s->status, 'can_view' => $s->can_view, 'can_control' => $s->can_control, 'can_screen' => $s->can_screen,
            'helper' => $s->controller === 'ai' ? 'Repair Agent (AI)' : (DB::table('users')->where('id', $s->created_by)->value('name') ?: 'Support'),
            'organisation' => $shop ?: 'Soft Access support', 'ai' => $s->controller === 'ai', 'reason' => $s->label, 'moving' => \App\Services\RaMoveAgent::moveFor((int) $s->id) !== null,
            'expires_at' => $s->expires_at ? \Illuminate\Support\Carbon::parse($s->expires_at)->toIso8601String() : null];
    }

    public function pair(Request $r)
    {
        $this->on();
        $d = $r->validate(['code' => 'required|string|max:20']);
        [$s, $token] = $this->ba->pair($d['code']);
        return response()->json(['token' => $token, 'session' => $this->describe($s)]);
    }

    public function state(Request $r)
    {
        return response()->json(['session' => $this->describe($this->device($r))]);
    }

    public function consent(Request $r)
    {
        $s = $this->device($r);
        $d = $r->validate(['view' => 'required|boolean', 'control' => 'required|boolean', 'screen' => 'nullable|boolean']);
        return response()->json(['session' => $this->describe($this->ba->consent($s, (bool) $d['view'], (bool) $d['control'], (bool) ($d['screen'] ?? false)))]);
    }

    public function frame(Request $r)
    {
        $s = $this->device($r);
        $d = $r->validate(['source' => 'nullable|in:tab,screen', 'note' => 'nullable|in:private,other_tab,paused,not_web']);
        $this->ba->storeFrame($s, (string) $r->input('image', ''), $d['source'] ?? 'tab', $d['note'] ?? null);
        return response()->noContent();
    }

    public function commands(Request $r)
    {
        $s = $this->device($r);
        return response()->json(['session' => $this->describe($s), 'commands' => $this->ba->deliver($s)]);
    }

    public function result(Request $r, int $id)
    {
        $s = $this->device($r);
        // A copied list can be long; it is checked and trimmed before anything is kept.
        $d = $r->validate(['ok' => 'required|boolean', 'result' => 'nullable|string|max:3000000']);
        $this->ba->result($s, $id, (bool) $d['ok'], $d['result'] ?? null);
        return response()->noContent();
    }

    public function end(Request $r)
    {
        $this->ba->end($this->device($r), 'customer');
        return response()->noContent();
    }

    // ---------- Repair Agent worker ----------

    private function aiKey(Request $r): void
    {
        $this->on();
        $token = (string) config('ra_browser_assist.ai_token');
        abort_unless($token !== '' && strlen($token) >= 32 && RaBrowserAssist::settings()->ai_enabled, 404);
        abort_unless(hash_equals($token, (string) $r->bearerToken()), 401);
    }

    private function ai(Request $r, int $id): object
    {
        $this->aiKey($r);
        $s = $this->ba->find($id);
        abort_unless($s && $s->controller === 'ai', 404);
        return $s;
    }

    public function aiState(Request $r, int $id)
    {
        $s = $this->ai($r, $id);
        // While a shop moves over the AI gets no pictures: it works from button names, column headings and row counts, never customer records.
        $blind = \App\Services\RaMoveAgent::moveFor($id) !== null;
        return response()->json(['session' => $this->describe($s), 'frame' => $blind ? null : $this->ba->frame($s), 'screen' => $blind ? null : $this->ba->frame($s, 'screen'),
            'commands' => $this->ba->log($s->id)[0]->take(10)->map(fn ($c) => ['id' => $c->id, 'kind' => $c->kind, 'status' => $c->status, 'result' => $c->result])->values()]);
    }

    /** Moves waiting for the AI helper: what was agreed and how far each list is. No names of people. */
    public function aiMoves(Request $r)
    {
        $this->aiKey($r);
        abort_unless(\App\Services\RaMoveAgent::on(), 404);
        $out = [];
        foreach (DB::table('ra_shop_moves')->where('status', 'open')->whereNotNull('agent_agreed_at')->whereNotNull('session_id')->orderBy('id')->limit(50)->get() as $m) {
            $s = $this->ba->find((int) $m->session_id);
            $m->covers = json_decode($m->covers, true) ?: [];
            if (!$s || $s->controller !== 'ai' || $s->status !== 'paired' || !\App\Services\RaMoveAgent::aiAllowed($m)) continue;
            $out[] = ['session' => $s->id, 'old_system' => $m->source_system, 'agreed' => $m->covers, 'has_branch' => $m->ra_branch_id !== null, 'can_view' => $s->can_view, 'can_control' => $s->can_control,
                'copied' => \App\Services\RaMoveAgent::drafts($m)->map(fn ($i) => ['list' => $i->kind, 'rows' => count(json_decode($i->rows, true) ?: [])])->values(), 'screens_read' => array_keys(json_decode((string) $m->screens, true) ?: [])];
        }
        return response()->json(['moves' => $out]);
    }

    public function aiCommand(Request $r, int $id)
    {
        $s = $this->ai($r, $id);
        $d = $r->validate(['kind' => 'required|string|max:20', 'url' => 'nullable|string|max:2000', 'selector' => 'nullable|string|max:300',
            'text' => 'nullable|string|max:500', 'dy' => 'nullable|integer', 'key' => 'nullable|string|max:20', 'x' => 'nullable|integer', 'y' => 'nullable|integer', 'fx' => 'nullable|numeric|between:0,1', 'fy' => 'nullable|numeric|between:0,1', 'record' => 'nullable|string|max:20', 'screen' => 'nullable|string|max:20', 'table' => 'nullable|integer|between:0,4']);
        $c = $this->ba->queue($s, null, true, $d['kind'], $d);
        return response()->json(['id' => $c->id, 'status' => $c->status], 201);
    }
}
