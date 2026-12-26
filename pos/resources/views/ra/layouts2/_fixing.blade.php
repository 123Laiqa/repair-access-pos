{{-- First page: one question. Enter opens Book a repair with these words already searched. --}}
<form class="fx" action="{{ route('ra.fast_repair') }}" role="search"><h2><label for="fx-q">What are we fixing?</label></h2>
<div class="bk-box">{!! \App\Support\RaLayoutLook::icon('find') !!}<input id="fx-q" name="q" type="search" maxlength="120" autocomplete="off" placeholder="Like iPhone 13 screen">@include('ra.layouts2._say')</div>
<button class="sr-only">Book a repair</button>
@if($names)<nav class="fx-quick" aria-label="Quick start"><span>Quick start</span>@foreach($names as $n)<a href="{{ route('ra.fast_repair', ['q' => $n]) }}">{{ $n }}</a>@endforeach<a href="{{ route('ra.fast_repair') }}">Something else</a></nav>@endif
</form>
