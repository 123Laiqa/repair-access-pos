@extends('ra.layout')
@section('title','Trade Repair Providers')
@section('topbar','Trade repair network')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Shop-to-shop repairs</div><h1>Find a trade repair provider</h1><p class="sub">Find approved repair workshops, choose a service and book trade work. Online payments are not collected here.</p></div>@if(auth()->user()->ra_role==='owner')<a class="btn light" href="{{ route('ra.trade.mine') }}">Offer Trade Repairs</a>@endif</div>
@if(!empty($inviter))<div class="notice" id="trade-inviter-only">You book trade repairs with {{ $inviter }}, who invited your shop. Their trade repair prices apply.</div>@endif
<div class="card"><form method="GET" class="quick"><input style="max-width:470px" name="q" maxlength="80" value="{{ $term }}" placeholder="Search workshop, city, postcode or repair speciality"><input style="max-width:180px" name="area" maxlength="5" value="{{ $area }}" placeholder="Coverage area e.g. HX1" aria-label="Coverage outward postcode"><button class="btn">Search</button><a class="btn light" href="{{ route('ra.trade.directory') }}">Clear</a></form>
@if($errors->has('area'))<p style="color:#b91c1c">{{ $errors->first('area') }}</p>@endif
<p class="muted tiny">Coverage area matches exact UK outward postcode codes entered by providers. Blank shows all approved providers. This is a directory filter only, not booking eligibility validation.</p>
<div class="grid two" style="margin-top:20px">@forelse($providers as $p)<div class="card"><div class="eyebrow">Verified provider</div><h2>{{ $p->business_name }}</h2><p class="muted">{{ $p->city }} · {{ $p->postcode }}</p><p>{{ $p->specialisms }}</p><p class="tiny muted">Declared coverage: {{ $p->postcode_prefixes ?: 'Not specified' }}</p>@if(!empty($p->coverage_notes))<p class="tiny">{{ $p->coverage_notes }}</p>@endif<div class="tiny">Repair methods: Shop Drop Off · Postal Repair · Collect My Device</div>@if(
    Route::has('ra.trade.jobs.create')
    && (
        is_null($p->ra_shop_id)
        || (int) $p->ra_shop_id !== (int) auth()->user()->ra_shop_id
    )
)
<div class="actions" style="margin-top:15px">
<a class="btn" href="{{ route('ra.trade.jobs.create', $p->id) }}">Book Trade Repair →</a>
</div>
@endif</div>@empty <p class="muted">No approved trade workshops found for this search.</p>@endforelse</div>{{ $providers->links() }}</div>
@endsection