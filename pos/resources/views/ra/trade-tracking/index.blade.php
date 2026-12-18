@extends('ra.layout')
@section('title','Buying & Selling Tracker')
@section('topbar','Trade tracking')
@section('content')
@include('ra.trade-tracking._style')
<div class="pagehead"><div><div class="eyebrow">RETAIL ⇄ TRADE</div><h1>Buying &amp; selling tracker</h1>
<p class="sub">Every trade repair you sent or received, and every parts, accessories and devices order you placed or received, with the stage each one has reached.</p></div></div>
<div class="ra-tt-tabs" role="tablist">
 <a class="{{ $side==='buying' ? 'on' : '' }}" href="{{ route('ra.trade.tracking', ['side'=>'buying','type'=>$type,'state'=>$state]) }}">What I'm buying and booking ({{ $counts['buying'] }} open)</a>
 <a class="{{ $side==='selling' ? 'on' : '' }}" href="{{ route('ra.trade.tracking', ['side'=>'selling','type'=>$type,'state'=>$state]) }}">What I'm offering and selling ({{ $counts['selling'] }} open)</a>
</div>
<div class="card"><form method="GET" action="{{ route('ra.trade.tracking') }}" class="grid two"><input type="hidden" name="side" value="{{ $side }}">
 <div><label>Show</label><select name="type"><option value="all" @selected($type==='all')>Everything</option>@foreach(\App\Services\RaTradeTracking::TYPES as $k=>$label)<option value="{{ $k }}" @selected($type===$k)>{{ $label }}</option>@endforeach</select></div>
 <div><label>State</label><select name="state"><option value="open" @selected($state==='open')>Open</option><option value="closed" @selected($state==='closed')>Finished or cancelled</option><option value="all" @selected($state==='all')>All</option></select></div>
 <div><button class="btn">Filter</button></div></form></div>
<div class="card"><h2>{{ $side==='buying' ? 'Buying and booking' : 'Offering and selling' }}</h2>
@if(!$rows)<p class="muted">Nothing here yet.</p>@else
<div style="overflow:auto"><table><thead><tr><th>Item</th><th>{{ $side==='buying' ? 'Supplier' : 'Customer shop' }}</th><th>What</th><th>Progress</th><th>Tracking</th><th>Latest update</th><th>Updated</th><th></th></tr></thead><tbody>
@foreach($rows as $row)<tr>
 <td><div class="ra-tt-type">{{ $row['type'] }}</div>{{ $row['ref'] }}</td>
 <td>{{ $row['other'] }}</td><td>{{ $row['what'] }}</td>
 <td><strong>{{ $row['status'] }}</strong>@include('ra.trade-tracking._stages', ['stages'=>$row['stages'],'stage'=>$row['stage']])</td>
 <td>{{ $row['tracking'] ?: '—' }}</td><td>{{ \Illuminate\Support\Str::limit($row['latest'] ?? '—', 80) }}</td><td>{{ $row['updated_at'] }}</td>
 <td><a class="btn light" href="{{ $row['url'] }}">Open</a></td></tr>@endforeach
</tbody></table></div>@endif</div>
@endsection
