@extends('ra.layout')
@section('title', 'Sell on Facebook')
@section('topbar', 'Marketing / Sell on Facebook')
@section('content')
@php $C = \App\Services\Marketing\Social\FacebookSell::CONDITIONS; $pic = fn ($id) => route('ra.social.sell.photo', [$l->id, $id]); $url = route('ra.social.sell.save', $l->id); @endphp
<div class="mk">
@include('ra.marketing.screens._head', ['icon' => 'bag', 'title' => $l->title, 'sub' => 'Eva wrote this from your POS. You post it on Facebook.', 'slot' => new \Illuminate\Support\HtmlString('<a class="mk-soft" href="'.e(route('ra.social.sell')).'">All phones</a>')])
@if($l->sold)<p class="mk-note">This phone is not in stock any more.{{ $l->listed_at ? ' Take it off Facebook, or mark it as sold there.' : '' }}</p>
@elseif($l->now_pence !== (int) $l->price_pence)<div class="mk-note fs-act"><span>The price in your POS is now {{ \App\Services\Marketing\Social\Facts::pounds($l->now_pence) }}. This listing says {{ $l->price }}.</span><form method="post" action="{{ route('ra.social.sell.write') }}">@csrf<input type="hidden" name="phone" value="{{ $l->ra_product_id }}"><input type="hidden" name="again" value="1"><button class="mk-soft">Write it again</button></form></div>@endif
<div class="fs-row"><div>
<section class="mk-card"><h2>1. Photos of this phone</h2><p class="mk-sub">Take them yourself: front, back, sides and any marks. Leave the IMEI out of the picture.</p>
@if($l->photos)<div class="fs-pics">@foreach($l->photos as $i => $id)<figure><img src="{{ $pic($id) }}" alt="Photo {{ $i + 1 }}" loading="lazy"><figcaption><a href="{{ $pic($id) }}?save=1" download>Save</a><form method="post" action="{{ route('ra.social.sell.photo.drop', [$l->id, $id]) }}">@csrf<button aria-label="Take photo {{ $i + 1 }} off">Take off</button></form></figcaption></figure>@endforeach</div>@endif
<form method="post" action="{{ route('ra.social.sell.photos', $l->id) }}" enctype="multipart/form-data" class="fs-act">@csrf<label class="mk-soft mk-file">Add photos<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple onchange="this.form.submit()"></label></form></section>
<section class="mk-card"><h2>2. The words</h2><form method="post" action="{{ $url }}">@csrf
<div class="fs-f"><div><label for="fs-t">Title</label><button type="button" class="fs-copy" data-copy="fs-t" aria-label="Copy the title">Copy</button></div><input id="fs-t" name="title" value="{{ old('title', $l->title) }}" maxlength="100" required></div>
<div class="fs-f"><div><span>Price</span><button type="button" class="fs-copy" data-copy="fs-p" aria-label="Copy the price">Copy</button></div><output id="fs-p" data-value="{{ $l->price_pence % 100 ? number_format($l->price_pence / 100, 2, '.', '') : intdiv($l->price_pence, 100) }}">{{ $l->price }}</output></div>
<div class="fs-f"><label for="fs-c">Condition</label><select id="fs-c" name="condition"><option value="">Your POS doesn't say. Choose one.</option>@foreach($C as $k => $n)<option value="{{ $k }}" @selected(old('condition', $l->condition) === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="fs-f"><div><label for="fs-w">Description</label><button type="button" class="fs-copy" data-copy="fs-w" aria-label="Copy the description">Copy</button></div><textarea id="fs-w" name="words" maxlength="4000" required>{{ old('words', $l->words) }}</textarea></div>
<p class="mk-sub">Add what buyers ask about: battery health, unlocked or not, what comes with it, any warranty. Eva doesn't guess these.</p><div class="fs-act"><button class="mk-main">Save the words</button></div></form></section>
</div><div>
<section class="mk-card"><h2>3. Put it on Marketplace</h2><ol class="fs-steps"><li>Save the photos to your phone or computer.</li><li>Open Marketplace and sign in as yourself.</li><li>Add the photos, then paste the title, price and description.</li><li>Check it and post it.</li></ol>
<div class="fs-act"><a class="mk-main" href="https://www.facebook.com/marketplace/create/item" target="_blank" rel="noopener noreferrer">Open Marketplace</a><form method="post" action="{{ $url }}">@csrf<button class="mk-soft" name="do" value="{{ $l->listed_at ? 'unlisted' : 'listed' }}">{{ $l->listed_at ? 'I took it off Facebook' : 'I posted it' }}</button></form></div>
<p class="mk-sub">{{ $l->listed_at ? 'You said you posted it on '.\Carbon\Carbon::parse($l->listed_at)->timezone('Europe/London')->format('j F').'.' : 'The POS never signs in to your Facebook.' }}</p></section>
<section class="mk-card"><h2>Your Facebook Page</h2><p class="mk-sub">This is a pretend Page for trying it out. Customers can't see it.</p>
@if($l->page_at)<div class="fs-page"><p><b>{{ $shop->name }}</b></p>@if($l->photos)<img src="{{ $pic($l->photos[0]) }}" alt="">@else @include('ra.marketing.social._art', ['art' => ['look' => 'white', 'big' => $l->price, 'mid' => $l->title, 'low' => 'In the shop now'], 'photo' => null])@endif<p><b>{{ $l->price }}</b>
{{ $l->words }}</p></div>@else<p>It isn't on the Page.</p>@endif
<div class="fs-act"><form method="post" action="{{ $url }}">@csrf<button class="mk-soft" name="do" value="{{ $l->page_at ? 'page_off' : 'page_on' }}">{{ $l->page_at ? 'Take it off the Page' : 'Put it on the Page' }}</button></form></div></section>
</div></div></div>
@include('ra.marketing.social._sell_style')
<script>document.querySelectorAll('.fs-copy').forEach(function(b){b.addEventListener('click',function(){var e=document.getElementById(b.dataset.copy),t=e.dataset.value||e.value,done=function(ok){b.textContent=ok?'Copied':'Press and hold to copy';setTimeout(function(){b.textContent='Copy'},2500)},
old=function(){var x=document.createElement('textarea'),ok=false;x.value=t;x.style.position='fixed';x.style.opacity='0';document.body.appendChild(x);x.select();try{ok=document.execCommand('copy')}catch(z){}x.remove();b.focus();done(ok)};
if(navigator.clipboard)navigator.clipboard.writeText(t).then(function(){done(true)},old);else old()})})</script>
@endsection
