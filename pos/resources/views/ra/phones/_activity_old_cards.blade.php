{{-- The old POS's reports made of cards: a left half, a right half, and cards across both. A line or column that can't be given is simply not in $cards. --}}
@php $T = \App\Services\Phones\PhoneTrade::class; $cell = fn ($c) => is_int($c) ? $T::money($c) : (string) $c; @endphp
@if($cards['short'])<div class="card"><p style="margin:0">There are too many sales in these dates to add up in one go. Choose fewer days.</p></div>
@elseif(!$cards['left'] && !$cards['right'] && !$cards['wide'])<div class="card"><p style="margin:0">This POS can't work this report out for certain for these dates, so nothing is shown.</p></div>
@else<div class="ph-half" style="align-items:start"><div>@foreach($cards['left'] as $card)@include('ra.phones._activity_old_card')@endforeach</div><div>@foreach($cards['right'] as $card)@include('ra.phones._activity_old_card')@endforeach</div></div>
@foreach($cards['wide'] as $card)@include('ra.phones._activity_old_card')@endforeach
@endif
