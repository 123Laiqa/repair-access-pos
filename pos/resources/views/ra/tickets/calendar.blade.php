@extends('ra.layout')
@section('title','Repair calendar')
@section('topbar','Repair management')
@section('content')
@php($T = \App\Services\Tickets\RaTicketTools::class)
@php($go = fn ($m) => route('ra.tickets.calendar', array_filter(['month' => $m, 'branch' => $branch, 'tech' => $tech])))
<style>
.tc-top{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.tc-top h2{margin:0;min-width:170px}
.tc-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-bottom:16px}.tc-tile{display:block;background:#fff;border:1px solid var(--stroke);border-radius:12px;padding:12px 14px;color:#56697e;font-size:13px}.tc-tile b{display:block;font-size:23px;color:#122c49}.tc-tile.late b{color:#a32a25}
.tc-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:1px;background:var(--stroke);border:1px solid var(--stroke);border-radius:12px;overflow:hidden;margin-top:14px}.tc-h{background:#f4f8fd;padding:8px;font-size:12px;font-weight:700;color:#56697e;text-align:center}
.tc-day{background:#fff;min-height:112px;padding:6px;display:flex;flex-direction:column;gap:4px;min-width:0}.tc-day.out{background:#f8fafc}.tc-day.over{background:#e6f1fe;box-shadow:inset 0 0 0 2px var(--brand)}.tc-n{font-size:12.5px;font-weight:700;color:#33475b}.tc-day.now .tc-n{background:var(--brand);color:#fff;border-radius:99px;min-width:24px;padding:2px 6px;text-align:center;align-self:flex-start}
.tc-job{display:block;border-radius:7px;padding:5px 7px;font-size:12px;line-height:1.35;overflow:hidden;text-overflow:ellipsis}.tc-job b{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.tc-job[draggable=true]{cursor:grab}.tc-long{display:none}
.tc-day details summary{font-size:12px;cursor:pointer;color:#0f4f94;font-weight:700;padding:4px}.tc-day details[open]{display:flex;flex-direction:column;gap:4px}.tc-day details .tc-job{margin-top:4px}
@media(max-width:760px){.tc-grid{display:block;background:none;border:0;border-radius:0}.tc-h,.tc-day.none{display:none}.tc-day{min-height:0;border:1px solid var(--stroke);border-radius:12px;margin-bottom:10px;padding:11px}.tc-n .tc-long{display:inline}.tc-n .tc-short{display:none}.tc-job{font-size:14px;padding:9px 10px}.tc-day.now .tc-n{border-radius:8px}}
</style>
<div class="pagehead"><div><div class="eyebrow">Repairs</div><h1>Repair calendar</h1><p class="sub">Open repairs on the day they are due.@if($move) <span class="tc-drag">Drag a job to another day to change its due date, or open it and set the date there.</span>@endif</p></div><a class="btn soft" href="{{ route('ra.repairs') }}">All tickets</a></div>
<div class="tc-tiles">@foreach(['overdue' => 'Overdue', 'due' => 'Due today', 'rush' => 'Rush jobs'] as $k => $n)<a class="tc-tile {{ $k === 'overdue' && $counts[$k] ? 'late' : '' }}" href="{{ route('ra.repairs', ['show' => $k, 'view' => 'table']) }}"><b>{{ $counts[$k] }}</b>{{ $n }}</a>@endforeach<div class="tc-tile"><b>{{ $counts['none'] }}</b>No due date</div></div>
<div class="card"><div class="tc-top"><a class="btn soft small" href="{{ $go($month->subMonth()->format('Y-m')) }}" aria-label="Previous month">‹</a><h2>{{ $month->format('F Y') }}</h2><a class="btn soft small" href="{{ $go($month->addMonth()->format('Y-m')) }}" aria-label="Next month">›</a><a class="btn soft small" href="{{ $go(null) }}">This month</a>
@if(count($branches) > 1 || ($move && count($technicians)))<form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;margin-left:auto"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
@if(count($branches) > 1)<select name="branch" aria-label="Branch"><option value="">All branches</option>@foreach($branches as $id => $n)<option value="{{ $id }}" @selected($branch === (int) $id)>{{ $n }}</option>@endforeach</select>@endif
@if($move && count($technicians))<select name="tech" aria-label="Technician"><option value="">All technicians</option>@foreach($technicians as $id => $n)<option value="{{ $id }}" @selected($tech === (int) $id)>{{ $n }}</option>@endforeach</select>@endif<button class="btn soft small">Show</button></form>@endif</div>
<div class="tc-grid">@foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $h)<div class="tc-h">{{ $h }}</div>@endforeach
@for($d = $from; $d <= $to; $d = $d->addDay())
@php($key = $d->toDateString())@php($list = $jobs[$key] ?? collect())
<div @class(['tc-day', 'out' => $d->month !== $month->month, 'now' => $key === $today->toDateString(), 'none' => $list->isEmpty()]) data-day="{{ $key }}"><span class="tc-n"><span class="tc-short">{{ $d->day }}</span><span class="tc-long">{{ $d->format('l j F') }}</span></span>
@foreach($list as $i => $j)
@if($i === 3 && $list->count() > 4)<details><summary>{{ $list->count() - 3 }} more</summary>@endif
@php($s = $T::show($statuses, $j->status, $j->ra_ticket_status_id ? (int) $j->ra_ticket_status_id : null))@php($c = $T::COLOURS[$s->colour] ?? $T::COLOURS['grey'])
<a class="tc-job" style="background:{{ $c[1] }};color:{{ $c[2] }}" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($j->id)) }}" @if($move) draggable="true" data-due="{{ route('ra.tickets.due', $j->id) }}" @endif title="#RA-R{{ $j->id }}, {{ $j->customer }}, {{ $j->fault }}"><b>@if($j->rush)Rush: @endif{{ $j->device_model }}</b>{{ $s->name }}{{ $j->technician ? ', '.$j->technician : '' }}</a>
@endforeach
@if($list->count() > 4)</details>@endif</div>
@endfor</div>
@if($jobs->isEmpty())<p class="empty">No open repairs are due this month.</p>@endif</div>
@if($move)<script>
(()=>{let job=null;const T='{{ csrf_token() }}';
document.querySelectorAll('.tc-job[draggable=true]').forEach(a=>a.addEventListener('dragstart',e=>{job=a;e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',a.title)}));
document.querySelectorAll('.tc-day').forEach(d=>{d.addEventListener('dragover',e=>{if(job){e.preventDefault();d.classList.add('over')}});d.addEventListener('dragleave',()=>d.classList.remove('over'));
d.addEventListener('drop',async e=>{e.preventDefault();d.classList.remove('over');const a=job;job=null;if(!a||a.closest('.tc-day')===d)return;const b=new FormData();b.append('_token',T);b.append('due_date',d.dataset.day);
let ok=false;try{ok=(await fetch(a.dataset.due,{method:'POST',body:b,headers:{Accept:'application/json'}})).ok}catch(x){}if(ok){d.classList.remove('none');d.append(a)}else alert('The date was not changed. Please try again.')})})})();
</script>@endif
@endsection
