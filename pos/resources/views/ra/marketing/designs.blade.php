@extends('ra.layout')
@section('title','Banners and videos')
@section('topbar','Marketing Studio')
@section('content')
@php $gbp = fn($p) => '£'.number_format(((int) $p)/100, 2); @endphp
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Banners and videos</h1>
<p class="muted">Describe what you want and AI designs it. Balance: <strong>{{ $gbp($balance) }}</strong>. If a design fails, the full price goes back to your balance.</p></div></div>
@include('ra.marketing._tabs')
<div class="card"><h2>New design</h2>
@if($products->isEmpty())<p class="muted">No designs are on sale yet.</p>@else
<form method="POST" action="{{ route('ra.marketing.designs') }}">@csrf
<p>@foreach($products as $p)<label style="display:block"><input type="radio" name="product" value="{{ $p->key }}" required @checked(old('product')===$p->key)>
{{ $p->name }} ({{ $p->kind === 'video' ? 'video' : 'banner' }}, {{ $p->size }}) · <strong>{{ $gbp($p->price_pence) }}</strong></label>@endforeach</p>
<label>Headline (optional)<br><input name="headline" maxlength="120" value="{{ old('headline') }}" placeholder="iPhone screens fixed in 30 minutes" style="width:100%"></label>
<label>What should it show?<br><textarea name="prompt" required minlength="5" maxlength="1000" rows="3" style="width:100%" placeholder="Bright banner for our Christmas offer: 10% off all screen repairs until 24 Dec">{{ old('prompt') }}</textarea></label>
<div class="card" style="background:var(--surface-2,#f6f8fa)"><h3>Your public shop details</h3>
<p class="muted">A design can show these. Check them first; they come from Website settings.</p>
<ul><li>Shop name: <strong>{{ $details['name'] ?: 'not set' }}</strong></li>
<li>Town: <strong>{{ $details['town'] ?: 'not set' }}</strong>@if($details['postcode']) ({{ $details['postcode'] }})@endif</li>
<li>Phone: <strong>{{ $details['phone'] ?: 'not set' }}</strong></li>
<li>Website: <strong>{{ $details['website'] ?: 'not set' }}</strong></li>
<li>Logo: <strong>{{ $details['logo'] ? 'uploaded' : 'not uploaded' }}</strong></li></ul>
<label><input type="checkbox" name="details_ok" value="1" required @checked(old('details_ok'))> These details are right</label></div>
@php $external = $products->where('provider', '!=', 'fake')->pluck('provider')->unique()->map(fn ($p) => \App\Services\RaMarketing::DESIGN_PROVIDERS[$p] ?? $p)->values(); @endphp
@if($external->isNotEmpty())
<p><label><input type="checkbox" name="plugin_consent" value="1" @checked(old('plugin_consent'))> I agree to send my description and headline to the outside design service for the option I chose ({{ $external->join(', ') }}). Needed for those options only.</label></p>
@endif
<p class="muted">Each design is charged at the price shown. Nothing is posted anywhere until you choose to post it.</p>
<p><button class="btn primary" type="submit">Order design</button></p></form>@endif</div>
<div class="card"><h2>Your designs</h2>
<table class="table"><thead><tr><th>Ordered</th><th>Design</th><th>Status</th><th>Price</th><th></th></tr></thead><tbody>
@forelse($jobs as $j)<tr><td>{{ \Carbon\Carbon::parse($j->created_at)->format('j M H:i') }}</td>
<td>@if($j->status==='done' && $j->kind!=='video')<img src="{{ route('ra.marketing.design.file',$j->id) }}" alt="Design {{ $j->id }}" style="max-width:160px;max-height:160px;display:block">@endif{{ $j->headline ?: \Illuminate\Support\Str::limit($j->prompt, 60) }}</td>
<td>{{ ['queued'=>'Waiting','running'=>'Being made','done'=>'Ready','failed'=>'Failed, refunded'][$j->status] ?? $j->status }}@if($j->status==='failed' && $j->error)<br><span class="muted">{{ $j->error }}</span>@endif</td>
<td>{{ $gbp($j->price_pence) }}</td>
<td>@if($j->status==='done')<a class="btn light" href="{{ route('ra.marketing.design.file',['id'=>$j->id,'download'=>1]) }}">Download</a>
@if(\App\Services\RaMarketing::socialOn())<a class="btn light" href="{{ route('ra.marketing.posts',['design'=>$j->id]) }}">Post it</a>@endif @endif</td></tr>
@empty<tr><td colspan="5">No designs yet.</td></tr>@endforelse</tbody></table></div>
@endsection
