@extends('ra.layout')
@section('title', 'Device buying & selling prices')
@section('topbar', 'Product catalogue · Device buying & selling prices')
@section('content')
@php($gbp = fn ($p) => $p === null ? '—' : '£'.number_format($p / 100, 2))
@php($sideSources = $sources->filter(fn ($s) => in_array($s->price_type, config('ra_reference_prices.sides.'.$side), true))->values())
<div class="pagehead"><div><h1>Device buying &amp; selling prices</h1>
<p class="sub">Sell to us is what you pay when a customer sells you a device. Buy from us is your price when a customer buys one. Reference prices from approved sources are shown beside yours. Nothing changes until you check the preview and apply it, and every change can be undone. Saving a selling price never lists a device and never changes stock.</p></div></div>
<nav class="tabs" aria-label="Side"><a class="btn {{ $side === 'buy' ? '' : 'soft' }}" href="{{ route('ra.device-pricing', ['side' => 'buy']) }}">Sell to us (what you pay)</a> <a class="btn {{ $side === 'sell' ? '' : 'soft' }}" href="{{ route('ra.device-pricing', ['side' => 'sell']) }}">Buy from us (your prices)</a></nav>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($unlinked > 0)<div class="notice">{{ $unlinked }} of your devices aren't linked to the shared catalogue, so no reference prices show for them. Add them from the shared catalogue to link them.</div>@endif

@if($preview)
<div class="card" id="preview"><h2>Preview: {{ count($preview['lines']) }} {{ count($preview['lines']) === 1 ? 'price' : 'prices' }} would change</h2>
@if(count($preview['lines']))
<table class="table"><thead><tr><th>Device</th><th>Now</th><th>New</th><th>Reference</th></tr></thead><tbody>
@foreach($preview['lines'] as $l)<tr><td>{{ $l['label'] }}</td><td>{{ $gbp($l['old']) }}</td><td><strong>{{ $gbp($l['new']) }}</strong></td><td>{{ $gbp($l['ref_pence']) }} · {{ \Carbon\Carbon::parse($l['observed_at'])->format('j M H:i') }}</td></tr>@endforeach
</tbody></table>
<form method="POST" action="{{ route('ra.device-pricing.apply') }}">@csrf
<input type="hidden" name="fingerprint" value="{{ $preview['fingerprint'] }}">
@foreach(['side', 'source_id', 'adjust_type', 'adjust_value', 'round'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $previewInput[$k] }}">@endforeach
@foreach($previewInput['brands'] as $b)<input type="hidden" name="brands[]" value="{{ $b }}">@endforeach
@foreach($previewInput['model_ids'] as $m)<input type="hidden" name="model_ids[]" value="{{ $m }}">@endforeach
@if($previewInput['max_change_bps'] !== null)<input type="hidden" name="max_change_bps" value="{{ $previewInput['max_change_bps'] }}">@endif
<label><input type="checkbox" name="confirm" value="1" required> I've checked these prices</label>
<button class="btn">Apply {{ count($preview['lines']) }} {{ count($preview['lines']) === 1 ? 'price' : 'prices' }}</button></form>
<p class="tiny">If any price changes before you apply, you'll be asked to preview again.</p>
@else<p class="tiny">Nothing would change.</p>@endif
@if(count($preview['skipped']))<details><summary>{{ count($preview['skipped']) }} skipped</summary><ul>@foreach($preview['skipped'] as $s)<li>{{ $s['label'] }}: {{ $s['reason'] }}</li>@endforeach</ul></details>@endif
</div>@endif

<div class="card" id="bulk"><h2>Update {{ $side === 'buy' ? 'your Sell prices' : 'your Buy prices' }} from a reference</h2>
@if($sideSources->isEmpty())<p class="tiny">No approved {{ $side === 'buy' ? 'cash buyback' : 'retail' }} source yet. Repair Access approves sources after checking their terms.</p>@else
<form method="POST" action="{{ route('ra.device-pricing.preview') }}">@csrf<input type="hidden" name="side" value="{{ $side }}">
<div class="field"><label for="source_id">Source</label><select id="source_id" name="source_id">@foreach($sideSources as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label for="adjust_type">Adjust by</label><select id="adjust_type" name="adjust_type"><option value="percent">Percentage</option><option value="fixed">Fixed amount (£)</option></select>
<input name="adjust_amount" value="0" inputmode="decimal" aria-label="Amount" size="6"> <span class="tiny">e.g. -10 pays 10% under the reference</span></div>
<div class="field"><label for="round">Round to</label><select id="round" name="round"><option value="none">No rounding</option><option value="pound">Nearest pound</option><option value="ninety_nine">.99</option></select></div>
<div class="field"><label>Brands (leave all unticked for every brand)</label>@foreach($brands as $b)<label class="tiny"><input type="checkbox" name="brands[]" value="{{ $b }}"> {{ $b }}</label> @endforeach</div>
<button class="btn">Preview</button></form>@endif</div>

<div class="card" id="prices"><h2>{{ $side === 'buy' ? 'Your Sell prices (what you pay)' : 'Your Buy prices (what customers pay)' }}</h2>
@php($rows = $side === 'buy' ? $buy : $sell)
@if($rows->isEmpty())<p class="tiny">None yet.</p>@else
<table class="table"><thead><tr><th>Device</th><th>Storage</th>@if($side === 'sell')<th>Colour</th>@endif<th>Grade</th><th>Your price</th><th>References</th><th>Change</th></tr></thead><tbody>
@foreach($rows as $row)
@php($price = $side === 'buy' ? $row->offer_pence : $row->price_pence)
<tr><td>{{ $row->brand }} {{ $row->model }}</td><td>{{ $row->storage_gb ? $row->storage_gb.'GB' : 'Any' }}</td>@if($side === 'sell')<td>{{ $row->colour !== '' ? $row->colour : 'Any' }}</td>@endif<td>{{ $row->grade }}</td><td>{{ $gbp((int) $price) }}</td>
<td>@forelse($refFor((int) $row->device_id, $row->storage_gb ? (int) $row->storage_gb : null, $row->grade, $side) as $ref)<div class="tiny">{{ $ref['source'] }}: {{ $gbp($ref['pence']) }}, {{ \Carbon\Carbon::parse($ref['at'])->format('j M H:i') }}@if($ref['stale']) <strong>stale</strong>@endif @if($ref['link'])<a href="{{ $ref['link'] }}" rel="noopener noreferrer nofollow" target="_blank">view</a>@endif</div>@empty<span class="tiny">—</span>@endforelse</td>
<td><form method="POST" action="{{ route('ra.device-pricing.manual') }}">@csrf<input type="hidden" name="side" value="{{ $side }}">
@if($side === 'buy')<input type="hidden" name="valuation_id" value="{{ $row->id }}">@else<input type="hidden" name="device_id" value="{{ $row->device_id }}"><input type="hidden" name="storage_gb" value="{{ $row->storage_gb }}"><input type="hidden" name="colour" value="{{ $row->colour }}"><input type="hidden" name="grade" value="{{ $row->grade }}">@endif
<input name="price" inputmode="decimal" size="6" aria-label="New price in pounds" required> <button class="btn soft">Save</button></form></td></tr>
@endforeach
</tbody></table>@endif
@if($side === 'sell' && count($devices))
<details><summary>Add a Buy price</summary>
<form method="POST" action="{{ route('ra.device-pricing.manual') }}">@csrf<input type="hidden" name="side" value="sell">
<div class="field"><label for="device_id">Device</label><select id="device_id" name="device_id">@foreach($devices as $id => $d)<option value="{{ $id }}">{{ $d['brand'] }} {{ $d['model'] }}</option>@endforeach</select></div>
<div class="field"><label for="storage_gb">Storage (blank for any)</label><input id="storage_gb" name="storage_gb" placeholder="128 or 1TB"></div>
<div class="field"><label for="colour">Colour (blank for any)</label><input id="colour" name="colour" maxlength="80"></div>
<div class="field"><label for="grade">Grade</label><select id="grade" name="grade">@foreach($grades as $g)<option>{{ $g }}</option>@endforeach</select></div>
<div class="field"><label for="price">Price (£)</label><input id="price" name="price" inputmode="decimal" required></div>
<button class="btn">Save price</button></form></details>@endif
@if($side === 'buy')<p class="tiny">Sell prices are the same for every colour.</p>@endif
</div>

<div class="card" id="rules"><h2>Saved rules</h2>
<p class="tiny">A rule saves a source and adjustment so you can preview it again in one step. A daily rule runs each morning only while every reference is fresh, and never moves a price by more than its limit; otherwise it pauses and waits for you.</p>
@foreach($rules as $rule)<div class="tiny">{{ $rule->side === 'buy' ? 'Sell to us' : 'Buy from us' }} · {{ $rule->source }} · {{ $rule->adjust_type === 'percent' ? ($rule->adjust_value / 100).'%' : $gbp((int) $rule->adjust_value) }} · limit {{ $rule->max_change_bps / 100 }}% · {{ $rule->recurring ? 'daily' : 'when you run it' }} · {{ $rule->active ? 'on' : 'paused' }}@if($rule->paused_reason) ({{ $rule->paused_reason }})@endif
<form method="POST" action="{{ route('ra.device-pricing.rule-run', $rule->id) }}" style="display:inline">@csrf<button class="btn soft">Preview now</button></form>
<form method="POST" action="{{ route('ra.device-pricing.rule-toggle', $rule->id) }}" style="display:inline">@csrf<button class="btn soft">{{ $rule->active ? 'Pause' : 'Switch on' }}</button></form></div>@endforeach
@if($sideSources->isNotEmpty())
<details><summary>Save a rule for {{ $side === 'buy' ? 'Sell to us' : 'Buy from us' }}</summary>
<form method="POST" action="{{ route('ra.device-pricing.rule') }}">@csrf<input type="hidden" name="side" value="{{ $side }}">
<div class="field"><label>Source</label><select name="source_id">@foreach($sideSources as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label>Adjust by</label><select name="adjust_type"><option value="percent">Percentage</option><option value="fixed">Fixed amount (£)</option></select> <input name="adjust_amount" value="0" inputmode="decimal" size="6" aria-label="Amount"></div>
<div class="field"><label>Largest change allowed (%)</label><input name="max_change_percent" value="{{ config('ra_reference_prices.default_max_change_bps') / 100 }}" inputmode="decimal" size="4"></div>
<label class="tiny"><input type="checkbox" name="recurring" value="1"> Run every day</label>
<button class="btn">Save rule</button></form></details>@endif
</div>

<div class="card" id="runs"><h2>Recent changes</h2>
@if($runs->isEmpty())<p class="tiny">No changes yet.</p>@else
<table class="table"><thead><tr><th>When</th><th>Who</th><th>How</th><th>Changed</th><th></th></tr></thead><tbody>
@foreach($runs as $run)<tr><td>{{ \Carbon\Carbon::parse($run->created_at)->format('j M H:i') }}</td><td>{{ $run->by ?? 'Daily rule' }}</td><td>{{ ['manual' => 'By hand', 'recurring' => 'Daily rule', 'assistant' => 'Assistant'][$run->mode] ?? $run->mode }}</td>
<td>{{ $run->applied_count }} @if($run->skipped_count)<span class="tiny">({{ $run->skipped_count }} skipped)</span>@endif</td>
<td>@if($run->undone_at)<span class="tiny">Undone</span>@elseif($run->applied_count)<form method="POST" action="{{ route('ra.device-pricing.undo', $run->id) }}">@csrf<button class="btn soft">Undo</button></form>@endif</td></tr>@endforeach
</tbody></table>@endif</div>
@endsection
