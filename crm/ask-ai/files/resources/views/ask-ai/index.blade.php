@extends('layout')
@section('title', 'Ask AI')
@section('content')
<style>
.ai{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:20px;max-width:1040px}
.ai .msgs{display:flex;flex-direction:column;gap:10px;margin:14px 0}
.ai .m{padding:10px 12px;border-radius:10px;max-width:88%;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.45}
.ai .m.user{align-self:flex-end;background:#1e3a8a;color:#fff}.ai .m.assistant{align-self:flex-start;background:#f1f5f9}
.ai form.ask textarea{width:100%;box-sizing:border-box}.ai form.ask .btn{margin-top:8px}
.ai .past a:not(.btn){display:block;padding:6px 0;overflow-wrap:anywhere}
@media(max-width:800px){.ai{grid-template-columns:minmax(0,1fr)}}
</style>
<h1>Ask AI</h1>
<p class="sub">Ideas, plans and writing help from our own AI. Only you see your chats.</p>
@unless($connected)<div class="errors" role="status"><div>The AI is not connected right now, so you can't send a question yet.</div></div>@endunless
<div class="ai">
<div>
<div class="msgs" id="ai-msgs" aria-live="polite">
@foreach($messages as $m)<div class="m {{ $m->role }}" data-id="{{ $m->id }}" data-status="{{ $m->status }}">{{ $m->body ?? ($m->status === 'failed' ? 'The AI could not answer this. Please ask again.' : 'Thinking…') }}</div>@endforeach
</div>
<form class="ask" id="ai-ask"><label for="ai-text">{{ $chat ? 'Your message' : 'What do you need?' }}</label>
<textarea id="ai-text" rows="3" maxlength="4000" required placeholder="Give me 10 short video ideas for a phone repair shop"></textarea>
<p id="ai-err" role="alert" style="color:#b91c1c;margin:6px 0 0"></p>
<button class="btn" @disabled(!$connected)>Send</button></form>
<p class="small muted">Check facts and prices before you use them: the AI can be wrong. It can't see the CRM. Don't type passwords or customers' details.</p>
</div>
<div class="past"><a class="btn ghost" href="{{ route('ask-ai') }}">New chat</a>
@if($chats->isNotEmpty())<h2 style="margin-top:16px">Your chats</h2>@foreach($chats as $c)<a href="{{ route('ask-ai', $c->id) }}" @if($chat && $chat->id === $c->id) aria-current="page" style="font-weight:700" @endif>{{ $c->title }}</a>@endforeach @endif
@if($chat)<form method="post" action="{{ route('ask-ai.delete', $chat->id) }}" onsubmit="return confirm('Delete this chat?')" style="margin-top:12px">@csrf<button class="btn ghost small">Delete this chat</button></form>@endif
</div>
</div>
<script>
(() => {
  const box = document.getElementById('ai-msgs'), form = document.getElementById('ai-ask'), text = document.getElementById('ai-text'), err = document.getElementById('ai-err'), btn = form.querySelector('button');
  const connected = @json($connected), base = @json(url('/ask-ai')); let chat = @json($chat?->id), timer = null;
  const FAILED = 'The AI could not answer this. Please ask again.';
  function draw(list) {
    box.replaceChildren(...list.map(m => { const d = document.createElement('div'); d.className = 'm ' + m.role; d.textContent = m.body || (m.status === 'failed' ? FAILED : 'Thinking…'); return d; }));
    const busy = list.some(m => m.status === 'waiting' || m.status === 'working');
    btn.disabled = busy || !connected; clearTimeout(timer); if (busy) timer = setTimeout(load, 2500);
  }
  async function load() {
    try { const r = await fetch(base + '/' + chat + '/messages', {headers: {Accept: 'application/json'}}); if (r.ok) return draw((await r.json()).messages); } catch (e) {}
    clearTimeout(timer); timer = setTimeout(load, 5000);
  }
  form.addEventListener('submit', async e => {
    e.preventDefault(); err.textContent = ''; const t = text.value.trim(); if (!t || btn.disabled) return; btn.disabled = true;
    try {
      const r = await fetch(base, {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}, body: JSON.stringify({text: t, chat})});
      const d = await r.json().catch(() => ({}));
      if (!r.ok) { err.textContent = r.status === 419 ? 'Please reload the page and try again.' : (d.message || 'Not sent. Please try again.'); btn.disabled = !connected; return; }
      text.value = ''; if (!chat) { chat = d.chat; history.replaceState(null, '', base + '/' + chat); } load();
    } catch (x) { err.textContent = 'Not sent. Check your connection and try again.'; btn.disabled = !connected; }
  });
  text.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
  if (box.querySelector('[data-status=waiting],[data-status=working]')) { btn.disabled = true; load(); }
})();
</script>
@endsection
