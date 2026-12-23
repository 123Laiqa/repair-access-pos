<p style="margin:0 0 10px"><a href="{{ route('ra.till-care.warranty') }}">Warranty claim</a></p>
@if(\App\Services\Till\RaTillCare::settings((int) auth()->user()->ra_shop_id)->suggest)@include('ra.till-care._suggest')@endif
