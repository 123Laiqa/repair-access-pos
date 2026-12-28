@extends('ra.layout')
@section('title', 'Accounts')
@section('topbar', 'Accounts')
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); @endphp
<div class="pagehead"><div><h1>Accounts</h1><p class="sub">Everyone you sell to, buy from or pay, with what is owed.</p></div><div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx', 'page' => null]) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button><a class="btn soft" href="{{ route('ra.accounts') }}">Reset</a><a class="btn" href="{{ route('ra.accounts.new') }}">New account</a></div></div>
@include('ra.phones._nav')
<style>.ac-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:14px;margin-bottom:18px}.ac-sum .card{margin:0;color:var(--ink)}.ac-sum b{display:block;font-size:24px;margin-top:4px}</style>
<div class="ac-sum"><a class="card" href="{{ route('ra.accounts', ['show' => 'owe_us']) }}">They owe you<b>{{ $m($owed) }}</b></a><a class="card" href="{{ route('ra.accounts', ['show' => 'we_owe']) }}">You owe<b>{{ $m($owe) }}</b></a>
@foreach($banks->take(3) as $b)<a class="card" href="{{ route('ra.accounts.show', $b->id) }}">{{ $b->name }}<b>{{ $m($b->balance) }}</b></a>@endforeach</div>
<div class="card"><form method="get" class="ph-row ph-hide" style="margin-bottom:12px"><div class="field"><label for="l-q">Search</label><input id="l-q" name="q" value="{{ $q }}" maxlength="80" placeholder="Name, phone, VAT number"></div>
<div class="field"><label for="l-s">Show</label><select id="l-s" name="show" onchange="this.form.submit()">@foreach(['' => 'Everyone', 'owe_us' => 'They owe you', 'we_owe' => 'You owe them'] + array_map(fn ($k) => $k === 'Staff' || $k === 'Other' ? $k : $k.'s', \App\Services\Phones\Accounts::KINDS) as $k => $t)<option value="{{ $k }}" @selected($show === $k)>{{ $t }}</option>@endforeach</select></div>
<div class="field"><label for="l-r">Rows</label><select id="l-r" name="rows" onchange="this.form.submit()">@foreach([50, 100, 500, 1000] as $n)<option @selected($rows === $n)>{{ $n }}</option>@endforeach</select></div><button class="btn soft">Search</button></form>
<div class="table-wrap"><table class="ph-list"><thead><tr><th>Name</th><th>Type</th><th>Contact</th><th>Phone</th><th>Email</th><th>VAT number</th><th class="ph-num">Balance</th></tr></thead><tbody>
@forelse($page as $a)<tr><td><a href="{{ route('ra.accounts.show', $a->id) }}">{{ $a->name }}</a></td><td>{{ \App\Services\Phones\Accounts::kind($a) }}</td><td>{{ $a->contact }}</td><td>{{ $a->phone }}</td><td>{{ $a->email }}</td><td>{{ $a->vat_number }}</td>
<td class="ph-num">@if($a->balance){{ $m(abs($a->balance)) }}@if($a->kind !== 'bank') <span class="tiny">{{ $a->balance > 0 ? 'owes you' : 'you owe' }}</span>@elseif($a->balance < 0) <span class="tiny">overdrawn</span>@endif @endif</td></tr>
@empty<tr><td colspan="7">No accounts match.</td></tr>@endforelse</tbody></table></div><div class="ph-hide" style="margin-top:12px">{{ $page->links() }}</div></div>
@endsection
