@extends('ra.layout')
@section('title', 'Business listings')
@section('topbar', 'Marketing')
@section('content')
@php $q = array_filter(['branch' => $all->count() > 1 ? $branch->id : null]); $at = fn ($t, $s = null) => route('ra.marketing.screens.channel', ['channel' => 'listings'] + array_filter(['tab' => $t === 'local' ? 'local' : null, 'sort' => $s]) + $q); @endphp
<div class="mk">
@include('ra.marketing.screens._head', ['icon' => 'list', 'title' => 'Business listings', 'sub' => 'Where people can find your shop'])
@if($all->count() > 1)<form class="mk-pick" method="get">@if($tab === 'local')<input type="hidden" name="tab" value="local">@endif<label><span>Branch</span><select name="branch" onchange="this.form.submit()">@foreach($all as $b)<option value="{{ $b->id }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select></label><noscript><button class="mk-soft">Show</button></noscript></form>@endif
<div class="mk-xl"><nav aria-label="Lists"><a href="{{ $at('national') }}" @if($tab === 'national') aria-current="page" @endif>National {{ $counts['national'] }}</a><a href="{{ $at('local') }}" @if($tab === 'local') aria-current="page" @endif>Local{{ $town !== '' ? ', '.$town : '' }} {{ $counts['local'] ?: '' }}</a></nav>
@if($rows->isEmpty())<div class="mk-xnone"><h2>{{ $town === '' ? 'Add your town first' : "We don't have a list for $town yet" }}</h2><p>{{ $town === '' ? 'Your branch has no town saved, so we can\'t show local sites.' : 'A person checks each local site before it goes on the list. The National list works for every shop.' }}</p></div>
@else<table class="mk-sheet"><thead><tr><th><span class="mk-sr">Number</span></th><th><a href="{{ $at($tab, $sort === 'name' ? null : 'name') }}">Directory @include('ra.marketing.screens._ic', ['n' => 'down'])</a></th><th><a href="{{ $at($tab, $sort === 'listed' ? null : 'listed') }}">Is your shop listed? @include('ra.marketing.screens._ic', ['n' => 'down'])</a></th><th><span class="mk-sr">What to do</span></th></tr></thead><tbody>
@foreach($rows as $r)@php $go = route('ra.marketing.listing', ['tab' => $tab, 'site' => $r->key] + $q); @endphp<tr><td>{{ $loop->iteration }}</td><th scope="row"><a href="{{ $go }}">{{ $r->name }}</a></th><td class="is-{{ $r->tone }}">{{ $r->text }}</td><td><a class="{{ $r->action === 'View' ? 'mk-soft' : 'mk-main' }}" href="{{ $go }}" aria-label="{{ $r->action }}: {{ $r->name }}">{{ $r->action }}</a></td></tr>@endforeach
</tbody></table>@endif</div></div>
@endsection
