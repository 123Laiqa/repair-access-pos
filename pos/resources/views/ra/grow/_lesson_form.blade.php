@php
    $id = $l->id ?? 'new';
@endphp
<form method="POST" action="{{ $action }}" style="display:grid;gap:14px;max-width:720px;margin-top:12px">@csrf @if($l)<input type="hidden" name="id" value="{{ $l->id }}">@endif
<div class="field"><label for="tp{{ $id }}">Topic</label><select id="tp{{ $id }}" name="topic">@foreach($topics as $k => $n)<option value="{{ $k }}" @selected(($l ? $l->topic : old('topic', $pick)) === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="ti{{ $id }}">Title</label><input id="ti{{ $id }}" name="title" maxlength="120" required value="{{ $l ? $l->title : old('title') }}"></div>
<div class="field"><label for="bo{{ $id }}">Lesson</label><textarea id="bo{{ $id }}" name="body" maxlength="4000" rows="8" required>{{ $l ? $l->body : old('body') }}</textarea></div>
@isset($central)<label style="display:flex;gap:10px;align-items:center;min-height:44px;font-size:15px"><input type="checkbox" style="width:20px;height:20px;min-height:0;margin:0;flex:none" name="live" value="1" @checked($l ? $l->live : true)> Show it to all shops</label>@endisset
<div><button class="btn">Save lesson</button></div></form>
