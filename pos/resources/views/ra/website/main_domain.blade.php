@extends('ra.layout')
@section('title','Your website addresses')
@section('topbar','Website')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Website</div><h1>Your website addresses</h1></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card" id="addresses">
<p>POS: <strong>{{ $setup->pos_host }}</strong> · Test website: <strong>{{ $setup->testweb_host }}</strong> · Main domain: <strong>{{ $setup->domain }}</strong></p>
<p class="sub">@if($setup->status === 'done')Both addresses are set up. Your test website stays at {{ $setup->testweb_host }} for your own testing.@elseif($setup->status === 'needs_review')We are checking that {{ $setup->domain }} belongs to your shop. Your current website and email are not changed.@else We are setting up your addresses. Your current website and email are not changed.@endif</p>
</div>
@if($publish)
<div class="card" id="publish-state"><h2>Going live on {{ $setup->domain }}</h2>
<p>{{ ['requested' => 'Started', 'backed_up' => 'Old site backed up, going live', 'published' => 'Live on your main domain', 'rolled_back' => 'Did not pass its checks, so your old website was put back', 'failed' => 'Stopped'][$publish->status] ?? $publish->status }}.@if($publish->last_message) {{ $publish->last_message }}@endif</p></div>
@endif
@if($canPublish && (!$publish || in_array($publish->status, ['rolled_back', 'failed'], true)))
<div class="card" id="go-live"><h2>Go live to main domain</h2>
<p class="sub">This puts your test website on {{ $setup->domain }}. We back up your current website first, check {{ $setup->domain }} answers afterwards and that your email records are unchanged, and put the old site back if anything fails.</p>
<form method="POST" action="{{ route('ra.website.main_domain.publish') }}">@csrf
<label><input type="checkbox" name="confirm" value="1"> I have checked my test website and want it live on {{ $setup->domain }}.</label>
<div style="margin-top:8px"><button class="btn">Go live to main domain</button></div></form></div>
@endif
@endsection
