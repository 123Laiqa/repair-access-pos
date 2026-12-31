@extends('ra.layout')
@php $raTitle = request('show') === 'low' ? \App\Services\Phones\OldWords::title(auth()->user(), 'phone-levels-low', 'Stock against orders') : 'Stock against orders'; @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">Available can be sold now. Committed is still to go out on customer orders. Final is what is left after those.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.reorder') }}">Reorder</a></div></div>
@include('ra.phones._nav')
<p id="lv-said" role="status" class="tiny" style="min-height:20px"></p>
@include('ra.phones._bar')
<div class="card pl-card"><div class="table-wrap pl-w"><table class="ph-list pl-t"><thead><tr>@foreach($cols as $k => $c)<th @class(['ph-num' => ($c[1] ?? '') === 'num'])><a href="{{ request()->fullUrlWithQuery(['s' => $order === $k ? '-'.$k : $k, 'page' => null]) }}" style="color:inherit;text-decoration:none">{{ $c[0] }}</a></th>@endforeach</tr></thead><tbody>
@forelse($list as $x)<tr>@foreach($cols as $k => $c)@if($k === 'low')<td class="ph-num"><input class="lv" data-kind="{{ $x['_key'] }}" type="number" min="0" max="100000" value="{{ $x['low'] }}" style="width:92px;min-height:40px;text-align:right" aria-label="Lowest to keep of {{ $x['make'] }} {{ $x['model'] }} {{ $x['capacity'] }}"></td>
@elseif($k === 'state')<td>@if($x['state'])<span class="pill" style="background:#fdecec;color:#8d2323">{{ $x['state'] }}</span>@endif</td>
@else<td @class(['ph-num' => ($c[1] ?? '') === 'num'])>@if($k === 'final')<b>{{ $x[$k] }}</b>@else{{ $x[$k] }}@endif</td>@endif @endforeach</tr>
@empty<tr><td colspan="{{ count($cols) }}">{{ $f || $q !== '' ? 'Nothing matches. Clear the boxes below to see everything.' : $empty }}</td></tr>@endforelse</tbody>
<tfoot>@if($list->isNotEmpty())<tr>@foreach($cols as $k => $c)<td @class(['ph-num' => ($c[1] ?? '') === 'num'])>{{ $sum[$k] ?? ($loop->first ? 'All' : '') }}</td>@endforeach</tr>@endif
<tr class="pl-s ph-hide">@foreach($cols as $k => $c)<td><input form="pl-f" name="f[{{ $k }}]" value="{{ $f[$k] ?? '' }}" maxlength="80" placeholder="Search" aria-label="Search {{ $c[0] }}"></td>@endforeach</tr></tfoot></table></div>
@include('ra.phones._foot')</div>
<script>
document.querySelectorAll('.lv').forEach(function (i) {
  i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); i.blur(); } });
  i.addEventListener('change', function () {
    var said = document.getElementById('lv-said');
    fetch(@json(route('ra.phones.levels.save')), {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}, body: JSON.stringify({kind: i.dataset.kind, low: i.value})})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not save.'); return j; }); })
      .then(function (j) { i.style.background = '#e8f8ee'; said.textContent = i.getAttribute('aria-label').replace('Lowest to keep of ', '') + ': ' + j.message; })
      .catch(function (x) { i.style.background = '#fdecec'; said.textContent = x.message; });
  });
});
</script>
@endsection
