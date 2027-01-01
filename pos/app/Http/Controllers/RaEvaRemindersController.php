<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\EvaMarketplaceAdvice;
use App\Services\AgentPro\EvaReminders;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Reminders and alerts: the person's own page, Eva's tool during a call, the pop-up on the open POS, and the phone app. */
class RaEvaRemindersController extends Controller
{
    private function person(Request $r): object
    {
        abort_unless(EvaReminders::on($r->user()), 404);
        return $r->user();
    }

    public function index(Request $r)
    {
        $u = $this->person($r);
        $choices = EvaReminders::choices((int) $u->id);
        return response()->view('ra.eva.alerts', ['mine' => EvaReminders::mine($u), 'waiting' => EvaReminders::waiting($u), 'topics' => EvaReminders::topics($u), 'choices' => $choices,
            'marketplace' => EvaMarketplaceAdvice::state($u, $choices['alerts'])])->header('Cache-Control', 'no-store, private');
    }

    public function marketplace(Request $r)
    {
        $user = $this->person($r);
        $data = $r->validate(['action' => 'required|in:on,off,dismiss', 'shop' => 'required|integer']);
        abort_unless((int) $data['shop'] === (int) $user->ra_shop_id, 404);
        EvaMarketplaceAdvice::change($user, $data['action']);
        return redirect()->route('ra.eva.alerts');
    }

    public function fresh(Request $r)
    {
        return response()->json(EvaReminders::fresh($this->person($r), max(0, (int) $r->query('after'))))->header('Cache-Control', 'no-store, private');
    }

    public function choose(Request $r)
    {
        $u = $this->person($r);
        EvaReminders::choose($u, self::choicesIn($r));
        return $r->expectsJson() ? response()->json(['ok' => true]) : back()->with('message', 'Saved.');
    }

    public function change(Request $r)
    {
        $u = $this->person($r);
        [$ok, $said, $one] = self::act($r, $u);
        if ($r->expectsJson()) return response()->json(['ok' => $ok, 'message' => $said, 'reminder' => $one, 'reminders' => EvaReminders::forPhone($u)['reminders']], $ok ? 200 : 404)->header('Cache-Control', 'no-store, private');
        return back()->with($ok ? 'message' : 'error', $said);
    }

    public static function choicesIn(Request $r): array
    {
        $d = $r->validate(['alerts' => 'sometimes|boolean', 'sound' => 'sometimes|boolean', 'topics' => 'sometimes|array|max:20', 'topics.*' => 'boolean']);
        return array_replace($d, array_map(fn ($v) => (bool) $v, array_intersect_key($d, ['alerts' => 1, 'sound' => 1])));
    }

    /** @return array{0: bool, 1: string, 2: ?array} */
    public static function act(Request $r, object $u): array
    {
        $d = $r->validate(['do' => ['required', Rule::in(['add', 'done', 'later', 'stop', 'list'])], 'id' => 'required_if:do,done,later,stop|nullable|integer|min:1', 'what' => 'required_if:do,add|nullable|string|max:200',
            'date' => 'nullable|date_format:Y-m-d', 'time' => 'nullable|date_format:H:i', 'minutes' => 'nullable|integer|min:1|max:525600', 'every' => ['nullable', Rule::in(array_keys(EvaReminders::EVERY))]],
            ['what.required_if' => 'Say what the reminder is about.', 'time.date_format' => 'Choose a time.']);
        if ($d['do'] === 'list') return [true, 'Here they are.', null];
        if ($d['do'] === 'add') { $m = EvaReminders::add($u, $d); return [true, 'Reminder saved. '.$m->when.'.', ['id' => (int) $m->id, 'when' => $m->when]]; }
        $ok = EvaReminders::{$d['do']}($u, (int) $d['id']);
        return [$ok, $ok ? ['done' => 'Done.', 'later' => 'We will remind you in 1 hour.', 'stop' => 'That reminder is stopped.'][$d['do']] : 'That reminder is not there any more.', null];
    }
}
