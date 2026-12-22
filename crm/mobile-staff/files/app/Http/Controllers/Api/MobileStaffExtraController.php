<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Lead;
use App\Services\SoundAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * CRM staff app, batch 3: leads (read), renewals (read), Ask AI chat and phone alerts.
 * Leads and renewals are read-only on the phone: logging calls and changing services stay on the web pages, whose code is not in this repository.
 * Ask AI and alerts reuse the web services (App\Services\AskAi, App\Services\SoundAlerts) and answer {available:false} where those are not installed or switched off.
 * No finance, payroll, HR or admin.
 */
class MobileStaffExtraController extends Controller
{
    // ---- Leads (read) ------------------------------------------------

    public function leads(Request $r)
    {
        $u = $r->user();
        $view = $r->query('view', 'mine');
        $q = Lead::query()->visibleTo($u);
        match ($view) {
            'callbacks' => $q->where('owner_user_id', $u->id)->whereNotNull('next_callback_at')->whereNotIn('status', ['won', 'lost'])->orderBy('next_callback_at'),
            'all' => $q->latest('id'),
            default => $q->where('owner_user_id', $u->id)->whereNotIn('status', ['won', 'lost'])->latest('id'),
        };
        if ($s = trim((string) $r->query('q'))) {
            $s = mb_substr($s, 0, 80);
            $q->where(fn ($w) => $w->where('company', 'like', "%$s%")->orWhere('contact_name', 'like', "%$s%"));
        }
        return response()->json(['view' => $view, 'leads' => $q->limit(100)->get()->map(fn (Lead $l) => $this->leadRow($l))->values()]);
    }

    public function lead(Request $r, int $id)
    {
        $l = Lead::query()->visibleTo($r->user())->whereKey($id)->first();
        abort_unless($l, 404);
        return response()->json(['lead' => $this->leadRow($l) + ['owner' => $l->owner_user_id ? DB::table('users')->where('id', $l->owner_user_id)->value('name') : null,
            'web_path' => '/leads/' . $l->id]]);
    }

    private function leadRow(Lead $l): array
    {
        $callable = $l->calling_permission === 'yes' && !$l->do_not_call && !$l->suppressed;
        return ['id' => $l->id, 'company' => $l->company, 'contact_name' => $l->contact_name, 'status' => $l->status, 'next_action' => $l->next_action,
            'next_callback_at' => $l->next_callback_at ? Carbon::parse($l->next_callback_at)->toIso8601String() : null,
            'overdue' => $l->next_callback_at ? Carbon::parse($l->next_callback_at)->isPast() : false,
            // Same rule as the web call queue: no number unless calling is permitted.
            'phone' => $callable ? $l->phone : null, 'calling_allowed' => $callable];
    }

    // ---- Renewals (read): client services renewing soon ---------------

    public function renewals(Request $r)
    {
        $days = (int) ($r->validate(['days' => 'sometimes|integer|between:7,365'])['days'] ?? 60);
        $until = now()->addDays($days)->toDateString();
        $due = fn ($s) => $s->whereNotNull('renews_on')->where('renews_on', '<=', $until)->whereIn('status', ['active', 'pending', 'paused']);
        $clients = Client::query()->visibleTo($r->user())->whereHas('services', $due)->with(['services' => $due])->limit(200)->get();
        $rows = [];
        foreach ($clients as $c) foreach ($c->services as $s) {
            $on = Carbon::parse($s->renews_on);
            $rows[] = ['client_id' => $c->id, 'client' => $c->displayName(), 'service' => $s->name, 'type' => $s->type, 'status' => $s->status,
                'renews_on' => $on->toDateString(), 'overdue' => $on->lt(now()->startOfDay())];
        }
        usort($rows, fn ($a, $b) => strcmp($a['renews_on'], $b['renews_on']));
        return response()->json(['days' => $days, 'renewals' => $rows]);
    }

    // ---- Ask AI (the CRM's own AI chat) -------------------------------

    private function askAi(): ?string
    {
        $cls = '\\App\\Services\\AskAi';
        return class_exists($cls) && $cls::enabled() ? $cls : null;
    }

    public function aiChats(Request $r)
    {
        $ai = $this->askAi();
        if (!$ai) return response()->json(['available' => false, 'chats' => []]);
        $u = $r->user();
        return response()->json(['available' => true, 'connected' => $ai::connected(), 'left_today' => max(0, $ai::DAILY_LIMIT - $ai::usedToday($u)),
            'chats' => collect($ai::chats($u))->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'at' => $c->updated_at ? Carbon::parse($c->updated_at)->toIso8601String() : null])->values()]);
    }

    public function aiChat(Request $r, int $chat)
    {
        $ai = $this->askAi();
        abort_unless($ai, 404);
        $c = $ai::chat($r->user(), $chat);
        return response()->json(['id' => $c->id, 'title' => $c->title, 'messages' => $ai::messages($c->id)])->header('Cache-Control', 'no-store');
    }

    public function aiAsk(Request $r)
    {
        $ai = $this->askAi();
        abort_unless($ai, 404);
        $d = $r->validate(['text' => 'required|string|max:4000', 'chat' => 'nullable|integer']);
        if (!$ai::connected()) return response()->json(['message' => 'The AI is not connected right now. Nothing was sent.'], 503);
        $id = $ai::ask($r->user(), $d['chat'] ?? null, trim($d['text']));
        return $this->aiChat($r, $id)->setStatusCode(201);
    }

    // ---- Alerts (the web's sound alerts, shown on the phone while the app is open) ----

    private function sounds(): bool
    {
        return class_exists(SoundAlerts::class);
    }

    public function alerts(Request $r)
    {
        $u = $r->user();
        if (!$this->sounds() || !SoundAlerts::available($u)) return response()->json(['available' => false]);
        $after = array_map('intval', array_filter((array) $r->query('after', []), fn ($v, $k) => isset(SoundAlerts::EVENTS[$k]) && ctype_digit((string) $v), ARRAY_FILTER_USE_BOTH));
        $feed = SoundAlerts::feed($u, $after);
        $feed['events'] = array_map(fn ($e) => $e + ['name' => SoundAlerts::EVENTS[$e['kind']]['name'] ?? $e['kind']], $feed['events']);
        return response()->json(['available' => true] + $feed)->header('Cache-Control', 'private, no-store');
    }

    public function alertSettings(Request $r)
    {
        $u = $r->user();
        if (!$this->sounds() || !SoundAlerts::available($u)) return response()->json(['available' => false]);
        $prefs = SoundAlerts::prefs($u);
        $defaults = SoundAlerts::defaults();
        return response()->json(['available' => true, 'muted' => $prefs['muted'], 'volume' => $prefs['volume'],
            'events' => collect(SoundAlerts::EVENTS)->map(fn ($e, $k) => ['key' => $k, 'name' => $e['name'], 'hint' => $e['hint'], 'on' => SoundAlerts::plays(['muted' => false] + $prefs, $defaults, $k),
                'choice' => array_key_exists($k, $prefs['events']) ? ($prefs['events'][$k] ? 'on' : 'off') : 'default'])->values()]);
    }

    /** Same storage and rules as the web "Sound settings" page, so a change applies on every device. */
    public function saveAlertSettings(Request $r)
    {
        $u = $r->user();
        abort_unless($this->sounds() && SoundAlerts::available($u), 404);
        $d = $r->validate(['muted' => ['required', 'boolean'], 'volume' => ['sometimes', Rule::in(SoundAlerts::VOLUMES)],
            'events' => ['sometimes', 'array'], 'events.*' => ['required', Rule::in(['default', 'on', 'off'])]]);
        $events = [];
        foreach ($d['events'] ?? [] as $k => $v) if (isset(SoundAlerts::EVENTS[$k]) && $v !== 'default') $events[$k] = $v === 'on';
        DB::table('user_sound_prefs')->updateOrInsert(['user_id' => $u->id], ['muted' => (bool) $d['muted'], 'volume' => $d['volume'] ?? SoundAlerts::prefs($u)['volume'],
            'events' => json_encode((object) $events), 'updated_at' => now(), 'created_at' => now()]);
        return $this->alertSettings($r);
    }
}
