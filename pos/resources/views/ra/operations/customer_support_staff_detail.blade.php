@extends('ra.layout')
@section('title','Website customer ticket')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Website ticket #CS-{{ $ticket->id }}</div><h1>{{ $ticket->subject }}</h1><p class="sub">{{ $account->display_name ?? 'Customer' }} · {{ $account->email ?? 'Account unavailable' }} · {{ ucwords(str_replace('_',' ',$ticket->status)) }}</p></div><a class="btn soft" href="{{ route('ra.customer-support.staff') }}">Back to tickets</a></div>
<div class="card"><h2>Conversation</h2>@foreach($messages as $m)<div class="panel"><b>{{ $m->author_type === 'staff' ? 'Shop staff' : 'Customer' }}</b><span class="tiny"> {{ $m->created_at }}</span><p style="white-space:pre-wrap">{{ $m->body }}</p></div>@endforeach</div>
@if($ticket->status !== 'closed')
<div class="card"><h2>Reply to customer</h2><form method="POST" action="{{ route('ra.customer-support.staff.reply',$ticket->id) }}">@csrf
<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<div class="field"><label>Message</label><textarea name="body" maxlength="8000" required></textarea></div>
<div class="field"><label>Status</label><select name="status">@foreach(['open','in_progress','waiting','resolved','closed'] as $s)<option value="{{ $s }}" @selected($ticket->status===$s)>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
<button class="btn">Save reply</button></form></div>
@endif
@endsection
