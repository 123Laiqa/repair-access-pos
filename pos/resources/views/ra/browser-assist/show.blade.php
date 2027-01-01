@extends('ra.layout')
@section('title', 'Browser assist #' . $s->id)
@section('topbar', 'Browser assist')
@section('content')
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route($rn) }}">Browser assist</a></div><h1>Session #{{ $s->id }}{{ $s->label ? ' · ' . $s->label : '' }}</h1>
<p class="sub">Helper: {{ $s->controller !== 'staff' ? 'Repair Agent (AI)' : ($helper ?? '—') }}. The customer decides what you can do and can stop at any time.</p></div>
<div class="actions">@if(in_array($s->status, ['waiting', 'paired'], true))<form method="POST" action="{{ route($rn.'.end', $s->id) }}">@csrf<button class="btn light" type="submit">End session</button></form>@endif</div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif

@if($code)
<div class="card"><h2>Give the customer this code</h2><p style="font-size:32px;letter-spacing:6px;font-weight:700">{{ substr($code, 0, 4) }} {{ substr($code, 4) }}</p>
<p class="tiny">They open the {{ $s->controller === 'eva_tab' ? 'private Eva tab' : 'Repair Access' }} extension in Chrome and type it. The code is shown only once and expires in {{ config('ra_browser_assist.code_minutes') }} minutes.</p></div>
@endif

@if(str_starts_with($s->controller, 'eva_'))
@php($usage = \App\Services\BrowserAssist\EvaLedger::rows()->where('session_id', $s->id)->first())
<div class="card">Eva · {{ $usage->target }} · {{ $usage->kind }}
@if($usage->phase === 'done')
<p>{{ $usage->row_count === null ? 'Scrolled once.' : 'Table rows counted: '.$usage->row_count }}</p>
@else
<p>No result confirmed. Refresh to check or end this session.</p>
@endif
</div>
@else
<style>
.ba-pic{border:1px solid #ddd;border-radius:8px;min-height:200px;background:#fafafa;display:flex;align-items:center;justify-content:center;overflow:hidden}
.ba-pic img{max-width:100%;display:none}.ba-pic.can img{cursor:crosshair}
.ba-bar{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;align-items:center}.ba-bar input{flex:1 1 220px;min-width:0}
</style>
<div class="card" data-ba data-state-url="{{ route($rn.'.state', $s->id) }}" data-command-url="{{ $s->controller === 'staff' ? route($rn.'.command', $s->id) : '' }}" data-token="{{ csrf_token() }}">
    <p role="status"><b data-ba-status>{{ ucfirst($s->status) }}</b> · <span data-ba-consent></span></p>
    <div class="ba-pic" data-ba-pic="frame"><img alt="The customer's browser tab"><span class="tiny">Nothing to see yet.</span></div>
@if($s->controller === 'staff')
    <div data-ba-controls hidden>
        <p class="tiny">Click on the picture to click in their tab. The customer may be asked to allow each step, so it can take a moment.</p>
        <form class="ba-bar" data-ba-form="type"><input name="text" maxlength="500" placeholder="Type into the box you clicked" aria-label="Text to type"><button class="btn">Type</button></form>
        <form class="ba-bar" data-ba-form="navigate"><input name="url" type="url" placeholder="https://" aria-label="Address to open"><button class="btn light">Open</button></form>
        <div class="ba-bar">
            <button type="button" class="btn light" data-ba-send='{"kind":"scroll","dy":-600}'>Scroll up</button><button type="button" class="btn light" data-ba-send='{"kind":"scroll","dy":600}'>Scroll down</button>
            <button type="button" class="btn light" data-ba-send='{"kind":"key","key":"Enter"}'>Enter</button><button type="button" class="btn light" data-ba-send='{"kind":"back"}'>Back</button>
        </div>
    </div>
@if($move)
    <div data-ba-collect hidden><h2>Bring over what the owner ticked</h2>
        <p class="tiny">Open a list in their old system, then copy it. For a list over several pages, open each page and copy again. The owner checks everything before it is saved.</p>
        <div class="ba-bar">@foreach(\App\Services\Switching\RaSwitchImport::KINDS as $k => $n)@if(in_array($k, $move->covers, true))<button type="button" class="btn light" data-ba-send='{"kind":"collect_table","record":"{{ $k }}"}'>Copy {{ strtolower($n) }}</button>@endif @endforeach</div>
        @if(in_array('layout', $move->covers, true))<div class="ba-bar">@foreach(\App\Services\RaMoveAgent::SCREENS as $k => $n)<button type="button" class="btn light" data-ba-send='{"kind":"collect_screen","screen":"{{ $k }}"}'>Note the {{ strtolower($n) }}</button>@endforeach</div>@endif
    </div>
@endif
    <p class="tiny" role="status" data-ba-last></p>
@endif
    <div data-ba-screen hidden><h2>Their whole screen</h2><p class="tiny">To look at only. You can click only in the shared tab above.</p>
    <div class="ba-pic" data-ba-pic="screen"><img alt="The customer's whole screen"><span class="tiny">Nothing to see yet.</span></div></div>
</div>

<div class="card"><h2>Log</h2><p class="tiny">Who did what and when. Screen pictures are never stored.</p><div class="table-wrap"><table><thead><tr><th>Time</th><th>Event</th><th>By</th></tr></thead><tbody>
@foreach($commands->concat($events)->sortByDesc('created_at') as $row)
<tr><td>{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('H:i:s') }}</td>
<td>{{ isset($row->kind) ? ucfirst(str_replace('_', ' ', $row->kind)) . ' · ' . $row->status . ($row->result ? ': ' . \Illuminate\Support\Str::limit($row->result, 160) : '') : str_replace('_', ' ', $row->action) }}</td>
<td>{{ isset($row->kind) ? ($row->by_ai ? 'Repair Agent' : 'Helper') : ucfirst($row->actor) }}</td></tr>
@endforeach
</tbody></table></div></div>
<script>
(function () {
    var box = document.querySelector('[data-ba]'); if (!box) return;
    var controls = box.querySelector('[data-ba-controls]'), last = box.querySelector('[data-ba-last]'), collect = box.querySelector('[data-ba-collect]'), can = false, view = false;
    var notes = {'private': 'Hidden: a password, card or code box is on their page.', other_tab: 'They are looking at another tab, which is not shared.', paused: 'They paused sharing.', not_web: 'This page can\'t be shared.'};
    var states = {queued: 'on its way', sent: 'waiting for the customer', done: 'done', failed: 'not done', refused: 'refused'};
    function say(t) { if (last) last.textContent = t; }
    function pic(name, f) {
        var p = box.querySelector('[data-ba-pic="' + name + '"]'), img = p.querySelector('img'), on = !!(f && f.image);
        img.style.display = on ? 'block' : 'none'; p.querySelector('span').style.display = on ? 'none' : '';
        if (on) img.src = f.image; else { img.removeAttribute('src'); p.querySelector('span').textContent = f && f.note ? notes[f.note] || '' : 'Nothing to see yet.'; }
        p.classList.toggle('can', on && can && name === 'frame');
    }
    function send(d) {
        if (!(can || view && /^collect_/.test(d.kind)) || !box.dataset.commandUrl) return;
        say('Sending…');
        fetch(box.dataset.commandUrl, {method: 'POST', credentials: 'same-origin', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': box.dataset.token}, body: JSON.stringify(d)})
            .then(function (r) { return r.json().then(function (j) { say(r.ok ? 'Sent.' : j.message || 'That did not work.'); }); }).catch(function () { say('That did not send. Try again.'); });
    }
    box.querySelector('[data-ba-pic="frame"] img').addEventListener('click', function (e) {
        var r = this.getBoundingClientRect();
        send({kind: 'click', fx: (e.clientX - r.left) / r.width, fy: (e.clientY - r.top) / r.height});
    });
    box.querySelectorAll('[data-ba-send]').forEach(function (b) { b.addEventListener('click', function () { send(JSON.parse(b.dataset.baSend)); }); });
    box.querySelectorAll('[data-ba-form]').forEach(function (f) { f.addEventListener('submit', function (e) {
        e.preventDefault(); var i = f.querySelector('input'), d = {kind: f.dataset.baForm}; if (!i.value) return; d[i.name] = i.value; send(d); i.value = '';
    }); });
    function tick() {
        fetch(box.dataset.stateUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
            if (!d) return;
            can = d.can_control; view = d.can_view; if (collect) collect.hidden = !view;
            box.querySelector('[data-ba-status]').textContent = d.status.charAt(0).toUpperCase() + d.status.slice(1);
            box.querySelector('[data-ba-consent]').textContent = d.can_control ? 'You can see and control the shared tab' : (d.can_view ? 'You can see the shared tab' : 'The customer has not allowed anything yet');
            if (controls) controls.hidden = !can;
            box.querySelector('[data-ba-screen]').hidden = !d.can_screen;
            pic('frame', d.frame); pic('screen', d.screen);
            if (d.commands[0]) say('Last step: ' + d.commands[0].kind.replace('_', ' ') + ', ' + (states[d.commands[0].status] || d.commands[0].status) + (d.commands[0].status === 'failed' || d.commands[0].kind === 'collect_table' && d.commands[0].status === 'done' || d.commands[0].status === 'refused' ? ': ' + (d.commands[0].result || '') : ''));
            if (d.status === 'waiting' || d.status === 'paired') setTimeout(tick, 2000);
        }).catch(function () { setTimeout(tick, 5000); });
    }
    tick();
})();
</script>
@endif
@endsection
