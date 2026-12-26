{{-- The picture of a post: $art (look and three lines), or $photo, or a dashed box for the shop's own photo --}}
@if($photo ?? null)<div class="mk-art mk-photo"><img src="{{ $photo }}" alt="Your photo" loading="lazy"></div>
@elseif($art ?? null)<div class="mk-art mk-l-{{ $art['look'] }}"><b>{{ $art['big'] ?? '' }}</b><strong>{{ $art['mid'] ?? '' }}</strong><span>{{ $art['low'] ?? '' }}</span></div>
@else<div class="mk-art mk-dash">@include('ra.marketing.screens._ic', ['n' => 'camera'])@isset($say)<span>{{ $say }}</span>@endisset</div>@endif
