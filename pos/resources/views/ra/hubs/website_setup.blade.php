@extends('ra.layout')
@section('title', 'Website Management')
@section('topbar', 'Website Management')
@section('content')
<style>
.ws-head{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:18px}
.ws-progress{flex:1 1 260px;max-width:420px}
.ws-bar{height:10px;border-radius:99px;background:#e6edf3;overflow:hidden;margin-top:8px}
.ws-bar span{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#12568d,#16a34a);transition:width .3s}
.ws-tabs{display:flex;gap:6px;margin:0 0 18px;border-bottom:1px solid var(--stroke,#d6e0ea)}
.ws-tabs a{padding:10px 14px;font-weight:700;color:#4c5e6b;text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px}
.ws-tabs a.on{color:#12568d;border-color:#12568d}
.ws-steps{list-style:none;margin:0;padding:0;display:grid;gap:12px;counter-reset:ws}
.ws-step{display:grid;grid-template-columns:44px 1fr auto;gap:14px;align-items:start;padding:16px 18px;border:1px solid var(--stroke,#d6e0ea);border-radius:16px;background:#fff}
.ws-step .num{width:40px;height:40px;border-radius:50%;display:grid;place-items:center;font-weight:800;background:#eef3f8;color:#38556b}
.ws-step h2{font-size:18px;margin:0 0 4px}.ws-step p{margin:0;color:#4c5e6b}
.ws-step .links{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.ws-step .act{display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end}
.ws-step .act form{margin:0}
.ws-step.current{border:2px solid #12568d;box-shadow:0 8px 24px #12568d1f}
.ws-step.current .num{background:#12568d;color:#fff}
.ws-step.done .num{background:#16a34a;color:#fff}
.ws-step.skipped .num{background:#e2e8f0;color:#64748b}
.ws-step.done,.ws-step.skipped{background:#fbfdfc}
.ws-step.done h2,.ws-step.skipped h2{font-size:16px}
.ws-tag{display:inline-block;font-size:12px;font-weight:700;padding:2px 8px;border-radius:99px;margin-left:6px;vertical-align:2px;background:#eef3f8;color:#4c5e6b}
.ws-tag.ok{background:#dcfce7;color:#166534}
.ws-complete{padding:18px;border-radius:16px;background:linear-gradient(120deg,#ecfdf5,#eff6ff);border:1px solid #bbf7d0;margin-bottom:16px}
@media(max-width:700px){.ws-step{grid-template-columns:36px 1fr}.ws-step .num{width:34px;height:34px}.ws-step .act{grid-column:2;justify-content:flex-start}}
</style>
@php($total = count($steps))
@if(\App\Support\RaSimpler::on())
<div class="pagehead"><div><div class="eyebrow">Website Management</div><h1>Manage website</h1></div><a class="btn light" href="{{ route('ra.website.hub', ['view' => 'all']) }}">All settings</a></div>
@include('ra.simpler.website')
<details class="card" id="website-setup" @if($current !== null || session('message')) open @endif><summary style="cursor:pointer;font-weight:700">{{ $current === null ? 'Set-up steps, all finished' : 'Resume setup: '.$finished.' of '.$total.' steps finished' }}</summary>
@else
<div class="ws-head">
  <div><div class="eyebrow">Website Management</div><h1>Set up your website</h1>
  <p class="sub">Follow the steps in order. Optional steps can be skipped and finished later. Changes apply only to your shop.</p></div>
  <div class="ws-progress" aria-label="Setup progress"><b>{{ $finished }} of {{ $total }} steps finished</b>
    <div class="ws-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $finished }}"><span style="width:{{ $total ? round($finished / $total * 100) : 0 }}%"></span></div></div>
</div>
<nav class="ws-tabs" aria-label="Website Management views"><a class="on" aria-current="page" href="{{ route('ra.website.hub') }}">Step-by-step setup</a><a href="{{ route('ra.website.hub', ['view' => 'all']) }}">All settings</a></nav>
@endif
@if($themeFirst)
<div class="card ws-theme" data-your-theme style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><p style="margin:0">@if($theme)<b>Your theme:</b> {{ $theme['name'] }}@if($theme['taken']) <span class="ws-tag">Taken by another shop</span>@endif @else<b>Your theme:</b> the design you already have @endif</p>
<a class="btn" href="{{ route('ra.website.themes') }}">{{ $theme ? 'Change theme' : 'Select theme' }}</a></div>
@endif
@if($current === null)
<div class="ws-complete" data-setup-complete><b>Your website setup is complete.</b> You can change anything again from the steps below or from <a href="{{ route('ra.website.hub', ['view' => 'all']) }}">All settings</a>.</div>
@endif
<ol class="ws-steps">
@foreach($steps as $i => $s)
@php($state = $s['status'] === 'done' ? 'done' : ($s['status'] === 'skipped' ? 'skipped' : ($s['key'] === $current ? 'current' : 'todo')))
<li class="ws-step {{ $state }}" id="step-{{ $s['key'] }}" data-step="{{ $s['key'] }}" data-state="{{ $state }}" @if($state === 'current') aria-current="step" @endif>
  <span class="num" aria-hidden="true">{{ $state === 'done' ? '✓' : ($state === 'skipped' ? '–' : $i + 1) }}</span>
  <div>
    <h2>{{ $s['title'] }}@if($s['optional'])<span class="ws-tag">Optional</span>@endif
      @if($state === 'done')<span class="ws-tag ok">{{ $s['auto'] && !in_array($s['key'], ['design', 'golive'], true) ? 'Done (found automatically)' : 'Done' }}</span>@elseif($state === 'skipped')<span class="ws-tag">Skipped</span>@endif</h2>
    <p>{{ $s['text'] }}</p>
    @if(in_array($state, ['current', 'todo'], true))
    <div class="links">@foreach($s['links'] as $j => $l)<a class="btn {{ $state === 'current' && $j === 0 ? '' : 'light' }} small" href="{{ $l['url'] }}">{{ $l['label'] }}</a>@endforeach</div>
    @endif
  </div>
  <div class="act">
    @if(in_array($state, ['current', 'todo'], true))
      @if($s['manual'])<form method="POST" action="{{ route('ra.website.setup.step', $s['key']) }}">@csrf<input type="hidden" name="action" value="done"><button class="btn {{ $state === 'current' ? 'soft' : 'light' }} small">Mark as done</button></form>@endif
      @if($s['optional'])<form method="POST" action="{{ route('ra.website.setup.step', $s['key']) }}">@csrf<input type="hidden" name="action" value="skip"><button class="btn light small">Skip for now</button></form>@endif
    @else
      <a class="btn light small" href="{{ $s['links'][0]['url'] }}">Open</a>
      @unless($s['auto'])<form method="POST" action="{{ route('ra.website.setup.step', $s['key']) }}">@csrf<input type="hidden" name="action" value="reopen"><button class="btn light small">Reopen</button></form>@endunless
    @endif
  </div>
</li>
@endforeach
</ol>
@if(\App\Support\RaSimpler::on())</details>@endif
@endsection
