{{-- The phone's page, opened from the square code on the computer. No sign-in; it can only add, and shows no stored picture. --}}
<!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex"><title>Seller ID and photo</title>
<style>*{box-sizing:border-box}body{margin:0;background:#f5f8fd;padding:20px 16px 40px;font:17px/1.5 Inter,system-ui,-apple-system,"Segoe UI",Arial,sans-serif}</style>@include('ra.seller-id._style')</head><body><main class="sid">
@if($row)
<h1>Seller ID and photo</h1><p class="sid-sub">Every picture is optional.</p>
@include('ra.seller-id._told')
<section id="sid-pics" @if(!$row->notice_at) hidden @endif>
@foreach(($row->ra_phone_batch_id || ($row->pending_key ?? null) ? ['id' => ['Front of the ID', 'Driving licence or passport', 'environment'], 'back' => ['Back of the ID', 'If it has one', 'environment']] : ['id' => ['ID', 'Driving licence or passport', 'environment']]) + ['person' => ['Photo of the seller', 'Face, looking at the camera', 'environment']] as $k => [$n, $help, $side])
<div class="sid-tile {{ $row->{$k.'_at'} ? 'has' : '' }}" data-kind="{{ $k }}" style="margin:14px 0"><b>{{ $n }}</b><p class="sid-state">{{ $row->{$k.'_at'} ? 'Added' : $help }}</p><label class="sid-b sid-main"><span class="sid-take">{{ $row->{$k.'_at'} ? 'Take again' : 'Take photo' }}</span><input type="file" accept="image/jpeg,image/png,image/webp" capture="{{ $side }}"></label></div>
@endforeach
</section>
<p class="sid-say" id="sid-say" role="status"></p>
<script src="{{ asset('js/ra-seller-id.js') }}?v={{ filemtime(public_path('js/ra-seller-id.js')) }}"></script>
<script>const S = RaSellerId({csrf: @json(csrf_token()), told: @json(route('ra.seller-phone.told', $secret)), put: {id: @json(route('ra.seller-phone.put', [$secret, 'id'])), back: @json(route('ra.seller-phone.put', [$secret, 'back'])), person: @json(route('ra.seller-phone.put', [$secret, 'person']))}, onAdded: () => S.says('Sent to the computer. You can close this page when you are done.')});</script>
@else
<h1>This link has run out</h1><p class="sid-sub">Get a new square on the computer and point your camera at it again.</p>
@endif
</main></body></html>
