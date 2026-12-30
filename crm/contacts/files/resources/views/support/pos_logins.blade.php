@extends('layout')
@section('title', 'POS logins')
@section('content')
@php $u = auth()->user(); @endphp
<h1>POS logins</h1>
<p class="muted">Who can sign in at each shop, sent by the POS. No passwords or codes come here.</p>
@if($new->isNotEmpty())
<div class="card"><h2>Shops not linked to a customer</h2>
@foreach($new as $s)<div style="margin:0 0 18px"><b>{{ $s->name }}</b> @if($s->status && $s->status !== 'approved')<span class="badge">{{ $s->status }}</span>@endif
<div class="small muted">@forelse($s->logins as $l){{ $l->name }}, {{ strtolower(\App\Models\PosLogin::LEVELS[$l->level]) }}, {{ $l->email }}@if(!$l->works()) (no longer signs in)@endif{{ $loop->last ? '' : ' · ' }}@empty No logins @endforelse</div>
<form method="post" action="{{ route('pos-logins.link', $s) }}" class="row" style="margin-top:6px;align-items:end">@csrf
<div><label for="s{{ $s->id }}">Customer</label><select id="s{{ $s->id }}" name="client_id" required><option value="">Choose</option>
@if($like[$s->id]->isNotEmpty())<optgroup label="Looks like">@foreach($like[$s->id] as $c)<option value="{{ $c->id }}">{{ $c->displayName() }}</option>@endforeach</optgroup>@endif
@if($u->can_('clients.create'))<option value="new">Add as a new customer</option>@endif
<optgroup label="All customers">@foreach($clients as $c)<option value="{{ $c->id }}">{{ $c->displayName() }}</option>@endforeach</optgroup></select></div>
<div><button class="btn sm">Link</button></div></form></div>@endforeach</div>
@endif
@if($unsure->isNotEmpty())
<div class="card"><h2>Is this the same person?</h2>
@foreach($unsure as $x)<form method="post" action="{{ route('pos-logins.settle', $x['login']) }}" class="row" style="margin:0 0 14px;align-items:end">@csrf
<div><label for="l{{ $x['login']->id }}">{{ $x['login']->name }}, {{ $x['login']->email }}, {{ $x['shop']->name }}</label><select id="l{{ $x['login']->id }}" name="contact" required><option value="">Choose</option>
@foreach($x['maybe'] as $c)<option value="{{ $c->id }}">Same as {{ $c->name }}{{ $c->email ? ', '.$c->email : '' }}</option>@endforeach<option value="new">Someone new</option></select></div>
<div><button class="btn sm">Save</button></div></form>@endforeach</div>
@endif
<div class="card"><h2>Linked shops</h2>
@forelse($linked as $s)<div style="margin:0 0 14px"><b>{{ $s->name }}</b> <span class="small"><a href="{{ route('clients.show', $s->customer) }}">{{ $s->customer->displayName() }}</a></span>
@foreach($s->logins->sortBy(fn ($l) => [!$l->works(), $l->name]) as $l)<div class="small{{ $l->works() ? '' : ' muted' }}">{{ $l->name }}, {{ strtolower(\App\Models\PosLogin::LEVELS[$l->level]) }}, {{ $l->where_() }}, {{ $l->email }}@if($l->removed_at) (removed {{ $l->removed_at->format('j M Y') }})@elseif(!$l->active) (switched off)@endif</div>@endforeach</div>
@empty<p class="muted">None yet.</p>@endforelse</div>
@endsection
