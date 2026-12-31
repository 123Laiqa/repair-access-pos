@extends('layout')
@section('content')
<form method="post" action="{{ $client->exists ? route('clients.update', $client) : route('clients.store') }}">@csrf @if($client->exists)@method('put')@endif
  <div class="field"><label for="legal_name">Name</label><input id="legal_name" name="legal_name" value="{{ $client->legal_name }}"></div>
  @unless($client->exists)<div class="field"><label for="branches">Branches</label><textarea id="branches" name="branches"></textarea></div>@endunless
  <button class="btn">Save</button></form>
@endsection
