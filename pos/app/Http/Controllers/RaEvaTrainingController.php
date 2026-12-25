<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\{EvaLessons, EvaVoice};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Eva's training page lives in the CRM. The CRM server calls here with its signature; it checks who is signed in there. */
class RaEvaTrainingController extends Controller
{
    private function guard(Request $r): void
    {
        RaSupportAccessController::verifySignature($r);
        abort_unless(EvaLessons::on(), 404);
    }

    private function by(Request $r): string
    {
        return $r->validate(['by' => 'required|string|max:120'])['by'];
    }

    private function state()
    {
        return response()->json(['lessons' => EvaLessons::all(), 'left' => EvaVoice::trainingLeft(), 'connected' => EvaVoice::hasKey()])->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $r)
    {
        $this->guard($r);
        return $this->state();
    }

    public function start(Request $r)
    {
        $this->guard($r);
        $this->by($r);
        $mode = $r->validate(['mode' => ['nullable', Rule::in(array_keys(EvaVoice::MODES))]])['mode'] ?? 'live';
        return response()->json(EvaVoice::startTraining($mode))->header('Cache-Control', 'no-store, private');
    }

    public function end(Request $r)
    {
        $this->guard($r);
        EvaVoice::finishTraining($r->validate(['call' => 'required|uuid'])['call']);
        return $this->state();
    }

    public function add(Request $r)
    {
        $this->guard($r);
        $by = $this->by($r);
        $d = $r->validate(['text' => 'required|string|max:20000', 'source' => 'required|in:said,pasted']);
        EvaLessons::add($d['text'], $d['source'], $by);
        return $this->state();
    }

    public function change(Request $r, int $lesson)
    {
        $this->guard($r);
        $by = $this->by($r);
        $d = $r->validate(['text' => 'nullable|string|max:20000', 'status' => ['nullable', Rule::in(EvaLessons::STATUSES)]]);
        EvaLessons::change($lesson, $d['text'] ?? null, $d['status'] ?? null, $by);
        return $this->state();
    }

    public function delete(Request $r, int $lesson)
    {
        $this->guard($r);
        $this->by($r);
        EvaLessons::delete($lesson);
        return $this->state();
    }
}
