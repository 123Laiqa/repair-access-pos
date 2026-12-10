@extends('ra.layout')
@section('title', ($folder==='sent'?'Sent':'Inbox').' – '.$mb->email)
@section('topbar','Business Email')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Business Email</div><h1>{{ $folder==='sent'?'Sent':'Inbox' }}</h1><p class="sub">{{ $mb->email }}</p></div>
@if($boxes->count()>1)<form method="get" onchange="location=this.querySelector('select').value"><label for="box">Mailbox</label><select id="box">@foreach($boxes as $b)<option value="{{ route('ra.email.folder',[$b->id,'inbox']) }}" @selected($b->id===$mb->id)>{{ $b->email }}</option>@endforeach</select></form>@endif</div>
@include('ra.business_email._tabs')
<form method="get" style="display:flex;gap:8px;align-items:end;margin:0 0 14px"><div style="flex:1"><label for="q">Search this folder</label><input id="q" name="q" maxlength="100" value="{{ $data['search'] ?? '' }}" placeholder="Name, email address or words in the message"></div><button class="btn" type="submit">Search</button>@if(($data['search'] ?? '')!=='')<a class="btn light" href="{{ route('ra.email.folder',[$mb->id,$folder]) }}">Clear</a>@endif</form>
@if($mb->status!=='connected')<p class="notice error">This mailbox is disconnected. The shop owner can reconnect it.</p>@endif
<div class="card"><div class="table-wrap"><table><thead><tr><th>{{ $folder==='sent'?'To / From':'From' }}</th><th>Subject</th><th>Date</th></tr></thead><tbody>
@forelse($data['items'] as $m)<tr style="{{ $m['seen']?'':'font-weight:800' }}">
<td>{{ $m['from_name'] ?: $m['from'] }}@if($m['from_name'])<div class="table-sub">{{ $m['from'] }}</div>@endif</td>
<td><a href="{{ route('ra.email.message',[$mb->id,$folder,$m['uid']]) }}">{{ $m['subject'] !== '' ? $m['subject'] : '(no subject)' }}</a>@unless($m['seen'])<span class="pill">New</span>@endunless</td>
<td>{{ $m['date'] ? \Illuminate\Support\Carbon::parse($m['date'])->timezone(config('app.timezone'))->format('j M Y H:i') : '' }}</td></tr>
@empty<tr><td colspan="3"><div class="empty"><b>{{ ($data['search'] ?? '')!=='' ? 'No emails match your search' : 'No emails here' }}</b></div></td></tr>@endforelse
</tbody></table></div>
@php($pages = max(1, (int) ceil($data['total'] / max(1,$data['per_page']))))
@if($pages>1)<p class="actions">@if($page>1)<a class="btn light small" href="?{{ http_build_query(['page'=>$page-1,'q'=>$data['search']??'']) }}">Newer</a>@endif <span class="tiny">Page {{ $page }} of {{ $pages }}</span> @if($page<$pages)<a class="btn light small" href="?{{ http_build_query(['page'=>$page+1,'q'=>$data['search']??'']) }}">Older</a>@endif</p>@endif
</div>
@endsection
