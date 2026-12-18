@php
$labels = ['types' => 'Device types', 'brands' => 'Brands', 'series' => 'Device lines (series)', 'models' => 'Models', 'price_lists' => 'Price lists', 'products' => 'Products (parts)', 'prices' => 'Prices per price list', 'customers' => 'App customers'];
$acts = ['create' => 'New in the POS', 'create_if_missing' => 'New if missing', 'link' => 'Already in the POS: linked, kept as it is', 'exists' => 'Already in the POS', 'already' => 'Copied before', 'skip' => 'Not copied'];
$show = fn ($kind) => collect($plan['rows'][$kind] ?? [])->filter(fn ($r) => in_array($r['action'] ?? 'create', ['skip', 'link'], true) || isset($r['reason']))->take(40);
@endphp
<div class="spt-head"><div><h1>Copy SPT into the POS</h1><p>Brings SPT's models, parts, stock, price lists, prices and app customers into this shop's POS, so the POS becomes the main record. SPT admin and the apps keep working as they are; nothing is changed in SPT.</p></div>
<a class="spt-back" href="{{ route('ra.spt') }}">← Back to dashboard</a></div>

@if($last)<div class="spt-note ok">Last copy: {{ \Illuminate\Support\Carbon::parse($last->created_at)->timezone('Europe/London')->format('j M Y, H:i') }}.
@php $c = json_decode($last->details, true)['counts'] ?? []; @endphp
{{ $c['models'] ?? 0 }} models, {{ $c['products'] ?? 0 }} products ({{ $c['stock_units'] ?? 0 }} units), {{ $c['prices'] ?? 0 }} prices, {{ $c['customers'] ?? 0 }} customers, {{ $c['linked'] ?? 0 }} linked.</div>@endif

<div class="spt-box" style="padding:16px;margin-bottom:14px">
<h3 style="margin:0 0 6px">1. Make a preview</h3>
<p class="tiny" style="margin:0 0 10px">Reads SPT and the POS. Nothing is copied at this step.</p>
<form method="POST" action="{{ route('ra.spt.copy.step', 'preview') }}">@csrf<button class="spt-btn" @disabled(!$configured)>{{ $plan ? 'Make a fresh preview' : 'Make preview' }}</button></form>
</div>

@if($plan)
<div class="spt-box" style="padding:16px;margin-bottom:14px">
<h3 style="margin:0 0 6px">2. Check the preview</h3>
<p class="tiny" style="margin:0 0 10px">Made {{ \Illuminate\Support\Carbon::parse($plan['made_at'])->timezone('Europe/London')->format('j M Y, H:i') }}. Reference {{ substr($plan['sha'], 0, 12) }}.</p>
<div class="spt-wrap"><table class="spt-table"><thead><tr><th>Records</th>@foreach($acts as $a => $l)<th>{{ $l }}</th>@endforeach</tr></thead><tbody>
@foreach($labels as $k => $l)<tr><td><strong>{{ $l }}</strong></td>@foreach($acts as $a => $_)<td>{{ number_format($summary[$k][$a] ?? 0) }}</td>@endforeach</tr>@endforeach
</tbody></table></div>
<p style="margin:10px 0 0">Stock to add: <strong>{{ number_format($summary['stock_units']) }} units</strong> in the shop's first branch. Records already in the POS (same SKU, same model, same customer email) are linked and left exactly as they are.</p>
<p class="tiny">Device types are worked out from SPT's device lines (iPhone and Galaxy → Phone, iPad and Tab → Tablet, Watch → Watch). Where a product has a website price, that becomes its till price; every SPT price list keeps its own prices. SPT discounts and suspensions are noted on the customer.</p>
@foreach(['products', 'customers', 'models'] as $k)
@php $list = $show($k); @endphp
@if($list->isNotEmpty())
<details style="margin-top:10px"><summary>{{ $labels[$k] }} to look at ({{ $list->count() }}{{ $list->count() === 40 ? '+' : '' }})</summary>
<div class="spt-wrap"><table class="spt-table"><thead><tr><th>Record</th><th>What happens</th></tr></thead><tbody>
@foreach($list as $r)<tr><td>{{ $k === 'products' ? $r['sku'].' · '.$r['name'] : ($k === 'customers' ? $r['name'] : $r['brand'].' '.$r['name']) }}</td><td>{{ $acts[$r['action']] ?? $r['action'] }}{{ isset($r['reason']) ? ': '.$r['reason'] : '' }}</td></tr>@endforeach
</tbody></table></div></details>
@endif
@endforeach
</div>

<div class="spt-box" style="padding:16px;margin-bottom:14px">
<h3 style="margin:0 0 6px">3. Approve and copy</h3>
@if($owner)
<form method="POST" action="{{ route('ra.spt.copy.step', 'apply') }}" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">@csrf<input type="hidden" name="sha" value="{{ $plan['sha'] }}">
<label><input type="checkbox" name="confirm" value="1" required> I've checked this preview. Copy exactly this into the POS.</label>
<button class="spt-btn">Approve and copy</button></form>
@else<p class="tiny">Only the shop owner can approve the copy.</p>@endif
</div>
@endif

@if($last && $owner)
<details class="spt-box" style="padding:16px"><summary>Undo the last copy</summary>
<p class="tiny">Removes what the last copy created, but only if none of it has been used since (no sales, repairs or stock changes). SPT is not changed.</p>
<form method="POST" action="{{ route('ra.spt.copy.step', 'undo') }}">@csrf<label class="tiny"><input type="checkbox" name="confirm" value="1" required> confirm</label> <button class="spt-btn bad">Undo the copy</button></form>
</details>
@endif
