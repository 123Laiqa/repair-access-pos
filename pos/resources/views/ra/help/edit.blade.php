@extends('ra.layout')
@section('title', $a->title)
@section('topbar','Help guides')
@section('content')
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.help.admin') }}">Help guides</a></div><h1>{{ $a->title }}</h1>
<p class="muted">Version {{ $a->current_version }}. {{ $a->approved_version ? 'Shop staff see version '.$a->approved_version.'.' : 'Not approved yet, so shop staff don\'t see it.' }}</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
@if($viewing !== (int) $a->current_version)
<div class="alert warning">You're looking at version {{ $viewing }}.
<form method="POST" action="{{ route('ra.help.admin.restore', [$a->id, $viewing]) }}" style="display:inline">@csrf <button class="btn">Restore this version</button></form></div>
@endif
@if((int) $a->approved_version !== (int) $a->current_version)
<form method="POST" action="{{ route('ra.help.admin.approve', $a->id) }}" class="card">@csrf
<h2>Approve version {{ $a->current_version }}</h2>
<label>Release (optional) <input name="release_tag" maxlength="40" placeholder="2026.12" value="{{ old('release_tag', $a->release_tag) }}"></label>
<button class="btn primary">Approve for shops</button></form>
@endif
<div class="card"><h2>Edit</h2>
@include('ra.help._form', ['action' => route('ra.help.admin.update', $a->id), 'button' => 'Save as new version'])</div>
<div class="card"><h2>History</h2><table><thead><tr><th>Version</th><th>Change</th><th>By</th><th>When</th></tr></thead><tbody>
@foreach($history as $h)<tr><td><a href="{{ route('ra.help.admin.edit', [$a->id, 'version' => $h->version]) }}">{{ $h->version }}</a></td><td>{{ $h->change_note }}</td><td>{{ $h->editor }}</td><td>{{ $h->created_at }}</td></tr>@endforeach
</tbody></table></div>
@endsection
