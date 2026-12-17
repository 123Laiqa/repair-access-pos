@extends('ra.layout')
@section('title', 'Website trade accounts')
@section('topbar', 'Website trade accounts')
@section('content')
@php
    $money = fn ($p) => '£'.number_format(((int) $p) / 100, 2);
    $label = ['pending' => 'Waiting for you', 'approved' => 'Approved', 'rejected' => 'Turned down', 'revoked' => 'Suspended'];
    $pill = ['pending' => 'pending', 'approved' => 'approved', 'rejected' => 'rejected', 'revoked' => 'rejected'];
@endphp
<style>.tw-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;align-items:end}.tw-grid .field{margin:0}.tw-lines{margin:6px 0 0;padding-left:18px}</style>
<div class="pagehead"><div><span class="eyebrow">Sales</span><h1>Website trade accounts</h1>
<p class="sub">Business customers apply from your website. Approve them with a price list and they see those prices without VAT, with any quantity breaks, and can send an order to pay on account. Orders wait here. Nothing is charged and no stock moves until you sell the order at the counter.</p></div></div>
@if(session('message'))<div class="notice success" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="card">
<h2>Applications and accounts</h2>
<div class="table-wrap"><table><thead><tr><th>Business</th><th>Contact</th><th>Status</th><th>Terms</th><th></th></tr></thead><tbody>
@forelse($buyers as $b)
<tr><td><strong>{{ $b->company_name ?: 'No business name' }}</strong>@if($b->company_number)<br><small>Company {{ $b->company_number }}</small>@endif @if($b->vat_number)<br><small>VAT {{ $b->vat_number }}</small>@endif</td>
<td>{{ $b->contact_name }}<br><small>{{ $b->email }}</small>@if($b->phone)<br><small>{{ $b->phone }}</small>@endif @if($b->note)<br><small>“{{ $b->note }}”</small>@endif</td>
<td><span class="pill {{ $pill[$b->status] ?? 'pending' }}">{{ $label[$b->status] ?? $b->status }}</span></td>
<td>@if($b->status === 'approved'){{ optional($lists->firstWhere('id', $b->price_list_id))->name ?? 'No price list' }}<br><small>{{ $b->pay_on_account ? 'Pays on account' : 'No account payments' }}@if((int) $b->min_order_pence > 0), minimum {{ $money($b->min_order_pence) }} ex VAT @endif</small>@endif</td>
<td><details><summary>Review</summary>
<form method="post" action="{{ route('ra.trade-website.review', $b->id) }}" class="tw-grid">@csrf
<div class="field"><label for="tw-list-{{ $b->id }}">Price list</label><select id="tw-list-{{ $b->id }}" name="price_list_id"><option value="">Choose a list</option>@foreach($lists as $l)<option value="{{ $l->id }}" @selected((int) $b->price_list_id === (int) $l->id)>{{ $l->name }}</option>@endforeach</select></div>
<div class="field"><label for="tw-min-{{ $b->id }}">Minimum order ex VAT (£)</label><input id="tw-min-{{ $b->id }}" name="min_order" type="number" min="0" step="0.01" value="{{ number_format(((int) $b->min_order_pence) / 100, 2, '.', '') }}"></div>
<div class="field"><label><input type="hidden" name="pay_on_account" value="0"><input type="checkbox" name="pay_on_account" value="1" @checked($b->pay_on_account)> Can order and pay on account</label></div>
<div class="field"><label for="tw-note-{{ $b->id }}">Note for your team</label><input id="tw-note-{{ $b->id }}" name="review_note" maxlength="300" value="{{ $b->review_note }}"></div>
<div class="field"><button class="btn small" name="decision" value="approve">Approve</button> <button class="btn small secondary" name="decision" value="reject">Turn down</button> <button class="btn small secondary" name="decision" value="suspend">Suspend</button></div>
</form></details></td></tr>
@empty<tr><td colspan="5" class="empty">No trade applications yet.</td></tr>@endforelse
</tbody></table></div>
</div>

<div class="card">
<h2>Website trade orders</h2>
<div class="table-wrap"><table><thead><tr><th>Order</th><th>Business</th><th>Items</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($orders as $o)
<tr><td>{{ $o->reference }}@if($o->po_reference)<br><small>PO {{ $o->po_reference }}</small>@endif<br><small>{{ \Illuminate\Support\Carbon::parse($o->created_at)->format('j M Y, H:i') }}</small></td>
<td>{{ $o->company_name }}@if($o->price_list_name)<br><small>{{ $o->price_list_name }}</small>@endif</td>
<td><ul class="tw-lines">@foreach($lines[$o->id] ?? [] as $l)<li>{{ $l->quantity }} × {{ $l->name }} at {{ $money($l->unit_ex_vat_pence) }} ex VAT</li>@endforeach</ul>@if($o->note)<small>“{{ $o->note }}”</small>@endif</td>
<td>{{ $money($o->subtotal_ex_vat_pence) }} ex VAT<br><small>VAT {{ $money($o->vat_pence) }}, total {{ $money($o->total_pence) }}</small></td>
<td>{{ ['new' => 'New', 'accepted' => 'Accepted', 'cancelled' => 'Cancelled'][$o->status] ?? $o->status }}</td>
<td>@if($o->status === 'new')<form method="post" action="{{ route('ra.trade-website.order', $o->id) }}">@csrf<button class="btn small" name="decision" value="accept">Accept</button> <button class="btn small secondary" name="decision" value="cancel">Cancel</button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="empty">No website trade orders yet.</td></tr>@endforelse
</tbody></table></div>
</div>

<div class="card">
<h2>Quantity breaks</h2>
<p class="sub">Take a further percentage off a price list’s price once a line reaches a quantity. Up to five breaks per list. Leave a row empty to remove it.</p>
@forelse($lists as $l)
<details class="retail-details"><summary><strong>{{ $l->name }}</strong> ({{ count($breaks[$l->id] ?? []) }} breaks)</summary>
<form method="post" action="{{ route('ra.trade-website.breaks', $l->id) }}" class="tw-grid">@csrf
@php $rows = collect($breaks[$l->id] ?? [])->values(); @endphp
@for($i = 0; $i < 5; $i++)
<div class="field"><label for="tw-b{{ $l->id }}-{{ $i }}">From quantity</label><input id="tw-b{{ $l->id }}-{{ $i }}" name="breaks[{{ $i }}][min_qty]" type="number" min="2" value="{{ $rows[$i]->min_qty ?? '' }}"></div>
<div class="field"><label for="tw-p{{ $l->id }}-{{ $i }}">Percent off</label><input id="tw-p{{ $l->id }}-{{ $i }}" name="breaks[{{ $i }}][discount_percent]" type="number" min="0.01" max="90" step="0.01" value="{{ isset($rows[$i]) ? rtrim(rtrim(number_format($rows[$i]->discount_bps / 100, 2, '.', ''), '0'), '.') : '' }}"></div>
@endfor
<div class="field"><button class="btn small" type="submit">Save breaks</button></div>
</form></details>
@empty<p class="empty">Make a price list first in Price Lists.</p>@endforelse
</div>
@endsection
