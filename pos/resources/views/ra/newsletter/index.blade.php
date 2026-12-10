@extends('ra.layout')
@section('title','Newsletter subscribers')
@section('topbar','Newsletter')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Marketing</div><h1>Newsletter subscribers</h1>
<p class="sub">People who ticked the consent box on your website. Only subscribed addresses can be emailed; unsubscribed addresses are kept so they are never emailed again.</p></div>
<div>@if($sendOn)<a class="btn" href="{{ route('ra.newsletter.compose') }}">Write a marketing email</a>@endif</div></div>
@if($errors->any())<ul role="alert">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
@unless($captureOn)<p class="notice">Website sign-up is switched off for this POS, so no new addresses are being collected.</p>@endunless
@unless($sendOn)<p class="notice">Sending marketing emails is switched off for this POS. You can still view and export subscribers.</p>@endunless
<div class="card">
<p><strong>{{ (int)($counts['subscribed']??0) }}</strong> subscribed · <strong>{{ (int)($counts['unsubscribed']??0) }}</strong> unsubscribed
· <a href="{{ route('ra.newsletter.export') }}">Export subscribed (CSV)</a></p>
<form method="get" class="row" style="display:flex;gap:8px;align-items:end">
<label>Search email <input name="q" value="{{ $q }}"></label>
<label>Show <select name="status">@foreach(['subscribed'=>'Subscribed','unsubscribed'=>'Unsubscribed','all'=>'All'] as $k=>$v)<option value="{{ $k }}" @selected($status===$k)>{{ $v }}</option>@endforeach</select></label>
<button class="btn" type="submit">Filter</button>@if($q!==''||$status!=='subscribed')<a href="{{ route('ra.newsletter.index') }}">Clear</a>@endif</form>
<table class="table"><thead><tr><th>Email</th><th>Status</th><th>Signed up</th><th>Source</th><th></th></tr></thead><tbody>
@forelse($rows as $s)<tr><td>{{ $s->email }}</td><td>{{ ucfirst($s->status) }}@if($s->unsubscribed_at) <small>({{ \Illuminate\Support\Carbon::parse($s->unsubscribed_at)->format('j M Y') }})</small>@endif</td>
<td>{{ \Illuminate\Support\Carbon::parse($s->consent_at)->format('j M Y H:i') }}</td><td>{{ str_replace('_',' ',$s->source) }}</td>
<td>@if($s->status==='subscribed')<form method="post" action="{{ route('ra.newsletter.unsubscribe',$s->id) }}" onsubmit="return confirm('Unsubscribe this address?')">@csrf<button class="btn light" type="submit">Unsubscribe</button></form>@endif</td></tr>
@empty<tr><td colspan="5">No addresses match.</td></tr>@endforelse
</tbody></table>{{ $rows->links() }}</div>
<div class="card"><h2>Marketing emails sent</h2>
<table class="table"><thead><tr><th>Subject</th><th>Created</th><th>Sent</th><th>Failed</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($campaigns as $c)<tr><td>{{ $c->subject }}</td><td>{{ \Illuminate\Support\Carbon::parse($c->created_at)->format('j M Y H:i') }}</td><td>{{ $c->sent }} / {{ $c->recipients }}</td><td>{{ $c->failed }}</td><td>{{ ucfirst($c->status) }}</td>
<td>@if($sendOn && $c->status!=='sent')<form method="post" action="{{ route('ra.newsletter.resume',$c->id) }}">@csrf<input type="hidden" name="retry_failed" value="{{ $c->status==='partial'?1:0 }}"><button class="btn light" type="submit">{{ $c->status==='partial'?'Retry failed':'Continue sending' }}</button></form>@endif</td></tr>
@empty<tr><td colspan="6">No marketing emails yet.</td></tr>@endforelse</tbody></table></div>
@endsection
