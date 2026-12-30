@extends('ra.layout')
@section('title','Chat with '.$t->visitor_name)
@section('topbar','Live Chat')
@section('content')
<div class="pagehead"><div><div class="eyebrow">{{ $t->channel === 'trade' ? 'Trade website' : 'Retail website' }} · {{ $branch }}</div><h1>{{ $t->visitor_name }}</h1>
<p class="sub">@if($t->visitor_email){{ $t->visitor_email }} · @endif Started {{ \Illuminate\Support\Carbon::parse($t->created_at)->format('j M Y H:i') }}</p>
<p id="lc-state" class="sub" aria-live="polite">@if($t->status==='closed')<span class="pill disabled">Closed</span>@elseif($t->mode==='ai')<span class="pill active">The automated assistant is answering</span>@elseif($t->waiting)<span class="pill pending">Waiting for a person</span>@endif</p></div>
<div class="actions"><a class="btn light" href="{{ route('ra.live_chat.index') }}">All conversations</a></div></div>

<div class="card">
<ol id="lc-messages" aria-live="polite" aria-label="Conversation" style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px;max-height:60vh;overflow:auto">
@foreach($messages as $m)<li data-id="{{ $m['id'] }}" style="max-width:80%;{{ $m['sender']==='visitor'?'align-self:flex-start':'align-self:flex-end' }};{{ $m['sender']==='system'?'align-self:center;max-width:100%':'' }}">
<div class="tiny"><b>{{ $m['label'] }}</b> · <time datetime="{{ $m['at'] }}">{{ \Illuminate\Support\Carbon::parse($m['at'])->format('H:i') }}</time></div>
<div style="white-space:pre-wrap;overflow-wrap:anywhere;padding:8px 12px;border-radius:12px;background:{{ $m['sender']==='visitor'?'#f1f5f9':($m['sender']==='system'?'transparent':'#e0f2fe') }}">{{ $m['body'] }}</div></li>@endforeach
</ol>
@unless(\App\Services\RaAppWeb::noEva())
<section id="lc-eva" class="notice" aria-label="Eva's suggested reply" @if(!$t->eva_draft || $t->status !== 'open') hidden @endif style="margin-top:14px"><b>Eva suggests</b>
<p id="lc-draft" style="white-space:pre-wrap;overflow-wrap:anywhere;margin:6px 0 10px">{{ $t->eva_draft }}</p>
<form method="post" action="{{ route('ra.live_chat.eva', $t->id) }}" class="actions">@csrf<input type="hidden" name="seen" value="{{ $t->eva_draft ? md5($t->eva_draft) : '' }}"><button class="btn small" type="submit">Send this</button><button class="btn light small" type="button" id="lc-edit">Change it first</button></form></section>
@endunless
<form id="lc-reply" method="post" action="{{ route('ra.live_chat.reply',$t->id) }}" style="margin-top:14px">@csrf
<input type="hidden" name="client_token" value="{{ $token }}">
<label for="lc-body">Reply to {{ $t->visitor_name }}</label>
<textarea id="lc-body" name="body" rows="3" maxlength="{{ config('ra_live_chat.max_message_chars') }}" required></textarea>
<p class="tiny">Your first name is shown to the customer. @if($t->mode==='ai')Replying takes over from the automated assistant.@endif Ctrl+Enter sends.</p>
<button class="btn" type="submit">Send reply</button></form>
</div>

<div class="card"><h2>Conversation</h2><div class="actions" style="flex-wrap:wrap">
<form method="post" action="{{ route('ra.live_chat.assign',$t->id) }}" style="display:flex;gap:8px;align-items:end">@csrf
<div><label for="lc-assign">Assigned to</label><select id="lc-assign" name="user_id"><option value="">Unassigned</option>
@foreach($staff as $s)<option value="{{ $s->id }}" @selected($t->assigned_user_id==$s->id)>{{ $s->name }}</option>@endforeach</select></div>
<button class="btn light small" type="submit">Save</button></form>
@if($t->mode==='ai' && $t->status==='open')<form method="post" action="{{ route('ra.live_chat.take_over',$t->id) }}">@csrf<button class="btn soft small" type="submit">Take over from the assistant</button></form>@endif
@if($canReturnToAi)<form method="post" action="{{ route('ra.live_chat.return_to_ai',$t->id) }}" onsubmit="return confirm('Let the automated assistant answer new messages in this conversation?')">@csrf<button class="btn light small" type="submit">Return to the assistant</button></form>@endif
<form method="post" action="{{ route('ra.live_chat.status',$t->id) }}">@csrf<input type="hidden" name="status" value="{{ $t->status==='open'?'closed':'open' }}"><button class="btn light small" type="submit">{{ $t->status==='open'?'Close conversation':'Reopen' }}</button></form>
</div></div>

<script>
(function () {
  var list = document.getElementById('lc-messages'), form = document.getElementById('lc-reply'), box = document.getElementById('lc-body');
  var pollUrl = @json(route('ra.live_chat.poll', $t->id)), csrf = form.querySelector('input[name=_token]').value;
  function last() { var n = list.querySelectorAll('li[data-id]'); return n.length ? n[n.length - 1].getAttribute('data-id') : 0; }
  function add(m) {
    if (list.querySelector('li[data-id="' + m.id + '"]')) return;
    var li = document.createElement('li'); li.setAttribute('data-id', m.id);
    li.style.maxWidth = m.sender === 'system' ? '100%' : '80%';
    li.style.alignSelf = m.sender === 'system' ? 'center' : (m.sender === 'visitor' ? 'flex-start' : 'flex-end');
    var head = document.createElement('div'); head.className = 'tiny'; var b = document.createElement('b'); b.textContent = m.label;
    head.appendChild(b); head.appendChild(document.createTextNode(' · ' + new Date(m.at).toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'})));
    var body = document.createElement('div'); body.textContent = m.body;
    body.style.cssText = 'white-space:pre-wrap;overflow-wrap:anywhere;padding:8px 12px;border-radius:12px;background:' + (m.sender === 'visitor' ? '#f1f5f9' : (m.sender === 'system' ? 'transparent' : '#e0f2fe'));
    li.appendChild(head); li.appendChild(body); list.appendChild(li); list.scrollTop = list.scrollHeight;
  }
  list.scrollTop = list.scrollHeight;
  function poll() {
    fetch(pollUrl + '?after=' + last(), {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (!d) return; d.messages.forEach(add); var e = document.getElementById('lc-eva'); if (!e) return; e.hidden = !d.draft || d.status !== 'open'; document.getElementById('lc-draft').textContent = d.draft || ''; e.querySelector('[name=seen]').value = d.seen || ''; }).catch(function () {});
  }
  setInterval(function () { if (!document.hidden) poll(); }, 5000);
  if (document.getElementById('lc-edit')) document.getElementById('lc-edit').onclick = function () { box.value = document.getElementById('lc-draft').textContent; box.focus(); };
  box.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit(); } });
  form.addEventListener('submit', function (e) {
    if (!window.fetch) return; e.preventDefault();
    var tokenInput = form.querySelector('input[name=client_token]');
    fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
      body: JSON.stringify({body: box.value, client_token: tokenInput.value})}).then(function (r) { return r.json().then(function (d) { return [r.ok, d]; }); })
      .then(function (x) { if (!x[0]) { alert((x[1] && x[1].message) || 'The reply was not sent. Try again.'); return; }
        add(x[1].message); var e = document.getElementById('lc-eva'); if (e) e.hidden = true; box.value = ''; tokenInput.value = Math.random().toString(36).slice(2) + Date.now().toString(36) + Math.random().toString(36).slice(2); box.focus(); })
      .catch(function () { alert('The reply was not sent. Check your connection and try again.'); });
  });
})();
</script>
@endsection
