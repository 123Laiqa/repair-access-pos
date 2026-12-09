@extends('ra.layout')
@section('title','Stock request ' . $req->reference)
@section('topbar','Stock requests')
@section('content')
@php
  $srStates = ['requested' => ['Waiting for approval', 'pill warn'], 'approved' => ['Approved — to send', 'pill'], 'in_transit' => ['On the way', 'pill'],
    'received' => ['Received', 'pill ok'], 'disputed' => ['Problem reported', 'pill warn'], 'rejected' => ['Rejected', 'pill'], 'cancelled' => ['Cancelled', 'pill']];
  $branchName = fn ($id) => $branches[$id] ?? ('Branch #' . $id);
  $when = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('j M Y H:i') : null;
  $steps = array_filter([
    ['Requested', $req->created_at, $req->created_by, $req->note],
    ['Approved', $req->approved_at, $req->approved_by, null],
    ['Sent', $req->dispatched_at, $req->dispatched_by, null],
    ['Problem reported', $req->disputed_at, $req->disputed_by, $req->problem_note],
    ['Received', $req->received_at, $req->received_by, null],
    ['Settled by owner', $req->resolved_at, $req->resolved_by, null],
    [ucfirst($req->state), in_array($req->state, ['rejected', 'cancelled'], true) ? $req->closed_at : null, $req->closed_by, $req->close_reason],
  ], fn ($s) => $s[1]);
  $holdLabel = ['held' => 'Held until sent', 'consumed' => 'Used when sent', 'released' => 'Released'];
@endphp
<div class="pagehead"><div><div class="eyebrow">Stock request</div><h1>{{ $req->reference }}</h1>
<p class="sub">{{ $branchName($req->source_branch_id) }} → {{ $branchName($req->requesting_branch_id) }} · <span class="{{ $srStates[$req->state][1] ?? 'pill' }}">{{ $srStates[$req->state][0] ?? $req->state }}</span></p></div>
<a class="btn light" href="{{ route('ra.stock-requests.index') }}">All requests</a></div>

<section class="card" style="margin-bottom:18px"><h2>Products</h2>
<div class="table-wrap"><table><thead><tr><th>Product</th><th>Asked for</th><th>Approved</th><th>Received</th><th>Stock hold</th></tr></thead><tbody>
@foreach($req->lines as $l)
@php($h = $req->holds[$l->ra_product_id] ?? null)
<tr><td>{{ $l->product_name }}<div class="table-sub">{{ $l->sku }}{{ $l->serialized ? ' · tracked by serial' : '' }}</div></td>
<td>{{ $l->requested_qty }}</td>
<td>{{ $l->approved_qty ?? '—' }}@if($l->approval_reason)<div class="table-sub">{{ $l->approval_reason }}</div>@endif</td>
<td>{{ $l->received_qty ?? '—' }}@if($l->returned_qty)<div class="table-sub">{{ $l->returned_qty }} returned</div>@endif @if($l->written_off_qty)<div class="table-sub">{{ $l->written_off_qty }} written off</div>@endif</td>
<td>@if($h){{ $h->status === 'held' && now()->greaterThan($h->expires_at) ? 'Expired — no longer held' : ($holdLabel[$h->status] ?? $h->status) }}@if($h->status === 'held')<div class="table-sub">{{ $h->quantity }} until {{ $when($h->expires_at) }}</div>@elseif($h->released_reason)<div class="table-sub">{{ ucfirst($h->released_reason) }}</div>@endif @else — @endif</td></tr>
@endforeach
</tbody></table></div></section>

@if(in_array('approve', $can, true))
<section class="card" style="margin-bottom:18px"><h2>Approve</h2>
<p class="tiny">Approve what you can spare. If you send fewer than asked, say why. Approved units are held at {{ $branchName($req->source_branch_id) }} until you send them.</p>
<form method="POST" action="{{ route('ra.stock-requests.approve', $req->id) }}">@csrf
<div class="table-wrap"><table><thead><tr><th>Product</th><th style="width:120px">Approve</th><th>Reason if fewer</th></tr></thead><tbody>
@foreach($req->lines as $l)<tr><td>{{ $l->product_name }} <span class="tiny">(asked {{ $l->requested_qty }})</span></td>
<td><input type="number" name="approved[{{ $l->ra_product_id }}]" min="0" max="{{ $l->requested_qty }}" value="{{ old('approved.' . $l->ra_product_id, $l->requested_qty) }}" aria-label="Approve quantity for {{ $l->product_name }}"></td>
<td><input name="reasons[{{ $l->ra_product_id }}]" maxlength="250" value="{{ old('reasons.' . $l->ra_product_id) }}" aria-label="Reason for {{ $l->product_name }}"></td></tr>@endforeach
</tbody></table></div>
<button class="btn" type="submit">Approve and hold stock</button></form></section>
@endif

@if(in_array('dispatch', $can, true))
<section class="card" style="margin-bottom:18px"><h2>Send</h2>
<p class="tiny">Mark as sent once the stock leaves {{ $branchName($req->source_branch_id) }}. It is taken off this branch's stock now and added to {{ $branchName($req->requesting_branch_id) }} when they confirm receipt.</p>
<form method="POST" action="{{ route('ra.stock-requests.dispatch', $req->id) }}">@csrf
@foreach($req->lines as $l)@if($l->serialized && (int) $l->approved_qty > 0)
<fieldset class="field" style="border:1px solid var(--stroke);border-radius:10px;padding:10px"><legend>{{ $l->product_name }}: choose {{ $l->approved_qty }} serial {{ \Illuminate\Support\Str::plural('number', (int) $l->approved_qty) }}</legend>
@forelse($serials[$l->ra_product_id] ?? [] as $sn)<label class="check-row" style="display:inline-flex;gap:6px;margin:4px 12px 4px 0"><input type="checkbox" name="serials[{{ $l->ra_product_id }}][]" value="{{ $sn }}"> {{ $sn }}</label>
@empty<p class="muted">No serials of this product are in stock at the sending branch.</p>@endforelse</fieldset>
@endif @endforeach
<button class="btn" type="submit" onclick="return confirm('Mark this stock as sent?')">Mark as sent</button></form></section>
@endif

@if(in_array('receive', $can, true))
<section class="card" style="margin-bottom:18px"><h2>Receive</h2>
<p class="tiny">Check the delivery against the approved quantities above.</p>
<form method="POST" action="{{ route('ra.stock-requests.receive', $req->id) }}" style="margin-bottom:14px">@csrf<button class="btn" type="submit">Everything arrived — add to stock</button></form>
<details class="details"><summary>Something's wrong with the delivery</summary>
<form method="POST" action="{{ route('ra.stock-requests.problem', $req->id) }}">@csrf
<div class="field"><label for="sr-problem">What was wrong?</label><input id="sr-problem" name="note" required maxlength="500"></div>
<button class="btn danger" type="submit">Report a problem</button></form></details></section>
@endif

@if(in_array('resolve', $can, true))
<section class="card" style="margin-bottom:18px"><h2>Settle the delivery problem</h2>
<p class="tiny">Enter how many of each product actually arrived. Serial-tracked products are all or none. Choose what happens to the rest.</p>
<form method="POST" action="{{ route('ra.stock-requests.resolve', $req->id) }}">@csrf
<div class="table-wrap"><table><thead><tr><th>Product</th><th>Sent</th><th style="width:120px">Arrived</th></tr></thead><tbody>
@foreach($req->lines as $l)@if((int) $l->approved_qty > 0)<tr><td>{{ $l->product_name }}</td><td>{{ $l->approved_qty }}</td>
<td><input type="number" name="arrived[{{ $l->ra_product_id }}]" min="0" max="{{ $l->approved_qty }}" value="{{ $l->approved_qty }}" aria-label="Arrived for {{ $l->product_name }}"></td></tr>@endif @endforeach
</tbody></table></div>
<fieldset style="border:0;padding:0;margin:8px 0"><legend class="tiny">The rest</legend>
<label class="check-row" style="display:inline-flex;gap:6px;margin-right:14px"><input type="radio" name="remainder" value="return" checked> Return to {{ $branchName($req->source_branch_id) }}</label>
<label class="check-row" style="display:inline-flex;gap:6px"><input type="radio" name="remainder" value="write_off"> Write off</label></fieldset>
<div class="field"><label for="sr-resolve">Reason (kept in the record)</label><input id="sr-resolve" name="reason" required maxlength="500"></div>
<button class="btn" type="submit">Settle</button></form></section>
@endif

@if(in_array('reject', $can, true) || in_array('cancel', $can, true))
<section class="card" style="margin-bottom:18px"><h2>Close without sending</h2>
@if(in_array('reject', $can, true))
<form method="POST" action="{{ route('ra.stock-requests.reject', $req->id) }}" style="margin-bottom:12px">@csrf
<div class="field"><label for="sr-reject">Reason for rejecting</label><input id="sr-reject" name="reason" required maxlength="500"></div>
<button class="btn danger" type="submit">Reject request</button></form>
@endif
@if(in_array('cancel', $can, true))
<form method="POST" action="{{ route('ra.stock-requests.cancel', $req->id) }}">@csrf<input type="hidden" name="reason" value="">
<button class="btn light" type="submit" onclick="return confirm('Cancel this request? Any held stock is released.')">Cancel request</button></form>
@endif
</section>
@endif

<section class="card"><h2>History</h2><ol class="sr-timeline">
@foreach($steps as [$label, $at, $by, $note])<li><b>{{ $label }}</b> · {{ $when($at) }}{{ $by ? ' · ' . ($people[$by] ?? 'staff') : '' }}@if($note)<div class="table-sub">{{ $note }}</div>@endif</li>@endforeach
</ol></section>
<style>.sr-timeline{margin:0;padding-left:20px}.sr-timeline li{margin:6px 0}</style>
@endsection
