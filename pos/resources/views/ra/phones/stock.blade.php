@extends('ra.layout')
@php $raTitle = $all ? \App\Services\Phones\OldWords::title(auth()->user(), 'imei-items', 'All IMEIs') : 'Phones in stock'; @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
@php $money = ['purchase', 'extra', 'price']; $here = $all ? 'ra.phones.items' : 'ra.phones'; $list = $page->getCollection(); @endphp
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">{{ number_format($page->total()) }} {{ $page->total() === 1 ? 'IMEI' : 'IMEIs' }}. {{ $all ? 'Everything you have ever had, sold ones too.' : 'Tap a sale price, purchase price or extra info to change it.' }}</p></div>
<div class="actions"><a class="btn" href="{{ route('ra.phones.add') }}">Add phones</a></div></div>
@include('ra.phones._nav')
@if($places)<div class="ph-row ph-hide" style="margin:0 0 14px"><a @class(['btn', 'soft' => $place !== '']) href="{{ route('ra.phones') }}">All {{ array_sum($places) }}</a>@foreach(\App\Services\Phones\PhoneMoves::PLACES as $k => $n)@if($places[$k] ?? 0) <a @class(['btn', 'soft' => $place !== $k]) href="{{ route('ra.phones', ['place' => $k]) }}">{{ $n }} {{ $places[$k] }}</a>@endif @endforeach</div>@endif
@include('ra.phones._bar', ['n' => $rows, 'keep' => array_filter(['place' => $place]), 'choices' => $branches->count() > 1 ? ['branch' => ['Branch', ['' => 'All my branches'] + $branches->pluck('name', 'id')->all(), $branch ?: '']] : []])
<div class="card pl-card"><div class="table-wrap pl-w"><table class="ph-list pl-t"><thead><tr><th class="ph-hide"><input type="checkbox" id="ph-all" aria-label="Choose every row" style="width:20px;min-width:20px"></th>@foreach($columns as $k => $c)<th @class(['ph-num' => in_array($k, $money)])>{{ $c[0] }}</th>@endforeach</tr></thead><tbody>
@forelse($list as $u)<tr data-u="{{ $u->id }}"><td class="ph-hide"><input type="checkbox" class="ph-one" value="{{ $u->id }}" data-s="{{ $u->serial }}" aria-label="Choose {{ $u->serial }}" style="width:20px"></td>
@foreach($columns as $k => $c)
@if($k === 'serial')<td><a href="{{ route('ra.phones.find', ['q' => $u->serial]) }}" @if($new) target="_blank" rel="noopener" @endif>{{ $u->serial }}</a></td>
@elseif(in_array($u->status, \App\Services\Phones\PhoneMoves::owned(), true) && in_array($k, ['purchase', 'price', 'extra_info']))
@php $v = $k === 'extra_info' ? $u->extra_info : ($u->$k === null ? '' : number_format($u->$k / 100, 2, '.', '')); $w = ['purchase' => 'purchase', 'price' => 'sale', 'extra_info' => 'info'][$k]; @endphp
<td><input class="ph-edit {{ $k === 'extra_info' ? '' : 'ph-num' }}" data-w="{{ $w }}" value="{{ $v }}" maxlength="300" @if($k !== 'extra_info') inputmode="decimal" @endif aria-label="{{ $c[0] }} of {{ $u->serial }}"></td>
@elseif(in_array($k, $money))<td class="ph-num">{{ $k === 'extra' && !$u->extra ? '' : \App\Services\Phones\PhoneTrade::money($u->$k) }}</td>
@elseif($k === 'since')<td style="white-space:nowrap">{{ \Carbon\Carbon::parse($u->since)->format('d M y') }}</td>
@elseif($k === 'days')<td class="ph-num">{{ max(0, (int) \Carbon\Carbon::parse($u->here)->diffInDays(now('Europe/London')->startOfDay(), false)) }}</td>
@elseif($k === 'place')<td><span class="pill" title="{{ $u->hold_note }}">{{ $u->place }}</span></td>
@else<td>{{ $u->$k }}</td>
@endif
@endforeach</tr>
@empty<tr><td colspan="{{ count($columns) + 1 }}">No phones match. @if(!$f)<a href="{{ route('ra.phones.add') }}">Add your first phones</a>@endif</td></tr>
@endforelse</tbody>
<tfoot>@if($list->isNotEmpty())<tr><td class="ph-hide"></td>@foreach($columns as $k => $c)<td class="ph-num">@if($k === 'serial'){{ $list->count() }} on this page @elseif(in_array($k, $money)){{ \App\Services\Phones\PhoneTrade::money((int) $list->sum($k)) }}@endif</td>@endforeach</tr>@endif
<tr class="pl-s ph-hide"><td></td>@foreach($columns as $k => $c)<td>@if($c[1])<input form="pl-f" name="f[{{ $k }}]" value="{{ $f[$k] ?? '' }}" maxlength="80" placeholder="Search" aria-label="Search {{ $c[0] }}">@endif</td>@endforeach</tr></tfoot></table></div>
@include('ra.phones._foot', ['list' => $page])</div>
<div class="card ph-hide" id="ph-chosen" hidden><h2><span id="ph-c">0</span> chosen</h2>
@include('ra.phones._labels', ['units' => ''])
<div class="ph-row" style="margin-top:12px">@if(!$all)<a class="btn soft" id="ph-cost" href="{{ route('ra.phones.costs') }}">Add an extra cost or info</a> <a class="btn soft" id="ph-move" href="{{ route('ra.phones.move') }}">Move or hold</a> <a class="btn soft" id="ph-back" href="{{ route('ra.phones.return', 'supplier') }}">Return to supplier</a> <button class="btn soft" type="button" id="ph-sell">Sell these</button>@endif</div></div>
<script>
(function(){var t=document.querySelector('meta[name=csrf-token]'),tok=t?t.content:'{{ csrf_token() }}',one=[].slice.call(document.querySelectorAll('.ph-one')),all=document.getElementById('ph-all'),box=document.getElementById('ph-chosen');
function ch(){var c=one.filter(function(x){return x.checked});box.hidden=!c.length;document.getElementById('ph-c').textContent=c.length;box.querySelector('[name=units]').value=c.map(function(x){return x.value}).join(',');var s=c.map(function(x){return x.dataset.s});['ph-cost','ph-move','ph-back'].forEach(function(n){var a=document.getElementById(n);if(a)a.href=a.href.split('?')[0]+'?imeis='+encodeURIComponent(s.slice(0,200).join(','))});box.s=s}
all.addEventListener('change',function(){one.forEach(function(x){x.checked=all.checked});ch()});one.forEach(function(x){x.addEventListener('change',ch)});ch();
var sell=document.getElementById('ph-sell');if(sell)sell.addEventListener('click',function(){sessionStorage.setItem('ra-phones-sell',box.s.join(' '));location='{{ route('ra.phones.sale') }}'});
document.querySelectorAll('.ph-edit').forEach(function(i){var was=i.value;i.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();i.blur()}});i.addEventListener('change',function(){fetch('{{ url('/pos/phones/unit') }}/'+i.closest('tr').dataset.u,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':tok},body:JSON.stringify({what:i.dataset.w,value:i.value})}).then(function(r){return r.json().then(function(j){if(!r.ok)throw new Error(j.message||'Not saved. Try again.');i.value=was=j[i.dataset.w];i.classList.remove('no');i.classList.add('ok');i.title='';setTimeout(function(){i.classList.remove('ok')},1500)})}).catch(function(e){i.classList.add('no');i.title=e.message;alert(e.message);i.value=was})})})})();
</script>
@endsection
