@extends('ra.layout')
@section('title', 'Your website address')
@section('topbar', 'Your website address')
@section('content')
<div class="pagehead"><div><h1>Your website address</h1><p class="sub">Choose the name customers will type to find you. Nothing is bought here.</p></div></div>
@if($has)<div class="card"><h2>You have your own address</h2><p>Your shop already has its own website address, so there is nothing to do here.</p></div>@endif
@if($c)<div class="card"><h2>{{ $c->domain }}</h2><p>{{ \App\Services\Grow\OwnDomain::STATUS[$c->status] ?? 'Saved' }}.{{ $c->owned ? ' You told us you own this name already.' : '' }}</p></div>@endif
<div class="card"><h2>{{ $c ? 'Change your choice' : 'What name would you like?' }}</h2>
<form method="POST" action="{{ route('ra.domain.save') }}" style="display:grid;gap:14px;max-width:520px">@csrf
<div class="field"><label for="dom">Website name</label><input id="dom" name="domain" maxlength="100" required placeholder="mikesphones.co.uk" value="{{ old('domain') }}" autocapitalize="none" autocomplete="off" spellcheck="false"></div>
<label style="display:flex;gap:10px;align-items:center;min-height:44px;font-size:15px"><input type="checkbox" style="width:20px;height:20px;min-height:0;margin:0;flex:none" name="owned" value="1" @checked(old('owned'))> I own this name already</label>
<div><button class="btn">Save my choice</button></div></form>
<p class="muted">Short names are easier to remember. Your shop name with .co.uk works well. We look at your choice and show the answer on this page.</p></div>
@endsection
