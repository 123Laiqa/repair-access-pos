@extends('layout')
@section('content')
@php($u = auth()->user())
<h1>{{ $client->displayName() }}</h1>
<div class="grid g3">
  <div class="card"><h2>Details</h2><dl>
    <dt>Account owner</dt><dd>{{ $client->owner?->name }}</dd></dl></div>
  <div class="card"><h2>Branches</h2>@forelse($client->branches as $b)<div>{{ $b->name }} <span class="small muted">{{ $b->postcode }}</span></div>@empty<p>None</p>@endforelse
  </div>
  <div class="card"><h2>Contacts</h2>
  @foreach($client->contacts as $c)<div>{{ $c->name }}</div>@endforeach
  </div>
</div>
<div class="card"><h2>Services</h2></div>
@endsection
