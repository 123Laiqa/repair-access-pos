{{-- A phone trader's own phones and prices, under the price pages' own grid. Nothing for any other shop or page: see GridPhones::shown(). --}}
@php $raGrid = \App\Services\Phones\GridPhones::shown(auth()->user(), request()->route()?->getName(), request()->route('tab')); @endphp
@if($raGrid)
@php $raMoney = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); @endphp
<style>.ra-gp{margin:22px 0 0}.ra-gp h2{font-size:20px;margin:0 0 4px}.ra-gp p{margin:0 0 12px;color:#475569;font-size:15px}.ra-gp a{font-weight:700}.ra-gp table{width:100%;min-width:0;border-collapse:collapse;background:#fff}@media(max-width:700px){.ra-gp th,.ra-gp td{padding:8px 8px}.ra-gp td b{font-size:15px}}.ra-gp th,.ra-gp td{padding:10px 12px;border-bottom:1px solid #e2e8f0;text-align:right;white-space:nowrap}.ra-gp th:first-child,.ra-gp td:first-child{text-align:left;white-space:normal}.ra-gp thead th{font-size:13px;color:#475569;text-transform:none}.ra-gp tbody th{font-size:15px;color:#0f172a;text-transform:none;letter-spacing:0;background:none}.ra-gp td b{display:block;font-size:16px}.ra-gp td small{color:#475569;font-size:13px}.ra-gp .none{color:#94a3b8}@media print{.ra-gp a{display:none}}</style>
<section class="ra-gp" id="ra-grid-phones" aria-labelledby="ra-gp-h">
<h2 id="ra-gp-h">Your phones in stock</h2>
<p>These came in by IMEI. Each box shows the price on the phones and how many you have. {{ $raGrid['n'] }} {{ $raGrid['n'] === 1 ? 'phone' : 'phones' }}.
@if($raGrid['prices'])<a href="{{ $raGrid['prices'] }}">Change a price</a> · @endif<a href="{{ route('ra.phones') }}">See every phone</a></p>
<div class="card" style="padding:0"><div class="table-wrap"><table>
<thead><tr><th scope="col">Model</th>@foreach($raGrid['grades'] as $g)<th scope="col">{{ $g === '' ? 'No grade' : $g }}</th>@endforeach<th scope="col">In stock</th></tr></thead>
<tbody>
@foreach($raGrid['rows'] as $row)
<tr><th scope="row" style="font-weight:600">{{ $row['name'] }}</th>
@foreach($raGrid['grades'] as $g)
@php $c = $row['cells'][$g] ?? null; @endphp
<td>@if($c)<b>{{ $c['low'] === null ? 'No price' : ($c['low'] === $c['high'] ? $raMoney($c['low']) : $raMoney($c['low']).' to '.$raMoney($c['high'])) }}</b><small>{{ $c['n'] }} in stock</small>@else<span class="none">–</span>@endif</td>
@endforeach
<td><b>{{ $row['n'] }}</b></td></tr>
@endforeach
</tbody></table></div></div>
</section>
@endif
