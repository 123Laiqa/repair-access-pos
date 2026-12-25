<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\EvaTraining;
use Illuminate\Http\Request;

/** Administrators only (see routes). Who changed what is in the CRM's audit log; the lesson's words are not. */
final class EvaTrainingController extends Controller
{
    private function pass(array $a)
    {
        $ok = $a['status'] >= 200 && $a['status'] < 300;
        // The POS's own refusals (signature, switched off) mean nothing to the person here.
        $known = in_array($a['status'], [409, 422, 429, 502], true);
        $body = $ok || $known ? $a['body'] : ['message' => 'Eva\'s training can\'t be reached right now. Try again in a moment.'];
        return response()->json($body, $ok || $known ? $a['status'] : 503)->header('Cache-Control', 'no-store, private');
    }

    public function show()
    {
        $a = EvaTraining::call('GET');
        return response()->view('eva-training.index', ['state' => $a['status'] === 200 ? $a['body'] : null])->header('Cache-Control', 'no-store, private');
    }

    public function state()
    {
        return $this->pass(EvaTraining::call('GET'));
    }

    public function start(Request $r)
    {
        return $this->pass(EvaTraining::call('POST', '/start', $r->validate(['mode' => 'nullable|in:live,ptt']) + ['by' => $r->user()->name]));
    }

    public function end(Request $r)
    {
        return $this->pass(EvaTraining::call('POST', '/end', $r->validate(['call' => 'required|uuid'])));
    }

    public function add(Request $r)
    {
        $d = $r->validate(['text' => 'required|string|max:20000', 'source' => 'required|in:said,pasted']);
        return $this->write($r, '/lessons', $d, 'added', ['source' => $d['source']]);
    }

    public function change(Request $r, int $lesson)
    {
        $d = $r->validate(['text' => 'nullable|string|max:20000', 'status' => 'nullable|in:trying,live,off']);
        return $this->write($r, "/lessons/$lesson", $d, 'changed', ['lesson' => $lesson, 'status' => $d['status'] ?? null, 'words' => isset($d['text'])]);
    }

    public function delete(Request $r, int $lesson)
    {
        return $this->write($r, "/lessons/$lesson/delete", [], 'deleted', ['lesson' => $lesson]);
    }

    private function write(Request $r, string $path, array $data, string $what, array $log)
    {
        $a = EvaTraining::call('POST', $path, $data + ['by' => $r->user()->name]);
        if ($a['status'] === 200) AuditLog::record("eva_training.$what", null, $log, $r->user());
        return $this->pass($a);
    }
}
