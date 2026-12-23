@php($keep = array_filter(['branch' => request('branch')]))
<div class="hr-week"><a class="btn soft small" href="{{ route($route, $keep + ['week' => $week['prev']]) }}">← Week before</a>
<strong>{{ $week['days'][0]->format('j M') }} to {{ $week['days'][6]->format('j M Y') }}</strong>
@if($week['next'] <= now('Europe/London')->toDateString())<a class="btn soft small" href="{{ route($route, $keep + ['week' => $week['next']]) }}">Week after →</a>@endif</div>
