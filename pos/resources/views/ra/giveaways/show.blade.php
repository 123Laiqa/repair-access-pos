@extends('ra.layout')
@section('title', $g->title)
@section('topbar','Giveaways')
@section('content')
<div class="page-head"><div><div class="eyebrow"><a href="{{ route('ra.giveaways') }}">Giveaways</a></div><h1>{{ $g->title }}</h1>
<p class="muted">{{ ['draft' => 'Draft: not open for entries yet.', 'open' => 'Open for entries.', 'closed' => 'Closed. Ready to draw the winners.', 'drawn' => 'Winners drawn.'][$g->status] ?? '' }}
{{ $counts['total'] }} {{ \Illuminate\Support\Str::plural('entry', $counts['total']) }}@if($g->local_winners), {{ $counts['local'] }} local @endif.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

<div class="card"><h2>Terms entrants see</h2>
@if($g->status === 'draft')<p class="muted">These are written from the details below. They are fixed once you open the giveaway.</p>@endif
<ol>@foreach(preg_split('/\R/', $terms) as $line)<li>{{ $line }}</li>@endforeach</ol></div>

@if($g->status === 'draft')
<div class="card"><h2>Open for entries</h2>
<p>Opening makes the entry page work at its own link. It isn't posted anywhere; you share the link yourself when you're ready.</p>
<form method="POST" action="{{ route('ra.giveaways.open', $g->id) }}">@csrf<button class="btn primary" type="submit">Open for entries</button></form></div>
<div class="card"><h2>Change the draft</h2>
@include('ra.giveaways._form', ['action' => route('ra.giveaways.update', $g->id), 'button' => 'Save changes'])</div>
@elseif($g->status === 'open')
<div class="card"><h2>Entry page</h2><p>Share this link where you like: <a href="{{ $publicUrl }}" target="_blank" rel="noopener">{{ $publicUrl }}</a></p>
<form method="POST" action="{{ route('ra.giveaways.close', $g->id) }}">@csrf<button class="btn light" type="submit">Close early</button></form></div>
@elseif($g->status === 'closed')
<div class="card"><h2>Draw the winners</h2>
<p>The draw happens once and can't be redone. Local prizes are drawn first from entrants in {{ $g->local_areas ?: 'the local area' }}, then UK-wide prizes from everyone not yet picked.</p>
<form method="POST" action="{{ route('ra.giveaways.draw', $g->id) }}">@csrf
<label><input type="checkbox" name="confirm" value="1" required> I understand the draw can't be redone</label>
<button class="btn primary" type="submit">Draw winners</button></form></div>
@endif

@if($draw)
<div class="card"><h2>Winners</h2>
<p class="muted">Drawn {{ \Carbon\Carbon::parse($draw->created_at)->format('j M Y H:i') }} from {{ $draw->entries_total }} entries ({{ $draw->local_pool }} local). Method: {{ $draw->method }}.
Record of entries in the draw: {{ substr($draw->entries_hash, 0, 16) }}.@if($draw->unfilled) {{ $draw->unfilled }} {{ \Illuminate\Support\Str::plural('prize', $draw->unfilled) }} not drawn because there weren't enough entries.@endif</p>
<table><thead><tr><th>#</th><th>Prize pool</th><th>Name</th><th>Email</th><th>Postcode</th><th>Happy to be filmed</th></tr></thead><tbody>
@foreach($winners as $w)<tr><td>{{ $w->position }}</td><td>{{ $w->pool === 'local' ? 'Local' : 'UK-wide' }}</td><td>{{ $w->name }}</td><td>{{ $w->email }}</td><td>{{ $w->postcode }}</td>
<td>{{ $w->filming_ok ? 'Said yes on entry, ask again' : 'No' }}</td></tr>@endforeach</tbody></table>
<p class="muted">Nobody has been contacted. Email the winners yourself, and ask separately before filming anyone.</p>
@if($counts['total'] > $winners->count())
<form method="POST" action="{{ route('ra.giveaways.clear', $g->id) }}">@csrf
<label><input type="checkbox" name="confirm" value="1" required> Remove the entries that didn't win</label>
<button class="btn light" type="submit">Remove other entries</button></form>@endif
</div>
@endif
@endsection
