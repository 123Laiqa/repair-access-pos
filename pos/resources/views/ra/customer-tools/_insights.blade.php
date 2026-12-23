@include('ra.customer-tools._style')
@php
    $m = fn ($p) => '£'.number_format($p / 100, 2); $now = $filters['show'] ?? '';
    $go = fn ($k) => route('ra.invoices.index', array_filter(['show' => $now === $k ? null : $k] + array_diff_key($filters, ['show' => 1]) + ($insights['month'] ? ['from' => now()->subDays(29)->toDateString()] : [])));
@endphp
<div class="ct-cards" aria-label="Sales at a glance">
<div><span>Sales</span><b>{{ $m($insights['gross']) }}</b><small>{{ number_format($insights['count']) }} {{ $insights['count'] === 1 ? 'sale' : 'sales' }}{{ $insights['month'] ? ', last 30 days' : '' }}</small></div>
<a href="{{ $go('paid') }}" @if($now === 'paid') aria-current="true" @endif><span>Paid</span><b>{{ number_format($insights['paid']) }}</b><small>Paid in full</small></a>
<a href="{{ $go('owed') }}" @if($now === 'owed') aria-current="true" @endif><span>Still owed</span><b>{{ $m($insights['owed_pence']) }}</b><small>{{ number_format($insights['owed']) }} {{ $insights['owed'] === 1 ? 'sale' : 'sales' }}</small></a>
<a href="{{ $go('refunded') }}" @if($now === 'refunded') aria-current="true" @endif><span>Refunded</span><b>{{ $m($insights['refunded_pence']) }}</b><small>{{ number_format($insights['refunded']) }} {{ $insights['refunded'] === 1 ? 'sale' : 'sales' }}</small></a>
<a href="{{ $go('review') }}" @if($now === 'review') aria-current="true" @endif><span>Check these</span><b>{{ number_format($insights['review']) }}</b><small>Records that don’t add up</small></a>
</div>
@if($insights['more'])<p class="tiny">These figures cover the newest 1,000 sales. Choose a shorter time for exact figures.</p>@endif
@if(in_array(auth()->user()->ra_role, ['owner', 'manager'], true))<p><a class="btn soft small" href="{{ route('ra.invoices.export', $filters) }}">Download as a spreadsheet</a> <a class="btn light small" href="{{ route('ra.payment-methods') }}">Payment methods</a></p>@endif
