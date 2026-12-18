@php $keys = array_keys($stages); $at = $stage === null ? -1 : array_search($stage, $keys, true); @endphp
<div class="ra-tt-stages" aria-label="Progress">
@foreach($stages as $key => $label)
 @php $i = $loop->index; @endphp
 <span class="ra-tt-stage {{ $stage === null ? 'off' : ($i < $at ? 'done' : ($i === $at ? 'now' : '')) }}">{{ $label }}</span>
@endforeach
</div>
