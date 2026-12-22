@extends('ra.layout')
@section('title','Start your first campaign')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">GOOGLE ADS</div><h1>Start your first campaign</h1><p class="muted">Read the plan, then tell us what your shop does.</p></div></div>
@include('ra.marketing._tabs')
@include('ra.marketing._ads_plan')
<form method="GET" action="{{ route('ra.marketing.campaigns.form') }}" class="card" id="ads-start"><input type="hidden" name="kind" value="phones">
<div class="field"><label for="s-branch">Which shop?</label><select id="s-branch" name="branch">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<fieldset style="border:0;padding:0;margin:0 0 16px"><legend style="font-weight:700;margin-bottom:8px">What does this shop do?</legend>
@foreach(\App\Services\Marketing\RaAdsCampaigns::DOES as $key => $label)<label style="display:flex;gap:10px;align-items:center;margin:0 0 10px"><input type="checkbox" name="does[]" value="{{ $key }}" style="width:20px;height:20px;min-height:0;margin:0;flex:none"> <span>{{ $label }}</span></label>@endforeach
<p class="muted">Tick only what is true. The ads are written from this.</p></fieldset>
<button class="btn primary" type="submit">Prepare my ads</button></form>
@endsection
