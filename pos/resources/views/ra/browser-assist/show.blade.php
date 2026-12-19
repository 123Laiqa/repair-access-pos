@extends('ra.layout')
@section('title', 'Browser assist #' . $s->id)
@section('topbar', 'Browser assist')
@section('content')
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route($rn) }}">Browser assist</a></div><h1>Session #{{ $s->id }}{{ $s->label ? ' · ' . $s->label : '' }}</h1>
<p class="sub">Helper: {{ $s->controller === 'ai' ? 'Repair Agent (AI)' : ($helper ?? '—') }}. The customer decides what you can do and can stop at any time.</p></div>
<div class="actions">@if(in_array($s->status, ['waiting', 'paired'], true))<form method="POST" action="{{ route($rn.'.end', $s->id) }}">@csrf<button class="btn light" type="submit">End session</button></form>@endif</div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif

@if($code)
<div class="card"><h2>Give the customer this code</h2><p style="font-size:32px;letter-spacing:6px;font-weight:700">{{ substr($code, 0, 4) }} {{ substr($code, 4) }}</p>
<p class="tiny">They open the Repair Access extension in Chrome and type it. The code is shown only once and expires in {{ config('ra_browser_assist.code_minutes') }} minutes.</p></div>
@endif

<div class="card" data-ba data-state-url="{{ route($rn.'.state', $s->id) }}">
    <p role="status"><b data-ba-status>{{ ucfirst($s->status) }}</b> · <span data-ba-consent>{{ $s->can_control ? 'Customer allows view and control' : ($s->can_view ? 'Customer allows view only' : 'Customer has not allowed anything yet') }}</span></p>
    <div style="border:1px solid #ddd;border-radius:8px;min-height:200px;background:#fafafa;display:flex;align-items:center;justify-content:center">
        <img data-ba-frame alt="The customer's browser tab" style="max-width:100%;display:none"><span data-ba-empty class="tiny">No picture: the customer has not allowed view, or nothing has arrived yet.</span>
    </div>
</div>

@if($s->controller === 'staff' && $s->status === 'paired')
<div class="card"><h2>Actions</h2><p class="tiny">"Read page" needs view. Everything else needs the customer to allow control. Password and card fields are never read or typed into.</p>
<form method="POST" action="{{ route($rn.'.command', $s->id) }}" class="form-grid">@csrf
    <label>Action<select name="kind"><option value="read_page">Read page text</option><option value="navigate">Open address</option><option value="click">Click</option><option value="type">Type</option><option value="scroll">Scroll</option><option value="key">Press key</option><option value="back">Back</option></select></label>
    <label>Address (open)<input name="url" placeholder="https://"></label>
    <label>Field or button (CSS selector)<input name="selector" maxlength="300"></label>
    <label>Text (type)<input name="text" maxlength="500"></label>
    <label>Scroll by (pixels)<input type="number" name="dy" value="600"></label>
    <label>Key<select name="key"><option>Enter</option><option>Tab</option><option>Escape</option><option>ArrowDown</option><option>ArrowUp</option></select></label>
    <div><button class="btn" type="submit">Send</button></div>
</form></div>
@endif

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
    var img = box.querySelector('[data-ba-frame]'), empty = box.querySelector('[data-ba-empty]');
    function tick() {
        fetch(box.dataset.stateUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
            if (!d) return;
            box.querySelector('[data-ba-status]').textContent = d.status.charAt(0).toUpperCase() + d.status.slice(1);
            box.querySelector('[data-ba-consent]').textContent = d.can_control ? 'Customer allows view and control' : (d.can_view ? 'Customer allows view only' : 'Customer has not allowed anything yet');
            if (d.frame && d.frame.image) { img.src = d.frame.image; img.style.display = ''; empty.style.display = 'none'; } else { img.style.display = 'none'; empty.style.display = ''; }
            if (d.status === 'waiting' || d.status === 'paired') setTimeout(tick, 2000);
        }).catch(function () { setTimeout(tick, 5000); });
    }
    tick();
})();
</script>
@endsection
