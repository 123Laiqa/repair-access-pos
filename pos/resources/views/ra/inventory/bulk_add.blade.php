@extends('ra.layout')
@section('title', 'Bulk stock add')
@section('topbar', 'Bulk stock add')
@section('content')
<div class="pagehead"><div><span class="eyebrow">Stock</span><h1>Bulk stock add</h1>
<p class="sub">Add many products to one branch at once. Parts and accessories: SKU and quantity. Devices: one row per device with its IMEI. You see every row before anything is added, and the stock is added on top of what the branch already has.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="card">
<form method="post" action="{{ route('ra.stock.bulk-add.preview') }}">@csrf
<div class="form-grid">
<div class="field"><label for="bs-branch">Branch</label><select id="bs-branch" name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id', $branch->id ?? 0) === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="bs-reason">Reason</label><select id="bs-reason" name="reason">@foreach($reasons as $k => $n)<option value="{{ $k }}" @selected(old('reason', $reason ?? 'purchase') === $k)>{{ $n }}</option>@endforeach</select></div>
</div>
<div class="field"><label for="bs-lines">Rows (up to 300)</label><textarea id="bs-lines" name="lines" rows="10" maxlength="30000" spellcheck="false" required placeholder="SCR-IP13, 20&#10;CASE-01, 50&#10;PH-1, 356000000000021">{{ old('lines', $lines ?? '') }}</textarea>
<small>One row per line. Separate the values with a comma, a tab or a space.</small></div>
<button class="btn" type="submit">Check list</button>
</form>
</div>

@if($check)
<div class="card">
<h2>Preview: {{ $branch->name }}</h2>
<p>{{ $check['ready'] }} ready ({{ $check['units'] }} {{ $check['units'] === 1 ? 'unit' : 'units' }}), {{ $check['problems'] }} need attention.</p>
<div class="table-wrap"><table><thead><tr><th>Row</th><th>SKU</th><th>Product</th><th>IMEI</th><th>Now in stock</th><th>Add</th><th>Result</th></tr></thead><tbody>
@foreach($check['rows'] as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['sku'] }}</td><td>{{ $r['name'] ?? '—' }}</td><td>{{ $r['serial'] ?: '—' }}</td><td>{{ $r['current'] ?? '—' }}</td><td>{{ $r['status'] === 'ok' ? $r['quantity'] : '' }}</td><td style="color:{{ $r['status'] === 'ok' ? '#067647' : '#b42318' }}">{{ $r['message'] }}</td></tr>@endforeach
</tbody></table></div>
@if($check['problems'] === 0)
<form method="post" action="{{ route('ra.stock.bulk-add.confirm') }}">@csrf
<input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="reason" value="{{ $reason }}">
<input type="hidden" name="batch" value="{{ $check['batch'] }}"><input type="hidden" name="fingerprint" value="{{ $check['fingerprint'] }}">
<textarea name="lines" hidden>{{ $lines }}</textarea>
<button class="btn" type="submit">Add {{ $check['units'] }} {{ $check['units'] === 1 ? 'unit' : 'units' }} to {{ $branch->name }}</button>
</form>
@else
<p class="tiny">Fix or remove the rows that need attention above, then check the list again. Nothing has been added.</p>
@endif
</div>
@endif
@endsection
