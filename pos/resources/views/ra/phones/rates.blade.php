@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'phone-prices', 'Phone prices'); $S = \App\Services\Phones\OldStockPages::class; $old = $S::on(auth()->user()); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">Set one price for every phone of the same kind in stock. Phones you add later keep the price you give them then.</p></div>@if(\App\Services\Phones\GridPhones::for(auth()->user()))<div class="actions"><a class="btn soft" href="{{ route('ra.phones.grid') }}">Compare with the price grid</a></div>@endif</div>
@include('ra.phones._nav')
<p id="rt-said" role="status" class="tiny" style="min-height:20px"></p>
@include('ra.phones._bar')
<div class="card pl-card"><div class="table-wrap pl-w"><table class="ph-list pl-t"><thead><tr><th>{{ ($cols['price'][0] ?? 'Price') === 'Price' ? 'Set price' : $cols['price'][0] }}</th>@foreach($cols as $k => $c)@if($k !== 'price')<th @class(['ph-num' => in_array($c[1] ?? '', ['num', 'money'], true)])>{{ $c[0] }}</th>@endif @endforeach</tr></thead><tbody>
@forelse($list as $x)<tr><td style="white-space:nowrap"><form class="rt" data-key="{{ $x['_key'] }}" data-n="{{ $x['total'] }}" style="display:flex;gap:8px;margin:0"><input name="price" inputmode="decimal" style="width:104px;min-height:40px" value="{{ $x['price'] === null ? '' : number_format($x['price'] / 100, 2, '.', '') }}" placeholder="{{ $x['price'] === null ? 'Mixed' : '£' }}" aria-label="Price for {{ $x['make'] }}, {{ $x['model'] }} {{ $x['capacity'] }} grade {{ $x['grade'] }}"><button class="btn soft" aria-label="Set the price for {{ $x['model'] }} {{ $x['capacity'] }} grade {{ $x['grade'] }}">Set</button></form>@if($x['_small']['price'])<div class="tiny">{{ $x['_small']['price'] }}</div>@endif</td>
@foreach($cols as $k => $c)@if($k === 'trade')<td class="ph-num"><input class="rt-t" data-key="{{ $x['_key'] }}" inputmode="decimal" style="width:104px;min-height:40px;text-align:right" placeholder="£" value="{{ $x['trade'] === null ? '' : number_format($x['trade'] / 100, 2, '.', '') }}" aria-label="Trade price for {{ $x['make'] }}, {{ $x['model'] }} {{ $x['capacity'] }} grade {{ $x['grade'] }}"></td>@elseif($k !== 'price')<td @class(['ph-num' => in_array($c[1] ?? '', ['num', 'money'], true)])>{{ \App\Services\Phones\PhoneList::words($x[$k] ?? '', $c[1] ?? 'text') }}</td>@endif @endforeach</tr>
@empty<tr><td colspan="9">{{ $f || $q !== '' ? 'Nothing matches. Clear the boxes below to see everything.' : $empty }}</td></tr>@endforelse</tbody>
<tfoot>@if($list->isNotEmpty())<tr><td>All</td>@foreach($cols as $k => $c)@if($k !== 'price')<td class="ph-num">{{ $k === 'total' ? $sum['total'] : '' }}</td>@endif @endforeach</tr>@endif
<tr class="pl-s ph-hide">@foreach($cols as $k => $c)<td><input form="pl-f" name="f[{{ $k }}]" value="{{ $f[$k] ?? '' }}" maxlength="80" @if($old && $k === 'type') list="rt-types" placeholder="{{ $S::MORE['select'] }}" @else placeholder="Search" @endif aria-label="Search {{ $c[0] }}"></td>@endforeach</tr></tfoot></table></div>
{{-- Under "Type" the old POS has a list of its types. Ours stays a box to type in, because a shop can have types of its own, and offers that list. --}}
@if($old)<datalist id="rt-types">@foreach(array_diff($S::TYPES, ['Computer']) as $t)<option value="{{ $t }}">@endforeach</datalist>@endif
@include('ra.phones._foot')</div>
<script>
document.querySelectorAll('.rt-t').forEach(function (i) {
  i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); i.blur(); } });
  i.addEventListener('change', function () {
    var said = document.getElementById('rt-said');
    fetch(@json(route('ra.phones.trade-price')), {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}, body: JSON.stringify({key: i.dataset.key, price: i.value})})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not save.'); return j; }); })
      .then(function (j) { i.value = j.price; i.style.background = '#e8f8ee'; said.textContent = i.getAttribute('aria-label').replace('Trade price for ', '') + ': ' + j.message; })
      .catch(function (x) { i.style.background = '#fdecec'; said.textContent = x.message; });
  });
});
document.querySelectorAll('.rt').forEach(function (f) {
  var set = f.querySelector('button'), says = set.getAttribute('aria-label'); // the button says the whole change, so a question about it can too
  f.elements.price.addEventListener('input', function () { set.setAttribute('aria-label', says + (this.value.trim() ? ' to £' + this.value.trim().replace('£', '') : '')); });
  f.addEventListener('submit', function (e) {
    e.preventDefault(); var i = f.elements.price, b = f.querySelector('button'), said = document.getElementById('rt-said'); b.disabled = true;
    fetch(@json(route('ra.phones.rates.save')), {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}, body: JSON.stringify({key: f.dataset.key, count: f.dataset.n, price: i.value})})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not save.'); return j; }); })
      .then(function (j) { i.value = j.price; i.style.background = '#e8f8ee'; said.textContent = i.getAttribute('aria-label').replace('Price for ', '') + ': ' + j.message; var t = f.parentNode.querySelector('.tiny'); if (t) t.remove(); })
      .catch(function (x) { i.style.background = '#fdecec'; said.textContent = x.message; }).finally(function () { b.disabled = false; });
  });
});
</script>
@endsection
