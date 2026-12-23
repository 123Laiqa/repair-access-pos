{{-- The open job beside the repairs list: money and next step, or this customer's history. --}}
@php $P = \App\Services\RaLayoutPages::class; $r = $job['r']; [$due, $late] = $P::due($r); $next = $P::next($r->status); $money = fn ($p) => '£'.number_format($p / 100, 2); @endphp
@if($kind === 'history')
<h2>{{ $r->customer_name }}</h2>
<p class="l2j-line"><b>{{ $job['jobs'] }} {{ $job['jobs'] === 1 ? 'repair' : 'repairs' }}@if($job['spent'] !== null) · {{ $money($job['spent']) }} spent @endif</b><small>Customer since {{ $job['since'] }}</small></p>
<a class="l2j-line on" href="{{ $P::link($r) }}"><b>#{{ $r->id }} {{ $r->device_brand }} {{ $r->device_model }}</b><small>{{ \Illuminate\Support\Str::limit($r->fault, 60) }}</small><small>{{ $P::stageName($r->status) }}{{ $due ? ' · '.($late ? $due : 'due '.lcfirst($due)) : '' }}</small></a>
@foreach($job['past'] as $x)<a class="l2j-line" href="{{ $P::link($x) }}"><b>#{{ $x->id }} {{ $x->device_brand }} {{ $x->device_model }}</b><small>{{ $P::stageName($x->status) }} · {{ \Carbon\Carbon::parse($x->created_at)->format('j M Y') }}</small></a>@endforeach
<h3>Private notes</h3><p class="l2j-line">{{ $r->notes ?: 'No notes on this repair.' }}</p>
@else
<h2>#{{ $r->id }} {{ $r->device_brand }} {{ $r->device_model }}</h2>
<p class="l2j-sub">{{ \Illuminate\Support\Str::limit($r->fault, 120) }} · {{ $r->customer_name }}{{ $r->staff_name ? ' · '.$r->staff_name : '' }}</p>
<dl><div><dt>Stage</dt><dd><span class="l2-dot" style="--d:{{ $P::colour($r->status) }}">{{ $P::stageName($r->status) }}</span></dd></div>@if($due)<div><dt>Due</dt><dd @class(['l2-late' => $late])>{{ $due }}</dd></div>@endif
<div><dt>Quote</dt><dd>{{ $money($r->quote_pence) }}</dd></div>@if($job['paid'] !== null)<div><dt>Paid</dt><dd>{{ $money($job['paid']) }}</dd></div><div><dt>Left to pay</dt><dd>{{ $money(max(0, $r->quote_pence - $job['paid'])) }}</dd></div>@endif</dl>
@if($job['events']->isNotEmpty())<h3>Last steps</h3>@foreach($job['events'] as $e)<p class="l2j-line"><b>{{ $P::stageName($e->new_status) }}</b><small>{{ \Carbon\Carbon::parse($e->created_at)->format('j M, H:i') }}{{ $e->note ? ' · '.\Illuminate\Support\Str::limit($e->note, 60) : '' }}</small></p>@endforeach @endif
@endif
<div class="l2j-acts">
@if($next)<form method="POST" action="{{ route('ra.repairs.status', \App\Support\RaRepairSlug::key($r->id)) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $next[0] }}"><button class="btn {{ $kind === 'history' ? 'light' : '' }}">{{ $next[1] }}</button></form>@endif
@if($job['pay'])<a class="btn light" href="{{ route('ra.checkout', ['repair' => $r->id]) }}">Take payment</a>@endif
<a class="btn {{ $next && $kind !== 'history' ? 'light' : '' }}" href="{{ $P::link($r) }}">Open repair</a></div>
