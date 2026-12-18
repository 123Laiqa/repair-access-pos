<div class="spt-head"><div><h1>POS ⇄ SPT sync</h1><p>Keeps stock, names, SKUs, shown/hidden and price list prices the same in the POS, this Old dashboard and SPT's own admin and apps. Sales on either side reduce the one shared stock. If both sides change the same detail, the POS wins.</p></div>
<a class="spt-back" href="{{ route('ra.spt') }}">← Back to dashboard</a></div>
@if(!$enabled)<div class="spt-note">The sync is switched off. Copy SPT into the POS first; the sync is then switched on for this shop.</div>@endif
<div class="spt-stats">
<div class="spt-stat"><small>Linked products</small><strong>{{ number_format($linked) }}</strong></div>
<div class="spt-stat"><small>Need a decision</small><strong>{{ number_format($review->count()) }}</strong></div>
<div class="spt-stat"><small>Last change synced</small><strong style="font-size:16px">{{ $last ? \Illuminate\Support\Carbon::parse($last)->timezone('Europe/London')->format('j M Y, H:i') : '—' }}</strong></div>
</div>
@if($enabled)
<form method="POST" action="{{ route('ra.spt.sync.step', 'now') }}" style="margin:0 0 14px">@csrf<button class="spt-btn">Sync now</button> <span class="tiny">It also runs by itself every few minutes.</span></form>
@endif
@if($lastRun)@php $c = json_decode($lastRun->details, true) ?: []; @endphp
<p class="tiny">Last run with changes: {{ \Illuminate\Support\Carbon::parse($lastRun->created_at)->timezone('Europe/London')->format('j M Y, H:i') }}: {{ $c['to_spt'] ?? 0 }} to SPT, {{ $c['to_pos'] ?? 0 }} to the POS, {{ ($c['prices_to_spt'] ?? 0) + ($c['prices_to_pos'] ?? 0) }} prices.</p>@endif

@if($review->isNotEmpty())
<div class="spt-box" style="margin-bottom:14px"><h3 style="margin:0 0 6px">Need a decision</h3>
<p class="tiny">These were already in the POS before the copy and hold different values from SPT. Choose which to keep; the other side is then updated.</p>
<div class="spt-wrap"><table class="spt-table"><thead><tr><th>SKU</th><th>Product</th><th>Keep</th></tr></thead><tbody>
@foreach($review as $r)<tr><td>{{ $r->sku }}</td><td>{{ $r->name }}</td><td class="spt-act">
@if($enabled)<form method="POST" action="{{ route('ra.spt.sync.step', 'decide') }}">@csrf<input type="hidden" name="product_id" value="{{ $r->id }}"><button class="spt-btn soft" name="keep" value="pos">POS values</button><button class="spt-btn soft" name="keep" value="spt">SPT values</button></form>@endif
</td></tr>@endforeach
</tbody></table></div></div>
@endif
@if($failing->isNotEmpty())
<div class="spt-box"><h3 style="margin:0 0 6px">Waiting to retry</h3>
<div class="spt-wrap"><table class="spt-table"><thead><tr><th>SKU</th><th>Product</th><th>Why</th></tr></thead><tbody>
@foreach($failing as $r)<tr><td>{{ $r->sku }}</td><td>{{ $r->name }}</td><td>{{ $r->note }}</td></tr>@endforeach
</tbody></table></div></div>
@endif
