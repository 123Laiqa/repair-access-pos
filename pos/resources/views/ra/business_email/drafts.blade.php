@extends('ra.layout')
@section('title','Drafts – '.$mb->email)
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Email Management</div><h1>Drafts</h1><p class="sub">{{ $mb->email }}. Only you can see your drafts.</p></div>
@if($boxes->count()>1)<form method="get" onchange="location=this.querySelector('select').value"><label for="box">Mailbox</label><select id="box">@foreach($boxes as $b)<option value="{{ route('ra.email.drafts',$b->id) }}" @selected($b->id===$mb->id)>{{ $b->email }}</option>@endforeach</select></form>@endif</div>
@include('ra.business_email._tabs', ['folder' => 'drafts'])
<div class="card"><div class="table-wrap"><table><thead><tr><th>To</th><th>Subject</th><th>Saved</th></tr></thead><tbody>
@forelse($drafts as $d)<tr><td>{{ $d->to ?: '—' }}</td><td><a href="{{ route('ra.email.compose',[$mb->id,'draft'=>$d->id]) }}">{{ $d->subject ?: '(no subject)' }}</a></td><td>{{ \Illuminate\Support\Carbon::parse($d->updated_at)->format('j M Y H:i') }}</td></tr>
@empty<tr><td colspan="3"><div class="empty"><b>No drafts</b></div></td></tr>@endforelse</tbody></table></div></div>
@endsection
