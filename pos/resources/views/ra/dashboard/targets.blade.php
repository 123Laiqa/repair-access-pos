@extends('ra.layout')
@section('title','Targets')
@section('topbar','Shop overview')
@section('content')
@include('ra.dashboard._style')
@php($M = \App\Services\Reports\RaShopDashboard::METRICS)
@php($ym = $month->format('Y-m'))
@include('ra.dashboard._tabs')
<div class="pagehead"><div><h1>Targets</h1><p class="sub">Set them once. They stay the same each month until you change them.</p></div>
<div class="rp-row"><a class="btn light small" href="{{ route('ra.dashboard.targets', ['month' => $month->subMonth()->format('Y-m')]) }}" aria-label="Month before">←</a><b>{{ $month->format('F Y') }}</b><a class="btn light small" href="{{ route('ra.dashboard.targets', ['month' => $month->addMonth()->format('Y-m')]) }}" aria-label="Month after">→</a></div></div>
@foreach($rows as $id => $r)
<section class="card" aria-labelledby="t-{{ $id }}"><div style="display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:12px"><h2 id="t-{{ $id }}" style="margin:0">{{ $r['name'] }}</h2>@if($editing !== $id)<a class="btn soft small" href="{{ route('ra.dashboard.targets', ['month' => $ym, 'edit' => $id]) }}">{{ $r['targets'] ? 'Change targets' : 'Set targets' }}</a>@endif</div>
@if($editing === $id)
<form method="POST" action="{{ route('ra.dashboard.targets.save') }}">@csrf<input type="hidden" name="branch" value="{{ $id }}"><input type="hidden" name="month" value="{{ $ym }}">
<div class="form-grid">@foreach($M as $k => [$n, $money, , $hint])@continue($k === 'customers' && $id)<div class="field"><label for="tg-{{ $k }}">{{ $n }}{{ $money ? ' (£)' : '' }}</label><input id="tg-{{ $k }}" name="targets[{{ $k }}]" inputmode="decimal" value="{{ old('targets.'.$k, isset($r['targets'][$k]) ? ($money ? rtrim(rtrim(number_format($r['targets'][$k] / 100, 2, '.', ''), '0'), '.') : $r['targets'][$k]) : '') }}" placeholder="No target">@if($hint)<small class="field-help">{{ $hint }}</small>@endif</div>@endforeach</div>
<p class="tiny">From {{ $month->format('F Y') }} on. Leave a box empty for no target.</p><button class="btn">Save targets</button> <a class="btn light" href="{{ route('ra.dashboard.targets', ['month' => $ym]) }}">Cancel</a></form>
@elseif(!$r['targets'])<p class="empty">No targets yet.</p>
@else<div class="tg-g">@foreach($M as $k => $x)@isset($r['targets'][$k])@include('ra.dashboard._goal', ['goal' => $r['targets'][$k], 'done' => $r['done'][$k] ?? 0])@endisset @endforeach</div>@endif</section>
@endforeach
@endsection
