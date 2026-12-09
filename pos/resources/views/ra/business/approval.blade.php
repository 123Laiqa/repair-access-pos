@extends('ra.layout')
@section('title','Review work')
@section('topbar','My Business Services')
@section('content')
<p class="tiny"><a href="{{ route('ra.business') }}">← My Business Services</a></p>
@include('ra.business._status', ['res' => $asset])
@php($a = is_array($asset['data']) ? $asset['data'] : [])
@if($asset['ok'] && isset($a['id'], $a['title']))
<div class="pagehead"><div><div class="eyebrow">{{ $a['type'] ?? '' }} {{ ($a['channel'] ?? null) ? '· ' . $a['channel'] : '' }}</div><h1>{{ $a['title'] }}</h1><p class="sub"><span class="badge">{{ $a['status'] ?? '' }}</span></p></div></div>
@error('crm')<div class="notice" style="background:#fef2f2;border-color:#fecaca;color:#991b1b">{{ $message }}</div>@enderror
@foreach(($a['versions'] ?? []) as $v)
<div class="card" style="{{ $loop->first ? '' : 'opacity:.7' }}"><h2>Version {{ $v['number'] ?? '' }} @if(!$loop->first)<span class="tiny">(older)</span>@endif</h2>
@if($v['text'] ?? null)<div style="white-space:pre-wrap;border:1px solid #e5e7eb;border-radius:8px;padding:12px">{{ $v['text'] }}</div>@endif
@if($v['file_url'] ?? null)<p><a class="btn" href="{{ $v['file_url'] }}" target="_blank" rel="noopener">Open {{ $v['file_name'] ?? 'file' }}</a> <span class="tiny">link works for 10 minutes</span></p>@endif
@if($v['notes'] ?? null)<p class="tiny">{{ $v['notes'] }}</p>@endif
@foreach(($v['decisions'] ?? []) as $d)<p class="tiny"><b>{{ $d['by'] ?? '' }}</b>: {{ str_replace('_', ' ', $d['decision'] ?? '') }}{{ ($d['comment'] ?? null) ? ' – ' . $d['comment'] : '' }}</p>@endforeach
@if($loop->first && ($a['awaiting_decision_on_version'] ?? null) === ($v['number'] ?? -1) && !$asset['stale'])
<form method="post" action="{{ route('ra.business.decide', [$a['id'], $v['number']]) }}">@csrf
<div class="field"><label for="ap-c">Comment (needed if you want changes)</label><textarea id="ap-c" name="comment" rows="3">{{ old('comment') }}</textarea></div>
<button class="btn primary" name="decision" value="approved">Approve version {{ $v['number'] }}</button> <button class="btn" name="decision" value="changes_requested">Ask for changes</button>
</form>
@endif
</div>
@endforeach
@foreach(($a['publications'] ?? []) as $p)<div class="notice">Published on {{ $p['channel'] ?? '' }}: <a href="{{ $p['url'] ?? '#' }}" target="_blank" rel="noopener">{{ $p['url'] ?? '' }}</a></div>@endforeach
@endif
@endsection
