@php
$tone = function ($v) {
    $v = strtolower((string) $v);
    return match (true) {
        in_array($v, ['active', 'paid', 'accepted', 'approved', 'delivered', 'resolved', 'rewarded', 'shipped'], true) => 'ok',
        in_array($v, ['pending', 'processing', 'open', 'in_progress', 'not_submitted'], true) => 'warn',
        in_array($v, ['failed', 'cancelled', 'rejected', 'suspended', 'inactive', 'expired', 'closed'], true) => 'bad',
        default => '',
    };
};
$badgeCols = ['Status', 'Payment', 'Account', 'Verification'];
$q = fn (array $extra = []) => array_filter(array_merge($in, $extra), fn ($v) => $v !== null && $v !== '');
$acts = $def['actions'] ?? [];
@endphp
@php
$crud = $def['crud'] ?? null;
$canCrud = $crud && $writes && $configured && ($result['ok'] ?? false);
$ro = $result['reorder'] ?? null;
$canDrag = $canCrud && $ro !== null && count($result['rows'] ?? []) > 1;
$kindLabel = $crud ? ucfirst(\App\Services\Spt\RaSptDashboard::CATALOGUE[$crud]['label']) : '';
$heads = ['brands' => ['Brands Management', 'Manage device brands with category support'], 'devices' => ['Devices Management', 'Manage devices under each brand'],
    'models' => ['Models Management', 'Manage product models with category support'], 'products' => ['Products Management', 'Manage parts and display products for each model'],
    'accessory-categories' => ['Accessory Categories', 'Organise accessories so customers can find them']];
$svg = fn ($d) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$d.'"/></svg>';
@endphp
<div class="spt-head"><div><h1>{{ $heads[$page][0] ?? $def['label'] }}</h1>@if(!empty($def['sub']) || isset($heads[$page]))<p>{{ $heads[$page][1] ?? $def['sub'] }}</p>@endif</div>
<div style="display:flex;gap:10px;align-items:center">@if($page !== 'dashboard')<a class="spt-back" href="{{ route('ra.spt') }}">← Back to dashboard</a>@endif
@if($canCrud)<button type="button" class="spt-btn spt-add" data-spt-add>{!! $svg('M12 5v14M5 12h14') !!}Add {{ $kindLabel }}</button>@endif</div></div>

@if($configured && $result['error'])
<div class="spt-note err" role="alert">{{ $result['error'] }}</div>
@elseif($configured && $result['ok'])

@if(!empty($result['stats']))
<div class="spt-stats">@foreach($result['stats'] as $label => $n)<div class="spt-stat"><small>{{ $label }}</small><strong>{{ is_int($n) ? number_format($n) : $n }}</strong></div>@endforeach</div>
@endif

@if($page === 'push-notifications')
<div class="spt-box" style="margin-bottom:14px">
<h2 style="margin:0 0 8px;font-size:17px">Create notification</h2>
@if($writes)
<form method="POST" action="{{ route('ra.spt.do', 'broadcast') }}" class="spt-filters" style="flex-direction:column;align-items:stretch">@csrf
<label>Title <input name="title" maxlength="100" required minlength="3" placeholder="e.g. New stock arrival" style="width:100%"></label>
<label>Message <textarea name="message" maxlength="500" required minlength="10" rows="3" placeholder="Write the announcement message users will see…" style="width:100%;border:1px solid #e5e7eb;border-radius:9px;padding:8px"></textarea></label>
<label class="tiny"><input type="checkbox" name="confirm" data-person value="1" required> I've checked the wording. Send it to every verified app user now.</label>
<div><button class="spt-btn">Send to all users</button></div>
</form>
@else
<p class="tiny">Sending from the POS is switched off. Use SPT admin to send a notification.</p>
@endif
</div>
@endif

@if(($def['kind'] ?? 'list') === 'summary')
<div class="spt-box"><h2 style="margin:0 0 10px;font-size:17px">Recent orders</h2>
@if(empty($result['rows']))<div class="spt-empty">No orders yet.</div>@else
<div class="spt-wrap"><table class="spt-table"><thead><tr>@foreach(array_keys($result['rows'][0]['cells']) as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>
@foreach($result['rows'] as $row)<tr>@foreach($row['cells'] as $h => $v)<td>@if(in_array($h, $badgeCols, true) && $v !== '')<span class="spt-badge {{ $tone($v) }}">{{ ucfirst(str_replace('_', ' ', $v)) }}</span>@else{{ $v !== '' ? $v : '—' }}@endif</td>@endforeach</tr>@endforeach
</tbody></table></div>
<p style="margin:10px 0 0"><a href="{{ route('ra.spt.page', 'orders') }}">View all orders →</a></p>@endif
</div>

@elseif(($def['kind'] ?? 'list') === 'cards')
@if(empty($result['rows']))<div class="spt-box spt-empty">{{ $def['empty'] ?? 'Nothing here yet.' }}</div>@else
<div class="spt-cards">
@foreach($result['rows'] as $row)
<div class="spt-card">
@if($row['card']['image'])<img src="{{ $row['card']['image'] }}" alt="" loading="lazy">@endif
<h3>{{ $row['card']['title'] ?: '—' }}</h3>
@if($row['card']['text'])<p>{{ $row['card']['text'] }}</p>@endif
<div>@foreach($row['card']['badges'] as $b)<span class="spt-badge {{ $tone($b) ?: 'o' }}">{{ $b }}</span>@endforeach</div>
@if($row['card']['meta'])<p style="margin:8px 0 0">{{ $row['card']['meta'] }}</p>@endif
</div>
@endforeach
</div>
@endif

@else
<div class="spt-filterbox">
<form method="GET" action="{{ route('ra.spt.page', $page) }}" class="spt-filters" role="search">
<span class="spt-search">{!! $svg('M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zm10 2l-4.35-4.35') !!}<input type="search" name="q" value="{{ $in['q'] ?? '' }}" maxlength="100" placeholder="Search {{ strtolower($def['label']) }} by name…" aria-label="Search"></span>
@foreach($def['filters'] ?? [] as $name => $f)
<select name="{{ $name }}" aria-label="{{ $f['label'] }}" onchange="this.form.requestSubmit()" @disabled(!empty($f['parent']) && empty($result['filters'][$f['parent']] ?? null))><option value="">{{ $f['label'] }}</option>@foreach($result['options'][$name] ?? [] as $v => $l)<option value="{{ $v }}" @selected(($in[$name] ?? '') === (string) $v)>{{ $l }}</option>@endforeach</select>
@endforeach
@if(!empty($def['dates']))<input type="date" name="from" value="{{ $in['from'] ?? '' }}" aria-label="From date"><input type="date" name="to" value="{{ $in['to'] ?? '' }}" aria-label="To date">@endif
<select name="per_page" aria-label="Show">@foreach([10, 25, 50, 100] as $n)<option value="{{ $n }}" @selected($perPage === $n)>Show: {{ $n }}</option>@endforeach</select>
<button class="spt-btn soft">Apply</button>
@if(count(array_filter($in, fn ($v) => $v !== null && $v !== '')))<a class="spt-btn ghost" href="{{ route('ra.spt.page', $page) }}" style="text-decoration:none">Clear</a>@endif
</form>
@if($canDrag)<div class="spt-hint">Drag rows by the handle to change the order{{ $ro['group'] === '*' ? ' within each '.$ro['by'] : '' }}. It saves in SPT straight away.</div>
@elseif($canCrud && !empty($result['hint']))<div class="spt-hint {{ str_starts_with($result['hint'], 'Drag') ? 'warn' : '' }}">{{ $result['hint'] }}</div>@endif
</div>
<div class="spt-box">
@if(empty($result['rows']))
<div class="spt-empty">{{ $def['empty'] ?? 'Nothing matches.' }}</div>
@else
<div class="spt-wrap"><table class="spt-table"><thead><tr>@if($canDrag)<th class="spt-grip"><span class="sr-only">Order</span></th>@endif @foreach(array_keys($result['rows'][0]['cells']) as $h)<th>{{ $h }}</th>@endforeach @if($acts || $canCrud)<th @if($canCrud && !$acts) style="text-align:right" @endif>{{ in_array('order', $acts, true) ? 'Update status' : 'Actions' }}</th>@endif</tr></thead><tbody @if($canDrag) data-spt-sortable data-kind="{{ $crud }}" data-group="{{ $ro['group'] }}" @endif>
@foreach($result['rows'] as $row)
<tr @if($canDrag && $row['id']) data-id="{{ $row['id'] }}" data-group="{{ $ro['group'] === '*' ? ($row['raw'][$ro['by']] ?? '') : $ro['group'] }}" @endif>
@if($canDrag)<td class="spt-grip" title="Drag to reorder" aria-label="Drag to reorder {{ $row['raw']['name'] ?? '' }}">{!! $svg('M9 5h.01M9 12h.01M9 19h.01M15 5h.01M15 12h.01M15 19h.01') !!}</td>@endif
@foreach($row['cells'] as $h => $v)
<td>@if($h === 'Categories' && $v !== '')@foreach(array_filter(array_map('trim', explode(',', $v))) as $c)<span class="spt-pill {{ $c }}">{{ $c }}</span>@endforeach
@elseif(in_array($h, $badgeCols, true) && $v !== '')<span class="spt-badge {{ $tone($v) }}">{{ ucfirst(str_replace('_', ' ', $v)) }}</span>@elseif(str_starts_with($v, 'https://'))<img class="spt-thumb" src="{{ $v }}" alt="" loading="lazy">@else{{ $v !== '' ? $v : '—' }}@endif</td>
@endforeach
@if($canCrud && !$acts)
<td style="text-align:right;white-space:nowrap">@if($row['id'])<button type="button" class="spt-icon edit" data-spt-edit="{{ json_encode(['id' => $row['id']] + $row['raw']) }}" title="Edit" aria-label="Edit {{ $row['raw']['name'] ?? '' }}">{!! $svg('M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7M18.5 2.5a2.1 2.1 0 0 1 3 3L12 15l-4 1 1-4z') !!}</button><button type="button" class="spt-icon del" data-spt-del="{{ $row['id'] }}" data-name="{{ $row['raw']['name'] ?? '' }}" title="Delete" aria-label="Delete {{ $row['raw']['name'] ?? '' }}">{!! $svg('M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6') !!}</button>@endif</td>
@elseif($acts)
<td class="spt-act">
@if(!$writes)<span class="tiny">Change in SPT admin</span>
@elseif(!$row['id'])<span class="tiny">—</span>
@elseif(in_array('order', $acts, true))
@if($row['raw']['user_id'])
<form method="POST" action="{{ route('ra.spt.do', ['order-status', $row['id']]) }}">@csrf<input type="hidden" name="user_id" value="{{ $row['raw']['user_id'] }}">
<select name="status" aria-label="New status">@foreach(\App\Services\Spt\RaSptDashboard::ORDER_STATUSES as $v => $l)<option value="{{ $v }}" @selected(($row['raw']['orderStatus'] ?? '') === $v)>{{ $l }}</option>@endforeach</select>
<label class="tiny" title="Needed when cancelling"><input type="checkbox" name="confirm" data-person value="1"> confirm</label>
<button class="spt-btn soft">Update</button></form>
@else<span class="tiny">No customer on this order</span>@endif
@elseif(in_array('device', $acts, true))
@if(($row['raw']['status'] ?? '') === 'pending')
<form method="POST" action="{{ route('ra.spt.do', ['device-approve', $row['id']]) }}">@csrf<button class="spt-btn">Approve</button></form>
<details><summary>Reject</summary><form method="POST" action="{{ route('ra.spt.do', ['device-reject', $row['id']]) }}">@csrf<input name="reason" maxlength="300" placeholder="Reason (optional)"><label class="tiny"><input type="checkbox" name="confirm" data-person value="1" required> confirm</label><button class="spt-btn bad">Reject</button></form></details>
@else<span class="tiny">Reviewed</span>@endif
@elseif(in_array('verify', $acts, true))
@if(($row['raw']['status'] ?? '') === 'pending')
<form method="POST" action="{{ route('ra.spt.do', ['verify-approve', $row['id']]) }}">@csrf
<select name="price_list_id" required aria-label="Price list"><option value="">Price list…</option>@foreach($priceLists as $pid => $pname)<option value="{{ $pid }}">{{ $pname }}</option>@endforeach</select>
<button class="spt-btn">Approve</button></form>
@else<span class="tiny">Accepted</span>@endif
@elseif(in_array('customer', $acts, true))
<details><summary>Discount</summary><form method="POST" action="{{ route('ra.spt.do', ['customer-discount', $row['id']]) }}">@csrf
<select name="type" aria-label="Discount type"><option value="none">No discount</option><option value="percentage" @selected(($row['raw']['discountType'] ?? '') === 'percentage')>% off</option><option value="fixed" @selected(($row['raw']['discountType'] ?? '') === 'fixed')>£ off</option></select>
<input name="value" type="number" min="0" step="0.01" value="{{ $row['raw']['discountValue'] ?? 0 }}" aria-label="Amount" style="width:80px"><button class="spt-btn soft">Save</button></form></details>
@if($row['raw']['isActive'] === false)
<form method="POST" action="{{ route('ra.spt.do', ['customer-status', $row['id']]) }}">@csrf<input type="hidden" name="active" value="1"><button class="spt-btn soft">Reactivate</button></form>
@else
<details><summary>Suspend</summary><form method="POST" action="{{ route('ra.spt.do', ['customer-status', $row['id']]) }}">@csrf<input type="hidden" name="active" value="0"><input name="reason" maxlength="300" placeholder="Reason"><label class="tiny"><input type="checkbox" name="confirm" data-person value="1" required> confirm</label><button class="spt-btn bad">Suspend</button></form></details>
@endif
@elseif(in_array('product', $acts, true))
@if($row['raw']['updatedAt'])
<details><summary>Edit</summary><form method="POST" action="{{ route('ra.spt.do', ['product-edit', $row['id']]) }}" class="spt-edit">@csrf<input type="hidden" name="version" value="{{ $row['raw']['updatedAt'] }}">
<label class="tiny">Name <input name="name" required minlength="2" maxlength="200" value="{{ $row['raw']['name'] }}"></label>
<label class="tiny">SKU <input name="sku" required maxlength="100" value="{{ $row['raw']['sku'] }}"></label>
<label class="tiny">Stock <input name="stock" type="number" min="0" max="100000" step="1" required value="{{ $row['raw']['stock'] ?? 0 }}" style="width:90px"></label>
<label class="tiny">Shown <select name="active"><option value="1" @selected($row['raw']['isActive'] !== false)>Active</option><option value="0" @selected($row['raw']['isActive'] === false)>Hidden</option></select></label>
<button class="spt-btn soft">Save in SPT</button></form></details>
@if($canCrud)<button type="button" class="spt-icon del" data-spt-del="{{ $row['id'] }}" data-name="{{ $row['raw']['name'] ?? '' }}" title="Delete" aria-label="Delete {{ $row['raw']['name'] ?? '' }}">{!! $svg('M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6') !!}</button>@endif
@else<span class="tiny">Change in SPT admin</span>@endif
@elseif(in_array('price', $acts, true))
@if(!empty($result['pricesMissing']))<span class="tiny">SPT did not send prices</span>
@elseif(empty($result['priceLists']))<span class="tiny">No price lists in SPT</span>
@else
<details><summary>Set price</summary>
<form method="POST" action="{{ route('ra.spt.do', ['prices-set', $row['id']]) }}" class="spt-edit spt-prices">@csrf
@foreach($result['priceLists'] as $lid => $lname)<div>@foreach(['web' => 'Web', 'app' => 'App'] as $ch => $chl)
@php $was = $row['prices'][$lid][$ch] ?? null; $was = $was === null ? '' : number_format($was, 2, '.', ''); @endphp
<input type="hidden" name="was[{{ $lid }}][{{ $ch }}]" value="{{ $was }}"><label class="tiny">{{ $lname }} · {{ $chl }}<input name="price[{{ $lid }}][{{ $ch }}]" type="number" min="0" max="100000" step="0.01" value="{{ $was }}" placeholder="Not set" data-ours data-{{ $ch }} aria-label="{{ $lname }} {{ $chl }} price"></label>
@endforeach</div>@endforeach
<label class="tiny" title="SPT tells app users that prices changed"><input type="checkbox" name="confirm" data-agreed value="1"> app users are told</label>
<button class="spt-btn soft">Save prices</button></form>
</details>
@endif
@elseif(in_array('ticket', $acts, true))
<a class="spt-btn soft" style="text-decoration:none" href="{{ route('ra.spt.ticket', $row['id']) }}">Open</a>
@endif
</td>
@endif
</tr>
@endforeach
</tbody></table></div>
@endif
<div class="spt-paging"><span>Showing {{ number_format($result['from']) }} to {{ number_format($result['to']) }} of {{ number_format($result['total']) }} {{ strtolower($def['label']) }}</span>
@if($result['pages'] > 1)<nav aria-label="Pages">
@if($pageNo > 1)<a href="{{ route('ra.spt.page', [$page] + $q(['page' => $pageNo - 1])) }}">Previous</a>@endif
@foreach(range(max(1, $pageNo - 2), min($result['pages'], $pageNo + 2)) as $n)@if($n === $pageNo)<span class="cur">{{ $n }}</span>@else<a href="{{ route('ra.spt.page', [$page] + $q(['page' => $n])) }}">{{ $n }}</a>@endif @endforeach
@if($pageNo < $result['pages'])<a href="{{ route('ra.spt.page', [$page] + $q(['page' => $pageNo + 1])) }}">Next</a>@endif
</nav>@endif</div>
</div>
@endif
@endif
@if($configured && !$writes && $page !== 'dashboard')<p class="tiny" style="margin-top:10px">Changes from the POS are switched off for now, so this page shows SPT's data only. Everything stays editable in SPT admin.</p>@endif

@if($canCrud)
@include('ra.spt._crud')
@endif
@if(in_array('price', $acts ?? [], true))
<script>document.querySelectorAll('.spt-prices').forEach(f=>{const tick=f.elements.confirm,set=()=>{const app=[...f.querySelectorAll('[data-app]')].some(i=>i.value!==i.defaultValue);tick.required=app;tick.closest('label').hidden=!app;if(!app)tick.checked=false};f.addEventListener('input',e=>e.target!==tick&&set());set()})</script>
@endif
