@extends('ra.layout')
@section('title','Support ticket')
@section('topbar','Support conversation')
@section('content')
<div class="pagehead"><div><div class="eyebrow">#RA-S{{ $ticket->id }} · {{ $ticket->shop_name }}</div><h1>{{ $ticket->subject }}</h1><p class="sub">Priority: {{ ucfirst($ticket->priority) }} · Status: {{ ucwords(str_replace('_',' ',$ticket->status)) }}</p></div><a class="btn soft" href="{{ route('ra.support') }}">Back to tickets</a></div>
<div class="card"><h2>Conversation</h2>
@forelse($messages as $m)<div class="panel"><div class="actions"><b>{{ $m->author ?: 'Former user' }}</b><span class="tiny">{{ $m->created_at }}</span>@if($m->internal)<span class="pill pending">Internal note — hidden from shop</span>@endif</div><p style="white-space:pre-wrap">{{ $m->body }}</p></div>
@empty <div class="empty">No messages.</div>@endforelse</div>
<div class="card"><h2>{{ $isAdmin ? 'Reply / internal note' : 'Reply to support' }}</h2><form method="POST" action="{{ route('ra.support.reply',$ticket->id) }}">@csrf
<div class="field"><label>Message</label><textarea name="body" maxlength="8000" required></textarea></div>
@if($isAdmin)<div class="form-grid"><div class="field"><label>Ticket status</label><select name="status">@foreach(['open','in_progress','waiting','resolved','closed'] as $s)<option value="{{ $s }}" @selected($ticket->status===$s)>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach</select></div><div class="field"><label class="check-row"><input name="internal" type="checkbox" value="1"> Internal note (only Super Admin sees this)</label></div></div>@endif
<button class="btn">Save reply</button></form></div>
@endsection
