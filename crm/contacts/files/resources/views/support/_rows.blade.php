@foreach($rows as $x)<div style="margin:0 0 14px"><b>@if($x['client'])<a href="{{ route('clients.show', $x['client']) }}">{{ $x['shop'] }}</a>@else{{ $x['shop'] }}@endif</b>
<span class="badge{{ $x['level'] === 'none' ? ' b-urgent' : '' }}">{{ \App\Services\SupportWho::LABEL[$x['level']] }}</span> @if($x['where'])<span class="small muted">{{ $x['where'] }}</span>@endif
<div>{{ $x['say'] }}</div><div class="small muted">{{ $x['why'] }}</div></div>@endforeach
