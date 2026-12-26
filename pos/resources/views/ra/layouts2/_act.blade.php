{{-- The one button a repair needs next. Paying opens the till, handing over opens the checked handover page: neither happens in one tap. --}}
@php $P = \App\Services\RaLayoutPages::class; @endphp
@if($r->act === 'pay')<a class="fr-act pay" href="{{ route('ra.checkout', ['repair' => $r->id]) }}">Take payment</a>
@elseif($r->act === 'hand')<a class="fr-act hand" href="{{ route('ra.w82.qc.show', $r->id) }}">Hand over</a>
@elseif($r->act === 'next')@php [$to, $say] = $P::next($r->status); @endphp<form method="POST" action="{{ route('ra.repairs.status', \App\Support\RaRepairSlug::key($r->id)) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $to }}"><button class="fr-act" aria-label="{{ $say }}, job {{ $r->id }}">{{ $say }}</button></form>
@else<a class="fr-act" href="{{ $P::link($r) }}">Open repair</a>@endif
