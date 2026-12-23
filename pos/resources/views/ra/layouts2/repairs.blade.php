{{-- Second edition of the POS layouts: the repairs list, in the shape and order the shop's layout asks for. Same records, filters and permissions as before. --}}
@extends('ra.layout')
@section('title','Repairs')
@section('topbar','Repairs')
@section('content')
@php
    $P = \App\Services\RaLayoutPages::class; $L = $raL;
    $names = ['open' => $L['jobs'] === 'rows' ? 'To do' : 'Open', 'late' => 'Late'] + array_map(fn ($s) => $s[0], $P::STAGES) + ['done' => 'Finished', 'all' => 'All'];
    if ($L['stages'] === 'chips') $names = array_slice($names, 0, 1, true) + ['mine' => 'Mine'] + array_slice($names, 1, null, true);
    $url = fn (array $with) => route('ra.repairs', array_filter($with + ['q' => request('q'), 'stage' => request('stage'), 'view' => request('view')], fn ($v) => $v !== null && $v !== ''));
    $money = fn ($p) => '£'.number_format($p / 100, 2); $cols = $L['cols_jobs']; $side = in_array($L['stages'], ['left', 'right'], true);
    $views = array_unique(array_merge([$L['jobs']], ['table', 'cards', 'board']));
    $open = fn ($r) => $panel ? $url(['job' => $r->id, 'page' => request('page')]) : $P::link($r);
    $cell = function ($r, $c) use ($P, $money, $open) {
        [$due, $late] = $P::due($r);
        return match ($c) {
            'job' => '<a href="'.e($open($r)).'"><b>'.$r->id.'</b></a>', 'customer' => e($r->customer_name), 'device' => ($r->rush ?? false ? '<b class="l2-late">Rush</b> ' : '').'<b>'.e($r->device_brand.' '.$r->device_model).'</b>', 'fault' => e(\Illuminate\Support\Str::limit($r->fault, 48)),
            'stage' => '<span class="l2-dot" style="--d:'.$P::colour($r->status).'">'.e($r->stage_name).'</span>', 'staff' => e($r->staff_name ?: '-'), 'branch' => e($r->branch_name),
            'due' => $late ? '<b class="l2-late">'.e($due).'</b>' : e($due), 'price' => $money($r->quote_pence), default => '' };
    };
@endphp
@include('ra.layouts2._jobs_css')
<div class="l2r {{ $canCreate && in_array($L['act'], ['book', 'both'], true) ? 'l2r-act' : '' }} l2r-{{ $L['stages'] }} l2r-is-{{ $view }} {{ $panel ? 'l2r-panel' : '' }}">
@if($side)@include('ra.layouts2._stages')@endif
<div class="l2r-main">
<header class="l2r-head"><h1>Repairs</h1>
@if($L['totals'])<div class="l2r-totals"><a href="{{ $url(['stage' => 'today']) }}">Due today <b>{{ $counts['today'] }}</b></a><a href="{{ $url(['stage' => 'late']) }}" @class(['l2-late' => $counts['late'] > 0])>Late <b>{{ $counts['late'] }}</b></a>@if($P::counter(auth()->user()))<span>Open work <b>£{{ number_format($counts['money'] / 100) }}</b></span>@endif</div>@endif
<form method="GET" action="{{ route('ra.repairs') }}" role="search"><label class="sr-only" for="l2-q">Search repairs</label><input id="l2-q" type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Name, device or job number">@if(request('view'))<input type="hidden" name="view" value="{{ $view }}">@endif
@if($L['stages'] === 'select')<label class="sr-only" for="l2-stage">Stage</label><select id="l2-stage" name="stage" onchange="this.form.submit()">@foreach($names as $k => $n)<option value="{{ $k }}" @selected($stage === $k)>{{ $n }} ({{ $counts[$k] }})</option>@endforeach</select>@endif
<button class="sr-only">Search</button></form>
@if($canCreate && in_array($L['act'], ['book', 'both'], true))<a class="btn l2r-phone" href="{{ route('ra.fast_repair') }}">Book repair</a>@endif
<details class="l2r-more"><summary class="btn light">More</summary><div>@foreach($views as $v)<a href="{{ $url(['view' => $v]) }}" @if($v === $view) aria-current="true" @endif>Show as {{ ['dense' => 'a short table', 'table' => 'a table', 'rows' => 'a list', 'split' => 'list and job', 'grouped' => 'blocks by stage', 'board' => 'a board', 'cards' => 'cards'][$v] }}</a>@endforeach
@foreach($more as [$n, $u])<a href="{{ $u }}">{{ $n }}</a>@endforeach</div></details>
@if($canCreate && !in_array($L['act'], ['book', 'both'], true))<a class="btn" href="{{ route('ra.fast_repair') }}">Book repair</a>@endif</header>
@if(!$side && $L['stages'] !== 'select')@include('ra.layouts2._stages')@endif
<div class="l2r-body">
<div class="l2r-list">
@if($view === 'board')
<div class="l2-board">@foreach($P::STAGES as $k => [$title, $colour, $in])@php $in = $board->whereIn('status', $in); @endphp
<section aria-label="{{ $title }}" style="--d:{{ $colour }}"><h2>{{ $title }} <b>{{ $counts[$k] }}</b></h2>@forelse($in->take($boardLimit) as $r)@php [$due, $late] = $P::due($r); @endphp
<a class="l2-job {{ $panel && $job && $job['r']->id === $r->id ? 'on' : '' }}" href="{{ $open($r) }}"><span><b>{{ $r->device_brand }} {{ $r->device_model }}</b> · {{ \Illuminate\Support\Str::limit($r->fault, 40) }}</span><small>#{{ $r->id }} · {{ $r->customer_name }}{{ $r->staff_name ? ' · '.$r->staff_name : '' }}</small><span class="r"><span @class(['l2-late' => $late])>{{ $due }}</span><b>{{ $money($r->quote_pence) }}</b></span></a>
@empty<p class="l2-none">No jobs here.</p>@endforelse</section>@endforeach</div>
@if($counts['open'] > $board->count())<p class="tiny">Showing the newest {{ $board->count() }} open jobs. Search to find the others.</p>@endif
@elseif($view === 'grouped')
@foreach($P::STAGES as $k => [$title, $colour, $in])@php $in = $board->whereIn('status', $in); @endphp
<details class="l2-group" style="--d:{{ $colour }}" @if($in->isNotEmpty()) open @endif><summary>{{ $title }} <b>{{ $counts[$k] }}</b></summary>@foreach($in as $r)@php [$due, $late] = $P::due($r); @endphp<a href="{{ $open($r) }}"><b>{{ $r->id }}</b><span><b>{{ $r->device_brand }} {{ $r->device_model }}</b> · {{ \Illuminate\Support\Str::limit($r->fault, 60) }}</span><span>{{ $r->customer_name }}</span><span @class(['l2-late' => $late])>{{ $due }}</span><b>{{ $money($r->quote_pence) }}</b></a>@endforeach</details>@endforeach
@elseif(in_array($view, ['rows', 'cards', 'split'], true))
<div class="l2-{{ $view === 'split' ? 'rows' : $view }}">@forelse($repairs as $r)@php [$due, $late] = $P::due($r); @endphp
<a class="l2-job {{ $panel && $job && $job['r']->id === $r->id ? 'on' : '' }}" href="{{ $open($r) }}" style="--d:{{ $P::colour($r->status) }}"><i aria-hidden="true">{{ mb_strtoupper(mb_substr($r->customer_name, 0, 1)) }}</i><span class="m"><span><b>{{ $r->device_brand }} {{ $r->device_model }}</b> · {{ \Illuminate\Support\Str::limit($r->fault, 50) }}</span><small>{{ $r->customer_name }} · #{{ $r->id }} · {{ $r->stage_name }}</small></span><span class="r"><span @class(['l2-late' => $late])>{{ $due }}</span><b>{{ $money($r->quote_pence) }}</b></span></a>
@empty<p class="l2-none">No repairs here. <a href="{{ route('ra.repairs') }}">Show open repairs</a></p>@endforelse</div>
@else
<div class="table-wrap"><table class="l2-table {{ $view === 'dense' ? 'dense' : '' }}"><thead><tr>@foreach($cols as $c)<th @class(['c-'.$c, 'n' => $c === 'price'])>{{ $P::COLUMNS[$c] }}</th>@endforeach</tr></thead><tbody>
@forelse($repairs as $r)<tr data-href="{{ $open($r) }}" @class(['on' => $panel && $job && $job['r']->id === $r->id])>@foreach($cols as $c)<td @class(['c-'.$c, 'n' => $c === 'price'])>{!! $cell($r, $c) !!}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($cols) }}" class="empty">No repairs here. <a href="{{ route('ra.repairs') }}">Show open repairs</a></td></tr>@endforelse</tbody></table></div>
@endif
@unless(in_array($view, ['board', 'grouped'], true))<div class="pagination">{{ $repairs->links() }}</div>@endunless
</div>
@if($panel)<aside class="l2-panel" id="l2-job" aria-label="{{ $L['panel'] === 'history' ? 'Customer' : 'Job' }}">@if($job)@include('ra.layouts2._job', ['kind' => $L['panel']])@else<p class="l2-none">Pick a repair to see it here.</p>@endif</aside>@endif
</div></div></div>
<script>
(()=>{const box=document.getElementById('l2-job'),wide=matchMedia('(min-width:1001px)');
 // Picking a job fills the side panel without leaving the list. Without script, or if it fails, the link opens as usual.
 const pick=async(url,el)=>{try{const r=await fetch(url,{credentials:'same-origin'});if(!r.ok)throw 0;const n=new DOMParser().parseFromString(await r.text(),'text/html').getElementById('l2-job');if(!n)throw 0;box.innerHTML=n.innerHTML;document.querySelectorAll('.l2r .on').forEach(x=>x.closest('#l2-job')||x.classList.remove('on'));el.classList.add('on');history.replaceState(null,'',url);if(!wide.matches)box.scrollIntoView({behavior:'smooth',block:'start'});}catch(e){location.href=url;}};
 document.querySelector('.l2r-list').addEventListener('click',e=>{const row=e.target.closest('tr[data-href]'),a=e.target.closest('a'),url=a?a.href:row?.dataset.href;if(!url||e.ctrlKey||e.metaKey||e.shiftKey)return;if(!box){if(!a)location.href=url;return;}const el=row||a;if(!row&&!a.matches('.l2-job,.l2-group a'))return;e.preventDefault();pick(url,el);});})();
</script>
@endsection
