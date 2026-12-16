@extends('ra.layout')
@section('title','Refurbishment #'.$job->id)
@section('topbar','Refurbishment')
@section('content')
<div class="page-head"><div><div class="eyebrow">REFURBISHMENT #{{ $job->id }}</div><h1>{{ $source->name ?? 'Device' }}</h1>
<p class="muted">IMEI / serial {{ $job->serial }} · cost so far £{{ number_format(($job->acquisition_pence + $job->parts_pence + $job->labour_pence) / 100, 2) }}
(bought £{{ number_format($job->acquisition_pence / 100, 2) }}, parts £{{ number_format($job->parts_pence / 100, 2) }}, labour £{{ number_format($job->labour_pence / 100, 2) }})</p></div>
<a class="btn light" href="{{ route('ra.refurb.index') }}">All devices</a></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
@if($job->status === 'done')<div class="alert success">Back in stock as Grade {{ $job->grade }}.</div>@endif
@if($job->status === 'scrapped')<div class="alert">Written off: {{ $job->close_reason }}</div>@endif

<div class="card"><h2>1. Tests</h2><form method="POST" action="{{ route('ra.refurb.checks', $job->id) }}">@csrf
<table class="table"><tbody>@foreach(config('ra_refurb.checks') as $key => $label)<tr><td>{{ $label }}</td><td>
@foreach(['pass' => 'Pass', 'fail' => 'Fail', 'n/a' => 'Not applicable'] as $v => $t)<label style="margin-right:10px"><input type="radio" name="checks[{{ $key }}]" value="{{ $v }}" @checked(($checks[$key] ?? null) === $v) @disabled(!$open)> {{ $t }}</label>@endforeach
</td></tr>@endforeach</tbody></table>
@if($open)<button class="btn" type="submit">Save tests</button>@endif</form></div>

<div class="card"><h2>2. Data wipe</h2>
@if($job->wiped_at)<p>Wiped {{ \Carbon\Carbon::parse($job->wiped_at)->format('d M Y H:i') }} · {{ $job->wipe_method }} · reference {{ $job->wipe_reference }}</p>@endif
@if($open)<form method="POST" action="{{ route('ra.refurb.wipe', $job->id) }}">@csrf
<label>Method<input name="method" maxlength="60" required value="{{ $job->wipe_method }}" placeholder="Factory reset with encryption, or wipe tool name"></label>
<label>Certificate or report reference<input name="reference" maxlength="120" required value="{{ $job->wipe_reference }}"></label>
<label><input type="checkbox" name="confirm" value="1" required> The previous owner's data and accounts have been removed</label>
<button class="btn" type="submit">Record wipe</button></form>@endif</div>

<div class="card"><h2>3. Parts used</h2>
@if($parts->isNotEmpty())<table class="table"><tbody>@foreach($parts as $p)<tr><td>{{ $p->name }} ({{ $p->sku }})</td><td>× {{ $p->quantity }}</td><td>£{{ number_format($p->quantity * $p->unit_cost_pence / 100, 2) }}</td></tr>@endforeach</tbody></table>@endif
@if($open)<form method="POST" action="{{ route('ra.refurb.part', $job->id) }}">@csrf
<label>Part SKU or barcode<input name="sku" data-camera-scan maxlength="120" required></label><label>Quantity<input type="number" name="quantity" min="1" max="50" value="1"></label>
<button class="btn light" type="submit">Use part</button></form>@endif</div>

<div class="card"><h2>4. Grade</h2>
@if($job->grade)<p>Grade {{ $job->grade }}@if($job->grade_notes) · {{ $job->grade_notes }}@endif</p>@endif
@if($open)<form method="POST" action="{{ route('ra.refurb.grade', $job->id) }}">@csrf
<label>Grade<select name="grade" required>@foreach(config('ra_refurb.grades') as $g => $label)<option value="{{ $g }}" @selected($job->grade === $g)>{{ $label }}</option>@endforeach</select></label>
<label>Notes (shown to staff, for example cosmetic marks)<textarea name="notes" maxlength="2000" rows="2">{{ $job->grade_notes }}</textarea></label>
<label>Labour (£)<input type="number" name="labour" min="0" max="10000" step="0.01" value="{{ number_format($job->labour_pence / 100, 2, '.', '') }}"></label>
<button class="btn" type="submit">Save grade</button></form>@endif</div>

@if($open && $job->status === 'grading')
<div class="card"><h2>5. Quality check and put on sale</h2><form method="POST" action="{{ route('ra.refurb.release', $job->id) }}">@csrf
<label>Sell as<select name="product_id" required>@foreach($products as $p)<option value="{{ $p->id }}" @selected($p->id == $job->source_product_id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></label>
<label><input type="checkbox" name="confirm" value="1" required> I checked this device and its grade</label>
<button class="btn" type="submit">Put back in stock</button>
<p class="muted">The quality check must be done by someone other than the person who started the refurbishment.</p></form></div>
@endif
@if($open && $canScrap)
<div class="card"><h2>Write off</h2><form method="POST" action="{{ route('ra.refurb.scrap', $job->id) }}">@csrf
<label>Reason<input name="reason" required minlength="3" maxlength="200" placeholder="For example: logic board fault, used for parts"></label>
<button class="btn light" type="submit">Write off device</button></form></div>
@endif
@endsection
