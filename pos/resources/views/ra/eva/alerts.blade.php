@extends('ra.layout')
@section('title','Reminders and alerts')
@section('topbar','Reminders and alerts')
@section('content')
<style>
.ea{max-width:760px;display:grid;grid-template-columns:minmax(0,1fr);gap:16px}.ea>*{margin:0}.ea h2{margin:0 0 12px}.ea ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}.ea li{display:flex;gap:10px;align-items:center;flex-wrap:wrap;border:1px solid #dbe4ee;border-radius:12px;padding:12px 14px}.ea li>div{flex:1 1 220px;min-width:0;overflow-wrap:anywhere}.ea li b{display:block}.ea li.due{border-color:#e0a100;background:#fffaf0}
.ea .btn{min-height:44px}.ea .acts{display:flex;gap:8px;flex-wrap:wrap}.ea .new{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.ea .new .wide{grid-column:1/-1}.ea .new label{display:grid;gap:6px;font-weight:700;min-width:0}.ea .new input,.ea .new select{min-height:46px;width:100%;min-width:0}
.ea .sw{display:flex;align-items:center;justify-content:space-between;gap:14px;min-height:52px;border-top:1px solid #e6edf4;cursor:pointer}.ea .sw:first-of-type{border-top:0}.ea .sw small{display:block;font-weight:400;color:#51667b}.ea .sw input{appearance:none;box-sizing:border-box;min-height:0;padding:0;border:0;flex:none;width:50px;height:30px;border-radius:15px;background:#8496a8;position:relative;margin:0;cursor:pointer}.ea .sw input::after{content:"";position:absolute;width:24px;height:24px;border-radius:50%;background:#fff;left:3px;top:3px;transition:left .12s}.ea .sw input:checked{background:#0b7a4b}.ea .sw input:checked::after{left:23px}.ea .sw input:focus-visible{outline:3px solid #1769d2;outline-offset:2px}.ea .off .sub{opacity:.55}
@media(max-width:560px){.ea .new{grid-template-columns:1fr 1fr}}@media(prefers-reduced-motion:reduce){.ea .sw input::after{transition:none}}
</style>
<div class="ea">
<div><h1>Reminders and alerts</h1><p class="sub">Ask Eva to remind you, or add one here.</p></div>
@if($waiting)<section class="card"><h2>Waiting for you</h2><ul>@foreach($waiting as $w)<li><div><b>{{ $w['text'] }}</b></div><a class="btn light" href="{{ $w['url'] }}">Open</a></li>@endforeach</ul></section>@endif
@if($odd['count'])<section class="card"><h2>Prices to check</h2><p class="sub">These look far too low or too high. They stay as they are until you change them.</p><ul>@foreach($odd['prices'] as $p)<li><div><b>{{ $p['name'] }}: {{ $p['price'] }}</b><span class="tiny">{{ $p['kind'] }}. {{ $p['looks'] }}. {{ $p['why'] }}</span></div>
<form method="POST" action="{{ route('ra.agent.prices') }}" class="acts">@csrf<input type="hidden" name="id" value="{{ $p['id'] }}"><a class="btn" href="{{ $p['url'] }}">Open</a><button class="btn light" name="do" value="right" aria-label="It's right: {{ $p['name'] }}">It's right</button></form></li>@endforeach</ul>@if($odd['count'] > count($odd['prices']))<p class="tiny">And {{ $odd['count'] - count($odd['prices']) }} more. They show as you finish these.</p>@endif</section>@endif
<section class="card"><h2>My reminders</h2>
@if($mine->isEmpty())<p class="sub">No reminders yet.</p>@else<ul style="margin-bottom:18px">@foreach($mine as $m)<li @class(['due' => $m->late])><div><b>{{ $m->what }}</b><span class="tiny">{{ $m->late ? 'Due now' : $m->when }}{{ $m->every ? ' · '.\App\Services\AgentPro\EvaReminders::EVERY[$m->every] : '' }}</span></div>
<form method="POST" action="{{ route('ra.eva.reminders') }}" class="acts">@csrf<input type="hidden" name="id" value="{{ $m->id }}"><button class="btn" name="do" value="done">Done</button>@if($m->late)<button class="btn light" name="do" value="later">In 1 hour</button>@endif @if($m->every)<button class="btn light" name="do" value="stop">Stop it</button>@endif</form></li>@endforeach</ul>@endif
<form method="POST" action="{{ route('ra.eva.reminders') }}" class="new">@csrf<input type="hidden" name="do" value="add">
<label class="wide">Remind me to <input name="what" required maxlength="200" value="{{ old('what') }}" placeholder="Call the supplier"></label>
<label>Day <input type="date" name="date" value="{{ old('date', now('Europe/London')->toDateString()) }}" min="{{ now('Europe/London')->toDateString() }}"></label>
<label>Time <input type="time" name="time" required value="{{ old('time') }}"></label>
<label>How often <select name="every">@foreach(\App\Services\AgentPro\EvaReminders::EVERY as $k => $n)<option value="{{ $k }}" @selected(old('every') === $k)>{{ $n }}</option>@endforeach</select></label>
<p class="tiny wide" style="margin:0">Eva can read these out, so leave customers' names and phone numbers out.</p>
<div class="wide"><button class="btn">Add reminder</button></div></form></section>
<section class="card" data-ea="{{ route('ra.eva.alerts.choose') }}" data-csrf="{{ csrf_token() }}"><h2>Alerts</h2><p class="notice" role="status" data-said hidden></p>
<label class="sw"><b>Show alerts</b><input type="checkbox" role="switch" data-k="alerts" aria-label="Show alerts" @checked($choices['alerts'])></label>
<div data-rest @class(['off' => !$choices['alerts']])>
<label class="sw"><span class="sub"><b>Play a sound</b><small>A short chime with each alert</small></span><input type="checkbox" role="switch" data-k="sound" aria-label="Play a sound" @checked($choices['sound'])></label>
@foreach($topics as $k => $name)<label class="sw"><span class="sub">{{ $name }}</span><input type="checkbox" role="switch" data-k="topics.{{ $k }}" aria-label="{{ $name }}" @checked($choices['topics'][$k] ?? true)></label>@endforeach
</div></section>
</div>
<script>(()=>{const b=document.querySelector('[data-ea]'),said=b.querySelector('[data-said]');b.addEventListener('change',async e=>{const i=e.target,k=i.dataset.k.split('.'),v=k[1]?{topics:{[k[1]]:i.checked}}:{[k[0]]:i.checked};if(k[0]==='alerts')b.querySelector('[data-rest]').classList.toggle('off',!i.checked);
let ok=false;try{ok=(await fetch(b.dataset.ea,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':b.dataset.csrf},body:JSON.stringify(v)})).ok}catch(x){}
if(!ok){i.checked=!i.checked;if(k[0]==='alerts')b.querySelector('[data-rest]').classList.toggle('off',!i.checked)}said.hidden=false;said.textContent=ok?'Saved.':'That did not save. Check your internet and try again.'})})()</script>
@endsection
