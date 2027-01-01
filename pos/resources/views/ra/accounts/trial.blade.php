@extends('ra.layout')
@php $O = \App\Services\Phones\OldAccountPages::class; $old = $O::on(auth()->user()); $w = fn (string $ours) => $O::say(auth()->user(), $ours, 'trial'); @endphp
@section('title', $w('Trial balance'))
@section('topbar', $w('Trial balance'))
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); $dr = array_sum(array_map(fn ($r) => max(0, $r[2]), $rows)); $cr = array_sum(array_map(fn ($r) => max(0, -$r[2]), $rows)); @endphp
<div class="pagehead"><div><h1>{{ $w('Trial balance') }}</h1><p class="sub">{{ $from || $to ? 'What was added on each side in these dates, for your accountant.' : 'Everything recorded here up to today, for your accountant.' }}</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.accounts.trial', array_filter(['from' => $from, 'to' => $to, 'sort' => $old ? $sort : null]) + ['format' => 'xlsx']) }}">Export</a>@unless($old)<button class="btn soft" type="button" onclick="print()">Print</button>@endunless</div></div>
@include('ra.phones._nav')
<form method="get" class="ph-row ph-hide" style="margin-bottom:16px"@if($old) role="group" aria-labelledby="d-r"@endif>@if($old)<b id="d-r" style="align-self:end;padding-bottom:12px">{{ $O::MORE['trial']['range'] }}</b>@endif<div class="field"><label for="d-f">From</label><input id="d-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="d-t">To</label><input id="d-t" type="date" name="to" value="{{ $to }}"></div>@if($old)
<div class="field"><label for="balance-sort">Sort by</label><select name="sort" id="balance-sort">
@foreach(['type' => 'Account type', 'high' => 'Balance high to low', 'low' => 'Balance low to high'] as $key => $label)
<option value="{{ $key }}" @selected($key === $sort)>{{ $label }}</option>
@endforeach
</select></div>
<div class="field"><label for="report-output">Output</label><select name="output" id="report-output"><option value="online">Online view</option><option value="pdf">PDF</option></select></div>
@endif
<button class="btn soft">{{ $w('Show') }}</button>@if($from || $to)<a class="btn soft" href="{{ route('ra.accounts.trial') }}">All dates</a>@endif</form>
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr><th>Name</th><th class="ph-num">Debit</th><th class="ph-num">Credit</th></tr></thead><tbody>
@php $g = ''; @endphp
@forelse($rows as $r)
@if($g !== $r[0])<tr><th colspan="3">{{ $g = $r[0] }}</th></tr>@endif
<tr><td>@if($r[3])<a href="{{ route('ra.accounts.show', $r[3]) }}">{{ $r[1] }}</a>@else{{ $r[1] }}@endif</td><td class="ph-num">{{ $r[2] > 0 ? $m($r[2]) : '' }}</td><td class="ph-num">{{ $r[2] < 0 ? $m(-$r[2]) : '' }}</td></tr>
@empty<tr><td colspan="3">Nothing recorded yet.</td></tr>@endforelse</tbody><tfoot><tr><td>Total</td><td class="ph-num">{{ $m($dr) }}</td><td class="ph-num">{{ $m($cr) }}</td></tr></tfoot></table></div>
<p class="tiny">It covers sales, refunds, account payments, phone deliveries, bills and expenses. Repairs, phones bought from the public and the value of your stock aren't in it.</p></div>
@endsection
