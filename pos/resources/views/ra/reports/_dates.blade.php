{{-- Quick date chips. $route, $params, $chips, $from, $to --}}
<div class="rp-chips" role="group" aria-label="Quick dates">@foreach($chips as $label => [$a, $b])<a href="{{ route($route, array_filter($params) + ['from' => $a, 'to' => $b]) }}" @if($a === $from && $b === $to) aria-current="true" @endif>{{ $label }}</a>@endforeach</div>
