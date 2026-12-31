@php
    $pages = \App\Models\ClientLink::of($client->id);
@endphp
<div class="card"><h2>Google and social pages</h2>
<dl>@forelse($pages as $kind => $url)<dt>{{ \App\Models\ClientLink::KINDS[$kind] }}</dt><dd style="overflow-wrap:anywhere"><a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $url }}</a></dd>@empty<dd class="muted">None saved yet.</dd>@endforelse</dl>
@if(auth()->user()->can_('clients.edit'))
<details style="margin-top:10px" @if($errors->has('links.*')) open @endif><summary class="small">Change links</summary>
<form method="post" action="{{ route('clients.links', $client) }}">@csrf
<div class="grid g2">
@foreach(\App\Models\ClientLink::KINDS as $kind => $name)
<div class="field"><label for="link-{{ $kind }}">{{ $name }}</label><input id="link-{{ $kind }}" type="url" name="links[{{ $kind }}]" maxlength="255" placeholder="https://" value="{{ old('links.'.$kind, $pages[$kind] ?? '') }}">@error('links.'.$kind)<div class="small" role="alert">{{ $message }}</div>@enderror</div>
@endforeach
</div>
<button class="btn">Save links</button></form></details>
@endif
</div>
