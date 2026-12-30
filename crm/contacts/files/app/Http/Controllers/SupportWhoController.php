<?php

namespace App\Http\Controllers;

use App\Models\{AuditLog, Client};
use App\Services\SupportWho;
use Illuminate\Http\Request;

/** "Who is contacting us?" Type the email or phone they are using. The address is posted, so it never sits in a web address or server log. */
class SupportWhoController extends Controller
{
    public function show() { abort_unless(SupportWho::on(), 404); return $this->page([]); }

    public function find(Request $r)
    {
        abort_unless(SupportWho::on(), 404);
        $d = $r->validate(['who' => 'required|string|min:3|max:190', 'client' => 'nullable|integer'], ['who.*' => 'Type their email address or phone number.']);
        $about = isset($d['client']) ? Client::query()->visibleTo($r->user())->find((int) $d['client']) : null;
        $found = SupportWho::find($r->user(), $d['who'], $about);
        AuditLog::record('support.who_looked_up', $r->user(), ['result' => $found['state'], 'clients' => collect($found['people'])->flatMap(fn ($p) => $p['rows'])->pluck('client.id')->filter()->unique()->values()->all()]);
        return $this->page(['typed' => $d['who'], 'about' => $about, 'found' => $found]);
    }

    private function page(array $with) { return response()->view('support.who', $with + ['typed' => '', 'about' => null, 'found' => null])->header('Cache-Control', 'private, no-store'); }
}
