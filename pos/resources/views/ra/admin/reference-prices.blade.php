@extends('ra.layout')
@section('title', 'Device catalogue & reference prices')
@section('topbar', 'Master catalogue · Device catalogue & reference prices')
@section('content')
@php($gbp = fn ($p) => '£'.number_format($p / 100, 2))
@php($types = \App\Services\DevicePricing\RaReferencePrices::PRICE_TYPES)
@php($uses = \App\Services\DevicePricing\RaReferencePrices::USES)
<div class="pagehead"><div><h1>Device catalogue &amp; reference prices</h1>
<p class="sub">Reference prices help shops set buyback offers and selling prices. Cash buyback, voucher and retail prices are kept apart. Nothing is fetched automatically: rows are entered here, by CRM staff or by Paperclip, and each row waits for review. Shops' own prices change only when a shop applies them.</p></div>
<a class="btn soft" href="{{ route('ra.master.manage') }}">Back to catalogue</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card" id="sources"><h2>Price sources</h2>
<p class="tiny">A source is used only after a Super Admin records how its terms or licence allow this use, then approves it and picks what it may be used for. Check the exact business name and website first.</p>
<table class="table"><thead><tr><th>Source</th><th>Price type</th><th>Status</th><th>Allowed uses</th><th>Last accepted data</th></tr></thead><tbody>
@foreach($sources as $s)
<tr><td>{{ $s->name }}@if($s->url)<div class="tiny">{{ $s->url }}</div>@endif</td><td>{{ $types[$s->price_type] ?? $s->price_type }}</td>
<td>{{ ucfirst($s->status) }}@if($s->licence_checked_at)<div class="tiny">Terms checked {{ \Carbon\Carbon::parse($s->licence_checked_at)->format('j M Y') }}</div>@endif</td>
<td>{{ collect(json_decode($s->allowed_uses ?: '[]', true))->map(fn ($u) => $uses[$u] ?? $u)->join(', ') ?: 'None' }}</td>
<td>@if($s->last_success_at){{ \Carbon\Carbon::parse($s->last_success_at)->format('j M H:i') }}@else<span class="tiny">Never</span>@endif</td></tr>
@if($isSuper)<tr><td colspan="5"><details><summary class="tiny">Edit {{ $s->name }}</summary>
<form method="POST" action="{{ route('ra.reference-prices.source', $s->id) }}">@csrf
<div class="field"><label>Name</label><input name="name" value="{{ $s->name }}" maxlength="120"></div>
<div class="field"><label>Website (https://)</label><input name="url" value="{{ $s->url }}" maxlength="255"></div>
<div class="field"><label>How the terms or licence allow this use</label><textarea name="licence_note" rows="2" maxlength="2000">{{ $s->licence_note }}</textarea></div>
<div class="field"><label>Allowed uses</label>@foreach($uses as $k => $label)<label class="tiny"><input type="checkbox" name="allowed_uses[]" value="{{ $k }}" @checked(in_array($k, json_decode($s->allowed_uses ?: '[]', true)))> {{ $label }}</label> @endforeach</div>
<div class="field"><label>Status</label><select name="status">@foreach(['proposed' => 'Proposed', 'approved' => 'Approved', 'paused' => 'Paused'] as $k => $label)<option value="{{ $k }}" @selected($s->status === $k)>{{ $label }}</option>@endforeach</select></div>
<button class="btn">Save source</button></form></details></td></tr>@endif
@endforeach
</tbody></table></div>

<div class="card" id="enter"><h2>Enter reference prices</h2>
<p class="tiny">Paste CSV with a header row. Needed: <code>model,grade,price_pence</code>. Optional: <code>brand,storage,currency,region,link,observed_at</code>. Grades: {{ implode(', ', \App\Services\DevicePricing\RaReferencePrices::grades()) }}. Rows that don't match exactly one catalogue model and grade are kept as unmatched and never used.@if($agentOn) Paperclip can also send rows to the hand-off address with its token.@endif</p>
<form method="POST" action="{{ route('ra.reference-prices.store') }}">@csrf
<div class="field"><label for="source_id">Source</label><select id="source_id" name="source_id" required>@foreach($sources->where('status', '!=', 'paused') as $s)<option value="{{ $s->id }}">{{ $s->name }} · {{ $types[$s->price_type] ?? $s->price_type }}</option>@endforeach</select></div>
<div class="field"><label for="csv">Rows</label><textarea id="csv" name="csv" rows="6" required placeholder="brand,model,storage,grade,price_pence,link">{{ old('csv') }}</textarea></div>
<button class="btn">Save for review</button></form></div>

<div class="card" id="review"><h2>Waiting for review ({{ $pending->count() }})</h2>
@if($pending->isEmpty())<p class="tiny">Nothing waiting.</p>@else
<form method="POST" action="{{ route('ra.reference-prices.review') }}">@csrf
<table class="table"><thead><tr><th></th><th>Source</th><th>As entered</th><th>Catalogue match</th><th>Storage</th><th>Grade</th><th>Price</th><th>Seen</th></tr></thead><tbody>
@foreach($pending as $p)<tr><td><input type="checkbox" name="ids[]" value="{{ $p->id }}" @checked($p->match_status === 'matched')></td><td>{{ $p->source }}</td>
<td>{{ trim(($p->raw_brand ? $p->raw_brand.' ' : '').$p->raw_model) }}</td>
<td>@if($p->match_status === 'matched'){{ $p->model_name }}@else<strong>{{ $p->match_status === 'ambiguous' ? 'More than one model' : 'Unmatched' }}</strong>@endif</td>
<td>{{ $p->storage_gb ? $p->storage_gb.'GB' : '—' }}</td><td>{{ $p->grade }}</td><td>{{ $gbp($p->price_pence) }} {{ $p->currency !== 'GBP' ? $p->currency : '' }}</td>
<td>{{ \Carbon\Carbon::parse($p->observed_at)->format('j M H:i') }} · {{ $p->entered_via }}</td></tr>@endforeach
</tbody></table>
<button class="btn" name="decision" value="accepted">Accept ticked (matched only)</button> <button class="btn soft" name="decision" value="rejected">Reject ticked</button></form>@endif</div>

<div class="card" id="current"><h2>Latest accepted prices</h2>
@if($recent->isEmpty())<p class="tiny">None yet.</p>@else
<table class="table"><thead><tr><th>Source</th><th>Model</th><th>Storage</th><th>Grade</th><th>Price</th><th>Seen</th></tr></thead><tbody>
@foreach($recent as $p)<tr><td>{{ $p->source }}</td><td>{{ $p->model_name }}</td><td>{{ $p->storage_gb ? $p->storage_gb.'GB' : '—' }}</td><td>{{ $p->grade }}</td><td>{{ $gbp($p->price_pence) }}</td>
<td>{{ \Carbon\Carbon::parse($p->observed_at)->format('j M H:i') }}@if(\App\Services\DevicePricing\RaReferencePrices::stale($p)) <strong>Stale</strong>@endif @if($p->link)<a href="{{ $p->link }}" rel="noopener noreferrer nofollow" target="_blank">Source</a>@endif</td></tr>@endforeach
</tbody></table>@endif</div>

<div class="card" id="devices"><h2>Device details</h2>
<p class="tiny">Released devices only. Loading the device list adds draft catalogue entries with storage and, where known, colours. Check each model against the maker's specification page, add colours and a rights-cleared picture (in the master catalogue gallery, with its credit), then publish it from the master catalogue.</p>
@if($isSuper)<form method="POST" action="{{ route('ra.reference-prices.seed') }}">@csrf<button class="btn soft">Load the released-device list as drafts</button></form>@endif
<form method="GET" action="{{ route('ra.reference-prices') }}#devices"><div class="field"><label for="brand">Brand</label><select id="brand" name="brand" onchange="this.form.submit()"><option value="">All brands</option>@foreach($brands as $b)<option @selected($brand === $b)>{{ $b }}</option>@endforeach</select></div></form>
<table class="table"><thead><tr><th>Model</th><th>Year</th><th>Storage</th><th>Colours</th><th>Checked</th><th>Published</th></tr></thead><tbody>
@foreach($details as $m)<tr><td>{{ $m->name }}</td><td>{{ $m->release_year }}</td>
<td>{{ collect(json_decode($m->storage_options ?: '[]', true))->map(fn ($g) => $g >= 1024 ? ($g / 1024).'TB' : $g.'GB')->join(', ') }}</td>
<td>{{ collect(json_decode($m->colours ?: '[]', true))->join(', ') ?: '—' }}</td><td>{{ $m->specs_checked_at ? 'Yes' : 'Not yet' }}</td><td>{{ $m->published ? 'Yes' : 'Draft' }}</td></tr>
@if($isSuper)<tr><td colspan="6"><details><summary class="tiny">Check {{ $m->name }}</summary>
<form method="POST" action="{{ route('ra.reference-prices.specs', $m->id) }}">@csrf
<div class="field"><label>Storage (comma-separated, e.g. 128, 256, 1TB)</label><input name="storage" value="{{ collect(json_decode($m->storage_options ?: '[]', true))->map(fn ($g) => $g >= 1024 ? ($g / 1024).'TB' : $g)->join(', ') }}"></div>
<div class="field"><label>Colours (comma-separated)</label><input name="colours" value="{{ collect(json_decode($m->colours ?: '[]', true))->join(', ') }}"></div>
<label class="tiny"><input type="checkbox" name="checked" value="1" @checked($m->specs_checked_at)> Checked against the maker's specification page</label>
<button class="btn">Save</button></form></details></td></tr>@endif
@endforeach
</tbody></table></div>
@endsection
