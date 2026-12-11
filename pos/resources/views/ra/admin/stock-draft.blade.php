@extends('ra.layout')
@section('title', 'Stock draft '.$draft->id)
@section('topbar', 'Master catalogue · Stock drafts')
@section('content')
<style>.sd-table td,.sd-table th{padding:6px 8px;text-align:left;vertical-align:top}.sd-change{background:#eef8f0}.sd-not_selected{color:#667}.sd-same{color:#445}</style>
<div class="pagehead"><div><h1>{{ $draft->name }}</h1><p class="sub">Draft {{ $draft->id }} · {{ $draft->row_count }} rows · {{ $draft->source }}@if($draft->source_name) ({{ $draft->source_name }})@endif. Saving this draft did not change stock anywhere.</p></div><a class="btn soft" href="{{ route('ra.stock-drafts') }}">All drafts</a></div>
@if(session('message'))<div class="notice" id="apply-result">{{ session('message') }}@if(session('receipt')) <a href="{{ route('ra.stock-drafts.receipt', session('receipt')) }}" id="receipt-link">Download receipt</a>@endif</div>@endif
@if(session('draft_error'))<div class="notice error" role="alert" id="draft-error">{{ session('draft_error') }}</div>
@if(session('draft_issues'))<table class="sd-table"><tbody>@foreach(session('draft_issues') as $i)<tr><td>{{ $i['line'] ?: '' }}</td><td>{{ $i['sku'] }}</td><td>{{ $i['branch'] }}</td><td>{{ $i['reason'] }}</td></tr>@endforeach</tbody></table>@endif
@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><h2>1. Choose the shop and branches</h2>
<form method="GET" action="{{ route('ra.stock-drafts.show', $draft->id) }}" class="form-grid" id="scope-form">
<div class="field"><label for="shop">Shop</label><select id="shop" name="shop" required onchange="this.form.submit()"><option value="">Choose a shop</option>@foreach($shops as $s)<option value="{{ $s->id }}" @selected($shop && $shop->id === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
@if($shop)<fieldset class="field"><legend>Branches</legend>@foreach($branches as $b)<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="branches[]" value="{{ $b->id }}" @checked(in_array($b->id, $chosen)) style="width:18px;height:18px;min-height:0"> {{ $b->name }}</label>@endforeach</fieldset>
<div><button class="btn light">Show preview</button></div>@endif</form>
<p class="tiny">{{ $draft->has_branch_column ? 'Each row goes to the branch named in the file. Rows for branches you do not tick are left out.' : 'This file has no branch column: choose exactly one branch. The quantities are never copied into several branches.' }}</p></div>
@if($previewError)<div class="notice error" role="alert">{{ $previewError }}</div>@endif
@if($preview)
<div class="card" id="stock-preview"><h2>2. Check current → new quantities in {{ $shop->name }}</h2>
<p id="preview-counts">{{ $preview['counts']['change'] }} to change · {{ $preview['counts']['same'] }} already the same · {{ $preview['counts']['not_selected'] }} for branches not chosen · {{ $preview['counts']['issues'] }} problems</p>
@if($preview['unchanged_branches']->isNotEmpty())<p class="tiny" id="untouched">Not changed: {{ $preview['unchanged_branches']->pluck('name')->implode(', ') }}.</p>@endif
@if($preview['issues'])<div class="notice error" role="alert" id="preview-issues"><strong>Fix these before applying.</strong><table class="sd-table"><thead><tr><th>Row</th><th>SKU</th><th>Branch</th><th>Problem</th></tr></thead><tbody>@foreach($preview['issues'] as $i)<tr data-line="{{ $i['line'] }}"><td>{{ $i['line'] ?: '—' }}</td><td>{{ $i['sku'] }}</td><td>{{ $i['branch'] }}</td><td>{{ $i['reason'] }}</td></tr>@endforeach</tbody></table></div>@endif
<table class="sd-table"><thead><tr><th>Row</th><th>Branch</th><th>SKU</th><th>IMEI</th><th>Current</th><th>New</th><th>Reserved</th><th>Result</th></tr></thead><tbody>
@foreach($preview['rows'] as $l)<tr class="sd-{{ $l['status'] }}" data-line="{{ $l['line'] }}" data-status="{{ $l['status'] }}"><td>{{ $l['line'] }}</td><td>{{ $l['branch'] }}</td><td>{{ $l['sku'] }}</td><td>{{ $l['imei'] }}</td><td>{{ $l['current'] ?? '—' }}</td><td>{{ $l['proposed'] }}</td><td>{{ $l['reserved'] ?: '' }}</td><td>{{ ['change'=>'Will change','same'=>'No change','not_selected'=>'Branch not chosen'][$l['status']] }}</td></tr>@endforeach
</tbody></table></div>
<div class="card" id="apply-card"><h2>3. Confirm</h2>
@if(!$preview['can_apply'])<p>Nothing can be applied until the problems above are fixed.</p>
@else
<form method="POST" action="{{ route('ra.stock-drafts.apply', $draft->id) }}">@csrf
<input type="hidden" name="shop" value="{{ $shop->id }}">@foreach($preview['branch_ids'] as $b)<input type="hidden" name="branches[]" value="{{ $b }}">@endforeach<input type="hidden" name="fingerprint" value="{{ $preview['fingerprint'] }}">
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="confirm" value="1" required style="width:18px;height:18px;min-height:0"> Set these {{ $preview['counts']['change'] + $preview['counts']['same'] }} stock counts in {{ $preview['branches']->pluck('name')->implode(', ') }} ({{ $shop->name }}) exactly as shown</label>
<p class="tiny">Stock is checked again before anything changes. If anything moved since this preview, nothing is changed and you review again. You get a receipt.</p>
<button class="btn">Apply to {{ $preview['branches']->count() === 1 ? $preview['branches']->first()->name : $preview['branches']->count().' branches' }}</button></form>
@endif</div>
@endif
@if($applied->isNotEmpty())<div class="card" id="applied-history"><h2>Applied</h2><ul>
@foreach($applied as $a)<li>{{ $a->shop }}: {{ $a->changed_count }} lines changed · {{ \Carbon\Carbon::parse($a->created_at)->format('j M Y H:i') }} · {{ $a->by }} · <a href="{{ route('ra.stock-drafts.receipt', $a->id) }}">Receipt {{ $a->id }}</a></li>@endforeach</ul></div>@endif
<div class="card"><h2>Rows in this draft</h2><table class="sd-table"><thead><tr><th>Row</th><th>Branch</th><th>SKU</th><th>IMEI</th><th>Quantity</th></tr></thead><tbody>
@foreach(array_slice($rows, 0, 500) as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['branch'] }}</td><td>{{ $r['sku'] }}</td><td>{{ $r['imei'] }}</td><td>{{ $r['quantity'] }}</td></tr>@endforeach
</tbody></table>@if(count($rows) > 500)<p class="tiny">First 500 of {{ count($rows) }} rows shown.</p>@endif</div>
@endsection
