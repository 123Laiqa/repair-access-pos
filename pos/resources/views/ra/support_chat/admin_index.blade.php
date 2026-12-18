@extends('ra.layout')
@section('title','Support chats')
@section('topbar','Support chats')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Support chats</h1>
<p class="sub">Messages from shop staff sent with the {{ \App\Services\RaSupportChat::agentName() }} icon in the POS. Shop users see only their own conversations.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
<nav class="actions" aria-label="Filter conversations" style="margin:0 0 14px">
@foreach(['open' => 'Open', 'closed' => 'Closed'] as $k => $label)<a class="btn {{ $filter===$k?'':'light' }} small" href="{{ route('ra.support_chat.index',['filter'=>$k]) }}" @if($filter===$k) aria-current="page" @endif>{{ $label }}</a>@endforeach
</nav>
<div class="card"><div class="table-wrap"><table><caption class="tiny" style="text-align:left">{{ $filter === 'closed' ? 'Closed' : 'Open' }}: {{ $threads->count() }}</caption>
<thead><tr><th>Shop</th><th>From</th><th>Last message</th></tr></thead><tbody>
@forelse($threads as $t)<tr>
<td><a class="table-title" href="{{ route('ra.support_chat.show',$t->id) }}">{{ $t->shop_name }}</a>
@if($t->support_unread)<span class="pill pending" aria-label="{{ $t->support_unread }} unread">{{ $t->support_unread }} new</span>@endif</td>
<td>{{ $t->user_name }}<div class="table-sub">{{ ucfirst($t->user_role) }}</div></td>
<td>{{ $t->last_message_at ? \Illuminate\Support\Carbon::parse($t->last_message_at)->diffForHumans() : '—' }}</td>
</tr>@empty<tr><td colspan="3" class="table-sub">No {{ $filter }} conversations.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
