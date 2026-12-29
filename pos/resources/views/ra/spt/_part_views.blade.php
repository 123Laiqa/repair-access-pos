@php
$q = fn (array $x = []) => route('ra.spt.part-views', array_filter(array_merge($in, $x), fn ($y) => $y !== null && $y !== ''));
$d = fn ($x, $f = 'j M Y') => \Illuminate\Support\Carbon::parse($x)->format($f);
$times = fn (int $n) => number_format($n).($n === 1 ? ' time' : ' times');
$period = $v['days'] === 1 ? $d($v['to']) : $d($v['from'], substr($v['from'], 0, 4) === substr($v['to'], 0, 4) ? 'j M' : 'j M Y').' to '.$d($v['to']);
$rows = $v['rows'];
@endphp
<style>
.spv-kpi{display:grid;grid-template-columns:1fr 1.4fr;gap:12px;margin-bottom:14px}.spv-kpi .spt-stat strong{overflow-wrap:anywhere}.spv-kpi .spt-stat em{display:block;font-style:normal;font-size:13px;margin-top:4px;opacity:.85}
.spv-kpi .spt-stat strong.nm{font-size:20px;line-height:1.25}
.spt-box h2.spv-h{margin:0;padding:18px 20px;font-size:17px}
.spv-t{width:100%;border-collapse:collapse;font-size:14px}.spv-t th{background:#f9fafb;border-bottom:2px solid #e5e7eb;text-align:left;font-size:11.5px;letter-spacing:.04em;text-transform:uppercase;color:var(--mut);padding:12px 20px}
.spv-t td{padding:12px 20px;border-bottom:1px solid #e5e7eb;vertical-align:middle}.spv-t .n{color:var(--mut);width:1%;padding-right:0}.spv-t .c{width:1%;white-space:nowrap}.spv-t .r{text-align:right;white-space:nowrap;font-weight:700;width:1%}.spv-t th.r{font-weight:600}
.spv-t b{font-weight:600}.spv-t small{display:block;color:var(--mut);font-size:12.5px}.spv-t .b{width:28%}
.spv-bar{height:10px;border-radius:99px;background:#f3f4f6;overflow:hidden}.spv-bar i{display:block;height:100%;min-width:4px;border-radius:99px;background:#f59e0b}
@media(max-width:700px){.spt .spv-t{min-width:0!important}.spv-kpi{grid-template-columns:1fr}.spv-t th,.spv-t td{padding:11px 12px}.spv-t .b,.spv-t th.c{display:none}.spv-t td.c{display:none}}
</style>
<div class="spt-head"><div><h1>Part views</h1><p>How often each part was opened on SPT’s website</p></div><a class="spt-back" href="{{ route('ra.spt') }}">← Back to dashboard</a></div>
<div class="spv-kpi">
<div class="spt-stat"><small>Website views</small><strong>{{ number_format($v['total']) }}</strong><em>{{ $period }}</em></div>
<div class="spt-stat"><small>Most viewed on the website</small>@if($v['top'])<strong class="nm">{{ $v['top']['title'] }}</strong><em>Viewed {{ $times($v['top']['views']) }}</em>@else<strong class="nm">Nothing yet</strong>@endif</div>
</div>
<div class="spt-filterbox"><form method="GET" action="{{ route('ra.spt.part-views') }}" class="spt-filters">
<div class="spt-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zm10 2-4.3-4.3"/></svg><input type="search" name="q" value="{{ $in['q'] ?? '' }}" placeholder="Search parts by name…" aria-label="Search parts"></div>
<select name="category" aria-label="Category" onchange="this.form.submit()"><option value="">All categories</option>@foreach($v['categories'] as $c)<option @selected(($in['category'] ?? '') === $c)>{{ $c }}</option>@endforeach</select>
<select name="brand" aria-label="Brand" onchange="this.form.submit()"><option value="">All brands</option>@foreach($v['brands'] as $c)<option @selected(($in['brand'] ?? '') === $c)>{{ $c }}</option>@endforeach</select>
<input type="date" name="from" value="{{ $v['from'] }}" aria-label="From date" onchange="this.form.submit()"><span class="tiny">to</span><input type="date" name="to" value="{{ $v['to'] }}" max="{{ \App\Services\Spt\RaSptPartViews::today() }}" aria-label="To date" onchange="this.form.submit()">
<select name="sort" aria-label="Order" onchange="this.form.submit()">@foreach(\App\Services\Spt\RaSptPartViews::SORTS as $k => $t)<option value="{{ $k }}" @selected($v['sort'] === $k)>{{ $t }}</option>@endforeach</select>
<button class="spt-btn">Search</button>
</form></div>
<div class="spt-box"><h2 class="spv-h">Website: views of each part</h2>
@if($rows->isEmpty())
<div class="spt-empty">{{ $v['total'] ? 'No part matches your search.' : ($v['since'] ? 'No parts were opened on these dates.' : 'No views counted yet. Parts show here as soon as customers open them on the website.') }}</div>
@else
<table class="spv-t"><thead><tr><th class="n"><span style="position:absolute;clip:rect(0 0 0 0)">Place</span></th><th>Part</th><th class="c">Category</th><th class="b"></th><th class="r">Viewed</th></tr></thead><tbody>
@foreach($rows as $i => $x)
<tr><td class="n">{{ $rows->firstItem() + $i }}</td><td><b>{{ $x['title'] }}</b><small>{{ $x['sku'] }}</small></td><td class="c">@if($x['category'] !== '')<span class="spt-pill {{ in_array($x['category'], ['Display', 'Parts'], true) ? $x['category'] : '' }}">{{ $x['category'] }}</span>@endif</td>
<td class="b"><div class="spv-bar" title="{{ $times($x['views']) }}"><i style="width:{{ round($x['views'] / $v['max'] * 100, 1) }}%"></i></div></td><td class="r">{{ $times($x['views']) }}</td></tr>
@endforeach
</tbody></table>
<div class="spt-paging"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }} {{ $rows->total() === 1 ? 'part' : 'parts' }}</span>
@if($rows->lastPage() > 1)<nav aria-label="Pages">@if($rows->currentPage() > 1)<a href="{{ $q(['page' => $rows->currentPage() - 1]) }}">Previous</a>@endif <span class="cur">{{ $rows->currentPage() }}</span> @if($rows->hasMorePages())<a href="{{ $q(['page' => $rows->currentPage() + 1]) }}">Next</a>@endif</nav>@endif</div>
@endif
</div>
<p class="tiny" style="margin-top:10px">One view is one time a customer opened a part’s details. Prices seen in a list are not counted, and nothing is kept about who looked.@if($v['since']) Counting started on {{ $d($v['since']) }}.@endif The existing SPT app is not counted.</p>
