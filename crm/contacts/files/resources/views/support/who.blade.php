@extends('layout')
@section('title', 'Who is contacting us?')
@section('content')
<h1>Who is contacting us?</h1>
<div class="card">@include('support._form')</div>
@if($found)
@php $s = $found['state']; @endphp
<div class="card" role="status">
@if($s === 'unknown')
<h2>Not recognised</h2><p><b>Tell them nothing about any account</b>, not even whether a shop is a customer. Ask them to write from the address they sign in with, or ask the shop's owner to contact us.</p>
@elseif($s === 'hidden')
<h2>At a customer you can't open</h2><p>Don't discuss any account. Pass this to a team leader.</p>
@elseif($s === 'shop')
<h2>A shop's own address or number</h2><p>{{ $found['shops']->map->displayName()->implode(', ') }}. Anyone at the shop may use it, so we don't know who this is. Ask their name, then look up their own email or phone. Until then, limited help with errors only.</p>
@else
@if($s === 'shared')<h2>More than one person</h2><p><b>Several people use this. Ask for their name.</b> Until you are sure, limited help with errors only.</p>@endif
@if($found['elsewhere'])<p class="errors" style="margin-bottom:14px"><b>Not someone we know at {{ $about->displayName() }}.</b> Don't discuss that shop with them.</p>@endif
@foreach($found['people'] as $p)<h2>{{ $p['name'] }}</h2>@include('support._rows', ['rows' => $p['rows']])
@if($p['more'])<p class="small muted">Also at a customer you can't open. Don't discuss that one.</p>@endif @endforeach
@if($found['shops']->isNotEmpty())<p class="small"><b>This is also the shop's own address or number.</b> Make sure it is them and not a colleague.</p>@endif
@endif
@if(!in_array($s, ['unknown', 'hidden'], true))<p class="small muted" style="margin-bottom:0">Emails and phone numbers can be faked. Before you talk about money or change a login, ring back on the number saved here.</p>@endif
</div>
@endif
@endsection
