@extends('ra.layout')
@section('title', 'Extra costs')
@section('topbar', 'Extra costs')
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); @endphp
<div class="pagehead"><div><h1>Extra costs</h1><p class="sub">Screens, batteries, postage. Each cost is counted in that phone's profit.</p></div><div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button></div></div>
@include('ra.phones._nav')
<form class="card ph-hide" method="post" action="{{ route('ra.phones.costs.save') }}">@csrf<h2>Add to one phone or many</h2>
<div class="field"><label for="c-i">IMEIs, up to {{ config('ra_phone_trade.max_costs') }}</label><textarea id="c-i" name="imeis" rows="4" required maxlength="20000" spellcheck="false">{{ old('imeis', $imeis) }}</textarea></div>
<div class="ph-grid" style="margin:12px 0"><div class="field"><label for="c-c">Cost for each phone</label><input id="c-c" name="cost" inputmode="decimal" placeholder="£" value="{{ old('cost') }}"></div><div class="field"><label for="c-w">What for</label><input id="c-w" name="what" maxlength="120" placeholder="Screen" value="{{ old('what') }}"></div><div class="field"><label for="c-n">Extra info on the phone</label><input id="c-n" name="info" maxlength="300" placeholder="Leave empty to keep it" value="{{ old('info') }}"></div></div>
<button class="btn">Save</button></form>
<div class="card"><form method="get" class="ph-row ph-hide" style="margin-bottom:12px"><div class="field"><label for="c-q">IMEI, item or what for</label><input id="c-q" name="q" value="{{ $q }}" maxlength="80"></div><button class="btn soft">Search</button></form>
<div class="table-wrap"><table class="ph-list"><thead><tr><th>Date</th><th>IMEI</th><th>Item</th><th>What for</th><th class="ph-num">Cost</th><th>Added by</th><th class="ph-hide"></th></tr></thead><tbody>
@forelse($page as $c)<tr><td>{{ \Carbon\Carbon::parse($c->created_at)->timezone('Europe/London')->format('d M y') }}</td><td><a href="{{ route('ra.phones.find', ['q' => $c->serial]) }}">{{ $c->serial }}</a></td><td>{{ $c->name }}</td><td>{{ $c->what }}</td><td class="ph-num">{{ $m((int) $c->pence) }}</td><td>{{ $c->person }}</td><td class="ph-hide">@if($c->status === 'in_stock' && !$c->past)<form method="post" action="{{ route('ra.phones.costs.delete', $c->id) }}" onsubmit="return confirm('Take this cost off the phone?')">@csrf @method('DELETE')<button class="btn soft">Take off</button></form>@endif</td></tr>
@empty<tr><td colspan="7">No extra costs yet.</td></tr>@endforelse</tbody>@if($total)<tfoot><tr><td colspan="4">All</td><td class="ph-num">{{ $m($total) }}</td><td colspan="2"></td></tr></tfoot>@endif</table></div>{{ $page->links() }}</div>
@endsection
