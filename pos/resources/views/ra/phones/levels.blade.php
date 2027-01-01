@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'phone-levels', 'Stock against orders'); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
@php $S = \App\Services\Phones\OldStockPages::class; $me = auth()->user(); $old = $S::on($me);
// The old words for the choices it has, first; what is posted stays.
if ($old && isset($choices['show'])) $choices['show'][1] = $S::choices($me, 'levels', $choices['show'][1]); @endphp
<div class="pagehead"><div><h1>{{ $raTitle }}</h1>@if($old)<p class="sub">{{ $S::MORE['click'] }}</p>@endif<p class="sub">Available can be sold now. @if($old)Grades and colours describe the catalogue. Counts and minimums are per model and size.@endif Committed is still to go out on customer orders. Final is what is left after those.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.reorder') }}">Reorder</a></div></div>
@include('ra.phones._nav')
<p id="lv-said" role="status" class="tiny" style="min-height:20px"></p>
{{-- One of the old choices is a long line: it must not push the page wider than a phone. --}}
@if($old)<style>.pl-bar .pl-pick{max-width:100%;min-width:0}.pl-bar .pl-pick select{min-width:0;max-width:100%;flex:1 1 auto}</style>@endif
@include('ra.phones._bar')
<div class="card pl-card"><div class="table-wrap pl-w"><table class="ph-list pl-t"><thead><tr>@foreach($cols as $k => $c)<th @class(['ph-num' => ($c[1] ?? '') === 'num'])><a href="{{ request()->fullUrlWithQuery(['s' => $order === $k ? '-'.$k : $k, 'page' => null]) }}" style="color:inherit;text-decoration:none">{{ $c[0] }}</a></th>@if($old && $k === 'low')<th class="ph-num">{{ $S::MORE['difference'] }}</th>@endif @endforeach</tr></thead><tbody>
@forelse($list as $x)<tr>@foreach($cols as $k => $c)@if($k === 'low')<td class="ph-num"><input class="lv" data-kind="{{ $x['_key'] }}" @if($old) data-have="{{ $x['available'] }}" @endif type="number" min="0" max="100000" value="{{ $x['low'] }}" @if($old) placeholder="{{ $S::MORE['set'] }}" @endif style="width:92px;min-height:40px;text-align:right" aria-label="Lowest to keep of {{ $x['make'] }} {{ $x['model'] }} {{ $x['capacity'] }}"></td>@if($old)<td class="ph-num lv-d">{{ $x['low'] === null ? '' : $x['available'] - $x['low'] }}</td>@endif
@elseif($k === 'state')<td>@if($x['state'])<span class="pill" style="background:#fdecec;color:#8d2323">{{ $x['state'] }}</span>@endif</td>
@else<td @class(['ph-num' => ($c[1] ?? '') === 'num'])>@if($k === 'final')<b>{{ $x[$k] }}</b>@else{{ $x[$k] }}@endif</td>@endif @endforeach</tr>
@empty<tr><td colspan="{{ count($cols) + ($old ? 1 : 0) }}">{{ $f || $q !== '' ? 'Nothing matches. Clear the boxes below to see everything.' : $empty }}</td></tr>@endforelse</tbody>
<tfoot>@if($list->isNotEmpty())<tr>@foreach($cols as $k => $c)<td @class(['ph-num' => ($c[1] ?? '') === 'num'])>{{ $sum[$k] ?? ($loop->first ? 'All' : '') }}</td>@if($old && $k === 'low')<td></td>@endif @endforeach</tr>@endif
<tr class="pl-s ph-hide">@foreach($cols as $k => $c)<td><input form="pl-f" name="f[{{ $k }}]" value="{{ $f[$k] ?? '' }}" maxlength="80" placeholder="Search" aria-label="Search {{ $c[0] }}"></td>@if($old && $k === 'low')<td></td>@endif @endforeach</tr></tfoot></table></div>
@include('ra.phones._foot')</div>
<script>
document.querySelectorAll('.lv').forEach(function (i) {
  i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); i.blur(); } });
  i.addEventListener('change', function () {
    var said = document.getElementById('lv-said');
    fetch(@json(route('ra.phones.levels.save')), {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}, body: JSON.stringify({kind: i.dataset.kind, low: i.value})})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not save.'); return j; }); })
      .then(function (j) { i.style.background = '#e8f8ee'; var d = i.closest('tr').querySelector('.lv-d'); if (d) d.textContent = i.value === '' ? '' : (parseInt(i.dataset.have, 10) - parseInt(i.value, 10)); said.textContent = i.getAttribute('aria-label').replace('Lowest to keep of ', '') + ': ' + j.message; })
      .catch(function (x) { i.style.background = '#fdecec'; said.textContent = x.message; });
  });
});
</script>
@endsection
