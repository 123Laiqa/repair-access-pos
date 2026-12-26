{{-- Work list: booking always open on the left, every open repair on one line. Refreshing the list never touches the booking. --}}
@extends('ra.layout')
@section('title','Work list')
@section('topbar','Repairs')
@section('content')
@php
    $P = \App\Services\RaLayoutPages::class; $me = auth()->user();
    $names = ['open' => 'All', 'late' => 'Late', 'today' => 'Today', 'ready' => 'Ready', 'mine' => 'Mine']; $steps = ['Booked', 'Parts', 'Repair', 'Ready'];
    if ($me->ra_role === 'technician') unset($names['mine']);
    $url = fn (array $with) => route('ra.repairs', array_filter($with + ['q' => request('q'), 'stage' => request('stage')], fn ($v) => $v !== null && $v !== ''));
    $money = fn ($p) => '£'.(($p % 100) ? number_format($p / 100, 2) : number_format($p / 100));
@endphp
<div class="wl {{ $book ? '' : 'wl-alone' }}" id="repair-booking">
@if($book)<aside class="wl-book" aria-label="Book a repair"><h2>Book a repair</h2>@include('ra.layouts2._book', ['narrow' => true, 'after' => route('ra.repairs')])
@if($booked)<p class="wl-just"><b>Just booked</b><a href="{{ $P::link($booked) }}">{{ $booked->id }}, {{ $booked->device_brand }} {{ $booked->device_model }} {{ \Illuminate\Support\Str::limit(lcfirst($booked->fault), 40) }}, {{ $booked->customer_name }}</a></p>@endif</aside>@endif
<section class="wl-main" id="wl-main" aria-label="Work list">
<a class="wl-add" href="{{ route('ra.fast_repair') }}">{!! \App\Support\RaLayoutLook::icon('page-book') !!}Book a repair</a>
<header><h1>Work list</h1>
<form method="GET" action="{{ route('ra.repairs') }}" role="search"><label class="sr-only" for="l2-q">Search repairs</label><input id="l2-q" type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Name, device or job number"><button class="sr-only">Search</button></form>
<nav class="wl-tabs" aria-label="Which repairs">@foreach($names as $k => $n)<a href="{{ $url(['stage' => $k]) }}" @class(['late' => $k === 'late' && $counts['late'] > 0]) @if($stage === $k) aria-current="true" @endif>{{ $n }} <b>{{ $counts[$k] }}</b></a>@endforeach</nav>
<details class="l2r-more"><summary>More</summary><div><a href="{{ $url(['stage' => 'done']) }}">Finished repairs</a><a href="{{ $url(['view' => 'table']) }}" data-leave>Show as a table</a><a href="{{ $url(['view' => 'board']) }}" data-leave>Show as a board</a>@foreach($more as [$n, $u])<a href="{{ $u }}" data-leave>{{ $n }}</a>@endforeach</div></details></header>
<div class="wl-rows">
@forelse($repairs as $r)@php [$words, $late] = $P::when($r); $at = $P::step($r->status); @endphp
<article @class(['wl-row', 'late' => $late])>
<a class="wl-dev" href="{{ $P::link($r) }}"><i>{{ $r->id }}</i><span><b>@if($r->rush ?? false)<em>Rush</em> @endif{{ $r->device_brand }} {{ $r->device_model }}</b><small>{{ \Illuminate\Support\Str::limit($r->fault, 60) }}</small></span></a>
<span class="wl-who">{{ $r->customer_name }}<small>{{ $r->staff_name ? 'With '.$r->staff_name : 'Nobody yet' }}</small></span>
<span class="wl-track" role="img" aria-label="{{ $r->stage_name }}" title="{{ $r->stage_name }}">@foreach($steps as $i => $s)<span @class(['done' => $i < $at, 'now' => $i === $at, 'ok' => $i === $at && $i === 3])>{{ $i === $at ? $s : '' }}</span>@endforeach</span>
<span class="wl-stage">{{ $r->stage_name }}</span>
<span class="wl-due">{{ $words ?: 'No date' }}</span>
<b @class(['wl-pay', 'paid' => $r->paid])>{{ $r->paid ? 'Paid' : ((int) $r->quote_pence < 1 ? 'No price' : $money($r->left ?? $r->quote_pence)) }}</b>
<span class="wl-act">@include('ra.layouts2._act')</span></article>
@empty<p class="ln-none">No repairs here. <a href="{{ route('ra.repairs') }}">Show open repairs</a></p>@endforelse</div>
<div class="pagination">{{ $repairs->links() }}</div></section>
<p class="wl-say" id="wl-say" role="status" hidden></p></div>
<script>
(()=>{const main=document.getElementById('wl-main'),say=document.getElementById('wl-say'),bad='The list could not be refreshed. Check your connection.';let busy=false,hide=0;
 const tell=t=>{say.textContent=t;say.hidden=!t;clearTimeout(hide);if(t)hide=setTimeout(()=>say.hidden=true,6000);};
 // Only the list is replaced, so a booking that is half typed stays where it is.
 const load=async(url,opts={},quiet)=>{if(busy)return;busy=true;main.setAttribute('aria-busy','true');const at=document.activeElement?.id==='l2-q';
  try{const r=await fetch(url,{credentials:'same-origin',...opts,headers:{'X-Work-List':'1'}});const n=new DOMParser().parseFromString(await r.text(),'text/html'),m=n.getElementById('wl-main');
   if(!m){if(r.status===419||r.redirected)location.reload();else if(!quiet)tell('That did not work. Open the repair to see why.');return;}
   main.innerHTML=m.innerHTML;if(at)document.getElementById('l2-q').focus();if(!opts.method&&!quiet)history.replaceState(null,'',url);
   if(!quiet){const w=n.querySelector('.page>.notice');tell(w?w.textContent.replace('Please check your details.','').trim():'');}}
  catch(e){if(!quiet)tell(bad);}finally{busy=false;main.removeAttribute('aria-busy');}};
 main.addEventListener('click',e=>{const a=e.target.closest('.wl-tabs a,.l2r-more a:not([data-leave]),.pagination a,.ln-none a');if(!a||e.ctrlKey||e.metaKey||e.shiftKey)return;e.preventDefault();load(a.href);});
 main.addEventListener('submit',e=>{const f=e.target;e.preventDefault();const d=new FormData(f);if(f.method==='get'){const u=new URL(f.action);d.forEach((v,k)=>v&&u.searchParams.set(k,v));load(u.href);}else{f.querySelector('button').disabled=true;load(f.action,{method:'POST',body:d});}});
 setInterval(()=>{if(!document.hidden&&!main.contains(document.activeElement)&&!main.querySelector('details[open]'))load(location.href,{},true);},60000);})();
</script>
@endsection
