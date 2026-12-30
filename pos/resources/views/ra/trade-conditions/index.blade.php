@extends('ra.layout')
@section('title','Trade-in conditions')
@section('topbar','Trade-in conditions')
@section('content')
<div class="pagehead"><div><h1>Trade-in conditions</h1><p class="sub">Set the condition choices customers see when they value a device.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.sell.index') }}">Trade-in prices</a><a class="btn" href="{{ route('ra.sell.conditions.create') }}">Add condition</a></div></div>
@if((int)auth()->user()->ra_shop_id===3 && \App\Services\RaSellKeyReview::enabled())
<a class="btn light" href="{{ route('ra.sell.conditions.keys') }}">Review trade-in identities</a>
@endif
@if($conflicts)
<section class="card"><h2>Prices to review</h2><p>These existing offers describe the same device, variant and condition. Choose a replacement price before offering it to customers.</p>
@foreach($conflicts as $group)
<details><summary>{{ collect([$group['model_type'],$group['model_brand'],$group['model_name']])->filter()->implode(' → ') }} · {{ $group['condition_name'] }} · {{ count($group['rows']) }} prices</summary>
<p>{{ collect([$group['storage_gb']!==null?$group['storage_gb'].' GB storage':null,$group['memory_gb']!==null?$group['memory_gb'].' GB RAM':null,$group['colour']])->filter()->implode(' · ') }}</p>
<ul>@foreach($group['rows'] as $source)<li>Offer #{{ $source['id'] }} · £{{ number_format($source['offer_pence']/100,2) }}</li>@endforeach</ul>
<form method="POST" action="{{ route('ra.sell.conditions.resolve',$group['key']) }}">@csrf
<input type="hidden" name="version" value="{{ $group['version'] }}">
<div class="field"><label for="offer-{{ $group['key'] }}">Replacement offer (£)</label><input required id="offer-{{ $group['key'] }}" name="offer" type="number" min="0" max="99999999.99" step="0.01"></div>
<label><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" checked> Active in POS</label>
<label><input type="hidden" name="publish_website" value="0"><input type="checkbox" name="publish_website" value="1"> Show on website</label>
<p><label><input type="checkbox" name="reviewed" value="1" required> I reviewed the original offers and the replacement price.</label></p>
<button type="submit" class="btn">Save replacement offer</button>
</form></details>
@endforeach
</section>
@endif
@if($unmapped)
<section class="card"><h2>Prices missing a catalogue match</h2>
@foreach($unmapped as $source)
<p><b>Offer #{{ $source['id'] }} · £{{ number_format($source['offer_pence']/100,2) }}</b> · {{ $source['reason'] }} <a href="{{ route('ra.sell.conditions.remap',$source['id']) }}">Review offer #{{ $source['id'] }}</a></p>
@endforeach</section>
@endif
<section class="card">
<form method="get" action="{{ route('ra.sell.conditions.index') }}" class="actions"><label>Find a condition <input type="search" name="q" maxlength="80" value="{{ $term }}"></label>
<label>Show <select name="status">@foreach(['active'=>'Active','archived'=>'Archived','all'=>'All'] as $value=>$name)<option value="{{ $value }}" @selected($status===$value)>{{ $name }}</option>@endforeach</select></label><button class="btn light">Search</button></form>
@if(!$rows)<p>No matching conditions.</p>@endif
@foreach($rows as $row)
<article style="padding:1rem 0;border-bottom:1px solid var(--stroke)"><div class="pagehead"><div><h2>{{ $row['name'] }}</h2>
<p>{{ $row['active']?'Active':'Archived' }} · {{ $row['scope_mode']==='global'?'All devices':'Selected devices' }}</p></div>
<a class="btn light" href="{{ route('ra.sell.conditions.edit',$row['id']) }}">Edit {{ $row['name'] }}</a></div>
@if($row['bullets'])<ul>@foreach($row['bullets'] as $bullet)<li>{{ $bullet }}</li>@endforeach</ul>@endif
@if($row['scope_mode']!=='global')<p><b>Applies to</b> {{ collect($row['scopes'])->map(fn($s)=>$scopes[$s['kind'].':'.$s['id']] ?? 'Unavailable catalogue entry')->implode(' · ') }}</p>@endif
</article>
@endforeach
</section>
@endsection
