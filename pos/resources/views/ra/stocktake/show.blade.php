@extends('ra.layout')
@section('title',$take->name)
@section('topbar','Stocktake')
@section('content')
<div class="page-head"><div><div class="eyebrow">STOCKTAKE #{{ $take->id }} · {{ strtoupper($take->status) }}</div><h1>{{ $take->name }}</h1>
<p class="muted">{{ $branch }} · the till stays open while you count.</p></div>
<a class="btn light" href="{{ route('ra.stocktake.index') }}">All stocktakes</a></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

@if($take->status === 'open')
<div class="card"><h2>Count</h2>
<form method="POST" action="{{ route('ra.stocktake.count', $take->id) }}" id="stocktake-count">@csrf
<label>Barcode, SKU or IMEI<input name="code" id="stocktake-code" data-camera-scan="submit" maxlength="120" required autofocus autocomplete="off"></label>
<label>Quantity<input type="number" name="quantity" min="0" max="100000" value="1" style="width:110px"></label>
<label><input type="radio" name="mode" value="add" @checked(session('lastMode', 'add') === 'add')> Add to count (scan each item)</label>
<label><input type="radio" name="mode" value="set" @checked(session('lastMode') === 'set')> Set the count (recount)</label>
<button class="btn" type="submit">Count</button></form>
<p class="muted">Count one product in one go. If its stock changes while you are counting it, the line is marked Recount: choose "Set the count" and count it again. For a tracked product with no devices on the shelf, enter its SKU with quantity 0 and "Set the count".</p></div>
@endif

<div class="card"><h2>Counted ({{ count($preview['rows']) }})</h2>
@if(!$preview['rows'])<p class="muted">Nothing counted yet. Products you do not count are not changed.</p>@else
<table class="table"><thead><tr><th>Product</th><th>Counted</th><th>Stock when counted</th><th>Stock now</th><th>Change on posting</th></tr></thead><tbody>
@foreach($preview['rows'] as $row)<tr>
<td>{{ $row['name'] }}<div class="muted">{{ $row['sku'] }}@if($row['serialized']) · tracked by IMEI @endif</div></td>
<td>{{ $row['counted'] }}</td><td>{{ $row['serialized'] ? '—' : $row['system_then'] }}</td><td>{{ $row['system_now'] }}</td>
<td>@if($row['recount'])<strong>Recount</strong>@elseif($row['change'] === 0)No change@else{{ $row['change'] > 0 ? '+' : '' }}{{ $row['change'] }}@endif
@if($row['missing'])<div class="muted">Not scanned: {{ implode(', ', $row['missing']) }}</div>@endif</td>
</tr>@endforeach</tbody></table>@endif
@if($preview['unknown'])<p><strong>Scanned but not in stock at this branch:</strong> {{ implode(', ', $preview['unknown']) }}. Check these devices by hand; posting does not add them.</p>@endif
</div>

@if($take->status === 'open' && $canLead)
<div class="card"><h2>Finish</h2>
<form method="POST" action="{{ route('ra.stocktake.post', $take->id) }}">@csrf
<label><input type="checkbox" name="confirm" value="1" required> Apply {{ $preview['changes'] }} change(s) to stock</label>
<button class="btn" type="submit" @disabled($preview['recounts'] > 0)>Post stocktake</button>
@if($preview['recounts'])<p class="muted">{{ $preview['recounts'] }} line(s) need a recount before posting.</p>@endif</form>
<form method="POST" action="{{ route('ra.stocktake.cancel', $take->id) }}" style="margin-top:8px">@csrf<button class="btn light" type="submit">Cancel stocktake</button></form></div>
@endif
@if($summary)<div class="card"><h2>Posted</h2><p>{{ count($summary['changed']) }} product(s) adjusted from {{ $summary['lines'] }} counted line(s).</p></div>@endif
@endsection
