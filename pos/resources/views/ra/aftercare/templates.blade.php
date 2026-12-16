@extends('ra.layout')
@section('title','Repair forms')
@section('topbar','Repair forms')
@section('content')
<div class="page-head"><div><div class="eyebrow">INTAKE</div><h1>Repair forms</h1>
<p class="muted">Terms or waivers the customer agrees to at the counter, such as data loss or water damage. Changing the wording starts a new version; forms already agreed keep the wording the customer saw.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
@foreach($templates as $t)
<div class="card"><form method="POST" action="{{ route('ra.aftercare.templates') }}">@csrf<input type="hidden" name="id" value="{{ $t->id }}">
<p><label>Title <input name="title" value="{{ $t->title }}" maxlength="120" required style="width:100%"></label></p>
<p><label>Wording <textarea name="body" rows="6" required style="width:100%">{{ $t->body }}</textarea></label></p>
<p><input type="hidden" name="active" value="0"><label><input type="checkbox" name="active" value="1" @checked($t->active)> In use</label>
<input type="hidden" name="required" value="0"><label><input type="checkbox" name="required" value="1" @checked($t->required)> Needed for every repair</label>
<span class="muted">Version {{ $t->version }}</span></p>
<button class="btn primary" type="submit">Save</button></form></div>
@endforeach
<div class="card"><h2>New form</h2><form method="POST" action="{{ route('ra.aftercare.templates') }}">@csrf
<p><label>Title <input name="title" maxlength="120" required style="width:100%" placeholder="Data loss and water damage"></label></p>
<p><label>Wording <textarea name="body" rows="6" required style="width:100%"></textarea></label></p>
<p><input type="hidden" name="active" value="1"><input type="hidden" name="required" value="0"><label><input type="checkbox" name="required" value="1"> Needed for every repair</label></p>
<button class="btn primary" type="submit">Add form</button></form></div>
@endsection
