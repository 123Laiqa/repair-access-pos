@extends('ra.layout')
@section('title','Live Chat')
@section('topbar','Live Chat')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Website</div><h1>Live Chat Inbox</h1>
<p class="sub">Conversations started on your retail and trade websites. This is separate from Live help (sharing your POS screen with support).</p></div>
@if($owner)<div class="actions"><a class="btn light" href="{{ route('ra.live_chat.settings') }}">Chat settings</a></div>@endif</div>
@if(!$settings->enabled)<div class="notice" role="status">Chat is switched off on your website, so customers can't start new conversations. @if($owner)Turn it on in <a href="{{ route('ra.live_chat.settings') }}">Chat settings</a>.@endif</div>@endif
@if($askAgent ?? false)<section class="card" data-agent-request aria-labelledby="agent-ask-title" style="margin-bottom:14px">
<h2 id="agent-ask-title">Repair Agent would like to reply to your website chats</h2>
<p>Repair Agent can answer short chats on your website for you, such as repair prices from your POS and opening hours, with a greeting. Anything it can't answer goes to your team, and customers can ask for a person at any time. You can switch this off in Chat settings.</p>
<div class="actions"><form method="post" action="{{ route('ra.live_chat.agent_request') }}">@csrf<input type="hidden" name="decision" value="allow"><button class="btn" type="submit">Allow Repair Agent replies</button></form>
<form method="post" action="{{ route('ra.live_chat.agent_request') }}">@csrf<input type="hidden" name="decision" value="later"><button class="btn light" type="submit">Not now</button></form></div>
</section>@endif
<nav class="actions" aria-label="Filter conversations" style="margin:0 0 14px;flex-wrap:wrap">
@foreach($filters as $k => $label)<a class="btn {{ $filter===$k?'':'light' }} small" href="{{ route('ra.live_chat.index',['filter'=>$k]) }}" @if($filter===$k) aria-current="page" @endif>{{ $label }}</a>@endforeach
</nav>
<div class="card"><div class="table-wrap"><table><caption class="tiny" style="text-align:left">{{ $filters[$filter] }}: {{ $threads->count() }}</caption>
<thead><tr><th>Customer</th><th>Website</th><th>State</th><th>Assigned</th><th>Last message</th></tr></thead><tbody>
@forelse($threads as $t)<tr>
<td><a class="table-title" href="{{ route('ra.live_chat.show',$t->id) }}">{{ $t->visitor_name }}</a>
@if($t->staff_unread)<span class="pill pending" aria-label="{{ $t->staff_unread }} unread">{{ $t->staff_unread }} new</span>@endif
<div class="table-sub">{{ $t->branch_name }}</div></td>
<td>{{ $t->channel === 'trade' ? 'Trade website' : 'Retail website' }}</td>
<td>@if($t->status==='closed')<span class="pill disabled">Closed</span>
@elseif($t->mode==='ai')<span class="pill active">Automated assistant</span>
@elseif($t->waiting)<span class="pill pending">{{ $t->eva_draft && !\App\Services\RaAppWeb::noEva() ? 'Eva has a reply ready' : 'Waiting for a person' }}</span>@if($t->handoff_reason)<div class="table-sub">Handed over: {{ str_replace('_',' ',$t->handoff_reason) }}</div>@endif
@else<span class="pill active">Answered</span>@endif</td>
<td>{{ $t->assigned_name ?? 'Unassigned' }}</td>
<td>{{ $t->last_message_at ? \Illuminate\Support\Carbon::parse($t->last_message_at)->diffForHumans() : '' }}</td></tr>
@empty<tr><td colspan="5"><div class="empty"><b>No conversations here</b>New website chats appear here as soon as a customer writes.</div></td></tr>@endforelse
</tbody></table></div></div>
@endsection
