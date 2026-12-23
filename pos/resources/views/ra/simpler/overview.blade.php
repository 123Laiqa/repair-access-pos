@php
    $sx = \App\Services\RaSimplerOverview::for(auth()->user(), $raRetail, $raBranch);
    $sxIcons = $raIcons + ['find' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>'];
    $sxPlace = \App\Support\RaActiveBranch::allowed(auth()->user())->firstWhere('id', $raBranch)->name ?? null;
@endphp
<style>
.sx-head{display:flex;align-items:baseline;gap:12px;flex-wrap:wrap;margin:0 0 16px}.sx-head h1{margin:0}.sx-head span{color:#4f657b;font-weight:650}
.sx-tasks{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
.sx-tasks a{display:flex;align-items:center;gap:14px;min-height:112px;padding:18px;border:1px solid #c5d5e6;border-radius:16px;background:#fff;color:#122c49;text-decoration:none}
.sx-tasks a:hover{border-color:#1561ba;background:#f6faff}.sx-tasks svg{flex:none;width:30px;height:30px;color:#1561ba}.sx-tasks b{display:block;font-size:19px;line-height:1.2}.sx-tasks small{display:block;margin-top:3px;font-size:13px;color:#4f657b}
.sx-tasks a:first-child{background:#1561ba;border-color:#1561ba;color:#fff}.sx-tasks a:first-child:hover{background:#0f4f99}.sx-tasks a:first-child :is(svg,small){color:#fff}
.sx-counts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:14px 0 0}.sx-counts a{display:flex;align-items:center;gap:12px;padding:14px 18px;border:1px solid var(--stroke);border-radius:14px;background:#fff;color:#33475b;font-weight:650}
.sx-counts a:hover{border-color:#1561ba}.sx-counts b{font-size:26px;color:#122c49;min-width:28px}
.sx-rest{margin:18px 0}.sx-rest>summary{cursor:pointer;display:inline-flex;align-items:center;min-height:44px;font-weight:700;color:#125196}.sx-rest>div{display:flex;flex-wrap:wrap;gap:10px;margin-top:8px}
@media(max-width:1100px){.sx-tasks{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:610px){.sx-tasks{grid-template-columns:minmax(0,1fr);gap:10px}.sx-tasks a{min-height:72px;padding:13px 16px}.sx-counts{grid-template-columns:minmax(0,1fr);gap:8px}.sx-counts a{padding:9px 16px}}
</style>
<div class="sx-head"><h1>Overview</h1>@if($sxPlace)<span>{{ $sxPlace }}</span>@endif</div>
@if($sx['tasks'])<nav class="sx-tasks" id="start" tabindex="-1" aria-label="Start a job">@foreach($sx['tasks'] as $t)<a href="{{ $t['url'] }}">{!! $sxIcons[$t['icon']] !!}<span><b>{{ $t['label'] }}</b><small>{{ $t['note'] }}</small></span></a>@endforeach</nav>
@else<div class="card"><p>Nothing to start here yet. Ask the shop owner which features your role can use.</p></div>@endif
@if($sx['counts'])<nav class="sx-counts" aria-label="Repairs that need someone">@foreach($sx['counts'] as $c)<a href="{{ $c['url'] }}"><b>{{ $c['n'] }}</b> {{ $c['label'] }}</a>@endforeach</nav>@endif
@if($sx['more'])<details class="sx-rest"><summary>More</summary><div>@foreach($sx['more'] as $m)<a class="btn light" href="{{ $m['url'] }}">{{ $m['label'] }}</a>@endforeach</div></details>@endif
@include('ra.simpler.setup')
<div id="ra-today"></div>
@if(isset($today))@include('ra.partials.today_bookings_sales', ['today' => $today])@endif
