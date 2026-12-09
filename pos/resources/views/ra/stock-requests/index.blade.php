@extends('ra.layout')
@section('title','Stock requests')
@section('topbar','Stock requests')
@section('content')
@php
  $srStates = ['requested' => ['Waiting for approval', 'pill warn'], 'approved' => ['Approved — to send', 'pill'], 'in_transit' => ['On the way', 'pill'],
    'received' => ['Received', 'pill ok'], 'disputed' => ['Problem reported', 'pill warn'], 'rejected' => ['Rejected', 'pill'], 'cancelled' => ['Cancelled', 'pill']];
  $groups = [
    'needs_approval' => ['Needs my approval', 'Requests from other branches for stock your branch holds.'],
    'to_send' => ['To send', 'Approved and held. Pack and send them, then mark them sent.'],
    'on_the_way' => ['On the way to us', 'Confirm receipt when the stock arrives, or report a problem.'],
    'my_requests' => ['My branch\'s open requests', 'Waiting for the other branch.'],
    'history' => ['History', 'Finished requests (latest 50).'],
  ];
  $branchName = fn ($id) => $branches[$id] ?? ('Branch #' . $id);
@endphp
<div class="pagehead"><div><div class="eyebrow">Stock</div><h1>Stock requests</h1>
<p class="sub">Ask another branch for stock, approve what you can spare, send it and confirm it arrived. Approved stock is held for the request, so it can't be sold before it's sent.</p></div>
<a class="btn" href="#new-request">＋ New request</a></div>

<nav class="quick sr-tabs" aria-label="Request lists">
@foreach($groups as $key => [$label])@continue(count($inbox[$key]) === 0)<a class="btn soft small" href="#sr-{{ $key }}">{{ $label }} <span class="pill">{{ count($inbox[$key]) }}</span></a>@endforeach
</nav>

@if(collect($groups)->keys()->every(fn ($k) => count($inbox[$k]) === 0))<div class="card" style="margin-bottom:18px"><p class="muted" style="margin:0">No stock requests yet. Use <b>New request</b> to ask another branch for stock.</p></div>@endif
@foreach($groups as $key => [$label, $hint])
@continue(count($inbox[$key]) === 0)
<section class="card" id="sr-{{ $key }}" style="margin-bottom:18px" aria-labelledby="sr-{{ $key }}-h">
<h2 id="sr-{{ $key }}-h">{{ $label }}</h2><p class="tiny">{{ $hint }}</p>
<div class="table-wrap"><table><thead><tr><th>Reference</th><th>From</th><th>To</th><th>Status</th><th>Created</th><th></th></tr></thead><tbody>
@forelse(collect($inbox[$key])->take($key === 'history' ? 50 : 200) as $r)
<tr><td><b>{{ $r->reference }}</b></td><td>{{ $branchName($r->source_branch_id) }}</td><td>{{ $branchName($r->requesting_branch_id) }}</td>
<td><span class="{{ $srStates[$r->state][1] ?? 'pill' }}">{{ $srStates[$r->state][0] ?? $r->state }}</span></td>
<td>{{ \Carbon\Carbon::parse($r->created_at)->format('j M H:i') }}<div class="table-sub">{{ $people[$r->created_by] ?? '' }}</div></td>
<td><a class="btn small light" href="{{ route('ra.stock-requests.show', $r->id) }}">Open</a></td></tr>
@empty<tr><td colspan="6" class="muted">Nothing here.</td></tr>@endforelse
</tbody></table></div></section>
@endforeach

<section class="card" id="new-request" style="margin-bottom:18px" aria-labelledby="new-request-h">
<h2 id="new-request-h">New request</h2>
@if(!$sources)
<p class="muted">You're not assigned to a branch that can request stock. Ask the shop owner to add you to a branch.</p>
@else
<form method="POST" action="{{ route('ra.stock-requests.store') }}" data-sr-form>@csrf
<input type="hidden" name="token" value="{{ $token }}">
<div class="form-grid">
<div class="field"><label for="sr-to">For branch (receives the stock)</label><select id="sr-to" name="requesting_branch_id" required>
@foreach($sources as $b => $list)<option value="{{ $b }}" data-sources="{{ implode(',', $list) }}" @selected(old('requesting_branch_id') == $b)>{{ $branchName($b) }}</option>@endforeach</select></div>
<div class="field"><label for="sr-from">From branch (sends the stock)</label><select id="sr-from" name="source_branch_id" required>
@foreach(collect($sources)->flatten()->unique() as $b)<option value="{{ $b }}" @selected(old('source_branch_id') == $b)>{{ $branchName($b) }}{{ $b == $main ? ' (main)' : '' }}</option>@endforeach</select></div>
</div>
<div class="table-wrap"><table class="sr-lines"><thead><tr><th>Product</th><th style="width:130px">Quantity</th></tr></thead><tbody data-sr-rows>
@for($i = 0; $i < 3; $i++)
<tr><td><label class="sr-only" for="sr-p{{ $i }}">Product {{ $i + 1 }}</label><select id="sr-p{{ $i }}" name="lines[{{ $i }}][product_id]"><option value="">— Choose a product —</option>
@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} · {{ $p->sku }}{{ $p->serialized ? ' · tracked' : '' }}</option>@endforeach</select></td>
<td><label class="sr-only" for="sr-q{{ $i }}">Quantity {{ $i + 1 }}</label><input id="sr-q{{ $i }}" type="number" name="lines[{{ $i }}][quantity]" min="1" max="100000" inputmode="numeric"></td></tr>
@endfor
</tbody></table></div>
<p><button type="button" class="btn light small" data-sr-add>＋ Add another product</button> <span class="tiny">Up to 50 different products.</span></p>
<div class="field"><label for="sr-note">Note for the other branch (optional)</label><input id="sr-note" name="note" maxlength="500" value="{{ old('note') }}"></div>
<button class="btn" type="submit">Send request</button>
</form>
@endif
</section>

@if($warehouses->isNotEmpty())
<section class="card" aria-labelledby="sr-wh-h"><h2 id="sr-wh-h">Warehouse branches</h2>
<p class="tiny">A warehouse holds stock for other branches. It is never shown on your website or booking forms, and it can't be your main branch.</p>
<div class="table-wrap"><table><thead><tr><th>Branch</th><th>Warehouse</th><th></th></tr></thead><tbody>
@foreach($warehouses as $b)<tr><td>{{ $b->name }}{{ $b->id == $main ? ' (main)' : '' }}</td><td>{{ $b->is_warehouse ? 'Yes' : 'No' }}</td>
<td>@if($b->id != $main || $b->is_warehouse)<form method="POST" action="{{ route('ra.stock-requests.warehouse', $b->id) }}">@csrf<input type="hidden" name="warehouse" value="{{ $b->is_warehouse ? 0 : 1 }}"><button class="btn small light" type="submit">{{ $b->is_warehouse ? 'Make a normal branch' : 'Make a warehouse' }}</button></form>@endif</td></tr>@endforeach
</tbody></table></div></section>
@endif

<style>.sr-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px}.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}.sr-lines select{width:100%;max-width:100%;box-sizing:border-box}
@media (max-width:610px){table.sr-lines{min-width:0}.sr-lines thead{display:none}.sr-lines,.sr-lines tbody,.sr-lines tr,.sr-lines td{display:block;width:100%}.sr-lines tr{padding:8px 0;border-bottom:1px solid var(--stroke)}.sr-lines td{padding:4px 0;border:0}.sr-lines td:last-child input{max-width:140px}}</style>
<script>
(() => {
  const form = document.querySelector('[data-sr-form]'); if (!form) return;
  const to = form.querySelector('#sr-to'), from = form.querySelector('#sr-from');
  const sync = () => {
    const allowed = (to.selectedOptions[0]?.dataset.sources || '').split(',');
    let first = null;
    for (const o of from.options) { const ok = allowed.includes(o.value); o.hidden = !ok; o.disabled = !ok; if (ok && !first) first = o; }
    if (from.selectedOptions[0]?.disabled && first) from.value = first.value;
  };
  to.addEventListener('change', sync); sync();
  const rows = form.querySelector('[data-sr-rows]');
  form.querySelector('[data-sr-add]').addEventListener('click', () => {
    const n = rows.children.length; if (n >= 50) return;
    const row = rows.children[0].cloneNode(true);
    row.querySelectorAll('select,input').forEach(el => { el.name = el.name.replace(/\[\d+\]/, `[${n}]`); el.id = el.id.replace(/\d+$/, n); el.value = ''; });
    row.querySelectorAll('label').forEach(l => { l.htmlFor = l.htmlFor.replace(/\d+$/, n); l.textContent = l.textContent.replace(/\d+$/, n + 1); });
    rows.appendChild(row); row.querySelector('select').focus();
  });
})();
</script>
@endsection
