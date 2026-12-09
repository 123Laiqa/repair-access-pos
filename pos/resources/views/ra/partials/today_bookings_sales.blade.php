<section class="card" style="margin-top:8px" aria-labelledby="ra-today-title">
<h2 id="ra-today-title">Today’s bookings &amp; sales <span class="tiny">{{ \Illuminate\Support\Carbon::parse($today['date'])->format('l d M') }} · your branches</span></h2>
<div class="grid" style="margin:10px 0">
<div class="stat"><div class="label">Repair bookings</div><strong>{{ $today['bookings']->count() }}</strong><span class="hint">Not counted as takings</span></div>
<div class="stat"><div class="label">Completed sales</div><strong>{{ $today['sales_count'] }}</strong><span class="hint">All sources</span></div>
<div class="stat"><div class="label">Sales total</div><strong>£{{ number_format($today['total_pence'] / 100, 2) }}</strong><span class="hint">Before refunds</span></div>
</div>
<nav class="quick" aria-label="Filter sales by source" style="margin-bottom:10px">
@foreach(\App\Services\RaTodayActivity::SOURCES as $k => $l)
<a class="btn {{ $today['source'] === $k ? '' : 'soft' }} small" href="{{ request()->fullUrlWithQuery(['source' => $k]) }}#ra-today" @if($today['source'] === $k) aria-current="true" @endif>{{ $l }} ({{ $today['counts'][$k] }})</a>
@endforeach
</nav>
@if(in_array($today['source'], ['website','app','backmarket','ebay','amazon'], true) && ($today['status'][$today['source']] ?? '') !== 'connected')
<p class="notice">{{ \App\Services\RaTodayActivity::SOURCES[$today['source']] }} is not connected, so no orders are imported from it.</p>
@endif
<div class="table-wrap"><table><thead><tr><th>Source</th><th>Reference</th><th>Branch</th><th>Time</th><th>Status</th><th style="text-align:right">Amount</th></tr></thead><tbody>
@forelse($today['rows'] as $row)<tr><td>{{ \App\Services\RaTodayActivity::SOURCES[$row['source']] }}</td><td>@if($row['url'])<a href="{{ $row['url'] }}">{{ $row['reference'] }}</a>@else{{ $row['reference'] }}@endif</td><td>{{ $row['branch'] }}</td><td>{{ $row['time'] }}</td><td>{{ $row['status'] }}</td><td style="text-align:right">{{ $row['amount_pence'] < 0 ? '−' : '' }}£{{ number_format(abs($row['amount_pence']) / 100, 2) }}</td></tr>
@empty<tr><td colspan="6" class="empty">No sales {{ $today['source'] === 'all' ? '' : 'from this source ' }}today.</td></tr>@endforelse
</tbody></table></div>
<h3 style="margin-top:18px">Today’s appointments and bookings</h3>
<div class="table-wrap"><table><thead><tr><th>Time</th><th>Source</th><th>Reference</th><th>Device</th><th>Branch</th><th>Status</th></tr></thead><tbody>
@forelse($today['bookings'] as $b)<tr><td>{{ $b['time'] }}</td><td>{{ $b['source'] }}</td><td>{{ $b['reference'] }}{{ $b['customer'] ? ' · ' . $b['customer'] : '' }}</td><td>{{ $b['device'] }}</td><td>{{ $b['branch'] }}</td><td>{{ $b['status'] }}</td></tr>
@empty<tr><td colspan="6" class="empty">No bookings today.</td></tr>@endforelse
</tbody></table></div>
<p class="tiny">A repair booking becomes takings only when its sale is recorded. Times are UK time.</p>
</section>
