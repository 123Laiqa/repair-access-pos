<form method="post" action="{{ route('who.find') }}">@csrf @if($about)<input type="hidden" name="client" value="{{ $about->id }}">@endif
<div class="field"><label for="who">Their email address or phone number</label><input id="who" name="who" value="{{ $typed ?? '' }}" maxlength="190" autocomplete="off" required></div>
<button class="btn sm">Who is this?</button></form>
