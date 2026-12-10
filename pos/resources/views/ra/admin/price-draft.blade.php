@extends('ra.layout')
@section('title', 'Price draft '.$draft->id)
@section('topbar', 'Master catalogue · Price drafts')
@section('content')
<style>.pd-table td,.pd-table th{padding:6px 8px;text-align:left;vertical-align:top}.pd-change{background:#eef8f0}.pd-unmatched,.pd-ambiguous{background:#fff4e5}.pd-same{color:#667}</style>
<div class="pagehead"><div><h1>{{ $draft->label ?: 'Price draft '.$draft->id }}</h1><p class="sub">{{ $draft->row_count }} rows from {{ $draft->source }}. Saving this draft did not change any prices.</p></div><a class="btn soft" href="{{ route('ra.price-drafts') }}">All drafts</a></div>
@if(session('message'))<div class="notice" id="apply-result">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@if($draft->stock_rows_ignored)<div class="notice">{{ $draft->stock_rows_ignored }} rows also had stock quantities. Stock is not changed here: use the stock preview for each branch.</div>@endif
<div class="card"><h2>1. Choose the shop</h2>
<form method="GET" action="{{ route('ra.price-drafts.show', $draft->id) }}" class="form-grid">
<div class="field"><label for="shop">Shop</label><select id="shop" name="shop" required><option value="">Choose a shop</option>@foreach($shops as $s)<option value="{{ $s->id }}" @selected($shop && $shop->id === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div><button class="btn light">Show preview</button></div></form>
<p class="tiny">Choice: <strong>Shop prices</strong>. This updates the chosen shop's normal prices only. Other shops are not changed.</p></div>
@if($preview)
<div class="card" id="price-preview"><h2>2. Check old → new prices in {{ $shop->name }}</h2>
<p id="preview-counts">{{ $preview['counts']['change'] }} to change · {{ $preview['counts']['same'] }} already the same · {{ $preview['counts']['unmatched'] }} not found · {{ $preview['counts']['ambiguous'] }} need more detail</p>
<p class="tiny" id="branch-note">Branches in this shop: {{ implode(', ', $preview['branches']) ?: 'none' }}. This shop has no branch-level prices, so every branch uses these shop prices. Rows that are not found or need more detail are skipped.</p>
<table class="pd-table"><thead><tr><th>Row</th><th>Type</th><th>Item</th><th>Old</th><th>New</th><th>Result</th></tr></thead><tbody>
@foreach($preview['lines'] as $l)<tr class="pd-{{ $l['status'] }}" data-row="{{ $l['row'] }}" data-status="{{ $l['status'] }}"><td>{{ $l['row'] }}</td><td>{{ ['repair'=>'Repair','sale'=>'Sale','buyback'=>'Buyback'][$l['type']] }}</td><td>{{ $l['label'] }}</td>
<td>{{ $l['old'] === null ? '—' : '£'.number_format($l['old']/100, 2) }}</td><td>£{{ number_format($l['new']/100, 2) }}</td>
<td>{{ ['change'=>'Will change','same'=>'No change','unmatched'=>'Not found','ambiguous'=>'Need more detail'][$l['status']] }}@if($l['note'])<br><span class="tiny">{{ $l['note'] }}</span>@endif</td></tr>@endforeach
</tbody></table></div>
<div class="card" id="apply-card"><h2>3. Apply</h2>
@if($alreadyApplied)<p>This draft was already applied to {{ $shop->name }}.</p>
@elseif($preview['counts']['change'] === 0)<p>Nothing to change in this shop.</p>
@else
<form method="POST" action="{{ route('ra.price-drafts.apply', $draft->id) }}">@csrf
<input type="hidden" name="shop" value="{{ $shop->id }}"><input type="hidden" name="fingerprint" value="{{ $preview['fingerprint'] }}">
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="confirm" value="1" required style="width:18px;height:18px;min-height:0"> Change {{ $preview['counts']['change'] }} prices in {{ $shop->name }} as shown above</label>
<p class="tiny">Prices are checked again before anything changes. Sales already made and accepted quotes keep their prices. Stock is not changed.</p>
<button class="btn">Apply to {{ $shop->name }}</button></form>
@endif</div>
@endif
@if($applied->isNotEmpty())<div class="card" id="applied-history"><h2>Applied</h2>
@foreach($applied as $a)<details><summary>{{ $a->shop }}: {{ $a->changed_count }} prices · {{ \Carbon\Carbon::parse($a->created_at)->format('j M Y H:i') }} · {{ $a->by }}</summary>
<table class="pd-table"><tbody>@foreach(json_decode($a->changes, true) as $c)<tr><td>{{ $c['item'] }}</td><td>{{ $c['old'] === null ? '—' : '£'.number_format($c['old']/100, 2) }} → £{{ number_format($c['new']/100, 2) }}</td></tr>@endforeach</tbody></table></details>@endforeach</div>@endif
@endsection
