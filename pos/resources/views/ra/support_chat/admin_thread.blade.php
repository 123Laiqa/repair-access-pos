@extends('ra.layout')
@section('title','Support chat')
@section('topbar','Support chats')
@section('content')
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.support_chat.index') }}">Support chats</a></div><h1>{{ $t->shop_name }}</h1>
<p class="sub">{{ $t->user_name }} ({{ ucfirst($t->user_role) }}) · {{ $t->status === 'open' ? 'Open' : 'Closed' }}</p></div>
@if($t->status === 'open')<div class="actions"><form method="post" action="{{ route('ra.support_chat.close',$t->id) }}">@csrf<button class="btn light" type="submit">Close conversation</button></form></div>@endif</div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
<div class="card"><ol class="stack" aria-label="Conversation" style="list-style:none;padding:0;margin:0">
@foreach($messages as $m)<li data-sender="{{ $m['sender'] }}" style="padding:8px 0;border-bottom:1px solid var(--line,#e5e7eb)">
<div class="table-sub">{{ $m['sender'] === 'shop' ? $t->user_name : $m['label'] }} · {{ $m['at'] }}</div>
<div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $m['body'] }}</div></li>@endforeach
</ol></div>
@if($t->status === 'open')
<form class="card" method="post" action="{{ route('ra.support_chat.reply',$t->id) }}" style="margin-top:14px">@csrf
<input type="hidden" name="client_token" value="{{ \Illuminate\Support\Str::random(32) }}">
<div class="field"><label for="support-reply">Reply as Repair Access support</label><textarea id="support-reply" name="body" rows="4" maxlength="2000" required></textarea></div>
<button class="btn" type="submit">Send reply</button>
</form>@endif
@endsection
