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
        abort_unless($s, 401);
        return $s;
    }

    private function describe(object $s): array
    {
        $shop = $s->ra_shop_id ? DB::table('ra_shops')->where('id', $s->ra_shop_id)->value('name') : null;
        return ['status' => $s->status, 'can_view' => $s->can_view, 'can_control' => $s->can_control, 'can_screen' => $s->can_screen,
            'helper' => $s->controller === 'ai' ? 'Repair Agent (AI)' : (DB::table('users')->where('id', $s->created_by)->value('name') ?: 'Support'),
            'organisation' => $shop ?: 'Soft Access support', 'ai' => $s->controller === 'ai', 'reason' => $s->label,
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
        $d = $r->validate(['ok' => 'required|boolean', 'result' => 'nullable|string|max:60000']);
        $this->ba->result($s, $id, (bool) $d['ok'], $d['result'] ?? null);
        return response()->noContent();
    }

    public function end(Request $r)
    {
        $this->ba->end($this->device($r), 'customer');
        return response()->noContent();
    }

    // ---------- Repair Agent worker ----------

    private function ai(Request $r, int $id): object
    {
        $this->on();
        $token = (string) config('ra_browser_assist.ai_token');
        abort_unless($token !== '' && strlen($token) >= 32 && RaBrowserAssist::settings()->ai_enabled, 404);
        abort_unless(hash_equals($token, (string) $r->bearerToken()), 401);
        $s = $this->ba->find($id);
        abort_unless($s && $s->controller === 'ai', 404);
        return $s;
    }

    public function aiState(Request $r, int $id)
    {
        $s = $this->ai($r, $id);
        return response()->json(['session' => $this->describe($s), 'frame' => $this->ba->frame($s), 'screen' => $this->ba->frame($s, 'screen'),
            'commands' => $this->ba->log($s->id)[0]->take(10)->map(fn ($c) => ['id' => $c->id, 'kind' => $c->kind, 'status' => $c->status, 'result' => $c->result])->values()]);
    }

    public function aiCommand(Request $r, int $id)
    {
        $s = $this->ai($r, $id);
        $d = $r->validate(['kind' => 'required|string|max:20', 'url' => 'nullable|string|max:2000', 'selector' => 'nullable|string|max:300',
            'text' => 'nullable|string|max:500', 'dy' => 'nullable|integer', 'key' => 'nullable|string|max:20', 'x' => 'nullable|integer', 'y' => 'nullable|integer', 'fx' => 'nullable|numeric|between:0,1', 'fy' => 'nullable|numeric|between:0,1']);
        $c = $this->ba->queue($s, null, true, $d['kind'], $d);
        return response()->json(['id' => $c->id, 'status' => $c->status], 201);
    }
}
