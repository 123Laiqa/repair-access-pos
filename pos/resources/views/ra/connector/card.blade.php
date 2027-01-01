@extends('ra.layout')
@section('title', $card['assistant'].' asks')
@section('topbar', $card['assistant'])
@section('content')
@include('ra.connector._style')
<div class="ca"><div class="card" data-connector-card="{{ $state }}">
@if($state === 'waiting')
<p class="muted" style="margin:0 0 4px">{{ $card['assistant'] }} asks for your yes</p>
<h1 style="margin-top:0">{{ $card['title'] }}</h1>
@else
<h1 style="margin-top:0">{{ ['done' => 'Done', 'refused' => 'Not saved', 'declined' => 'You said no', 'expired' => 'This waited too long', 'running' => 'Working on it'][$state] ?? 'Not saved' }}</h1>
@if($result)<div class="notice {{ $state === 'done' ? '' : 'error' }}" role="status">{{ $result }}</div>@endif
<p class="sub">{{ $card['title'] }}. {{ ['done' => 'It was done once.', 'refused' => 'The POS did not save it.', 'declined' => 'Nothing was saved.', 'expired' => 'Nothing was saved. Ask '.$card['assistant'].' again if you still want it.', 'running' => 'Open this page again in a moment.'][$state] ?? '' }}</p>
@endif
@if($card['near'])<p><b>{{ $card['near'] }}</b></p>@endif
@if($card['where'])<p class="ca-warn">{{ $card['where'] }}</p>@endif
@if($card['lines'])
<ul class="ca-lines">@foreach($card['lines'] as $l)<li><b>{{ \Illuminate\Support\Str::ucfirst($l['label']) }}</b><span>@if($l['was'] !== '')<s>{{ $l['was'] }}</s> → @endif{{ $l['now'] === '' ? 'empty' : $l['now'] }}@if(!empty($l['name'])) ({{ $l['name'] }})@endif</span></li>@endforeach</ul>
@elseif($state === 'waiting')
<p>No boxes are changed. It presses this button as the page stands.</p>
@endif
@if($state === 'waiting')
@if($card['sensitive'])<p class="tiny">You may be asked for your two-step code first.</p>@endif
<div class="ca-yes">
<form method="POST" action="{{ route('ra.connector.answer', $card['ref']) }}">@csrf<input type="hidden" name="yes" value="1"><button class="btn">Yes, do it</button></form>
<form method="POST" action="{{ route('ra.connector.answer', $card['ref']) }}">@csrf<input type="hidden" name="yes" value="0"><button class="btn light">No</button></form>
</div>
<p class="tiny">It waits until {{ $card['until'] }}. Number {{ $card['ref'] }}.</p>
@endif
@if($card['page'])<p><a href="{{ url($card['page']) }}">Open the page it is about</a></p>@endif
@if($more)<p><a href="{{ route('ra.connector') }}">{{ $more === 1 ? 'One more is' : $more.' more are' }} waiting</a></p>@endif
</div></div>
<script>document.querySelectorAll('.ca-yes form').forEach(f=>f.addEventListener('submit',e=>{if(f.dataset.sent){e.preventDefault();return;}f.dataset.sent=1;}));</script>
@endsection
