@extends('ra.layout')
@section('title', 'Move to Repair Access')
@section('topbar', 'Move to Repair Access')
@section('content')
<style>.mv{max-width:760px}.mv .card{margin-bottom:16px}.mv fieldset{border:0;padding:0;margin:0 0 14px}.mv legend{font-weight:700;margin-bottom:6px}.mv .tick{display:flex;gap:10px;align-items:center;min-height:44px}.mv .tick input{width:20px;height:20px;flex:none}
.mv ul.rows{list-style:none;margin:0;padding:0}.mv ul.rows li{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;padding:10px 0;border-top:1px solid #e3e7ee}.mv .chips{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0;padding:0;list-style:none}.mv .chips li{border:1px solid #cfd6e2;border-radius:8px;padding:6px 10px}.mv .code{font-size:30px;font-weight:700;letter-spacing:5px;margin:8px 0}</style>
<div class="mv">
<div class="pagehead"><div><h1>Move to Repair Access</h1><p class="sub">@if($m)From {{ $systems[$m->source_system] }}. You press every button, and you can stop at any time.@else Bring your shop over from your old system. Nothing is copied until you say so.@endif</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

@if(!$m)
<form class="card" method="post" action="{{ route('ra.move.start') }}">@csrf
    <label>Which system are you moving from?<select name="source_system" id="mv-system" required>@foreach($systems as $k => $n)<option value="{{ $k }}" @selected(old('source_system') === $k) data-okay="{{ $agreements[$k] }}">{{ $n }}</option>@endforeach</select></label>
    <fieldset style="margin-top:14px"><legend>What should we bring over?</legend>
    @foreach($covers as $k => $n)<label class="tick"><input type="checkbox" name="covers[]" value="{{ $k }}" @checked(in_array($k, old('covers', array_keys($covers)), true))> {{ $n }}</label>@endforeach</fieldset>
    <fieldset><legend>Your okay</legend>
    <label class="tick"><input type="checkbox" name="agreed" value="1" required> <span id="mv-okay">{{ $agreements[old('source_system', array_key_first($systems))] }}</span></label>
    <label>Your full name<input name="agreed_name" value="{{ old('agreed_name') }}" maxlength="120" autocomplete="name" required></label></fieldset>
    <button class="btn">Start</button>
</form>
<script>document.getElementById('mv-system').addEventListener('change', function () { document.getElementById('mv-okay').textContent = this.selectedOptions[0].dataset.okay; });</script>
@else
<section class="card"><h2>1. Bring your records over</h2>
<p>In {{ $m->source_system === 'other' ? 'your old system' : $systems[$m->source_system] }}, look for Export or Download and save each list as a file. Then add it here. You see a preview before anything is saved.</p>
<ul class="rows">@foreach($kinds as $k => $n)@if(in_array($k, $m->covers, true))
<li><span><b>{{ $n }}</b>@if($copied[$k] !== null)<br><small>{{ number_format($copied[$k]) }} brought over</small>@endif</span><a class="btn {{ $copied[$k] === null ? '' : 'light' }}" href="{{ route('ra.switch.index', ['system' => $m->source_system, 'kind' => $k]) }}">{{ $copied[$k] === null ? 'Add file' : 'Add another' }}</a></li>
@endif @endforeach</ul>
<p class="tiny">Start with customers, so tickets and sales join the right person.</p></section>

@if($agent)
<section class="card" id="agent"><h2>Or let us copy it for you</h2>
@if($agent['on'])
    @if($agent['drafts']->isNotEmpty())<p>Copied and waiting for you to check:</p>
    <ul class="rows">@foreach($agent['drafts'] as $i)<li><span><b>{{ $kinds[$i->kind] }}</b><br><small>{{ number_format(count(json_decode($i->rows, true) ?: [])) }} rows</small></span><a class="btn" href="{{ route('ra.switch.show', $i->id) }}">Check and save</a></li>@endforeach</ul>
    @else<p>You've given your okay. Share your browser below and we'll copy the lists you ticked. Nothing is saved until you check it.</p>@endif
    <form method="post" action="{{ route('ra.move.agent') }}">@csrf<input type="hidden" name="stop" value="1"><button class="btn light">Take back my okay</button></form>
@else
    <p>You sign in to your old system. We copy the lists you ticked and note where your buttons are.</p>
    <form method="post" action="{{ route('ra.move.agent') }}">@csrf
    @if($agent['branches']->count() > 1)<label>Which branch are these records for?<select name="branch_id" required>@foreach($agent['branches'] as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>@endif
    <label class="tick"><input type="checkbox" name="agreed" value="1" required> <span>{{ $agent['okay'] }}</span></label>
    <button class="btn light">Give my okay</button></form>
@endif</section>
@endif

@if($browser)
<section class="card" id="browser"><h2>{{ $agent && $agent['on'] ? 'Share your browser' : 'Need help finding your files?' }}</h2>
@if($session && in_array($session->status, ['waiting', 'paired'], true))
    @if($code && $session->status === 'waiting')<p>Open the Repair Access button in Chrome and type this code:</p><p class="code">{{ substr($code, 0, 4) }} {{ substr($code, 4) }}</p><p class="tiny">It works once, for {{ config('ra_browser_assist.code_minutes') }} minutes.</p>
    @else<p><b>{{ $session->can_control ? 'Our helper can see and control the tab you shared.' : ($session->can_view ? 'Our helper can see the tab you shared.' : 'Connected, but nothing is shared yet.') }}</b></p>@endif
    <form method="post" action="{{ route('ra.move.unshare') }}">@csrf<button class="btn light">Close the shared browser</button></form>
@else
    <p>Our support team can guide you in your own Chrome browser. You sign in to your old system yourself: we never see or ask for your password. You choose the tab, and you press Allow for each step.</p>
    <form method="post" action="{{ route('ra.move.share') }}">@csrf<button class="btn light">Get a code to share my browser</button></form>
@endif</section>
@endif

@if($suggestion)
<section class="card" id="layout"><h2>2. Buttons where you expect them</h2>
@if($m->layout_before)
<p>You're using <b>{{ $suggestion['name'] }}</b>.</p><form method="post" action="{{ route('ra.move.layout') }}">@csrf<input type="hidden" name="undo" value="1"><button class="btn light">Undo</button></form>
@else
@if($suggestion['own'])<p>We looked at your old screen and put your buttons in the same order, on our <b>{{ $suggestion['name'] }}</b> layout.@isset($suggestion['own']['basket_left']) Your basket stays on the {{ $suggestion['own']['basket_left'] ? 'left' : 'right' }}.@endisset</p>
<ul class="rows">@foreach($suggestion['match'] as $p)<li><span>{{ $p[0] }}</span><b>{{ $p[1] }}</b></li>@endforeach</ul>
@if($suggestion['missing'])<p>We don't have a button for: {{ implode(', ', $suggestion['missing']) }}.</p>@endif
<p>Your whole menu would be:</p>
@else<p>We suggest <b>{{ $suggestion['name'] }}</b>, the closest to what you're used to. Your menu would be:</p>@endif
<ol class="chips">@foreach($suggestion['menu'] as $b)<li>{{ $b }}</li>@endforeach</ol>
<form method="post" action="{{ route('ra.move.layout') }}">@csrf
@if($suggestion['on'])<fieldset><legend>It also switches these on</legend>@foreach($suggestion['on'] as $k => $n)<label class="tick"><input type="checkbox" name="features[]" value="{{ $k }}" checked> {{ $n }}</label>@endforeach</fieldset>@endif
<button class="btn">Use this layout</button> <span class="tiny">One tap undoes it.</span></form>
@endif</section>
@endif

<form class="card" method="post" action="{{ route('ra.move.finish') }}">@csrf<h2>{{ $suggestion ? 3 : 2 }}. Finish</h2>
<label>Did your old system do something you can't find here? <textarea name="missing" rows="3" maxlength="2000">{{ old('missing') }}</textarea></label>
<p class="tiny">This closes the shared browser and deletes files you added but didn't import.</p>
<button class="btn">I've got everything</button> <button class="btn light" name="stop" value="1">Stop the move</button></form>
@endif
</div>
@endsection
