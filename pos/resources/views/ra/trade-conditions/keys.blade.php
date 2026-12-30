@extends('ra.layout')
@section('title','Review trade-in identities')
@section('topbar','Trade-in conditions')
@section('content')
<h1>PhoneLabs · Review trade-in identities</h1>
@if($action==='read')
<p role="status">{{ $blocked }} Compare the saved details with the proposed match. Nothing on this screen changes prices, identities, stock or website visibility.</p>
<p>{{ count($rows) }} stale identities · {{ collect($rows)->filter(fn($row) => $row['v']->active)->count() }} active</p>
@else
<p>Confirm only offers you recognise, including the exact price and customer criteria. Restoring a match may immediately list it on PhoneLabs testweb. The identity is shared by any future shop catalogue. Prices, stock and publication settings stay unchanged.</p>
<p>{{ count($rows) }} {{ $action === 'select' ? 'stale identities' : 'selected offers' }} · Review expires in 20 minutes.</p>
<form method="post" action="{{ route('ra.sell.conditions.keys') }}">
@if($blocked)<p role="status">{{ $blocked }}</p>@endif
@csrf
<input type="hidden" name="action" value="{{ $action }}">
<input type="hidden" name="ticket" value="{{ $ticket }}">
@endif
@foreach($rows as $id=>$row)
@php($v=$row['v'])
@php($m=$row['model'])
@php($c=$row['condition'])
<section class="card" style="overflow-wrap:anywhere">
<h2>#{{ $id }} · {{ $m?->type_name }} {{ $m?->brand_name }} {{ $m?->model ?? 'Missing model' }} (model #{{ $v->device_id }})</h2>
<p>Storage {{ $v->storage_gb ?? 'unspecified' }} GB · RAM {{ $v->memory_gb ?? 'unspecified' }} GB · Colour {{ $v->colour ?? 'unspecified' }} · Grade {{ $v->grade }}</p>
<p>Saved condition {{ $v->condition }} · Mapped to {{ $c['name'] ?? 'missing' }} #{{ $v->trade_condition_id }}</p>
<p>Condition criteria · {{ implode(' · ', $c['bullets'] ?? []) ?: 'None saved' }}</p>
<p>Customer criteria · {{ implode(' · ', $row['words']) ?: 'No extra criteria saved' }}</p>
<p><strong>£{{ intdiv($v->offer_pence,100) }}.{{ sprintf('%02d',$v->offer_pence%100) }}</strong> · {{ $v->active?'Active':'Inactive' }} · Website {{ $v->publish_website?'on':'off' }} · {{ $v->ask_quote?'Quote only':'Priced' }}</p>
<p>Saved <code>{{ $v->condition_variant_key }}</code><br>Proposed <code>{{ $row['key'] }}</code></p>
@if($row['errors'])
<strong>Blocked · {{ implode(' · ',$row['errors']) }}</strong>
@else
<p>Model and condition eligible. No duplicate, occupied key or pending legacy conflict.</p>
@if($blocked)
<span>Read only</span>
@elseif($action==='select')
<label><input type="checkbox" name="ids[]" value="{{ $id }}"> Review offer #{{ $id }}</label>
@else
<input type="hidden" name="ids[]" value="{{ $id }}">
@endif
@endif
</section>
@endforeach
@if($action==='read')
<a class="btn light" href="{{ route('ra.sell.conditions.index') }}">Back to conditions</a>
@else
@if($rows && !$blocked)
@if($action==='apply')
<p style="overflow-wrap:anywhere">Review digest <code>{{ $digest }}</code></p>
<label><input type="checkbox" name="confirmed" required value="1"> I approve every displayed offer, its criteria, exact price and existing website visibility.</label>
<button class="btn">Restore only these {{ count($rows) }} matches</button>
@else
<button class="btn">Preview selected matches</button>
@endif
@endif
<a class="btn light" href="{{ route('ra.sell.conditions.index') }}">Cancel</a>
</form>
@foreach($history as $entry)
<form method="post" class="card" action="{{ route('ra.sell.conditions.keys') }}">
@csrf
<input type="hidden" name="action" value="undo">
<input type="hidden" name="batch" value="{{ $entry['id'] }}">
<input type="hidden" name="ticket" value="{{ $entry['ticket'] }}">
<p>Batch #{{ $entry['id'] }} · {{ $entry['at'] }} · Offers {{ implode(', ',$entry['ids']) }}</p>
<label><input required type="checkbox" name="confirmed" value="1"> Restore the earlier keys and withdraw these matches if unchanged.</label>
<button class="btn light">Undo batch #{{ $entry['id'] }}</button>
</form>
@endforeach
@endif
@endsection
