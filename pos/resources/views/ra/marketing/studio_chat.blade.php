@extends('ra.layout')
@section('title','Marketing Studio chat')
@section('topbar','Marketing Studio')
@section('content')
<style>
.ms-chat{display:grid;grid-template-columns:240px 1fr;gap:14px;min-height:60vh}
@media (max-width:760px){.ms-chat{grid-template-columns:1fr}}
.ms-side{background:#f7f8fa;border:1px solid #e5e7eb;border-radius:12px;padding:10px;display:flex;flex-direction:column;gap:4px;overflow:auto;max-height:70vh}
.ms-side a{display:block;padding:7px 9px;border-radius:8px;color:inherit;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ms-side a:hover,.ms-side a.on{background:#e4efff}
.ms-side .ms-label{font-size:12px;color:#6b7280;margin:10px 4px 2px;text-transform:uppercase;letter-spacing:.04em}
.ms-main{background:#fff;border:1px solid #e5e7eb;border-radius:12px;display:flex;flex-direction:column}
.ms-log{flex:1;padding:16px;display:flex;flex-direction:column;gap:12px;overflow:auto;max-height:58vh}
.ms-msg{max-width:78%;padding:10px 13px;border-radius:14px;line-height:1.45;white-space:pre-wrap}
.ms-msg.user{align-self:flex-end;background:#1f6feb;color:#fff;border-bottom-right-radius:4px}
.ms-msg.assistant{align-self:flex-start;background:#f1f3f6;border-bottom-left-radius:4px}
.ms-prompts{display:flex;flex-wrap:wrap;gap:8px;padding:0 16px 10px}
.ms-prompts button{border:1px solid #d6dbe4;background:#fff;border-radius:999px;padding:6px 12px;cursor:pointer}
.ms-form{display:flex;gap:8px;border-top:1px solid #eef0f4;padding:12px}
.ms-form textarea{flex:1;resize:vertical;min-height:44px;border-radius:10px}
</style>
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Marketing Studio</h1>
<p class="muted">Ask for banners, videos and posts in plain words.</p></div></div>
@include('ra.marketing._tabs')
@if(!$subscribed)<div class="alert">Studio replies start once your shop is on a marketing plan.@if($plansOn) <a href="{{ route('ra.marketing.plans') }}">See plans</a>.@endif</div>@endif
<div class="ms-chat">
  <nav class="ms-side" aria-label="Chats">
    <a class="btn primary small" href="{{ route('ra.marketing.chat', ['starter' => 'none']) }}" style="text-align:center;color:#fff">+ New chat</a>
    <div class="ms-label">Start here</div>
    @foreach($starters as $key => [$title])<a href="{{ route('ra.marketing.chat', ['starter' => $key]) }}" class="{{ $starter === $key ? 'on' : '' }}">{{ $title }}</a>@endforeach
    @if($chats->isNotEmpty())<div class="ms-label">Your chats</div>@endif
    @foreach($chats as $c)<a href="{{ route('ra.marketing.chat', ['id' => $c->id]) }}" class="{{ $chat && $chat->id === $c->id ? 'on' : '' }}">{{ $c->title }}</a>@endforeach
  </nav>
  <section class="ms-main" aria-label="Chat">
    <div class="ms-log" id="ms-log">
      @if($chat)
        @foreach($messages as $m)<div class="ms-msg {{ $m->role === 'user' ? 'user' : 'assistant' }}">{{ $m->body }}</div>@endforeach
      @elseif($starter && isset($starters[$starter]))
        @foreach($starters[$starter][1] as [$role, $text])<div class="ms-msg {{ $role }}">{{ $text }}</div>@endforeach
      @else
        <div class="ms-msg assistant">Hi! What would you like to make today?</div>
      @endif
    </div>
    @if(!$chat)<div class="ms-prompts" aria-label="Sample prompts">@foreach($prompts as $p)<button type="button" data-prompt="{{ $p }}">{{ $p }}</button>@endforeach</div>@endif
    <form class="ms-form" method="POST" action="{{ route('ra.marketing.chat.send') }}">@csrf
      @if($chat)<input type="hidden" name="chat_id" value="{{ $chat->id }}">@endif
      <textarea name="message" id="ms-input" maxlength="2000" required placeholder="Ask Marketing Studio…" aria-label="Message"></textarea>
      <button class="btn primary" type="submit">Send</button>
    </form>
  </section>
</div>
<script>
(() => {
  const input = document.getElementById('ms-input');
  document.querySelectorAll('[data-prompt]').forEach(b => b.addEventListener('click', () => { input.value = b.dataset.prompt; input.focus(); }));
  input?.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); input.form.requestSubmit(); } });
  const log = document.getElementById('ms-log'); if (log) log.scrollTop = log.scrollHeight;
})();
</script>
@endsection
